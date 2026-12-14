<?php

/*
| User guides served in the app (/dashboard/guides). Each guide is a folder of Markdown chapters under docs/, the same
| files the HTML guides are built from. "chapters" lists them in reading order; null means "read tools/guide.json".
| The Movement guide has no guide.json: its order mirrors docs/user-guide/tools/build-html.mjs.
*/

return [
    'guides' => [
        'events' => [
            'path' => 'docs/events-user-guide',
            'icon' => 'fas fa-store',
            'chapters' => null,
        ],
        'evaluation' => [
            'path' => 'docs/evaluation-user-guide',
            'icon' => 'fas fa-clipboard-check',
            'chapters' => null,
        ],
        'movement' => [
            'path' => 'docs/user-guide',
            'icon' => 'fas fa-bus',
            'chapters' => [
                'index.md', '01-everyone.md', '02-requester.md', '03-manager-requests.md', '04-fleet.md', '05-trip-planning.md',
                '06-bookings-merge.md', '07-execution.md', '08-driver.md', '09-reports-settings.md', 'workflows.md',
                'notifications.md', 'faq.md',
            ],
        ],
    ],
];
