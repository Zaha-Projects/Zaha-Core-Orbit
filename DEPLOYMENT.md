# دليل النشر: إصدار الدمج (الفعاليات + التقييم والمتابعة + الحركة)

يرفع هذا الدليل الفرع `codex/add-ramadan-iftar-planning-details` على بيئة تعمل بنسخة `main`. نفّذه على **الستيجينج أولًا**، ثم على الإنتاج بعد اعتماد الستيجينج.

مراجع تفصيلية:
- خطة الإصدار وسجل القرارات: [`docs/release-v3/implementation-plan.md`](docs/release-v3/implementation-plan.md).
- تقرير الترحيلات والسيدرات: [`docs/release-v3/migrations-report.md`](docs/release-v3/migrations-report.md).
- دليل نشر الحركة (فحص ما قبل النشر وخطوات الموديول): [`docs/movement-deployment-runbook.md`](docs/movement-deployment-runbook.md).
- دليل الانتقال للفعاليات (فحوص بيانات رمضان): [`docs/events-staging-cutover-runbook.md`](docs/events-staging-cutover-runbook.md).

> **حالة الاختبارات عند كتابة هذا الدليل:** النسخة `4baae19` اختُبرت بالحزمة الكاملة: 803 اختبارات، منها 84 فاشلًا، وهي القائمة نفسها في v4 دون أي فشل جديد. ما يُدفع بعد `4baae19` لم يُختبر بعد بطلب المالك (اختبار الستيجينج بالتوازي). تذكر رسالة كل commit هل اختُبر.

---

## 1. المتطلبات

| البند | المطلوب | السبب |
|---|---|---|
| PHP | **8.1 أو أحدث** (8.2 / 8.3 مجرّب) | `composer.lock` يثبّت `laravel/framework` على `8.x-dev` (لقطة git) ويرفع Symfony إلى 6.4 و`psr/log` إلى 2.0 (سجل القرارات 10.4) |
| امتدادات PHP | `pdo_mysql`، `intl`، `mbstring`، `gd` (أو كما في `main`) | `intl` لحساب فترة رمضان (أم القرى) |
| MySQL | 8.0 | ترحيلات الحركة مجرّبة على 8.0 |
| Composer | 2.x مع وصول إلى GitHub | Laravel يُجلب من مصدر git |
| Node | لا يلزم | لا بناء للأصول؛ ملفات JS تُخدم مباشرة عبر `AssetVersion` |

## 2. قبل النشر

1. **وضع الصيانة:** `php artisan down`.
2. **نسخة احتياطية كاملة** والتحقق منها:
   ```bash
   mysqldump --single-transaction --routines --triggers <db> | gzip > predeploy-$(date -u +%Y%m%dT%H%MZ).sql.gz
   ```
3. **احتفظ بمجلد الإصدار السابق** للرجوع بالكود.
4. **فحص الحركة (قراءة فقط، يجب أن ينجح):** [`docs/movement-deployment-runbook.md`](docs/movement-deployment-runbook.md) §3. لا حاملي أدوار نقل قديمة، ولا صفوف في جداول النقل القديمة، ولا إشعارات تشير لروابطها. إذا فشل فتوقف.
5. **فحص أسماء البيانات المرجعية:** الترحيل `2026_09_18_000100_add_reference_name_uniqueness` يرفض العمل (دون تغيير أي بيانات) إذا وجد أسماء مكررة أو مسافات زائدة أو `branch_id` فارغًا في الجداول المرجعية. راجع رسالة الخطأ إن ظهرت، وصحّح البيانات، ثم أعد التشغيل.

## 3. الكود والاعتماديات

```bash
git fetch origin
git checkout codex/add-ramadan-iftar-planning-details
git pull --ff-only
composer install --no-dev --optimize-autoloader
```

**`composer install` إلزامي** وليس اختياريًا: بعد الدمج يحتفظ الـ classmap القديم بأصناف حذفها موديول الحركة (`app/Models/Trip.php` وغيرها)، فيفشل التطبيق دونه (سجل القرارات 10.7).

## 4. متغيرات البيئة

أضف إلى `.env` (كلها اختيارية؛ القيم الافتراضية مبيّنة):

| المتغير | الافتراضي | ملاحظة |
|---|---|---|
| `EVALUATION_BAZAAR_REQUIRED_FOR_CLOSURE` | `true` | إغلاق البازار يتطلب تقييم ما بعد التنفيذ. `false` يلغي الشرط |
| `EVALUATION_IFTAR_REQUIRED_FOR_CLOSURE` | `true` | كذلك للإفطار الرمضاني |
| `MOVEMENT_TIMEZONE` | `Asia/Amman` | التخزين يبقى UTC |
| `MOVEMENT_REQUEST_INDICATIVE_WINDOW_HOURS` | `3` | |
| `MOVEMENT_BOOKING_MODE` | `auto_confirm` | أو `manager_approval`؛ قرار تشغيلي قبل الإطلاق |
| `MOVEMENT_JOINING_ENABLED` | `true` | مفتاح رجوع: `false` يوقف النشر والانضمام الجديد فقط |
| `MOVEMENT_ALLOW_LEGACY_DROP` | `false` | **اتركه false.** بعد نجاح الفحص في §2 لا يلزم |

لا تغيّر `APP_TIMEZONE`.

## 5. الترحيلات

```bash
php artisan migrate --force
```

يشغّل 65 ترحيلًا جديدًا بترتيب أسمائها: الفعاليات (الإفطارات، البيانات المرجعية، البازارات)، ثم الحركة (حذف جداول النقل القديمة الفارغة وإنشاء الجديدة)، ثم التقييم والمتابعة، وآخرها `2026_12_13_000100_generalize_evaluations_to_event_subjects`. التفاصيل والتصنيف وما يمكن التراجع عنه في [تقرير الترحيلات](docs/release-v3/migrations-report.md).

جُرّب على نسخة من `main` (ترقية) وعلى قاعدة فارغة (بناء جديد)، وأعطى الطريقان المخطط نفسه عمودًا عمودًا.

**إذا توقف ترحيل:** لا تعِد المحاولة بتفعيل `MOVEMENT_ALLOW_LEGACY_DROP`. اقرأ الرسالة: ترحيلات الحماية ترفض قبل أي تغيير. إن لم يكن الأمر واضحًا فاسترجع النسخة الاحتياطية وأبلغ. لاسترجاع ترحيل MySQL فشل في منتصفه، انظر [`docs/events-staging-cutover-runbook.md`](docs/events-staging-cutover-runbook.md) §D.

## 6. السيدرات

**لا تشغّل أي سيدر تجريبي في أي بيئة مشتركة:** `EventsGuideDemoSeeder`، `EvaluationDemoSeeder`، `MovementDemoSeeder`، `RamadanIftarDemoSeeder`، `RamadanIftarStagingSeeder`، `WorkflowShowcaseSeeder`، `PostExecutionShowcaseSeeder`، ولا `UsersSeeder` وأمثاله من سيدرات المستخدمين. تحقق أولًا أن `APP_ENV` ليست `local`.

### 6.1 الستيجينج

السيدر المجمّع آمن للتكرار، ويضيف كل الصلاحيات والأدوار والبيانات المرجعية الجديدة:

```bash
php artisan permission:create-role movement_driver web
php artisan db:seed --class=rightDatabaseSeeder --force
php artisan db:seed --class=EvaluationWorkflowPermissionSeeder --force
php artisan db:seed --class=KpiPermissionSeeder --force
php artisan db:seed --class=ActivityEvaluationFormSeeder --force
php artisan db:seed --class=PreEvaluationQuestionSeeder --force
```

- `rightDatabaseSeeder` يشغّل: `EventReferenceDataSeeder`، `CanonicalExecutionNeedTypeSeeder`، `RamadanReferenceDataSeeder` (المراجع، فترة رمضان، الإرشادات)، `CompleteRolePermissionSeeder`، وسيدرات الحركة الثلاثة.
- **تنبيه:** `CompleteRolePermissionSeeder` يستدعي `RolePermissionSeeder` و`RolesSeeder`، وهذان **يعيدان كتابة أسماء الأدوار ويعيدان المنح الافتراضية** التي ربما أزالها مدير النظام من «الأدوار» (Revision 3a في خطة الحركة). هذا مقبول على الستيجينج. أما الإنتاج فانظر §6.2.
- `MovementRetireLegacyRolesSeeder` (ضمن المجمّع) يحذف أدوار النقل القديمة، ويرفض دون تغيير إن كان أحد يحملها.
- `ActivityEvaluationFormSeeder` ينشئ نماذج التقييم الثلاثة (فعالية شهرية، بازار، إفطار) مرة واحدة دون تكرار. أسئلة نموذجي البازار والإفطار مقترحة، وتنتظر اعتماد الصياغة (سجل القرارات 10.15).

### 6.2 الإنتاج

لا تشغّل `rightDatabaseSeeder` ولا `RolesSeeder` ولا `RolePermissionSeeder` قبل مراجعة أثرها على الأدوار الحالية. الخيار الآمن:

1. شغّل السيدرات الإضافية فقط (تنشئ ما ينقص ولا تعيد كتابة ما تعدّل):
   ```bash
   php artisan permission:create-role movement_driver web
   php artisan db:seed --class=CanonicalExecutionNeedTypeSeeder --force
   php artisan db:seed --class=RamadanReferenceDataSeeder --force
   php artisan db:seed --class=BazaarRolePermissionSeeder --force
   php artisan db:seed --class=EvaluationWorkflowPermissionSeeder --force
   php artisan db:seed --class=KpiPermissionSeeder --force
   php artisan db:seed --class=MovementPermissionSeeder --force
   php artisan db:seed --class=MovementReferenceDataSeeder --force
   php artisan db:seed --class=MovementRetireLegacyRolesSeeder --force
   php artisan db:seed --class=ActivityEvaluationFormSeeder --force
   php artisan db:seed --class=PreEvaluationQuestionSeeder --force
   php artisan db:seed --class=AdminPagePermissionSeeder --force
   ```
2. `EventReferenceDataSeeder` (الأقسام، أنواع الفعاليات، الفئات المستهدفة، الأهداف، طرق المتابعة، التصنيفات) **ليس إضافيًا بالكامل**: يستدعي `DepartmentSeeder` الذي يوفّق كتالوج الأقسام. قارن أثره على الستيجينج أولًا، ثم شغّله في الإنتاج إن كان الأثر مقبولًا.
3. صفحات الإدارة (الفروع، شرح الاعتمادات، إعدادات الموقع والكاش، البيانات المرجعية وإعدادات رمضان، تقارير الإدارة) صارت محمية بـ `role_or_permission:super_admin|<صلاحية>`. مدير النظام يفتحها كما كان حتى قبل تشغيل أي سيدر. `AdminPagePermissionSeeder` ينشئ `settings.manage` و`reference_data.manage` و`admin_reports.view` ويمنحها لـ `super_admin` فقط. منحها لدور آخر قرار إداري يتم من «الأدوار»، ولا يمنحها أي سيدر.
3. صلاحيات الإفطارات الرمضانية (`ramadan_iftars.*`) لا يمنحها اليوم إلا `RolePermissionSeeder`/`RolesSeeder`. قارن على الستيجينج الأدوار قبل §6.1 وبعده، ثم امنح الفرق نفسه في الإنتاج يدويًا من «الأدوار»، أو شغّل السيدرين بعد قبول أثرهما.

## 7. الكاش والتشغيل

```bash
php artisan optimize:clear
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

## 8. اختبار سريع بعد النشر

| الدور | ما تتحقق منه |
|---|---|
| مدير النظام | لوحة التحكم تعمل؛ «البيانات المرجعية» تفتح المركز بأقسامه؛ «إعدادات إفطارات رمضان» ضمن الإعدادات؛ فترة رمضان صحيحة؛ «نماذج التقييم» تعرض ثلاثة نماذج بأنواعها |
| مسؤول العلاقات | إنشاء بازار وإرساله؛ إنشاء إفطار بعد قبول الإرشادات وإرساله (تفتح صفحة الإفطار برسالة تأكيد) |
| رئيس الفرع | اعتماد البازار، وتصل الإشعارات؛ إعادة بازار تتطلب ملاحظة |
| مسؤول المتابعة | مطابقة طاولات البازار ثم «تقييم بعد التنفيذ»؛ تقييم إفطار بعد اعتماد تقرير متابعته |
| رئيس الفرع | الإغلاق يُرفض قبل التقييم، ويُقبل بعده |
| مسؤول التقييم | لوحة التقييم بتبويبات الخطط والبازارات والإفطارات، وتصدير CSV |
| مدير الحركة أو مدير النظام | تبويب «الحركة» في لوحة التقييم (مؤشرات K1–K10)؛ وفي «تقارير الحركة» تفتح «مؤشرات الأداء» و«الطلبات حسب الحالة» و«الصيانة وعدم التوفر» و«الرحلات المدمجة» وتصدّر CSV |
| مدير الحركة | خطوات [`docs/movement-deployment-runbook.md`](docs/movement-deployment-runbook.md) §9 |
| أي مستخدم | لا بيانات «تجريبي» ولا `DEMO-` في القوائم |
| أي مستخدم، ومتصفح بلا تسجيل دخول | `/dashboard/guides` تفتح بلا تسجيل دخول؛ «أدلة الاستخدام» في القائمة الجانبية تعرض الأدلة الثلاثة؛ يفتح كل فصل في صفحة مستقلة بصوره، وزر الرجوع يعيد إلى فهرس الدليل |

صفحة «أدلة الاستخدام» (`/dashboard/guides`) تقرأ ملفات Markdown من `docs/events-user-guide` و`docs/evaluation-user-guide` و`docs/user-guide` مباشرة، فيجب أن يُنشر مجلد `docs/` مع الكود. أدلة المستخدم المصوّرة للمقارنة: `docs/events-user-guide/events-user-guide.html`، `docs/evaluation-user-guide/evaluation-user-guide.html`، `docs/user-guide/` (الحركة).

## 9. الرجوع

1. `php artisan down`.
2. **بالكود فقط (المفضّل):** أعد الإصدار السابق. الجداول والأعمدة الجديدة لا يقرؤها كود `main`. استثناء: `activity_evaluations.monthly_activity_id` صار nullable؛ لا مشكلة ما دامت لا توجد تقييمات بازار أو إفطار.
3. **بالترحيلات:** `php artisan migrate:rollback --step=1` يعيد ترحيل التقييم الأخير: يعيد ملاحظات اعتماد البازار إلى `verification_note`، **ويحذف تقييمات البازار والإفطار**. لا تتراجع أبعد من ذلك؛ ترحيلات حذف جداول النقل القديمة تعيد هياكل فارغة فقط.
4. **بالبيانات:** استرجاع النسخة الاحتياطية من §2.
5. `optimize:clear` ثم الكاش، ثم `php artisan up`.
