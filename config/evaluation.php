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
    // "need" is the related monthly execution need code (MonthlyActivity::enabledExecutionNeeds): when
    // the need was not requested the item defaults to "not applicable" in the form.
    /*
    | Plan conformity recorded by the followup officer after execution: was the
    | activity held at the planned location and for the planned target group?
    | Provisional options and scores (P5), feed the scorecard plan conformity.
    */
    'conformity' => [
        'location' => [
            'ar' => 'مطابقة المكان للخطة', 'en' => 'Location matches the plan',
            'options' => [
                'as_planned' => ['ar' => 'نُفذت في المكان المخطط', 'en' => 'Held at the planned location', 'score' => 100],
                'changed_approved' => ['ar' => 'تغيّر المكان بموافقة مسبقة', 'en' => 'Location changed with prior approval', 'score' => 50],
                'changed' => ['ar' => 'تغيّر المكان دون موافقة', 'en' => 'Location changed without approval', 'score' => 0],
            ],
        ],
        'target_group' => [
            'ar' => 'مطابقة الفئة المستهدفة للخطة', 'en' => 'Target group matches the plan',
            'options' => [
                'as_planned' => ['ar' => 'مطابقة', 'en' => 'Matches', 'score' => 100],
                'partial' => ['ar' => 'مطابقة جزئيًا', 'en' => 'Partially matches', 'score' => 50],
                'different' => ['ar' => 'غير مطابقة', 'en' => 'Does not match', 'score' => 0],
            ],
        ],
    ],

    'departments' => [
        'communication' => [
            'ar' => 'الاتصال', 'en' => 'Communication',
            'items' => [
                'invitation_cards' => ['ar' => 'بطاقات الدعوة', 'en' => 'Invitation cards', 'need' => 'invitations', 'options' => $yesNo],
                'media_coverage' => ['ar' => 'التغطية الإعلامية', 'en' => 'Media coverage', 'need' => 'media_coverage', 'options' => $yesNo],
            ],
        ],
        'maintenance' => [
            'ar' => 'الصيانة', 'en' => 'Maintenance',
            'items' => [
                'maintenance_secured' => ['ar' => 'تم التأمين', 'en' => 'Secured', 'need' => 'maintenance_workers', 'options' => $yesNo],
            ],
        ],
        'administrative' => [
            'ar' => 'الإداري', 'en' => 'Administrative',
            'items' => [
                'transport_secured' => ['ar' => 'تأمين المواصلات', 'en' => 'Transport secured', 'need' => 'transport', 'options' => $yesNo],
            ],
        ],
        'relations' => [
            'ar' => 'العلاقات', 'en' => 'Relations',
            'items' => [
                'thanks_letters' => ['ar' => 'كتب الشكر', 'en' => 'Thank-you letters', 'need' => 'certificates_thanks', 'options' => $yesNo],
                'gifts_shields' => ['ar' => 'الهدايا والدروع', 'en' => 'Gifts and shields', 'need' => 'gifts_shields', 'options' => $yesNo],
                'correspondence_timing' => ['ar' => 'المخاطبة في الوقت المناسب', 'en' => 'Timely correspondence', 'need' => 'official_correspondence', 'options' => [
                    'five_days' => ['ar' => 'قبل 5 أيام أو أكثر', 'en' => '5+ days before', 'score' => 100],
                    'two_to_four_days' => ['ar' => 'قبل 2–4 أيام', 'en' => '2–4 days before', 'score' => 80],
                    'one_day' => ['ar' => 'قبل يوم أو أقل', 'en' => '1 day or less', 'score' => 0],
                ]],
            ],
        ],
        'custody' => [
            'ar' => 'العهدة', 'en' => 'Custody',
            'items' => [
                'custody_secured' => ['ar' => 'التأمين', 'en' => 'Secured', 'need' => 'supplies', 'options' => [
                    'yes' => ['ar' => 'نعم', 'en' => 'Yes', 'score' => 100],
                    'partial' => ['ar' => 'ناقص', 'en' => 'Partial', 'score' => 50],
                    'no' => ['ar' => 'لا', 'en' => 'No', 'score' => 0],
                ]],
                'materials_quality' => ['ar' => 'جودة المواد', 'en' => 'Materials quality', 'need' => 'supplies', 'options' => [
                    'high' => ['ar' => 'ذات جودة', 'en' => 'High quality', 'score' => 100],
                    'good' => ['ar' => 'جيدة', 'en' => 'Good', 'score' => 50],
                    'poor' => ['ar' => 'غير جيدة', 'en' => 'Poor', 'score' => 0],
                ]],
            ],
        ],
        'volunteering' => [
            'ar' => 'التطوع', 'en' => 'Volunteering',
            'items' => [
                'volunteers_count' => ['ar' => 'العدد مناسب', 'en' => 'Suitable count', 'need' => 'volunteers', 'options' => $yesNo],
                'volunteers_fit' => ['ar' => 'الملاءمة للفئة المستهدفة', 'en' => 'Fit for the target group', 'need' => 'volunteers', 'options' => $yesNo],
                'volunteers_competence' => ['ar' => 'الكفاءة', 'en' => 'Competence', 'need' => 'volunteers', 'options' => $yesNo],
                'volunteers_platform_posting' => ['ar' => 'الطرح على المنصة', 'en' => 'Posted on the platform', 'need' => 'volunteers', 'options' => $yesNo],
                'volunteers_source' => ['ar' => 'مصدر المتطوعين', 'en' => 'Volunteers source', 'need' => 'volunteers', 'options' => [
                    'platform' => ['ar' => 'المنصة', 'en' => 'Platform', 'score' => 100],
                    'liaison_officer' => ['ar' => 'ضابط ارتباط التطوع', 'en' => 'Volunteering liaison officer', 'score' => 50],
                    'other' => ['ar' => 'أخرى', 'en' => 'Other', 'score' => 0],
                ]],
            ],
        ],
    ],

    'pre_evaluation' => [
        // Monthly activity statuses that can be pre-evaluated: after the final
        // approval and before execution (preliminary decision).
        'eligible_statuses' => ['approved'],
        'rating_scale' => [
            'very_suitable' => ['ar' => 'ملائم جدًا', 'en' => 'Very suitable', 'score' => 100],
            'suitable' => ['ar' => 'ملائم', 'en' => 'Suitable', 'score' => 75],
            'average' => ['ar' => 'متوسط', 'en' => 'Average', 'score' => 50],
            'unsuitable' => ['ar' => 'غير ملائم', 'en' => 'Unsuitable', 'score' => 0],
        ],
    ],

    // Branch scorecard (package 4). Indicators without data are excluded and
    // the remaining weights are rescaled to 100 (preliminary).
    'scorecard' => [
        'indicators' => [
            'events_count' => ['ar' => 'عدد الفعاليات', 'en' => 'Number of activities', 'weight' => 5],
            'plan_efficiency' => ['ar' => 'كفاءة الخطط', 'en' => 'Plan efficiency', 'weight' => 20],
            'plan_conformity' => ['ar' => 'مطابقة الخطة', 'en' => 'Plan conformity', 'weight' => 20],
            'community_inclusion' => ['ar' => 'شمولية المجتمع المحلي', 'en' => 'Community inclusion', 'weight' => 10],
            'beneficiaries' => ['ar' => 'عدد المستفيدين', 'en' => 'Beneficiaries', 'weight' => 10],
            'satisfaction' => ['ar' => 'نسبة الرضا', 'en' => 'Satisfaction', 'weight' => 10],
            'impact' => ['ar' => 'قياس الأثر', 'en' => 'Impact', 'weight' => 10],
            'high_rated_outside_agenda' => ['ar' => 'فعاليات خارج الأجندة ذات تقييم مرتفع', 'en' => 'High-rated activities outside the agenda', 'weight' => 5],
            'self_sufficiency' => ['ar' => 'اكتفاء المركز بموارده الذاتية', 'en' => 'Self-sufficiency', 'weight' => 10],
        ],
        // Equal parts inside plan efficiency (preliminary).
        'plan_efficiency_parts' => [
            'agenda_sync' => ['ar' => 'التزامن مع الأجندة السنوية', 'weight' => 1],
            'target_group_fit' => ['ar' => 'ملاءمة الفئة المستهدفة', 'weight' => 1],
            'goals_fit' => ['ar' => 'ملاءمة الفعالية لأهداف المركز', 'weight' => 1],
            'occupancy' => ['ar' => 'إشغال مرافق المركز', 'weight' => 1],
            'pre_evaluation' => ['ar' => 'التقييم القبلي (التطابق)', 'weight' => 1],
        ],
        // Calendar days between the executed date and the agenda date => score.
        'agenda_sync_tiers' => [3 => 100, 5 => 75, 7 => 50],
        'agenda_sync_beyond' => 0,
        'occupancy' => [
            'inside_center' => 100,
            'outside_center' => 50,
            // Average occupancy >= threshold => score (checked top-down).
            'tiers' => [90 => 100, 80 => 75, 0 => 50],
        ],
        'plan_conformity_items' => [
            'location' => ['ar' => 'المكان', 'weight' => 10],
            'time' => ['ar' => 'الزمان', 'weight' => 10],
            'target_group' => ['ar' => 'الفئة المستهدفة', 'weight' => 10],
            'attendance' => ['ar' => 'عدد الحضور الفعلي', 'weight' => 10],
            'needs' => ['ar' => 'احتياجات الفعالية', 'weight' => 40],
            'team' => ['ar' => 'فريق العمل', 'weight' => 20],
        ],
        // Evaluation normalized_score is 1–10; ×10 gives a percentage.
        'high_rated_threshold' => 80,
    ],

    /*
    | Quarterly impact measurement per branch (evaluation screen, tab 4).
    | Each indicator is entered as an achieved value against a target for one
    | branch and one quarter; its score is min(achieved ÷ target, 1) × 100 and
    | the branch's quarter score is the average of its scored indicators.
    | "unit" is percent (values 0–100) or count (whole numbers). Provisional:
    | the indicator list and wording await a business decision.
    | This is separate from the per-activity "impact_percent" of the
    | post-execution evaluation, which stays as it is.
    */
    'impact' => [
        'first_year' => 2025,
        'indicators' => [
            'I-01' => ['ar' => 'نسبة التحويل إلى برامج دائمة', 'hint' => 'نسبة الفعاليات التي تحولت إلى برامج دائمة في الفرع.', 'unit' => 'percent', 'icon' => 'fa-arrows-rotate'],
            'I-02' => ['ar' => 'الوصول الصافي', 'hint' => 'عدد الأفراد المختلفين الذين وصلت إليهم الفعاليات (أفراد لا حضورات).', 'unit' => 'count', 'icon' => 'fa-people-group'],
            'I-05' => ['ar' => 'مؤشر الشمول', 'hint' => 'نسبة شمول فعاليات الفرع لفئات المجتمع المستهدفة.', 'unit' => 'percent', 'icon' => 'fa-universal-access'],
            'I-08' => ['ar' => 'استدامة الشراكات', 'hint' => 'نسبة الشراكات التي استمرت أو تجددت.', 'unit' => 'percent', 'icon' => 'fa-handshake'],
        ],
        'units' => [
            'percent' => ['ar' => '٪', 'max' => 100, 'step' => '0.01'],
            'count' => ['ar' => 'فرد', 'max' => 9999999, 'step' => '1'],
        ],
    ],

    /*
    | Monthly branch evaluation sheet (شاشة تقييم الفعاليات — قسم المتابعة).
    | Manual entry by the evaluation officer, separate from the post-execution
    | evaluation and the branch scorecard, which stay unchanged. Every score is a
    | percentage; a value left empty is excluded from its average, never zeroed.
    */
    'sheet' => [
        'first_year' => 2025,

        // Rating scales: value => label. The empty choice means "not rated".
        'scales' => [
            'plan' => ['100' => 'نعم ومناسب', '50' => 'كبير أو قليل لسبب', '0' => 'ليس بحاجة'],
            'media_plan' => ['100' => 'ملائمة', '80' => 'متوسط', '60' => 'مقبول', '0' => 'غير ملائمة'],
            'exec' => ['100' => 'تأكدت الحاجة', '50' => 'تأكدت جزئياً', '0' => 'لم تظهر الحاجة'],
            'fit' => ['100' => 'ملائمة', '50' => 'متوسطة', '0' => 'غير ملائمة'],
            'source' => ['100' => 'من المنصة', '50' => 'ضابط ارتباط التطوع', '0' => 'أخرى'],
            'level' => ['100' => 'ممتاز', '75' => 'جيد', '50' => 'مقبول', '0' => 'ضعيف'],
            'place' => ['100' => 'مناسب', '0' => 'غير مناسب'],
            'held' => ['100' => 'ضمن المدة المطلوبة', '75' => 'تجاوزها قليلاً', '50' => 'تجاوزها بوضوح', '0' => 'تجاوزها كثيراً'],
            'early' => ['100' => 'مبكر بوقت كافٍ', '75' => 'بوقت مقبول', '50' => 'قبيل الموعد', '0' => 'بعد الموعد'],
            'late' => ['100' => 'لم تتأخر أي معاملة', '75' => 'تأخرت معاملات قليلة', '50' => 'تأخرت معاملات كثيرة', '0' => 'تأخر معظمها'],
        ],

        // Execution needs requested by the branch head. "extra" adds the volunteers or media sub-form.
        'needs' => [
            'agenda' => ['ar' => 'أجندة حفل', 'owner' => 'الفرع'],
            'supplies' => ['ar' => 'المستلزمات', 'owner' => 'العهدة'],
            'patron' => ['ar' => 'رعاية رسمية', 'owner' => 'الفرع'],
            'letters' => ['ar' => 'مخاطبة رسمية', 'owner' => 'العلاقات'],
            'invites' => ['ar' => 'بطاقات دعوة', 'owner' => 'الاتصال'],
            'maint' => ['ar' => 'عمال صيانة بالموقع', 'owner' => 'الفرع'],
            'vol' => ['ar' => 'المتطوعون', 'owner' => 'الفرع', 'extra' => 'volunteers'],
            'partners' => ['ar' => 'شركاء خارجيون', 'owner' => 'العلاقات'],
            'certs' => ['ar' => 'شهادات وكتب شكر', 'owner' => 'العلاقات'],
            'gifts' => ['ar' => 'هدايا ودروع', 'owner' => 'المشاغل'],
            'transport' => ['ar' => 'تأمين مواصلات', 'owner' => 'الفرع'],
            'programs' => ['ar' => 'مشاركة البرامج', 'owner' => 'البرامج'],
            'media' => ['ar' => 'تغطية إعلامية', 'owner' => null, 'extra' => 'media'],
        ],

        // Media channel => department responsible for carrying it out.
        'channels' => [
            'soc_main' => ['ar' => 'التواصل الاجتماعي — صفحة المركز الرئيسية', 'owner' => 'الاتصال'],
            'broadcast' => ['ar' => 'إعلام مرئي ومسموع (إذاعة محلية)', 'owner' => 'الاتصال'],
            'press' => ['ar' => 'الصحافة المكتوبة', 'owner' => 'الاتصال'],
            'soc_local' => ['ar' => 'التواصل الاجتماعي — صفحة المجتمع المحلي والمؤسسات', 'owner' => 'الفرع'],
            'other' => ['ar' => 'أخرى', 'owner' => 'الفرع'],
        ],

        'satisfaction' => [
            'ben' => 'رضى المستفيد',
            'spon' => 'رضى الداعم',
            'staff' => 'رضى الموظف',
        ],

        // Supporting departments: each file is rated on its criteria with the "level" scale.
        'departments' => [
            'd1' => ['dept' => 'قسم الاتصال', 'file' => 'التغطية الإعلامية (مرئي ومسموع، صحافة)', 'criteria' => ['الوقت', 'الجودة', 'الكفاية']],
            'd2' => ['dept' => 'قسم الاتصال', 'file' => 'بطاقات الدعوة', 'criteria' => ['الوقت', 'الجودة', 'الكفاية']],
            'd3' => ['dept' => 'قسم العلاقات', 'file' => 'الشهادات وكتب الشكر', 'criteria' => ['الوقت', 'الجودة', 'الكفاية']],
            'd4' => ['dept' => 'قسم العهدة', 'file' => 'المستلزمات', 'criteria' => ['الوقت', 'الجودة', 'الكفاية']],
            'd5' => ['dept' => 'قسم العلاقات', 'file' => 'الشركاء الخارجيون والمخاطبات الرسمية', 'criteria' => ['الوقت']],
            'd6' => ['dept' => 'قسم المشاغل', 'file' => 'الهدايا والدروع', 'criteria' => ['الوقت', 'الجودة', 'الكفاية']],
            'd7' => ['dept' => 'قسم البرامج', 'file' => 'مشاركة البرامج', 'criteria' => ['الملاءمة للفئة', 'الكفاية', 'الجودة']],
            'd8' => ['dept' => 'قسم العلاقات الرئيسية', 'file' => 'الأجندة السنوية وتحويل الناجح إلى دوري', 'criteria' => ['كفاية الفعاليات المقترحة الجديدة', 'نسبة تحويل الفعاليات المرتفعة إلى سنوية دورية']],
        ],

        // Account holders (user guide ch. 4). "days" is the required duration, shown for reference only.
        'accounts' => [
            'rel' => ['ar' => 'مسؤول العلاقات', 'duty' => 'ينشئ الفعاليات ويرسلها للاعتماد ويعدّلها ويطلب حذفها', 'tasks' => [
                't1' => ['ar' => 'إرسال الفعالية للاعتماد قبل موعد التنفيذ', 'label' => 'توقيت الإرسال', 'scale' => 'early', 'days' => 7],
                't2' => ['ar' => 'الاستجابة لطلب التعديل حتى إعادة الإرسال', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
            ]],
            'head' => ['ar' => 'رئيس الفرع', 'duty' => 'يراجع الفعاليات ويعتمد أو يرفض الطلبات ويعتمد طلبات الحذف', 'tasks' => [
                't1' => ['ar' => 'مراجعة الفعالية والبتّ فيها (اعتماد أو رفض)', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
                't2' => ['ar' => 'البتّ في طلبات الحذف', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
            ]],
            'coord' => ['ar' => 'منسق الفرع', 'duty' => 'يراجع الاعتمادات الواردة ويعتمد أو يرفض الطلبات ويعتمد طلبات الحذف', 'tasks' => [
                't1' => ['ar' => 'مراجعة الاعتمادات الواردة والبتّ فيها', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
                't2' => ['ar' => 'البتّ في طلبات الحذف', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
            ]],
            'mgr' => ['ar' => 'مدير العلاقات', 'duty' => 'يعتمد الفعاليات نهائياً ويعتمد طلبات التعديل والحذف', 'tasks' => [
                't1' => ['ar' => 'الاعتماد النهائي للفعاليات', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 3],
                't2' => ['ar' => 'البتّ في طلبات التعديل', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 3],
                't3' => ['ar' => 'البتّ في طلبات الحذف', 'label' => 'مدة بقاء المعاملة عنده', 'scale' => 'held', 'days' => 2],
            ]],
        ],

        // Working-day difference between the executed date and the agenda date => score.
        'sync_bands' => [3 => 100, 5 => 75, 7 => 50],
        // Weekend days (Carbon dayOfWeek: 5 = Friday, 6 = Saturday). Official holidays are not excluded.
        'weekend' => [5, 6],

        // Proposed weights (percent); an axis or part without data drops out of numerator and denominator.
        'weights' => [
            'event' => ['needs' => 50, 'place' => 15, 'sat' => 35],
            'plan' => ['inno' => 25, 'match' => 30, 'scope' => 20, 'sync' => 25],
            'final' => ['event' => 35, 'plan' => 20, 'dept' => 15, 'impact' => 15, 'users' => 15],
        ],

        // Points the administration must approve before the overall score is official.
        'decisions' => [
            ['أوزان المحاور غير معتمدة.', 'الأوزان الظاهرة اقتراح، ولا تُعتمد الدرجة الكلية رسمياً قبل إقرارها من الإدارة.'],
            ['«ليس بحاجة = ٠٪» تعني خطأ تخطيط، لا غياب حاجة.', 'الاحتياج الذي لم يُطلب أصلاً يُترك بلا علامة ويخرج من الحساب، فلا يُعاقَب فرع على حاجة لم تكن لديه.'],
            ['تقييم الاحتياج بعد التنفيذ اجتهاد.', 'السلّم المستخدم: تأكدت ١٠٠٪ / جزئياً ٥٠٪ / لم تظهر ٠٪.'],
            ['المدد المطلوبة لكفاءة أصحاب الحسابات مبدئية.', 'المدة المطلوبة لكل مهمة ووزن المحور تقرّهما الإدارة.'],
            ['أيام العمل في المزامنة تستثني الجمعة والسبت فقط.', 'العطل الرسمية لا تُستثنى بعد، وتحتاج قراراً.'],
            ['الأثر ربعي والباقي شهري.', 'لا تُجمع درجة الأثر مع درجة الشهر قبل اكتمال الربع.'],
        ],
    ],

    /*
    | Post-execution evaluation per event subject (plan §3.0, release v5).
    | "sections" are the parts of the post-execution form for that subject;
    | "stakeholders" replaces satisfaction.stakeholders when given.
    | "required_for_closure": closing the bazaar / iftar needs its evaluation.
    | All values are provisional and can change without code changes.
    */
    'subjects' => [
        'monthly_activity' => [
            'sections' => ['satisfaction', 'attendance', 'conformity', 'impact', 'departments'],
        ],
        'bazaar' => [
            'sections' => ['satisfaction', 'conformity', 'departments'],
            'stakeholders' => [
                'tenants' => ['ar' => 'رضا المستأجرين', 'en' => 'Tenants satisfaction', 'allows_not_applicable' => false],
                'visitors' => ['ar' => 'رضا الزوار', 'en' => 'Visitors satisfaction', 'allows_not_applicable' => true],
                'employees' => ['ar' => 'رضا الموظفين', 'en' => 'Employees satisfaction', 'allows_not_applicable' => true],
            ],
            'required_for_closure' => (bool) env('EVALUATION_BAZAAR_REQUIRED_FOR_CLOSURE', true),
        ],
        'ramadan_iftar' => [
            'sections' => ['satisfaction', 'attendance', 'conformity', 'departments'],
            'stakeholders' => [
                'service_recipients' => ['ar' => 'رضا الحضور (الصائمين)', 'en' => 'Attendees satisfaction', 'allows_not_applicable' => false],
                'partners' => ['ar' => 'رضا الجهة المستضيفة والشركاء', 'en' => 'Host and partners satisfaction', 'allows_not_applicable' => true],
                'employees' => ['ar' => 'رضا الموظفين والمتطوعين', 'en' => 'Employees and volunteers satisfaction', 'allows_not_applicable' => true],
            ],
            'required_for_closure' => (bool) env('EVALUATION_IFTAR_REQUIRED_FOR_CLOSURE', true),
        ],
    ],
];
