<?php
return [
    'db' => [
        'host'   => getenv('DB_HOST') ?: (getenv('SAIGONBITE_DB_HOST') ?: '127.0.0.1'),
        'port'   => getenv('DB_PORT') ?: (getenv('SAIGONBITE_DB_PORT') ?: '3306'),
        'name'   => getenv('DB_NAME') ?: (getenv('SAIGONBITE_DB_NAME') ?: 'saigonbitef3'),
        'user'   => getenv('DB_USERNAME') ?: (getenv('SAIGONBITE_DB_USER') ?: 'root'),
        'pass'   => getenv('DB_PASSWORD') ?: (getenv('SAIGONBITE_DB_PASS') ?: ''),
        'socket' => getenv('SAIGONBITE_DB_SOCKET') ?: '',//optional, not needed
    ],
    'detour_factor'          => 1.3,                    // A-01: straight-line distance x 1.3 - road distance
    'fee_bands'              => [[3.5, 15000], [99, 20000]],   // A-01: [up to km, fee in VND]
    'surcharge'              => 0,                      // rain / peak surcharge, not confirmed
    'change_window_minutes'  => 10,                     // A-02: cancel / edit allowed this long after creation
    'overdue_after_minutes'  => 10,                     // A-06: kitchen must decide within this time
    'complaint_window_hours' => 48,                     // A-15: a complaint can be sent up to 48 h after delivery
    'online_option'          => ['LOCAL' => 'ONLINE_LOCAL', 'TOURIST' => 'ONLINE_TOURIST'],   // FR9
    'payment_demo_outcome'   => 'AUTHORIZED',           // web demo only: AUTHORIZED, DECLINED or TIMEOUT
    'timezone'               => 'Asia/Ho_Chi_Minh',
];