<?php

return [
    'center_availability' => [
        'show_field' => true,
        'default' => 'not_available',
        'forced_not_available' => [
            'official_correspondence',
            'certificates',
            'thanks_letters',
        ],
    ],

    'decision_matrix' => [
        'volunteers' => ['roles' => ['volunteer_coordinator']],
        'official_correspondence' => ['roles' => ['branch_coordinator']],
        'media_coverage' => ['roles' => ['communication_head']],
        'supplies' => ['roles' => ['supervisor']],
        'official_sponsorship' => ['roles' => ['branch_coordinator']],
        'external_partners' => ['roles' => ['branch_coordinator']],
        'transport' => ['roles' => ['movement_manager']], // Movement Phase 10 (plan §17.1): the Movement Department decides
        'maintenance_workers' => ['roles' => ['administrative_unit_manager']],
        'gifts_shields' => ['roles' => ['branch_coordinator']],
        'programs_participation' => ['roles' => ['supervisor']],
        'certificates_thanks' => ['roles' => ['branch_coordinator']],
        'invitations' => ['roles' => ['communication_head']],
    ],

    // Media coverage types chosen inside the media coverage execution need.
    // A fixed catalogue: codes are stored in execution_needs_payload.media_coverage.types.
    'media_coverage_types' => [
        'social_official_pages' => ['label' => 'وسائل التواصل الاجتماعي: عبر صفحات المركز الرسمية', 'group' => 'social_media'],
        'social_other_pages' => ['label' => 'وسائل التواصل الاجتماعي: نشرها عبر صفحات أخرى', 'group' => 'social_media'],
        'audio_visual_ad' => ['label' => 'إعلان مرئي ومسموع', 'group' => null],
        'press' => ['label' => 'صحافة', 'group' => null],
        'other' => ['label' => 'أخرى', 'group' => null, 'is_other' => true],
    ],
];
