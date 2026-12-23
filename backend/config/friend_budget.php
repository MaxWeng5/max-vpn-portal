<?php

return [
    // Decimal GB. This counts proxy upload + download, not provider billing.
    'limit_bytes' => (int) env('FRIEND_BUDGET_BYTES', 700_000_000_000),
    // Provisional calendar cycle; match the provider's billing period before launch.
    'timezone' => env('FRIEND_BUDGET_TIMEZONE', 'UTC'),
    'cycle_day' => (int) env('FRIEND_BUDGET_CYCLE_DAY', 1),
    // 3x-ui limits concurrent source IPs, not identifiable physical devices.
    'source_ip_limit' => (int) env('FRIEND_SOURCE_IP_LIMIT', 2),
];
