<?php

namespace App\Support\SpeedtestLite;

/**
 * Resolves the origin ASN of a public IPv4 address through Team Cymru's DNS service.
 *
 * No API key or package is needed. Each lookup sends the IP to Team Cymru.
 *
 * @see https://www.team-cymru.com/ip-asn-mapping
 */
class AsnResolver
{
    /**
     * @return array{asn: int, asns: list<int>, prefix: string|null, country: string|null, registry: string|null, name: string|null}|null
     */
    public function resolve(string $ip): ?array
    {
        $ip = trim($ip);

        // IPv6 uses a nibble format (origin6.asn.cymru.com); not needed for the current ISP set.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        // Answer format: "15169 | 8.8.8.0/24 | US | arin | 2023-12-28".
        // A prefix announced by several ASNs lists them all in the first field: "4775 9299 | ...".
        $origin = $this->txt(implode('.', array_reverse(explode('.', $ip))).'.origin.asn.cymru.com');

        if ($origin === null) {
            return null;
        }

        $fields = array_map('trim', explode('|', $origin));

        $asns = array_values(array_filter(
            array_map('intval', preg_split('/\s+/', $fields[0] ?? '') ?: []),
            static fn (int $asn): bool => $asn > 0,
        ));

        if ($asns === []) {
            return null;
        }

        // Answer format: "15169 | US | arin | 2000-03-30 | GOOGLE - Google LLC, US".
        $asInfo = $this->txt("AS{$asns[0]}.asn.cymru.com");
        $name = $asInfo !== null ? trim(explode('|', $asInfo)[4] ?? '') : '';

        return [
            'asn' => $asns[0],
            'asns' => $asns,
            'prefix' => ($fields[1] ?? '') !== '' ? $fields[1] : null,
            'country' => ($fields[2] ?? '') !== '' ? $fields[2] : null,
            'registry' => ($fields[3] ?? '') !== '' ? $fields[3] : null,
            'name' => $name !== '' ? $name : null,
        ];
    }

    protected function txt(string $host): ?string
    {
        // dns_get_record() warns instead of throwing when resolution fails.
        $records = @dns_get_record($host, DNS_TXT);

        if (! is_array($records)) {
            return null;
        }

        foreach ($records as $record) {
            $txt = trim((string) ($record['txt'] ?? ''));

            if ($txt !== '') {
                return $txt;
            }
        }

        return null;
    }
}
