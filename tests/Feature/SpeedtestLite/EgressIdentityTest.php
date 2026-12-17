<?php

use App\Enums\ResultStatus;
use App\Events\SpeedtestCompleted;
use App\Events\SpeedtestFailed;
use App\Jobs\Ookla\CompleteSpeedtestJob;
use App\Models\Result;
use App\Support\SpeedtestLite\AsnResolver;
use App\Support\SpeedtestLite\IspProfile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

// Documentation-range IPs standing in for the three real networks.
const CNVG_IP = '203.0.113.10';    // Converge, AS17639
const PLDT_IP = '198.51.100.20';   // PLDT, AS9299
const SMART_PREFIX = '192.0.2.';   // Smart LTE, AS10139, changes per run

function fakeAsnResolver(bool $available = true): object
{
    $resolver = new class extends AsnResolver
    {
        public bool $available = true;

        public int $calls = 0;

        public function resolve(string $ip): ?array
        {
            $this->calls++;

            if (! $this->available) {
                return null;
            }

            [$asn, $name] = match (true) {
                $ip === CNVG_IP => [17639, 'CONVERGE-AS Converge ICT Solutions Inc., PH'],
                $ip === PLDT_IP => [9299, 'IPG-AS-AP Philippine Long Distance Telephone Company, PH'],
                str_starts_with($ip, SMART_PREFIX) => [10139, 'SMARTBRO-PH-AP Smart Broadband, Inc., PH'],
                default => [64512, null],
            };

            return ['asn' => $asn, 'asns' => [$asn], 'prefix' => null, 'country' => 'PH', 'registry' => 'apnic', 'name' => $name];
        }
    };

    $resolver->available = $available;
    app()->instance(AsnResolver::class, $resolver);

    return $resolver;
}

/**
 * @param  array<string, array{asns?: string, providers?: string}>  $expected
 */
function configureProfiles(array $expected = []): void
{
    config([
        'speedtest-lite.mode' => 'multi_isp_experimental',
        'speedtest-lite.unique_egress_required' => true,
        'speedtest-lite.unique_egress_window_minutes' => 60,
        'speedtest-lite.asn_lookup' => true,
        'speedtest-lite.asn_reuse_hours' => 24,
        'speedtest-lite.enabled_profile_keys' => ['isp1', 'isp2'],
        'speedtest-lite.profiles.isp1' => [
            'key' => 'isp1', 'enabled' => true, 'name' => 'CNVG', 'source_ip' => '10.0.0.250', 'cron' => null,
            'expected_asns' => $expected['isp1']['asns'] ?? '',
            'expected_providers' => $expected['isp1']['providers'] ?? '',
        ],
        'speedtest-lite.profiles.isp2' => [
            'key' => 'isp2', 'enabled' => true, 'name' => 'PLDT', 'source_ip' => '10.0.0.251', 'cron' => null,
            'expected_asns' => $expected['isp2']['asns'] ?? '',
            'expected_providers' => $expected['isp2']['providers'] ?? '',
        ],
    ]);
}

function runProfile(string $profileKey, string $externalIp, string $provider, string $at): Result
{
    Carbon::setTestNow(Carbon::parse($at));

    config([
        'speedtest-lite.active_profile_key' => $profileKey,
        'speedtest-lite.active_profile_name' => strtoupper($profileKey),
        'speedtest-lite.active_source_ip' => '10.0.0.250',
    ]);

    $result = Result::forceCreate([
        'service' => 'ookla',
        'status' => ResultStatus::Running,
        'data' => ['interface' => ['externalIp' => $externalIp], 'isp' => $provider],
    ]);

    (new CompleteSpeedtestJob($result))->handle();

    return $result->refresh();
}

function failureReason(Result $result): ?string
{
    return Arr::get($result->data, 'speedtest_lite.unique_egress.reason');
}

beforeEach(function () {
    Event::fake([SpeedtestCompleted::class, SpeedtestFailed::class]);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('fails the profile that failed over in steady state (scenario A)', function () {
    fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639'], 'isp2' => ['asns' => 'AS9299']]);

    expect(runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:00')->status)->toBe(ResultStatus::Completed)
        ->and(runProfile('isp2', PLDT_IP, 'PLDT', '2026-12-17 09:15')->status)->toBe(ResultStatus::Completed);

    $isp1Down = runProfile('isp1', PLDT_IP, 'PLDT', '2026-12-17 09:30');
    $isp2Healthy = runProfile('isp2', PLDT_IP, 'PLDT', '2026-12-17 09:45');

    expect($isp1Down->status)->toBe(ResultStatus::Failed)
        ->and(failureReason($isp1Down))->toBe('asn_mismatch')
        ->and($isp1Down->data['message'])->toContain('AS9299')->toContain('expected AS17639')
        ->and($isp2Healthy->status)->toBe(ResultStatus::Completed);

    Event::assertDispatched(SpeedtestFailed::class, 1);
});

it('blames the failed-over profile even when the other profile has no recent run (scenario B)', function () {
    fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639'], 'isp2' => ['asns' => '9299']]);

    runProfile('isp2', PLDT_IP, 'PLDT', '2026-12-17 07:45'); // outside the 60-minute collision window

    $isp1Down = runProfile('isp1', PLDT_IP, 'PLDT', '2026-12-17 09:00');
    $isp2Healthy = runProfile('isp2', PLDT_IP, 'PLDT', '2026-12-17 09:15');
    $isp1StillDown = runProfile('isp1', PLDT_IP, 'PLDT', '2026-12-17 09:30');

    expect($isp1Down->status)->toBe(ResultStatus::Failed)
        ->and($isp2Healthy->status)->toBe(ResultStatus::Completed)
        ->and($isp1StillDown->status)->toBe(ResultStatus::Failed)
        ->and(failureReason($isp1StillDown))->toBe('asn_mismatch');
});

it('fails every run when all wired profiles fail over to LTE with changing IPs (scenario C)', function () {
    fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639'], 'isp2' => ['asns' => '9299']]);

    $runs = [
        runProfile('isp2', SMART_PREFIX.'158', 'Smart Communications', '2026-12-17 14:15'),
        runProfile('isp1', SMART_PREFIX.'158', 'Smart Communications', '2026-12-17 14:30'),
        runProfile('isp2', SMART_PREFIX.'176', 'Smart Communications', '2026-12-17 14:45'),
        runProfile('isp2', SMART_PREFIX.'183', 'Smart Communications', '2026-12-17 15:15'),
        runProfile('isp1', SMART_PREFIX.'177', 'Smart Communications', '2026-12-17 16:00'),
    ];

    foreach ($runs as $run) {
        expect($run->status)->toBe(ResultStatus::Failed)
            ->and(failureReason($run))->toBe('asn_mismatch')
            ->and(Arr::get($run->data, 'speedtest_lite.egress.asn'))->toBe(10139);
    }
});

it('falls back to provider names when the ASN lookup is unavailable', function () {
    fakeAsnResolver(available: false);
    configureProfiles(['isp1' => ['asns' => '17639', 'providers' => 'Converge'], 'isp2' => ['providers' => 'PLDT']]);

    $healthy = runProfile('isp1', CNVG_IP, 'Converge ICT Solutions', '2026-12-17 09:00');
    $wrongPath = runProfile('isp1', PLDT_IP, 'PLDT', '2026-12-17 09:30');

    expect($healthy->status)->toBe(ResultStatus::Completed)
        ->and(Arr::get($healthy->data, 'speedtest_lite.egress.verdict'))->toBe('provider_match')
        ->and(Arr::get($healthy->data, 'speedtest_lite.egress.asn_lookup'))->toBe('unavailable')
        ->and($wrongPath->status)->toBe(ResultStatus::Failed)
        ->and(failureReason($wrongPath))->toBe('provider_mismatch');
});

it('keeps the collision check for profiles without expected identity', function () {
    fakeAsnResolver();
    configureProfiles();

    $first = runProfile('isp1', PLDT_IP, 'PLDT', '2026-12-17 09:00');
    $second = runProfile('isp2', PLDT_IP, 'PLDT', '2026-12-17 09:15');

    expect($first->status)->toBe(ResultStatus::Completed)
        ->and(Arr::get($first->data, 'speedtest_lite.egress.verdict'))->toBe('unverified')
        ->and(Arr::get($first->data, 'speedtest_lite.egress.asn'))->toBe(9299)
        ->and($second->status)->toBe(ResultStatus::Failed)
        ->and(failureReason($second))->toBe('external_ip_collision');
});

it('never queries DNS when the ASN lookup is disabled', function () {
    $resolver = fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639', 'providers' => 'Converge']]);
    config(['speedtest-lite.asn_lookup' => false]);

    $result = runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:00');

    expect($resolver->calls)->toBe(0)
        ->and(Arr::get($result->data, 'speedtest_lite.egress.asn_lookup'))->toBe('disabled')
        ->and(Arr::get($result->data, 'speedtest_lite.egress.verdict'))->toBe('provider_match');
});

it('reuses an ASN already recorded for the same IP', function () {
    $resolver = fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639']]);

    runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:00');
    $second = runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:30');

    expect($resolver->calls)->toBe(1)
        ->and(Arr::get($second->data, 'speedtest_lite.egress.asn_lookup'))->toBe('reused')
        ->and($second->status)->toBe(ResultStatus::Completed);
});

it('leaves results without an ISP profile untouched', function () {
    $resolver = fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639']]);
    config(['speedtest-lite.active_profile_key' => null]);

    $result = Result::forceCreate([
        'service' => 'ookla',
        'status' => ResultStatus::Running,
        'data' => ['interface' => ['externalIp' => PLDT_IP], 'isp' => 'PLDT'],
    ]);

    (new CompleteSpeedtestJob($result))->handle();

    expect($result->refresh()->status)->toBe(ResultStatus::Completed)
        ->and(Arr::get($result->data, 'speedtest_lite.egress'))->toBeNull()
        ->and($resolver->calls)->toBe(0);
});

it('parses expected ASNs and providers from env-style values', function () {
    $profile = IspProfile::fromArray('isp1', [
        'source_ip' => '10.0.0.250',
        'enabled' => true,
        'expected_asns' => 'AS17639, as4775,  ,9299,junk,17639,17639foo,AS9299x,AS 1,0,-5,4294967296,1.5',
        'expected_providers' => 'Converge, ,Converge ICT',
    ]);

    expect($profile->expectedAsns)->toBe([17639, 4775, 9299])
        ->and($profile->expectedProviders)->toBe(['Converge', 'Converge ICT'])
        ->and($profile->hasExpectedIdentity())->toBeTrue();
});

it('treats the ASN verdict as authoritative over the provider name', function () {
    fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639', 'providers' => 'Converge']]);

    // ASN says PLDT although Ookla reports a Converge name: ASN wins, run fails.
    $asnMismatch = runProfile('isp1', PLDT_IP, 'Converge', '2026-12-17 09:00');
    // ASN says Converge although Ookla reports an unexpected name: ASN wins, run passes.
    $asnMatch = runProfile('isp1', CNVG_IP, 'Some Reseller Name', '2026-12-17 09:30');

    expect($asnMismatch->status)->toBe(ResultStatus::Failed)
        ->and(failureReason($asnMismatch))->toBe('asn_mismatch')
        ->and($asnMatch->status)->toBe(ResultStatus::Completed)
        ->and(Arr::get($asnMatch->data, 'speedtest_lite.egress.verdict'))->toBe('asn_match');
});

it('looks the ASN up again once the reuse window has passed', function () {
    $resolver = fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639']]);

    runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:00');          // dns
    runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 21:00');          // reused
    $later = runProfile('isp1', CNVG_IP, 'Converge', '2026-12-18 09:30'); // dns record is older than 24 h

    expect($resolver->calls)->toBe(2)
        ->and(Arr::get($later->data, 'speedtest_lite.egress.asn_lookup'))->toBe('dns');
});

it('ignores malformed or partial ASN evidence when reusing', function (array $egress) {
    $resolver = fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639']]);

    Carbon::setTestNow(Carbon::parse('2026-12-17 08:00'));
    Result::forceCreate([
        'service' => 'ookla',
        'status' => ResultStatus::Completed,
        'isp_profile_key' => 'isp1',
        'data' => ['interface' => ['externalIp' => CNVG_IP], 'speedtest_lite' => ['egress' => $egress]],
    ]);

    $result = runProfile('isp1', CNVG_IP, 'Converge', '2026-12-17 09:00');

    expect($resolver->calls)->toBe(1)
        ->and(Arr::get($result->data, 'speedtest_lite.egress.asn_lookup'))->toBe('dns')
        ->and($result->status)->toBe(ResultStatus::Completed);
})->with([
    'missing asns' => [['external_ip' => CNVG_IP, 'asn' => 17639, 'asn_lookup' => 'dns']],
    'string asn' => [['external_ip' => CNVG_IP, 'asn' => '17639', 'asns' => [17639], 'asn_lookup' => 'dns']],
    'asn not in asns' => [['external_ip' => CNVG_IP, 'asn' => 9299, 'asns' => [17639], 'asn_lookup' => 'dns']],
    'bad asns entry' => [['external_ip' => CNVG_IP, 'asn' => 17639, 'asns' => [17639, 'x'], 'asn_lookup' => 'dns']],
    'other ip' => [['external_ip' => PLDT_IP, 'asn' => 17639, 'asns' => [17639], 'asn_lookup' => 'dns']],
    'reused, not dns' => [['external_ip' => CNVG_IP, 'asn' => 17639, 'asns' => [17639], 'asn_lookup' => 'reused']],
]);

it('records unverified evidence for a profile key that is not enabled', function () {
    fakeAsnResolver();
    configureProfiles(['isp1' => ['asns' => '17639']]);

    $result = runProfile('isp9', PLDT_IP, 'PLDT', '2026-12-17 09:00');

    expect($result->status)->toBe(ResultStatus::Completed)
        ->and(Arr::get($result->data, 'speedtest_lite.egress.verdict'))->toBe('unverified')
        ->and(Arr::get($result->data, 'speedtest_lite.egress.expected_asns'))->toBe([]);
});
