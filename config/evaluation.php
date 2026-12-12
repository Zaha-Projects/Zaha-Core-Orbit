<?php

/*
|--------------------------------------------------------------------------
| Evaluation & Followup module settings
|--------------------------------------------------------------------------
| Every list, option and score used by the evaluation module lives here so
| that weights and scales can change without code changes. Values marked
| "preliminary" follow the proposals in the implementation plan and are
| still awaiting a business decision.
*/

$yesNo = [
    'yes' => ['ar' => 'نعم', 'en' => 'Yes', 'score' => 100],
    'no' => ['ar' => 'لا', 'en' => 'No', 'score' => 0],
];

return [
    'satisfaction' => [
        // Preliminary: equal weights, average over applicable stakeholders only.
        'stakeholders' => [
            'service_recipients' => ['ar' => 'رضا متلقي الخدمة', 'en' => 'Service recipients satisfaction', 'allows_not_applicable' => false],
            'partners' => ['ar' => 'رضا الشركاء', 'en' => 'Partners satisfaction', 'allows_not_applicable' => true],
            'employees' => ['ar' => 'رضا الموظفين', 'en' => 'Employees satisfaction', 'allows_not_applicable' => false],
        ],
        'collection_methods' => [
            'paper' => ['ar' => 'استبيان ورقي', 'en' => 'Paper survey'],
            'electronic' => ['ar' => 'استبيان إلكتروني', 'en' => 'Electronic survey'],
            'interview' => ['ar' => 'مقابلة', 'en' => 'Interview'],
        ],
    ],

    // Internal partners (departments) evaluation — sheet 2 of the change request.
    // "need_field" is the monthly activity flag of the related execution need: when
    // the need was not requested the item defaults to "not applicable" in the form.
    'departments' => [
        'communication' => [
            'ar' => 'الاتصال', 'en' => 'Communication',
            'items' => [
                'invitation_cards' => ['ar' => 'بطاقات الدعوة', 'en' => 'Invitation cards', 'need_field' => 'needs_invitations', 'options' => $yesNo],
                'media_coverage' => ['ar' => 'التغطية الإعلامية', 'en' => 'Media coverage', 'need_field' => 'needs_media_coverage', 'options' => $yesNo],
            ],
        ],
        'maintenance' => [
            'ar' => 'الصيانة', 'en' => 'Maintenance',
            'items' => [
                'maintenance_secured' => ['ar' => 'تم التأمين', 'en' => 'Secured', 'need_field' => 'needs_maintenance_workers', 'options' => $yesNo],
            ],
        ],
        'administrative' => [
            'ar' => 'الإداري', 'en' => 'Administrative',
            'items' => [
                'transport_secured' => ['ar' => 'تأمين المواصلات', 'en' => 'Transport secured', 'need_field' => 'needs_transport', 'options' => $yesNo],
            ],
        ],
        'relations' => [
            'ar' => 'العلاقات', 'en' => 'Relations',
            'items' => [
                'thanks_letters' => ['ar' => 'كتب الشكر', 'en' => 'Thank-you letters', 'need_field' => 'needs_certificates_and_thanks', 'options' => $yesNo],
                'gifts_shields' => ['ar' => 'الهدايا والدروع', 'en' => 'Gifts and shields', 'need_field' => 'needs_gifts', 'options' => $yesNo],
                'correspondence_timing' => ['ar' => 'المخاطبة في الوقت المناسب', 'en' => 'Timely correspondence', 'need_field' => 'needs_official_correspondence', 'options' => [
                    'five_days' => ['ar' => 'قبل 5 أيام أو أكثر', 'en' => '5+ days before', 'score' => 100],
                    'two_to_four_days' => ['ar' => 'قبل 2–4 أيام', 'en' => '2–4 days before', 'score' => 80],
                    'one_day' => ['ar' => 'قبل يوم أو أقل', 'en' => '1 day or less', 'score' => 0],
                ]],
            ],
        ],
        'custody' => [
            'ar' => 'العهدة', 'en' => 'Custody',
            'items' => [
                'custody_secured' => ['ar' => 'التأمين', 'en' => 'Secured', 'need_field' => 'requires_supplies', 'options' => [
                    'yes' => ['ar' => 'نعم', 'en' => 'Yes', 'score' => 100],
                    'partial' => ['ar' => 'ناقص', 'en' => 'Partial', 'score' => 50],
                    'no' => ['ar' => 'لا', 'en' => 'No', 'score' => 0],
                ]],
                'materials_quality' => ['ar' => 'جودة المواد', 'en' => 'Materials quality', 'need_field' => 'requires_supplies', 'options' => [
                    'high' => ['ar' => 'ذات جودة', 'en' => 'High quality', 'score' => 100],
                    'good' => ['ar' => 'جيدة', 'en' => 'Good', 'score' => 50],
                    'poor' => ['ar' => 'غير جيدة', 'en' => 'Poor', 'score' => 0],
                ]],
            ],
        ],
        'volunteering' => [
            'ar' => 'التطوع', 'en' => 'Volunteering',
            'items' => [
                'volunteers_count' => ['ar' => 'العدد مناسب', 'en' => 'Suitable count', 'need_field' => 'needs_volunteers', 'options' => $yesNo],
                'volunteers_fit' => ['ar' => 'الملاءمة للفئة المستهدفة', 'en' => 'Fit for the target group', 'need_field' => 'needs_volunteers', 'options' => $yesNo],
                'volunteers_competence' => ['ar' => 'الكفاءة', 'en' => 'Competence', 'need_field' => 'needs_volunteers', 'options' => $yesNo],
                'volunteers_platform_posting' => ['ar' => 'الطرح على المنصة', 'en' => 'Posted on the platform', 'need_field' => 'needs_volunteers', 'options' => $yesNo],
                'volunteers_source' => ['ar' => 'مصدر المتطوعين', 'en' => 'Volunteers source', 'need_field' => 'needs_volunteers', 'options' => [
                    'platform' => ['ar' => 'المنصة', 'en' => 'Platform', 'score' => 100],
                    'liaison_officer' => ['ar' => 'ضابط ارتباط التطوع', 'en' => 'Volunteering liaison officer', 'score' => 50],
                    'other' => ['ar' => 'أخرى', 'en' => 'Other', 'score' => 0],
                ]],
            ],
        ],
    ],
];
