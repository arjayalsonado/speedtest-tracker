<?php

namespace App\Support\SpeedtestLite;

use InvalidArgumentException;

final readonly class IspProfile
{
    /**
     * @param  list<int>  $expectedAsns
     * @param  list<string>  $expectedProviders
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $sourceIp,
        public ?string $cron,
        public bool $enabled = true,
        public array $expectedAsns = [],
        public array $expectedProviders = [],
    ) {}

    /**
     * @param  array{key?: string, name?: string|null, source_ip?: string|null, cron?: string|null, enabled?: bool, expected_asns?: array<int, int|string>|string, expected_providers?: array<int, string>|string}  $data
     */
    public static function fromArray(string $key, array $data): self
    {
        $sourceIp = trim((string) ($data['source_ip'] ?? ''));

        if ($sourceIp === '') {
            throw new InvalidArgumentException("ISP profile [{$key}] has no source IP configured.");
        }

        if (filter_var($sourceIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new InvalidArgumentException("ISP profile [{$key}] source IP [{$sourceIp}] is not a valid IPv4 address.");
        }

        return new self(
            key: $key,
            name: trim((string) ($data['name'] ?? strtoupper($key))),
            sourceIp: $sourceIp,
            cron: $data['cron'] ?? null,
            enabled: (bool) ($data['enabled'] ?? false),
            expectedAsns: self::parseAsns($data['expected_asns'] ?? []),
            expectedProviders: self::parseList($data['expected_providers'] ?? []),
        );
    }

    public function hasExpectedIdentity(): bool
    {
        return $this->expectedAsns !== [] || $this->expectedProviders !== [];
    }

    /**
     * Accepts "17639", "AS17639" or "as17639". Anything else (e.g. "17639foo") is ignored
     * rather than cast, so a typo never becomes a different expected ASN.
     *
     * @param  array<int, int|string>|string  $value
     * @return list<int>
     */
    private static function parseAsns(array|string $value): array
    {
        $asns = [];

        foreach (self::parseList($value) as $token) {
            if (preg_match('/^(?:AS)?([0-9]{1,10})$/i', $token, $match) !== 1) {
                continue;
            }

            $asn = (int) $match[1];

            // 4-byte ASN range; 0 is reserved.
            if ($asn > 0 && $asn <= 4294967295) {
                $asns[] = $asn;
            }
        }

        return array_values(array_unique($asns));
    }

    /**
     * @param  array<int, int|string>|string  $value
     * @return list<string>
     */
    private static function parseList(array|string $value): array
    {
        $items = is_array($value) ? $value : explode(',', $value);

        return array_values(array_filter(
            array_map(static fn (int|string $item): string => trim((string) $item), $items),
            static fn (string $item): bool => $item !== '',
        ));
    }
}
