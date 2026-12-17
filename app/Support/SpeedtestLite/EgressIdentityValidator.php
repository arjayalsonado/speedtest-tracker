<?php

namespace App\Support\SpeedtestLite;

use App\Models\Result;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Checks that a profile's run exited through the network that profile is expected to use.
 *
 * Order: expected ASNs (when the ASN resolves), then expected provider names (Ookla "isp"),
 * otherwise "unverified" and the caller falls back to the unique-egress collision check.
 * A failed or disabled ASN lookup never fails a run on its own.
 */
final class EgressIdentityValidator
{
    public function __construct(private AsnResolver $resolver) {}

    /**
     * @return array{evidence: array<string, mixed>, failure: array<string, mixed>|null}
     */
    public function check(Result $result): array
    {
        $profile = $this->profileFor($result);
        $ip = trim((string) $result->ip_address);
        $provider = trim((string) Arr::get($result->data, 'isp', ''));
        $asnInfo = $ip !== '' && $this->lookupEnabled() ? $this->asnFor($result, $ip) : null;

        $evidence = [
            'external_ip' => $ip !== '' ? $ip : null,
            'provider' => $provider !== '' ? $provider : null,
            'asn' => $asnInfo['asn'] ?? null,
            'asns' => $asnInfo['asns'] ?? [],
            'as_name' => $asnInfo['name'] ?? null,
            'prefix' => $asnInfo['prefix'] ?? null,
            'asn_lookup' => match (true) {
                ! $this->lookupEnabled() => 'disabled',
                $asnInfo === null => 'unavailable',
                default => $asnInfo['source'],
            },
            'expected_asns' => $profile?->expectedAsns ?? [],
            'expected_providers' => $profile?->expectedProviders ?? [],
            'verdict' => 'unverified',
            'checked_at' => now()->toIso8601String(),
        ];

        if (! $profile instanceof IspProfile) {
            return ['evidence' => $evidence, 'failure' => null];
        }

        if ($profile->expectedAsns !== [] && $asnInfo !== null) {
            $matched = array_intersect($asnInfo['asns'], $profile->expectedAsns) !== [];
            $evidence['verdict'] = $matched ? 'asn_match' : 'asn_mismatch';

            return [
                'evidence' => $evidence,
                'failure' => $matched ? null : $this->failure('asn_mismatch', $result, $profile, $evidence),
            ];
        }

        if ($profile->expectedProviders !== [] && $provider !== '') {
            $needle = mb_strtolower($provider);
            $matched = collect($profile->expectedProviders)
                ->contains(fn (string $expected): bool => str_contains($needle, mb_strtolower($expected)));
            $evidence['verdict'] = $matched ? 'provider_match' : 'provider_mismatch';

            return [
                'evidence' => $evidence,
                'failure' => $matched ? null : $this->failure('provider_mismatch', $result, $profile, $evidence),
            ];
        }

        return ['evidence' => $evidence, 'failure' => null];
    }

    public static function isIdentityFailure(Result $result): bool
    {
        return in_array(
            Arr::get($result->data, 'speedtest_lite.unique_egress.reason'),
            ['asn_mismatch', 'provider_mismatch'],
            true,
        );
    }

    private function profileFor(Result $result): ?IspProfile
    {
        $key = trim((string) $result->isp_profile_key);

        if ($key === '') {
            return null;
        }

        try {
            return IspProfiles::enabled()->get($key);
        } catch (InvalidArgumentException) {
            // A misconfigured profile elsewhere must not stop this result from completing.
            return null;
        }
    }

    /**
     * Reuse an ASN already recorded for the same IP before querying DNS again.
     *
     * @return array{asn: int, asns: list<int>, prefix: string|null, name: string|null, source: string}|null
     */
    private function asnFor(Result $result, string $ip): ?array
    {
        $reuseHours = (int) config('speedtest-lite.asn_reuse_hours', 24);

        if ($reuseHours > 0) {
            $reused = Result::query()
                ->where('id', '!=', $result->getKey())
                ->where('created_at', '>=', now()->subHours($reuseHours))
                ->latest()
                ->limit(200)
                ->get(['id', 'data', 'created_at'])
                ->map(fn (Result $candidate): ?array => $this->reusableAsn($candidate, $ip))
                ->filter()
                ->first();

            if ($reused !== null) {
                return $reused;
            }
        }

        $resolved = $this->resolver->resolve($ip);

        return $resolved === null ? null : [
            'asn' => $resolved['asn'],
            'asns' => $resolved['asns'],
            'prefix' => $resolved['prefix'],
            'name' => $resolved['name'],
            'source' => 'dns',
        ];
    }

    /**
     * Only reuse complete, well-formed evidence recorded for exactly this IP by a DNS lookup.
     * Anything partial or malformed falls through to a fresh DNS lookup.
     *
     * @return array{asn: int, asns: list<int>, prefix: string|null, name: string|null, source: string}|null
     */
    private function reusableAsn(Result $candidate, string $ip): ?array
    {
        $egress = Arr::get($candidate->data, 'speedtest_lite.egress');

        if (! is_array($egress) || ($egress['external_ip'] ?? null) !== $ip || ($egress['asn_lookup'] ?? null) !== 'dns') {
            return null;
        }

        $asn = $egress['asn'] ?? null;
        $asns = $egress['asns'] ?? null;

        if (! is_int($asn) || $asn <= 0 || ! is_array($asns) || $asns === []) {
            return null;
        }

        foreach ($asns as $value) {
            if (! is_int($value) || $value <= 0) {
                return null;
            }
        }

        if (! in_array($asn, $asns, true)) {
            return null;
        }

        return [
            'asn' => $asn,
            'asns' => array_values($asns),
            'prefix' => is_string($egress['prefix'] ?? null) ? $egress['prefix'] : null,
            'name' => is_string($egress['as_name'] ?? null) ? $egress['as_name'] : null,
            'source' => 'reused',
        ];
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>
     */
    private function failure(string $reason, Result $result, IspProfile $profile, array $evidence): array
    {
        $observed = $reason === 'asn_mismatch'
            ? 'AS'.$evidence['asn'].($evidence['as_name'] ? " ({$evidence['as_name']})" : '')
            : '"'.$evidence['provider'].'"';

        $expected = $reason === 'asn_mismatch'
            ? implode(', ', array_map(fn (int $asn): string => "AS{$asn}", $profile->expectedAsns))
            : implode(' or ', array_map(fn (string $name): string => "\"{$name}\"", $profile->expectedProviders));

        return [
            'reason' => $reason,
            'message' => "Wrong ISP path: {$profile->name} exited via {$observed}, expected {$expected}.",
            'external_ip' => $evidence['external_ip'],
            'current_profile_key' => $profile->key,
            'current_profile_name' => $result->isp_profile_name ?: $profile->name,
            'observed_provider' => $evidence['provider'],
            'observed_asn' => $evidence['asn'],
            'observed_as_name' => $evidence['as_name'],
        ];
    }

    private function lookupEnabled(): bool
    {
        return (bool) config('speedtest-lite.asn_lookup', true);
    }
}
