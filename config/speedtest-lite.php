<?php

$bool = static fn (string $key, bool $default = false): bool => filter_var(
    env($key, $default),
    FILTER_VALIDATE_BOOLEAN,
);

$list = static fn (string $key): array => array_values(array_filter(
    array_map('trim', explode(',', (string) env($key, ''))),
    static fn (string $value): bool => $value !== '',
));

$profiles = [];

for ($i = 1; $i <= (int) env('SPEEDTEST_LITE_ISP_PROFILE_LIMIT', 5); $i++) {
    $key = "isp{$i}";
    $prefix = 'SPEEDTEST_LITE_ISP'.strtoupper((string) $i);

    $profiles[$key] = [
        'key' => $key,
        'enabled' => $bool("{$prefix}_ENABLED", false),
        'name' => env("{$prefix}_NAME", "ISP {$i}"),
        'source_ip' => env("{$prefix}_SOURCE_IP"),
        'cron' => env("{$prefix}_CRON"),
        // Expected egress identity. ASNs are authoritative when the lookup succeeds;
        // provider names (substring of Ookla's "isp") are used when no ASN verdict is available.
        'expected_asns' => $list("{$prefix}_EXPECTED_ASNS"),
        'expected_providers' => $list("{$prefix}_EXPECTED_PROVIDERS"),
    ];
}

return [
    'mode' => env('SPEEDTEST_LITE_MODE', 'standard'),
    'profile_limit' => (int) env('SPEEDTEST_LITE_ISP_PROFILE_LIMIT', 5),
    'enabled_profile_keys' => array_filter(array_map(
        static fn (string $profile): string => trim($profile),
        explode(',', env('SPEEDTEST_LITE_ISP_PROFILES', '')),
    )),
    'validate_source_ips' => $bool('SPEEDTEST_LITE_VALIDATE_SOURCE_IPS', true),
    'unique_egress_required' => $bool('SPEEDTEST_LITE_UNIQUE_EGRESS_REQUIRED', false),
    'unique_egress_window_minutes' => max(1, (int) env('SPEEDTEST_LITE_UNIQUE_EGRESS_WINDOW_MINUTES', 60)),
    // Resolve the egress IP's ASN via Team Cymru DNS. Sends the public IP to Team Cymru.
    'asn_lookup' => $bool('SPEEDTEST_LITE_ASN_LOOKUP', true),
    'asn_reuse_hours' => max(0, (int) env('SPEEDTEST_LITE_ASN_REUSE_HOURS', 24)),
    'bind_interface' => env('SPEEDTEST_LITE_BIND_INTERFACE', 'eth0'),
    'bind_option' => env('SPEEDTEST_LITE_BIND_OPTION', '--interface'),
    'profiles' => $profiles,
];
