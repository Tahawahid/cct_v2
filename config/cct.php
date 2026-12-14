<?php

return [
    'buckets' => [
        'entries'              => 'Entries',
        'current_clients'      => 'Current Clients',
        'calling_system'       => 'Calling System',
        'visit_in_person'      => 'Visit in Person',
        'wait_for_development' => 'Wait for Development',
        'future'               => 'Future Clients',
        'completed'            => 'Completed',
        'trashed'              => 'Trashed',
    ],

    // Per Software Suite brief: only these sections sync dynamically with CPE.
    'cpe_sync_buckets' => [
        'current_clients',
        'calling_system',
        'visit_in_person',
    ],

    'contact_roles' => [
        'builder'    => 'Builder',
        'developer'  => 'Developer',
        'contractor' => 'Contractor',
        'owner'      => 'Owner',
        'designer'   => 'Designer',
        'other'      => 'Other',
    ],

    'building_types' => [
        'sfd'          => 'SFD (Single Family)',
        'multiplex'    => 'Multiplex / Duplex',
        'laneway'      => 'Laneway House',
        'garden_suite' => 'Garden Suite',
        'townhomes'    => 'Townhomes',
        'commercial'   => 'Commercial',
    ],

    'sales_stages' => [
        'met_owner'    => 'Met with Owner / Contractor',
        'estimation'   => 'Samples, Measurement & Estimate',
        'invoice'      => 'Invoice',
        'installation' => 'Installation',
        'follow_up'    => 'Follow Up',
    ],

    'modules' => [
        'dashboard'            => 'Dashboard',
        'entries'              => 'Entries & CSV Import',
        'sales_manager'        => 'Sales Manager',
        'calling_system'       => 'Calling System',
        'visit_in_person'      => 'Visit in Person',
        'wait_for_development' => 'Wait for Development',
        'future_clients'       => 'Future Clients',
        'trashed'              => 'Trashed',
        'cpe_settings'         => 'CPE Settings',
    ],

    'stage_completion_values' => [0, 25, 50, 75, 100],

    'cpe' => [
        'auto_progression_enabled' => env('CPE_AUTO_PROGRESSION_ENABLED', true),
        // Local testing only: treat 1 real minute as 1 CPE day. Never active in production.
        'test_minute_as_day'       => env('CPE_TEST_MINUTE_AS_DAY', false),
        'defaults' => [
            'total_project_days'     => 196.0,
            'flooring_start_percent' => 0.85,
            'unit_multiplier_rate'   => 0.25,
            'max_total_multiplier'   => 5.0,
            'calling_cooldown_hours' => 48.0,
        ],
    ],
];
