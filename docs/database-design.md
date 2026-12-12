# تصميم قاعدة بيانات نظام Zaha OPS

هذا التصميم مبني على وثيقة المتطلبات التشغيلية (SRS) ووثائق التنفيذ المرفقة، مع هدف تحويل الجداول الحالية في ملفات Excel إلى مخطط علائقي موحد يدعم الاعتمادات، التتبع الزمني، والمرفقات المشتركة.

## مبادئ التصميم العامة
- **تتبع الحالة والملكية**: كل كيان رئيسي يحمل مالك/منشئ وحالة عمل (Draft/Submitted/Approved/Closed) لضمان تدفق الاعتماد كما ورد في SRS.
- **الحذف المنطقي**: استخدام حقول `deleted_at` عبر Soft Deletes للحفاظ على السجلات التاريخية.
- **سجل اعتماد زمني**: فصل جدول الاعتمادات عن الجداول الرئيسية لتسجيل كل خطوة بتوقيتها ومُعتمِدها وتعليقها.
- **مرفقات متعددة الأشكال**: توحيد المرفقات في جدول واحد قابل للربط بأي كيان لتقليل التكرار، مع دعم مرفقات متخصصة عند الحاجة.
- **النطاق التنظيمي**: معظم الجداول ترتبط بالفرع والمركز لتطبيق صلاحيات الوصول والتقارير حسب النطاق.
- **التدقيق والتغيير**: حفظ المستخدم المنشئ/المعدل، وخيار سجل تدقيق موحد للأحداث الحساسة.

## الوحدات الأساسية والجداول المقترحة
### 1) المستخدمون والصلاحيات (Access Control)
#### أ) توافق Spatie Laravel Permission
- يمكن استخدام حزمة **Spatie Laravel Permission** دون تعارض، شريطة اعتماد جداولها القياسية وإزالة الجداول المكررة المقترحة سابقًا.
- جداول Spatie الافتراضية: `roles (id, name, guard_name)`, `permissions (id, name, guard_name)`, `role_has_permissions`, `model_has_roles`, `model_has_permissions`.
- بالتالي يتم **الاستغناء عن** `user_roles` و`role_permissions` المخصصة، والاكتفاء بربط المستخدمين عبر `model_has_roles` و`model_has_permissions` مع `guard_name = web`.
- يمكن الاحتفاظ بحقول تسمية عربية/إنجليزية للأدوار عبر جدول توصيف إضافي أو أعمدة اختيارية (name_ar, name_en) في جدول `roles` مع فهرس فريد على `name`/`guard_name`.

#### ب) الجداول والحقول بعد المواءمة
| الجدول | الهدف | الحقول البارزة |
| --- | --- | --- |
| `users` | تعريف المستخدمين وربطهم بالفرع/المركز | name, email (unique), phone, branch_id, center_id, status, created_at, updated_at, deleted_at |
| `roles` (Spatie) | الأدوار | name (unique per guard), guard_name, name_ar (optional), name_en (optional) |
| `permissions` (Spatie) | صلاحيات مفصلة | name (مثال: agenda.publish), guard_name, module (optional), action (optional) |
| `role_has_permissions` (Spatie) | ربط الأدوار بالصلاحيات | role_id, permission_id |
| `model_has_roles` (Spatie) | ربط المستخدم بالأدوار | role_id, model_type, model_id |
| `model_has_permissions` (Spatie) | ربط المستخدم/النموذج بالصلاحيات المباشرة | permission_id, model_type, model_id |

### 2) الهيكل التنظيمي
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `branches` | تعريف الفروع | name, city, address |
| `centers` | المراكز التابعة للفروع | branch_id (FK), name |
| `departments` | أقسام مثل العلاقات/البرامج/المالية | name |

### 3) الأجندة السنوية (Agenda)
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `agenda_events` | الفعاليات السنوية | month, day, event_name, event_category, status (draft/approved/published), created_by, approved_by_relations_at, approved_by_executive_at, notes |
| `agenda_event_targets` | الجهات المستهدفة بدل أعمدة Excel | agenda_event_id (FK), target_type (branch/center/department/committee), target_id, is_participant |
| `agenda_approvals` | سجل الاعتمادات | agenda_event_id (FK), step (relations/executive), decision, comment, approved_by, approved_at |

### 4) الخطة الشهرية (Monthly Activities)
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `monthly_activities` | النشاط الشهري الأساسي | month, day, title, proposed_date, modified_proposed_date, actual_date, is_in_agenda, agenda_event_id (nullable), description, has_official_attendance, official_attendance_details, needs_official_letters, location_type, location_details, time_from, time_to, media_coverage, status (draft/submitted/approved/completed), branch_id, center_id, created_by, deleted_at |
| `monthly_activity_supplies` | المستلزمات | monthly_activity_id (FK), item_name, available |
| `monthly_activity_team` | فريق العمل | monthly_activity_id (FK), user_id (nullable), member_name, role_desc |
| `monthly_activity_attachments` | مرفقات النشاط | monthly_activity_id (FK), file_type (image/letter/pdf), file_path, uploaded_by |
| `monthly_activity_approvals` | خطوات الاعتماد التفصيلية | monthly_activity_id (FK), step (relations_officer/relations_manager/programs_officer/programs_manager), decision, comment, approved_by, approved_at |
| `activity_attendance` | بيانات الحضور الفعلي | monthly_activity_id (FK), expected_count, actual_count, notes |

### 5) الإيرادات (Revenues)
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `donations_cash` | الدعم النقدي | donor_type, donor_name, contact_person, phone, day, date, amount, payment_method, receipt_no, purpose_type (activity/center/general), monthly_activity_id (nullable), finance_status, created_by |
| `bookings` | حجوزات المرافق | received_at, booking_date, time_from, time_to, received_by, customer_name, facility_name, payment_type, receipt_ref, paid_at, discount_amount, discount_reason, status, branch_id, center_id |
| `zaha_time_bookings` | حجوزات زها تايم | received_at, booking_date, time_from, time_to, entity_type, contact_person, phone, children_count, payment_cash_ref, payment_electronic_ref, discount_amount, discount_reason, status, branch_id, center_id |
| `payments` | مدفوعات موحدة (Polymorphic) | payable_type (booking/zaha_time/donation), payable_id, method, amount, reference, paid_at, created_by |

### 6) الصيانة (Maintenance)
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `maintenance_requests` | بلاغات الصيانة | logged_at, type (preventive/emergency), category, description, priority, status, branch_id, center_id, created_by, closed_at |
| `maintenance_work_details` | تفاصيل التنفيذ | maintenance_request_id (FK), start_from, end_to, team_desc, resources_type (internal/external), support_party, estimated_cost, root_cause_analysis, notes, updated_by |
| `maintenance_approvals` | اعتماد الإغلاق | maintenance_request_id (FK), step (branch_head/maintenance_head/it_head), decision, comment, approved_by, approved_at |
| `maintenance_attachments` | مرفقات الصيانة | maintenance_request_id (FK), file_path, file_type, uploaded_by |

### 7) الحركة والنقل (Movement)
وحدة الحركة (`App\Modules\Movement`) تملك جداولها كلها بالبادئة `movement_`. التفاصيل الكاملة في `docs/movement-module-implementation-plan.md` (§6–§7) و`app/Modules/Movement/README.md`. كل الأوقات مخزنة بتوقيت UTC.

| الجدول | الهدف | أهم الحقول |
| --- | --- | --- |
| `movement_vehicle_types` | أنواع المركبات | code, name_ar, name_en, size_class, default_capacity |
| `movement_vehicles` | أسطول الحركة | fleet_number, plate_number, vehicle_type_id, passenger_capacity, operational_status |
| `movement_drivers` | السائقون | name, phone, user_id (اختياري)، licence_expires_on, employment_status |
| `movement_locations` | الأماكن المحفوظة | name, address, latitude, longitude, maps_url |
| `movement_unavailabilities` | فترات عدم توفر مركبة أو سائق | vehicle_id / driver_id, type, starts_at, ends_at |
| `movement_requests` | طلبات الحركة | reference_no, requester_id, status, fulfilment_status, branch_id و context_* (بيانات وصفية) |
| `movement_request_legs` | رحلتا الذهاب والعودة في الطلب | leg_type, passenger_count, required_arrival_at |
| `movement_trips` | الرحلات المشتركة | reference_no, status, vehicle_id, driver_id, seat_capacity, planned/actual times, blocked_from/until |
| `movement_trip_stops` | محطات الرحلة | sequence, name, planned/actual arrival و departure |
| `movement_bookings` | الحجوزات على المقاطع | movement_trip_id, source (join / request / manager), pickup/dropoff stop, passenger_count, status |
| `movement_trip_merges` | سجل دمج الرحلات والتراجع عنه | target/source trip, reason, reverted_at |

إعداد الخدمة الذاتية للسائقين محفوظ في جدول `settings` العام بالمفتاح `movement_driver_self_service` (غيابه = موقوف).

> الجداول القديمة أُزيلت ولم يبقَ منها شيء: `trips` و`trip_segments` و`trip_rounds` (`2026_11_10_000100`)، وجداول طلبات النقل `transport_request*` (`2026_11_11_000800`)، وجداول يوم الحركة القديمة `movement_days` و`movement_trips` القديم (`2026_11_18_000100`)، و`vehicles` و`drivers` (`2026_11_30_000100`). الأدوار القديمة `transport_officer` و`movement_editor` و`movement_viewer` أُلغيت في المرحلة 10.

### 8) مرفقات وتدقيق مشتركة
| الجدول | الهدف | الحقول |
| --- | --- | --- |
| `attachments` | مرفقات متعددة الأشكال موحدة | attachable_type, attachable_id, file_path, file_type, uploaded_by |
| `audit_logs` | سجل تدقيق عام | user_id, action (create/update/approve/reject), module, entity_type, entity_id, old_values (JSON), new_values (JSON), created_at |

## مراجعة وتحسين الجداول (إضافة/حذف/تعديل)
- **توحيد الصلاحيات**: اعتماد جداول Spatie الافتراضية وإزالة `user_roles` و`role_permissions` لتجنب الازدواجية وتحقيق توافق مباشر مع الحزمة.
- **اللغات في الأدوار/الصلاحيات**: إضافة أعمدة اختيارية `name_ar`, `name_en` في `roles` وجدول توصيف بسيط للصلاحيات إذا احتاجت واجهة عربية، مع الإبقاء على `name` (مع guard) كمفتاح عمل.
- **حالة السجلات**: إضافة حقل `status` متمايز في جداول تحتاج دورة حياة واضحة (مثل `bookings`, `zaha_time_bookings`, `maintenance_requests`, `vehicles`, `drivers`) لضبط التدفق حسب SRS.
- **قيود التاريخ والزمن**: التأكد من وجود فهارس على الحقول الزمنية (`booking_date`, `trip_date`, `logged_at`, `approved_at`) مع NOT NULL حيث يلزم التقارير الشهرية.
- **المرفقات**: في حال تفعيل جدول `attachments` المتعدد الأشكال، يمكن إزالة الجداول الفرعية للمرفقات (`monthly_activity_attachments`, `maintenance_attachments`) أو الاحتفاظ بها لبيانات إضافية؛ يفضل استخدام جدول موحد مع حقل `context` عند الحاجة.
- **الاعتمادات**: الإبقاء على جداول الاعتماد المنفصلة (`agenda_approvals`, `monthly_activity_approvals`, `maintenance_approvals`) لأنها تلبي متطلبات التتبع الزمني، مع فهرسة `step, decision, approved_by`.
- **الحذف المنطقي**: تطبيق `deleted_at` على الكيانات القابلة للأرشفة (activities, donations, bookings, zaha_time_bookings, maintenance_requests, trips) لتوافق خطوط التدقيق.
- **الربط بالهيكل التنظيمي**: التأكد من إلزامية `branch_id` أو `center_id` بحسب نطاق الجدول؛ يمكن جعل أحدهما Nullable مع تحقق (CHECK) يفرض وجود أحدهما على الأقل في الجداول التشغيلية.
- **تعريف الأقسام**: إن لم يكن هناك حاجة لأدوار مرتبطة بـ `departments`, يمكن دمجها مع قائمة ثابتة؛ وإلا فالإبقاء على جدول `departments` لتوسعة مستقبلية.

## العلاقات الرئيسية (ER Outline)
- الفرع `branch` يملك عدة مراكز `centers`، والمستخدم ينتمي إلى فرع/مركز اختياريًا.
- حدث الأجندة `agenda_event` يملك أهداف `agenda_event_targets` واعتمادات `agenda_approvals`.
- النشاط الشهري `monthly_activity` يرتبط اختياريًا بحدث أجندة، ويمتلك مستلزمات/فريق/مرفقات/اعتمادات/حضور.
- التبرع النقدي يمكن ربطه بنشاط شهري، والمدفوعات تعمل بطريقة تعدد الأشكال مع الحجوزات وزها تايم والتبرعات.
- طلب الصيانة يملك تفاصيل تنفيذ واعتمادات ومرفقات.
- الرحلة `trip` ترتبط بسائق ومركبة وتمتلك مقاطع وجولات.

## اعتبارات هندسية إضافية
- **الفهارس**: فهرسة الحقول المتكررة في الاستعلام مثل `branch_id`, `center_id`, `status`, `booking_date`, `trip_date` لتحسين تقارير الزمن الحقيقي.
- **السلامة المرجعية**: استخدام قيود FK مع حذف/تحديث متسلسل محدود (ON DELETE CASCADE للجداول الفرعية مثل المرفقات/الموافقات، وRESTRICT للكيانات الرئيسية).
- **التدفق الزمني للاعتماد**: الجداول الفرعية للاعتماد تحفظ التعليقات والوقت والمستخدم لكل خطوة لتلبية متطلبات SRS الخاصة بتتبع القرارات.
- **المرونة المستقبلية**: الحقول مثل `target_type`, `payable_type`, `resources_type` مصممة كمفاتيح نصية قابلة للتوسعة دون تعديل البنية.
- **التكامل مع التخزين**: حقل `file_path` يشير إلى تخزين محلي مع إمكانية النقل إلى S3/Wasabi كما ورد في خطة التنفيذ، مع حفظ نوع الملف لدعم سياسات الأمان.

