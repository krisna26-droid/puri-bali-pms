<?php

return [
    'blueprint_version' => '1.1',
    'wave' => 'Wave 3 — Mobile Housekeeping (6-State) & Maintenance/OOS/OOO',
    'default_property_timezone' => env('PMS_DEFAULT_TIMEZONE', 'Asia/Makassar'),
    'default_currency' => env('PMS_DEFAULT_CURRENCY', 'IDR'),
    'modules' => [
        ['code' => 'Identity', 'wave' => 'Wave 1', 'status' => 'active', 'description' => 'Authentication, staff lifecycle, 9-role RBAC & instant session revocation'],
        ['code' => 'Property', 'wave' => 'Wave 1', 'status' => 'active', 'description' => 'Organizations, multi-property scoping, settings & versioned tax rules'],
        ['code' => 'Inventory', 'wave' => 'Wave 1', 'status' => 'active', 'description' => 'Room types, physical rooms, sorted-lock buckets, blocks, rates & quote engine'],
        ['code' => 'Guest', 'wave' => 'Wave 1', 'status' => 'active', 'description' => 'Guest 360 directory, encrypted ID PII masking, consents & survivorship merge'],
        ['code' => 'Reservation', 'wave' => 'Wave 2', 'status' => 'active', 'description' => 'Interactive tape chart, atomic booking lifecycle, cancel & no-show'],
        ['code' => 'FrontDesk', 'wave' => 'Wave 2', 'status' => 'active', 'description' => 'Arrivals, 4-gate check-in, walk-in, atomic room move & check-out'],
        ['code' => 'Housekeeping', 'wave' => 'Wave 3', 'status' => 'active', 'description' => 'Mobile-first board, 6-state confirmation, maintenance tickets & OOS/OOO hard-block'],
        ['code' => 'Finance', 'wave' => 'Wave 4', 'status' => 'scaffolded', 'description' => 'Append-only folios, deposits, refunds, SoD approvals, cashier & AR'],
        ['code' => 'NightAudit', 'wave' => 'Wave 4', 'status' => 'scaffolded', 'description' => 'Pre-flight checks, idempotent room/tax posting & business date rollover'],
        ['code' => 'Integrations', 'wave' => 'Wave 4/5', 'status' => 'scaffolded', 'description' => 'Xendit, Flywire, Direct Booking Engine Lite & Channel Simulator'],
    ],
];
