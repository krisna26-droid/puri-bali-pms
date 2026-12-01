<?php

return [
    'blueprint_version' => '1.1',
    'wave' => 'Wave 0 — Project Foundation & Infrastructure',
    'default_property_timezone' => env('PMS_DEFAULT_TIMEZONE', 'Asia/Makassar'),
    'default_currency' => env('PMS_DEFAULT_CURRENCY', 'IDR'),
    'modules' => [
        ['code' => 'Identity', 'wave' => 'Wave 0/1', 'status' => 'scaffolded', 'description' => 'Authentication, staff lifecycle, 9-role RBAC & session revocation'],
        ['code' => 'Property', 'wave' => 'Wave 0/1', 'status' => 'scaffolded', 'description' => 'Organization, multi-property scoping, settings & tax rules'],
        ['code' => 'Inventory', 'wave' => 'Wave 1', 'status' => 'scaffolded', 'description' => 'Room types, physical rooms, sellable vs assignable buckets & blocks'],
        ['code' => 'Reservation', 'wave' => 'Wave 2', 'status' => 'scaffolded', 'description' => 'Tape chart, booking lifecycle, modifications, cancel & no-show'],
        ['code' => 'FrontDesk', 'wave' => 'Wave 2', 'status' => 'scaffolded', 'description' => 'Arrivals, 4-gate check-in, walk-in, room moves & checkout'],
        ['code' => 'Guest', 'wave' => 'Wave 1', 'status' => 'scaffolded', 'description' => 'Guest 360 directory, PII masking, consents & survivorship merge'],
        ['code' => 'Housekeeping', 'wave' => 'Wave 3', 'status' => 'scaffolded', 'description' => 'Mobile-first board, 6-state confirmation & discrepancy alerts'],
        ['code' => 'Finance', 'wave' => 'Wave 4', 'status' => 'scaffolded', 'description' => 'Append-only folios, deposits, refunds, SoD approvals, cashier & AR'],
        ['code' => 'NightAudit', 'wave' => 'Wave 4', 'status' => 'scaffolded', 'description' => 'Pre-flight checks, idempotent room/tax posting & business date rollover'],
        ['code' => 'Integrations', 'wave' => 'Wave 4/5', 'status' => 'scaffolded', 'description' => 'Xendit, Flywire, Direct Booking Engine Lite & Channel Simulator'],
    ],
];
