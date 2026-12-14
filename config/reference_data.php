<?php

/*
| Reference-data hub (release plan §4, 10.28): one page that groups every reference-data screen by section.
| Each item names the existing page (route) and the permission that page enforces; the hub shows an item only to
| users who hold that permission, and a section only when it has a visible item. Titles live in resources/lang/{ar,en}/reference_data.php.
*/

return [
    'sections' => [
        'organization' => [
            'branches' => ['route' => 'role.super_admin.branches', 'permission' => 'branches.manage', 'icon' => 'fas fa-building'],
            'departments' => ['route' => 'role.super_admin.events_lookups.index', 'permission' => 'reference_data.manage', 'icon' => 'fas fa-sitemap'],
        ],
        'events' => [
            'relations' => ['route' => 'role.super_admin.relations_reference_data.index', 'permission' => 'reference_data.manage', 'icon' => 'fas fa-address-card'],
            'community' => ['route' => 'role.super_admin.ramadan_reference_data.index', 'permission' => 'reference_data.manage', 'icon' => 'fas fa-people-group'],
        ],
        'modules' => [
            'ramadan' => ['route' => 'events.ramadan.admin.index', 'permission' => 'reference_data.manage', 'icon' => 'fas fa-moon'],
            'evaluation' => ['route' => 'evaluation.forms.index', 'permission' => 'evaluation.forms.manage', 'icon' => 'fas fa-clipboard-check'],
            'movement_vehicle_types' => ['route' => 'movement.vehicle-types.index', 'permission' => 'movement.vehicles.manage', 'icon' => 'fas fa-bus'],
            'movement_locations' => ['route' => 'movement.locations.index', 'permission' => 'movement.locations.manage', 'icon' => 'fas fa-location-dot'],
        ],
    ],
];
