<?php

/*
 * Optional core modules (Bootbox owner decision, 2026-11-07). A module whose module.json names a "switch" is on only when
 * that switch is on here. Switched off, the module keeps its tables but loses its routes, menu links, search entry,
 * schedule, seeder, commands and providers. A product sets these in .env.
 */
return [
    'switches' => [
        'approvals' => (bool) env('MODULE_APPROVALS', false),
        'reports' => (bool) env('MODULE_REPORTS', true),
        'announcements' => (bool) env('MODULE_ANNOUNCEMENTS', true),
        'phone_releases' => (bool) env('MODULE_PHONE_RELEASES', true),
        'calendar' => (bool) env('MODULE_CALENDAR', true),
        'dashboard' => (bool) env('MODULE_DASHBOARD', true),
        'invitations' => (bool) env('MODULE_INVITATIONS', true),
        'api_keys' => (bool) env('MODULE_API_KEYS', true),
        'offline' => (bool) env('MODULE_OFFLINE', true),
        'view_as' => (bool) env('MODULE_VIEW_AS', true),
        'wards' => (bool) env('MODULE_WARDS', false),
    ],
];
