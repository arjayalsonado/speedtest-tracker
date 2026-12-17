<?php

namespace App\Console\Commands;

use App\Models\Result;
use App\Support\SpeedtestLite\AsnResolver;
use App\Support\SpeedtestLite\IspProfiles;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Symfony\Component\Process\Process;

class ValidateIspProfiles extends Command
{
    protected $signature = 'speedtest-lite:validate-isp-profiles';

    protected $description = 'Validate configured MikroTik Lite ISP profiles and source IP visibility.';

    public function handle(AsnResolver $resolver): int
    {
        $interface = config('speedtest-lite.bind_interface', 'eth0');
        $profiles = IspProfiles::enabled();

        if ($profiles->isEmpty()) {
            $this->warn('No enabled ISP profiles found.');

            return self::SUCCESS;
        }

        $process = new Process(['ip', '-o', 'addr', 'show', 'dev', $interface]);
        $process->run();

        $ipOutput = $process->isSuccessful() ? $process->getOutput() : '';

        foreach ($profiles as $profile) {
            $visible = str_contains($ipOutput, $profile->sourceIp);

            $this->line(sprintf(
                '[%s] %s source_ip=%s visible=%s cron=%s',
                $profile->key,
                $profile->name,
                $profile->sourceIp,
                $visible ? 'yes' : 'no',
                $profile->cron ?: 'not-set',
            ));

            if (! $visible) {
                $this->warn("Source IP [{$profile->sourceIp}] is not visible on [{$interface}]. Check RouterOS VETH address list.");
            }

            $this->line(sprintf(
                '      expected_asns=%s expected_providers=%s',
                $profile->expectedAsns !== [] ? implode(',', array_map(fn (int $asn): string => "AS{$asn}", $profile->expectedAsns)) : 'not-set',
                $profile->expectedProviders !== [] ? implode(',', $profile->expectedProviders) : 'not-set',
            ));

            $this->line('      latest: '.$this->latestEgress($profile->key, $resolver));
        }

        if ($profiles->contains(fn ($profile): bool => ! $profile->hasExpectedIdentity())) {
            $this->warn('Profiles without expected ASNs/providers rely on the unique-egress collision check only. Set SPEEDTEST_LITE_ISP<n>_EXPECTED_ASNS and/or _EXPECTED_PROVIDERS from the "latest" values above when the line is known to be healthy.');
        }

        return self::SUCCESS;
    }

    private function latestEgress(string $profileKey, AsnResolver $resolver): string
    {
        $result = Result::query()
            ->where('isp_profile_key', $profileKey)
            ->whereNotNull('data->interface->externalIp')
            ->latest()
            ->first();

        if (! $result instanceof Result) {
            return 'no results with an external IP yet';
        }

        $ip = (string) $result->ip_address;
        $asn = Arr::get($result->data, 'speedtest_lite.egress.asn');
        $asName = Arr::get($result->data, 'speedtest_lite.egress.as_name');

        if (blank($asn) && config('speedtest-lite.asn_lookup', true)) {
            $resolved = $resolver->resolve($ip);
            $asn = $resolved['asn'] ?? null;
            $asName = $resolved['name'] ?? null;
        }

        return sprintf(
            '%s ip=%s provider="%s" asn=%s%s status=%s',
            $result->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            $ip,
            Arr::get($result->data, 'isp', 'unknown'),
            $asn ? "AS{$asn}" : 'unknown',
            $asName ? " ({$asName})" : '',
            $result->status->value,
        );
    }
}
