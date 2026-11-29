# ملخص مشروع rern-offices

## نظرة عامة
نظام لإدارة مقرات التوثيق والشهر العقاري في مصر. يتيح تسجيل بيانات المقرات (البيانات الأساسية، الخدمات، التقييم، الوسائط، الإحصائيات) وعرضها وتعديلها.

## Stack التقني
- **Laravel 13** + **Livewire 4** (wire:navigate للـ SPA navigation)
  - ⚠️ Livewire **4** مش 3 — الـ JS API مختلف (مثال: اعتراض 419 بـ `Livewire.interceptRequest({onError})` + `preventDefault()`، **مش** `Livewire.onPageExpired` الخاص بـ v3)
- **Flux UI** (`Flux::toast` للإشعارات)
- **Tailwind CSS** (ألوان: `#c9a847` ذهبي, `#b8962e` ذهبي داكن)
- **Alpine.js** للـ modals والـ viewer
- **Spatie Permissions** للصلاحيات (`spatie/laravel-permission`)
- **Storage disk: `public`** للوسائط

---

## نظام الصلاحيات
```
offices.view    — عرض تفاصيل مقر
offices.create  — إنشاء مقر
offices.edit    — تعديل مقر
offices.delete  — حذف مقر
offices.export  — تصدير (غير منفذ بعد)
```
- **super-admin**: يتجاوز جميع الصلاحيات
- **المستخدم العادي**: مربوط بمحافظات معينة (`governorate_user` pivot table)، يرى مقرات محافظاته فقط
- ⚠️ **تنبيه**: صلاحيات الـ Seeder القديمة (`view`, `create`...) ميتة — الكود يفحص `offices.*`. النطاق الفعلي للمستخدم العادي يعتمد على **ربط المحافظة** (تصميم مقصود: المحافظة شبه ثابتة = حدود المنطقة).

### نظام المستويات الهرمي (الرؤية)
عمود `level` على جدول `roles` (1=مفتش، 2=مستشار، 3=رئيس، افتراضي 1). مستوى المستخدم = أعلى مستوى بين أدواره. **المستوى منفصل تماماً عن الصلاحيات** (المستوى = نشاط مَن أرى، الصلاحية = ماذا أفعل).
- يُضبط من شاشة الأدوار (Roles\Create/Edit) عبر partial `level-select`
- القاعدة: `صاحب النشاط.level ≤ مستواي` (الأدنى لا يرى الأعلى، الأقران يرون بعض)
- نشاط المقرات يُفلتر حسب **محافظة المقر** (لا محافظة الفاعل) — المشرف يرى نشاط مفتشه في المحافظات المشتركة فقط
- الدخول/الخروج يُفلتر حسب مشاركة المحافظة
- super-admin مستبعد دائماً من رؤية أي مشرف (فوق الجميع)
- مستخدم في `Dashboard.php` فقط (سجل النشاط + المتصلون الآن)

### قصر الدور على أنواع/أوصاف مقرات — دور «حياة كريمة» (2026-10-17 · المرحلة الثانية 2026-10-25، لم يُنشرا)
طلب العميل: حساب يرى مقرات وصفٍ بعينه («حياة كريمة» **وصف** لا نوع). **القيد على الدور** (قرار المستخدمة: الدور وظيفة يشترك أصحابها في الأنواع نفسها) **والمحافظات تبقى على المستخدم**. جدولا `office_type_role` · `location_description_role` (هجرة `2026_10_17_000001`) يُداران من شاشة الأدوار (`partials/office-scope-select` + trait `Roles\Concerns\HandlesOfficeScope`).
- **المصدر الواحد `App\Support\OfficeScope`**: `apply()` (محافظات + قيد) · `allows()` لصفحات المقر الواحد · `allowsAttributes()` لما يُحفظ · `allowedTypeIds/DescriptionIds()` للمنسدلات.
- القاعدة لكل دور: (أنواعه فارغة أو منها) **و** (أوصافه فارغة أو منها). **القائمتان الفارغتان = بلا قيد** (بخلاف المحافظات) — وإلا فقد كل الأدوار القائمة مقراتها.
- **بين الأدوار الأوسع** (قرار المستخدمة): دورٌ واحد بلا قيد يرفعه. ⚠️ **لا يُحتسب إلا دورٌ يفتح المقرات** (`OFFICE_PERMISSIONS`) — وإلا رفع دور «السيارات» قيدَ مَن جمعهما.
- **مطبَّق على**: قائمة المقرات (ومنسدلتا فلترها) · العرض · الإحصائيات · PDF المقر · فورم المقر (الفتح والحفظ ومنسدلتاه) · حذف مقر من القائمة · الداشبورد · تقارير الزيارة.
- **المرحلة الثانية — التقارير** (فرُفع منع `offices.export`/`offices.phone-directory` عن الدور المقيَّد): التقرير المتعدد (الشاشة · Excel · PDFاه · منسدلات المقر والنوع والوصف) · توزيع المقرات حسب النوع (أعداده **وأعمدته**) · بيان الأجهزة (`DeviceCountMatrix` بوسيط `$officeRules`) · مقارنة الإحصائيات · دليل الهاتف · منتقي «تقرير مقر واحد».
- ⚠️ **كنترولرات الـPDF تعيد تطبيق القيد على المعرّفات المخزَّنة في الـsession** — لا تعتمد على أن الشاشة فلترتها.
- ⚠️ **أي شاشة/تقرير/تصدير جديد يقرأ المقرات يمرّ من `OfficeScope`** — لا صلاحية تمنعه بعد الآن.
- ⚠️ **النوع/الوصف المقصور عليه دور لا يُحذف** (رسالة في الشاشتين + FK `restrictOnDelete`): حذف آخر وصفٍ على الدور كان يجعله بلا قيد فيرى الجمهورية.
- أُغلقت معها ثغرتان قديمتان: `office_id` في فورم المقر كان يُغيَّر من المتصفح بعد `mount()` (`updatingOfficeId` → ٤٠٣)، وحذف مقر من القائمة بلا فحص نطاق.
- الحارس `tests/Feature/Offices/RoleOfficeScopeTest.php` (٢٢) — 📌 كُسِرت حراساته الثمانية عشر وسقطت (حارسا الحذف تسقطهما طبقة الـFK أيضاً). و`RoleOfficeScopeReportsTest.php` (٨ — **أرقام المقر العادي كبيرة عمداً** فتسرّبه يظهر في المجموع، وقوالب الـPDF تُلتقط بـ`View::composer`) — 📌 كُسِرت حراساته الستة عشر وسقطت.

### حساب بلا فرع متاح ← صفحة `no-access` (2026-10-05)
بلاغ العميل من شبكة الوزارة: `ERR_TOO_MANY_REDIRECTS` لحساب بدور `Boss` الفارغ — الداشبورد يردّ مَن لا يدخل فرع المقرات إلى `Branch::defaultUrlFor()`، وكانت ترجع `dashboard` لمن لا فرع له فيلفّ (حتى `/login` يلفّ: الجلسة باقية).
- ⚠️ **أي توجيه «إلى فرع المستخدم» يقرأ `Branch::landingUrlFor()` لا `defaultUrlFor()`** — الأولى تضمن ألّا ترجع `/dashboard` لمن لا يدخل المقرات (`entryUrlFor` يسقط إلى `default_route`، وفرع المقرات `dashboard`).
- صفحة `no-access` تُوجّه مَن صارت له وجهة إلى فرعه، فلا يعلق أحد بعد إسناد دوره.
- الحارس `tests/Feature/NoAccessTest.php` (٧ — يتتبّع التوجيه بسقف؛ `followingRedirects()` بلا سقف يعلّق على الحلقة). 📌 كُسِرت حراساته الخمسة وسقطت. واختبار `DashboardTest` القديم كان `assertRedirect()` بلا وجهة **فنجح والحلقة قائمة**.

### تجميد النظام (2026-11-24، منشور `045f608`)
طلب العميل: شكٌّ في سرقة حسابات — إيقاف النظام كله بلا حذف حسابات، وبوابة رأي المواطن تعمل. صفحة `system-freeze` (سوبر أدمن · «إدارة النظام») بمفتاح ونافذة تأكيد وسجلّ.
- **المصدر الواحد `App\Support\SystemFreeze`** (جدول `system_settings` مفتاح ← قيمة): `isActive` · `contact()` (الاسم في الإطار الذهبي، يُكتب من الصفحة) · `blocks($user)` · `activate` (يحذف جلسات غير super-admin) · `logBlocked`.
- **طبقتان**: `Fortify::authenticateUsing` يرفض كلمة السر **الصحيحة** لغير super-admin برسالة الصيانة (الخاطئة خطأ عادي) · و`BlockWhenSystemFrozen` على **مجموعة `web` كلها** (فيمرّ به `/livewire/update` وكوكي «تذكرني») يُخرج الداخل: صفحة ← `/login` · طلب Livewire ← الشاشة نفسها ٥٠٣ · البوابة العامة ← يكمل كزائر.
- شاشة الدخول وقت التجميد = كارت الصيانة (`auth/partials/frozen-card`) ودخول مدير النظام مطويّ بـ`<details>` (لا Alpine)، **بلا تذييل «جميع الحقوق محفوظة» ولا سطر البوابة** (طلب المستشار محمد عبده). ⚠️ **الصفحة على قدّ الشاشة بلا سكرول** (قرار المستخدمة — `lg:h-dvh overflow-hidden` باقٍ): الشعار أصغر وقت التجميد، وفتح «دخول مدير النظام» يُخفي الشعار والأيقونة (`body:has(details.freeze-admin[open])`). مقيسٌ بارتفاع ٦٥٠.
- **كل محاولة محجوبة تُسجَّل** (`activity_log` باسم `system-freeze` · IP · المتصفح) وتُعرض في الصفحة — هي الدليل.
- ⚠️ الجدول غير الموجود = «غير مجمَّد» لا ٥٠٠ (الـmiddleware على كل طلب).
- الحارس `tests/Feature/SystemFreezeTest.php` (١٥) — 📌 كُسِرت حراساته الأحد عشر وسقطت؛ و`guard()` في `mount()` طبقة احتياط خلف `role:super-admin` على الراوت.

---

## Models والعلاقات

### Office (الجدول الرئيسي)
```
office_id → governorate_id, parent_office_id (self-ref)
type_id → OfficeType
location_description_id → LocationDescription (بها: shows_windows_count boolean)
work_system_id → WorkSystem
connection_type_id → ConnectionType
working_hours_id → WorkingHour
contractual_status_id → ContractualStatus
structural_condition_id → StructuralCondition
microfilm_option_id → MicrofilmOption
disabilities_access_id → DisabilitieAccess
fire_safety_id → FireSafety
document_photocopying_service_id → DocumentPhotocopyingService
buffet_service_id → BuffetService
cleanliness_contract_id → CleanlinessContract
```

**حقول enum مهمة:**
```php
// كلها nullable string columns
Braille_sign_device: 'available' | 'not_available'
queue_management_system: 'working' | 'not_working' | 'not_available'
surveillance_cameras: 'available' | 'not_available' | 'broken'
electricity_meter_type / water_meter_type: 'prepaid' | 'invoice' | 'entity_meter'
electricity_meter_debt / water_meter_debt: 'yes' | 'no'
working_days: 'full_week' | 'one_day' | 'two_days' | 'three_days' | 'four_days' | 'five_days'

// Constants في الموديل
Office::CLEANLINESS_RATINGS = ['good'=>'جيدة', 'average'=>'متوسطة', 'bad'=>'سيئة']
Office::ARCHIVE_RATINGS = ['excellent','good','average','bad','none']
Office::COMMITMENT_RATINGS = ['excellent','good','average','bad']
```

**HasMany:**
```
media() → OfficeMedia (type: 'photo'|'video'|'document', path, original_name)
brokenDevices() → OfficeBrokenDevice (device_type_id, count) → DeviceType
statistics() → OfficeStat (جدول: office_statistics, stat_type_id, year, month, value)
branches() → Office (self HasMany via parent_office_id)
```

**booted():** عند حذف مقر → يحذف ملفاته من `storage/public` تلقائياً.

### Governorate
```
fillable: name, order, supervising_counselor, latitude, longitude
BelongsToMany: users (via governorate_user pivot)
HasMany: offices
```

### OfficeStat (جدول: office_statistics)
```
البيانات مربوطة بـ stat_type_id من جدول stat_types
stat_types.group_key:
  transactions          → معاملات التوثيق (سنوية)
  forms_folders         → نماذج وحوافظ توثيق (شهرية)
  shaher_requests       → طلبات الشهر
  monthly_forms_folders → نماذج وحوافظ شهر (شهرية)
  registry_requests     → طلبات السجل
  registry_forms_folders→ نماذج وحوافظ سجل (شهرية)
  law9_registrations    → مشهرات قانون ٩ (سنوية، min year: 2022)
  law27_forms_folders   → نماذج وحوافظ قانون ٢٧ (شهرية: بيع النماذج، بيع الحوافظ)
```
**StatType model:** `fillable: name, period(yearly|monthly), value_type(count|amount), group_key, order`

---

## Routes (web.php)
```php
/                                    → redirect إلى /login (name: home)  ← الجذر يفتح شاشة الدخول (2026-10-04)؛ البوابة العامة على /feedback
offices                              → Offices\Index       (offices.index)
offices/create                       → Offices\Create      (offices.create)
offices/{office}                     → Offices\Show        (offices.show)
offices/{office}/edit                → Offices\Create      (offices.edit)  ← نفس component
offices/{office}/statistics          → Offices\Statistics  (offices.statistics)
no-access                            → NoAccessController  (no-access)  ← حساب بلا أي فرع متاح (2026-10-05)

// بوابة رأي المواطن — عامة (بدون auth):
feedback                             → view feedback.landing (feedback)
feedback/rating                      → Feedback\Rating      (feedback.rating)
feedback/suggestion                  → Feedback\Suggestion  (feedback.suggestion)
feedback/digital                     → Feedback\DigitalPlatforms (feedback.digital)

// نتائج رأي المواطن — إدارية (super-admin فقط):
feedback-results                     → FeedbackResults\Dashboard         (feedback-results.dashboard)
feedback-results/ratings             → FeedbackResults\Ratings           (feedback-results.ratings)
feedback-results/suggestions         → FeedbackResults\Suggestions       (feedback-results.suggestions)
feedback-results/rejected            → FeedbackResults\RejectedAttempts  (feedback-results.rejected)
feedback-results/digital             → FeedbackResults\DigitalRatings    (feedback-results.digital)
feedback-results/digital/summary     → FeedbackResults\DigitalSummary    (feedback-results.digital-summary)
```

---

## Livewire Components

### Offices\Index
- جدول مقرات مع بحث + فلتر (محافظة، نوع، وصف موقع)
- أزرار: عرض، تعديل، حذف
- **الرجوع بالفلاتر** (طلب العميل 2026-10-25): **كل** الفلاتر في الرابط (البحث `q` والمتقدمة بمفاتيح قصيرة)، ورابطٌ فيه فلترٌ متقدم يفتح لوحته. البنية المشتركة:
  - trait **`App\Livewire\Concerns\RemembersListUrl`** على القائمة: يحفظ معاملات رابطها في الجلسة مع كل طلب (`dehydrate`) **مقروءةً من تعريفات `#[Url]` نفسها** + رقم الصفحة — فلا قائمة مفاتيح تُنسى. ⚠️ **فلترٌ بلا `#[Url]` لا يرجع.**
  - **`App\Support\ListReturnUrl::back($route, $params)`** في أزرار الرجوع وتحويلات «حفظ وخروج» بدل `route('…index')`. يُحفظ المعاملات لا الرابط (فلا توجيه لعنوانٍ آخر)، والمفتاح الراوت ومعاملاته (قائمة المفتش غير المستشار).
  - مطبَّق على: **المقرات** (العرض · التعديل · الإحصائيات) · **السيارات** (العرض · التعديل؛ وصار البحث في الرابط ولوحة الحالة تُفتح عليها) · **تقارير الزيارة** (صفحة التقرير) · **العاملين بالتعاقد** (التعديل) · **الأصناف** · **إدارة المخازن** (التعديل) · **الأرصدة** — و`backRoute()` في بروفايلي الصنف والمخزن يمرّ بها في فرعيه. شاشة جديدة: `use RemembersListUrl` + `listReturnRoute()` + الزرّ.
  - ⚠️ **فلترٌ افتراضيه غير فارغ ثم فُرِّغ يُحفظ `''`** لا يُهمَل — وإلا رجع إلى الافتراضي (حالة العاملين `in_service`).
  - الحارسان `tests/Feature/Offices/ListFiltersReturnTest.php` (١٠) و`tests/Feature/ListReturnUrlTest.php` (١٥) — 📌 كُسِرت حراساتهما وسقطت. ⚠️ **صفحة بزرّي رجوع (الرأس + «إلغاء») تُفحص بعدد الروابط المفلترة** لا بـ`assertSee`: كسرُ أحدهما يترك الآخر فينجح الاختبار (وقع)، و`assertDontSee` للرابط المجرّد لا يصلح لأن السايدبار يحمله.

### Offices\Create
- **Wizard 4 steps** (step في URL):
  - **Step 1**: البيانات الأساسية + أوقات العمل + بيانات الموقع + بيانات التشغيل
  - **Step 2**: الخدمات والتجهيزات + الأجهزة والمعدات + العدادات + الأجهزة المعطلة
  - **Step 3**: بيانات الزيارة والتقييم + النصوص الحرة
  - **Step 4**: الوسائط (صور max10، فيديو max1، PDF max1) + الإحصائيات القديمة (منقولة لـ Statistics)
- نفس الـ component لـ create وedit (يفرق بـ `$isEditing`)
- التحقق: step1 إلزامي، step3 كان إلزامياً لكن مُعلَّق حالياً
- **عطلا المنسدلات** (2026-10-25، من سجلّ السيرفر): «ساعات العمل» على «اختر» كانت تُحفظ `''` فيرفضها MySQL ويسقط الحفظ كله (صار `?: null` كجيرانها)، و«نظام العمل» وصلته قيمة منسدلة من الخطوة الثانية (`not_working`). ⚠️ **كل خطوة داخل `<div wire:key="office-step-N">`** — بدونه يُعيد Livewire استعمال منسدلات الخطوة السابقة في مواضعها. ⚠️ **وكل منسدلة يُتحقق من قيمتها عند الحفظ** (`exists` للمعرّفات · `in` للحالات، `step1Validation`/`step2Validation`): أعمدة الحالات نصّية فالقيمة الغريبة كانت تُحفظ **صامتة**. أخطاء الخطوة الثانية في صندوقٍ أعلاها. الحارس `tests/Feature/Offices/OfficeFormSelectsTest.php` (١٠) — 📌 كُسِرت حراساته العشرة وسقطت (⚠️ أربعة تسقط **خطأً** لا فشلاً — قيد المفتاح الأجنبي على sqlite — فسكربت الكسر يقرأ `result` لا عدد `failed`).

### تقريرا الزيارة (المفتش · المستشار) ✅ 2026-09-30
**صفحتان مستقلتان** (كانا تاب «التقييمات والملاحظات» في المقر) **بالبنود العشرة نفسها**، وبابهما **المنيو الجانبية** لا قائمة المقرات:
```
offices.visit-reports  → /visit-reports/{inspector|counselor}              (VisitReportsIndex — مقرات النطاق + بحث/محافظة/الزيارة)
offices.visit-report   → /offices/{office}/visit-reports/{inspector|counselor}  (VisitReport — القراءة والكتابة)
```
- **المصدر الواحد `App\Support\OfficeVisitReports`**: البنود · أعمدة كل تقرير · الصلاحيات · `canView`/`canEdit`/`viewable` · النطاق `scopeOffices`/`inScope`. تقرأ منه الصفحتان والمنيو وزرّا شاشة العرض والـPDF.
- **نسخة واحدة للمقر** (قرار المستخدمة): أعمدة المستشار على `offices` ببادئة `counselor_` (هجرة `2026_09_30_000001`)، والمفتش أعمدته الأصلية.
- **أربع صلاحيات `offices.{inspector,counselor}-report.{view,edit}` مستقلة عن `offices.view`/`offices.edit`** (قرار المستخدمة: المستشار يكتب تقريره ولا يعدّل بيانات المقر). التعديل يشمل العرض. مُنحت لـ`super-admin`/`admin` فقط؛ **تختفي عن باقي الأدوار حتى تُعلَّم**. وهي في `permissions` فرع المقرات بـ`config/branches.php` — صاحبها وحده يدخل الفرع.
- **النطاق محافظة** كالمقرات — ⚠️ بلا محافظات = لا مقرات، لا كل المقرات.
- **صاحب العرض وحده يرى الخانات نفسها مقفولة** (`<fieldset disabled>`)، والحفظ **يفحص الصلاحية والنطاق من جديد** (قد يُسحبان والصفحة مفتوحة) ويتحقق بقائمة بيضاء.
- **شاشة عرض المقر**: التابات ثلاثة (أساسي · خدمات · وسائط) + **زرّ لكل تقرير** يملك المستخدم عرضه في الرأس. **فورم التعديل**: الخطوات ثلاث (`Create::STEP_*`: ١ · ٢ · ٣=وسائط)، ورابط قديم بخطوة ٤/٥ يُردّ للأولى.
- ⚠️ **قيم الخانات يملؤها Livewire في المتصفح لا في الـHTML** — اختبار صفحة كاملة (`get()`) لا يرى نصّ `textarea`؛ القيم تُفحص بـ`assertSet`.
- ⚠️ **خطوة الوسائط لا تحفظ شيئاً عند مغادرتها**: كانت تستدعي `persistStep4` (الإحصائيات القديمة) الذي **يحذف كل إحصائيات المقر** ويعيد ثلاثة أنواع — فكانت «السابق» من الوسائط تمسح باقي الإحصائيات. حُذف.
- ⚠️ **تقرير المقرات المتعدد (`Reports\MultiOffice` · `OfficeColumns`) وفلاتر البحث المتقدم في قائمة المقرات ما زالت تعرض بنود المفتش بلا فحص صلاحياته.**
- **فلتر الزيارة بالمدة لا بـ«زير/لم يُزر»** (٣ شهور · ٦ · سنة · لم يُزر أبداً): التقرير يحفظ آخر زيارة وحدها فيصير كل مقرٍّ «مُزاراً» مع الوقت. **فلتر المدة يشمل ما لم يُزر أبداً**، و«اليوم» بتوقيت القاهرة.
- **وعكسه «تمت الزيارة خلال آخر ٣ · ٦ · سنة»** (2026-10-22، `VISITED_FILTERS` · مفاتيح `in3/in6/in12`) في القائمة نفسها بـ`<optgroup>` (تمت الزيارة · متأخرة) — **الحدّ نفسه**، فالخياران المتقابلان يقسمان المقرات بلا تداخل، وما لم يُزر أبداً خارج «تمت». بلا خيار «أي وقت» (قرار المستخدمة: يصير كل المقرات مع الوقت). ⚠️ **الحدّ يُمرَّر `'Y-m-d 00:00:00'` لا `'Y-m-d'`**: sqlite يقارن العمود المخزَّن بالساعة نصاً فيصير `>` و`>=` سواءً، وكسرُهما لم يُسقط الاختبار حتى تغيّر (مُجرَّب على MySQL 8.4 أيضاً).
- **صفحة التقرير ثلاثة كروت** (2026-11-07، بعد أرقام السيرفر: «تاريخ الزيارة» أكثر خانة تُعدَّل في النظام — ٦٥٨ من ١٥٤٣ تعديلاً في ٦٠ يوماً، ونصف التعديلات خانةٌ واحدة): **الزيارة** (آخر زيارة **محفوظة** بالشهر العربي + «منذ …» بـ`trans_choice`، كهرمانيّ من ٦ شهور كتنبيه الداشبورد، + زرّ «زيارة اليوم» بتوقيت القاهرة **يملأ الخانة ولا يحفظ** ومحروس بـ`canEdit`) · **التقييم** · **الملاحظات**. اختارت المستخدمة هذين وحدهما من النموذج — أزرار التقييم بدل المنسدلات وشريط الحفظ الثابت **رُفضا**.
- الاختبارات: `tests/Feature/Offices/VisitReportsTest.php` (٢٨ — كارت الزيارة: ٥ حراسات كُسِرت وسقطت) — 📌 كُسِرت حراساته الثلاث والعشرون وسقطت (واثنان لم يسقطا أولاً فقُوّي اختباراهما: البحث بكلمة مطبَّعة سلفاً · دخول الفرع).
### البحث الميداني ✅ 2026-11-29 (لم يُنشر)
طلب العميل (م. محمد عبده): فرقٌ تزور المقرات **بلا حسابات** — رابطٌ/QR يُرسَل لهم، فورم كـGoogle Forms من الموبايل، وتقرير مجمَّع يُطبع للمحافظة. **مستقل عن تقريري المفتش والمستشار** («هندمجهم بعدين»)، والبنود من ورقته (`documentation/بحث/`) + البند ١٥ من الواتساب. بنموذجٍ مصوَّر وافقت عليه.
```
field-visit.form            → /field-visit/{token}        (FieldVisit\Form — عام · قالب البوابة)
offices.field-visits        → /field-visits               (Offices\FieldVisits — القائمة + كارت الرابط)
offices.field-visits.show   → /field-visits/{id}          (Offices\FieldVisitShow)
offices.field-visits.pdf    → /field-visits/pdf           (FieldVisitsPdfController — ملخّص ثم صفحة لكل زيارة)
```
- **المصدر الواحد للبنود `FieldVisit::CHOICES`/`STAFF`/`TEXTS`** (رقم البند · المسمّى · الخيارات) — الفورم والعرض والـPDF والـExcel. جدول `field_visits` **صفٌّ لكل زيارة** (زيارتان للمقر = تقريران). «ملاحظات» صارت **`actions_taken` «الإجراءات المتخذة» آخر خانة** (طلب المستخدمة). **الترقيم (تصحيح م. محمد): ١٣ المعاملات · ١٤ مستوى الخدمات · ١٥ قوة المكتب · ١٦ «تناسب قوة المكتب مع عدد المعاملات»** (مناسب · زيادة · عجز — `staffing_fit`، هجرة `000004`، يُعرض تحت قوة المكتب في الفورم والتفاصيل والعرض والـPDF). **قوة المكتب بالمسمّيات الوظيفية لا الدرجات** — ثمانية بترتيب رسالة م. محمد (رئيس فرع · موثق · تمويل ومحاسبة · باحث تنمية إدارية · مدخل بيانات · عامل · كاتب · مراجع مساحي؛ هجرة `2026_11_29_000003` حذفت «باحث قانوني» والجدول فارغ على السيرفر). وخيارات الحالة الإنشائية وغرفة الحفظ ومواعيد العمل **تختلف عن تقرير المفتش** — سؤالٌ للعميل عن توحيدها معلّق.
- **الرابط `FieldVisitLink`** (رمز ٢٤ حرفاً في `system_settings` عبر `SystemSettings` الجديد — `SystemFreeze` صار يقرأ منه): كارتٌ للسوبر أدمن وحده (نسخ · QR SVG · إيقاف · تغيير يُوقف القديم فوراً). ⚠️ **يُفحص في `mount` وعند الإرسال** (يُوقَف والفورم مفتوح).
- القائم بالزيارة **باسمه وحده** إلزامياً (الرقم القومي والهاتف أُزيلا بطلب المستخدمة 2026-11-29، هجرة `000003`)، والمحافظة **تُشتق من المقر**، والمقر داخل المحافظة المختارة. honeypot + ٤٠ إرسالاً/ساعة لكل IP (فرق الشبكة الواحدة تتشارك IP). القائم بالزيارة يرجع بـ«تقرير لمقر آخر» بهويته ومحافظته.
- **اختيار المقر يحمل آخر حالة** (طلب العميل 2026-11-29، `prefillFromLastVisit`): البنود والمعاملات وقوة المكتب من آخر زيارة للمقر **أياً كان كاتبها**، مع شريط «راجعها» بتاريخها واسم كاتبها. ⚠️ **النصوص والاسم وتاريخ الزيارة لا تُنقل** (التاريخ يبقى اليوم)، ومقرٌّ بلا زيارة يُفرغ ما عُبّئ من مقرٍّ قبله.
- ⚠️ **إجمالي قوة المكتب من `$wire.staff`** — و`staff` يبدأ بمفاتيحه الثمانية فارغة (`emptyStaff()`) لا `[]`: المصفوفة الفارغة تصل المتصفح مصفوفةَ JS فلا يتابع Alpine ما يُكتب، فبقي الإجمالي صفراً لمقرٍّ بلا زيارة (بلاغ المستخدمة، مُعاد إنتاجه بكتابة حقيقية في Chrome).
- **صفّ تفاصيل تحت السطر** في شاشة الزيارات كنتائج رأي المواطن (`toggle`/`$expanded` · `field-visits/details`): البنود بألوانها · قوة المكتب · رابط الصفحة الكاملة. ⚠️ **النصوص الخمسة تظهر كلها في التقارير، والمتروك فارغاً** (التفاصيل والعرض «—» والـPDF خانة فارغة) — طلب م. محمد: «لو اتسابت تطلع فاضية» لا تختفي. وملخّص الـPDF بترتيب البنود ٤ … ١٦ ومعه ١٣ و١٥ (مجموع كل مسمّى).
- **صلاحيتان** `offices.field-visits.view` (تشمل الطباعة والتصدير) و`.delete`، في `OfficeScope::OFFICE_PERMISSIONS` وفرع المقرات. **النطاق `FieldVisitsQuery`** (الشاشة والـPDF والـExcel) بـ`OfficeScope`، والزيارة بمقرٍّ محذوف للسوبر أدمن وحده.
- **التالي (طلبها)**: شاشة «بنود البحث الميداني» في إدارة النظام (إظهار/إخفاء/إجباري لقائمة ثابتة في الكود = بنود الشكلين) — الأعمدة nullable لذلك.
- الحارس `tests/Feature/Offices/FieldVisitsTest.php` (١٧) — 📌 كُسِرت حراساته الاثنا عشر وسقطت.

### Offices\Statistics
- صفحة إحصائيات مستقلة `/offices/{id}/statistics`
- **8 تابز** (مرتبة):
  1. `transactions` → معاملات التوثيق (سنوية)
  2. `forms_folders` → نماذج وحوافظ التوثيق (شهرية)
  3. `shaher_requests` → طلبات الشهر
  4. `law9_registrations` → مشهرات قانون ٩ (سنوية، من 2022)
  5. `monthly_forms_folders` → نماذج وحوافظ قانون ٩ (شهرية)
  6. `law27_forms_folders` → نماذج وحوافظ قانون ٢٧ (شهرية) ← **مضافة**
  7. `registry_requests` → طلبات السجل
- **وعكسه «تمت الزيارة خلال آخر ٣ · ٦ · سنة»** (2026-10-22، `VISITED_FILTERS` · مفاتيح `in3/in6/in12`) في القائمة نفسها بـ`<optgroup>` (تمت الزيارة · متأخرة) — **الحدّ نفسه**، فالخياران المتقابلان يقسمان المقرات بلا تداخل، وما لم يُزر أبداً خارج «تمت». بلا خيار «أي وقت» (قرار المستخدمة: يصير كل المقرات مع الوقت). ⚠️ **الحدّ يُمرَّر `'Y-m-d 00:00:00'` لا `'Y-m-d'`**: sqlite يقارن العمود المخزَّن بالساعة نصاً فيصير `>` و`>=` سواءً، وكسرُهما لم يُسقط الاختبار حتى تغيّر (مُجرَّب على MySQL 8.4 أيضاً).
  8. `registry_forms_folders` → نماذج وحوافظ سجل
- كل تاب = Livewire sub-component في `Offices\StatTab\`
- نظام التابز: أزرار دائرية مرقمة متصلة بخط أفقي (وليس border-b tabs)

### Offices\Show ✅
- `/offices/{id}` — view-only
- صلاحية: `offices.view` أو `offices.edit` أو `super-admin`
- التصميم: Card واحدة بـ 4 tabs (البيانات الأساسية / الخدمات والأجهزة / التقييم / الوسائط)
- زر "إحصائيات" في الـ header يذهب إلى `/offices/{id}/statistics` (مثل صفحة التعديل)
- زر "تعديل" يظهر فقط لمن لديه صلاحية `offices.edit`

---

## قاعدة اللغة (إلزامية)
**كل نص عربي يظهر في أي view لازم يكون مفتاح في `lang/ar/home.php` ويُستدعى بـ `__('home.key')`.**
- لا يُكتب نص عربي hardcoded مباشرة في أي blade file
- عند إضافة view جديد، أضف مفاتيحه في `lang/ar/home.php` أولاً قبل كتابة الـ blade
- ملف اللغة: `lang/ar/home.php`
- **رسائل التحقق:** أي حقل جديد له `required`/قواعد validation لازم اسمه العربي يتضاف في
  `lang/ar/validation.php` تحت `attributes` (وإلا الرسالة تطلع باسم الحقل الإنجليزي).

### الاستثناء الوحيد: بوابة رأي المواطن
**نصوص `resources/views/feedback/` و`resources/views/livewire/feedback/` تُكتب inline مباشرة — بقرار مقصود، ليست مخالفة.**
السبب: القاعدة قيمتها في شاشات الإدارة حيث تتكرر نفس اللافتة عبر عشرات الشاشات فيخدمها مفتاح واحد. نصوص البوابة **سردية فريدة** لا تتكرر، ولا توجد لغة ثانية مخطط لها، فالمفتاح يضيف طبقة بلا مقابل.
ينطبق الاستثناء أيضاً على النصوص العربية في `Rating::WAIT_TIMES` / `Rating::CRITERIA` / `Suggestion::DOMAINS`.
⚠️ الاستثناء **للبوابة العامة فقط** — أي شاشة إدارية جديدة (بما فيها موديول عرض النتائج القادم) تلتزم بالقاعدة كاملة.

---

## قاعدة التوقيت (إلزامية)
**التخزين بـ UTC، والعرض بتوقيت مصر — لا تخلط بينهما.**
`config('app.timezone') = UTC` (لا تغيّرها: الصفوف المخزَّنة ستُقرأ كأنها توقيت محلي فتصبح غلطاً بـ٢–٣ ساعات)، و`config('app.display_timezone') = Africa/Cairo` للعرض فقط عبر **`App\Support\LocalTime`**:
```php
LocalTime::date($dt)   // 2026-08-03
LocalTime::time($dt)   // 9:00 ص   (نظام ١٢ ساعة بالعربي)
LocalTime::stamp($dt)  // 2026-08-03 9:00 ص
```
- **حوِّل**: أي **لحظة زمنية** — `created_at`/`updated_at`، `now()` في تذييل الطباعة، والقيمة الافتراضية لـ«اليوم» في فورمات الإدخال (`now()` بـ UTC يعطي تاريخ الأمس بين ١٢ و٣ فجراً).
- **لا تحوِّل**: الحقول المصبوبة `'date'` (`visited_at`, `established_at`, `Meeting::date`, `received_at`…) — يوم كتبه المستخدم بلا دلالة توقيت، وتحويله قد ينقله يوماً كاملاً.
- **لا تلمس**: `diffForHumans()` و`sessions.last_activity` — فروق بين لحظتين، سليمة أصلاً.
- ⚠️ التوقيت الصيفي في مصر يجعل الفرق `+2` أو `+3` حسب الشهر — لذلك لا يصلح أي إزاحة ثابتة، و`LocalTime` يتكفّل بها.
- ⚠️ **لا تستبدل مسارات الـ namespace بـ `sed`/`perl` عبر الشِل** — `\L` و`\S` تُفسَّر كتحويل حالة أحرف فتفسد `\App\Support\LocalTime`. استخدم أداة التحرير أو سكربت PHP.

## خط تقارير PDF (إلزامية) — Khalid Art (2026-11-02)
**كل تقارير mpdf بخط Khalid Art عبر `App\Support\PdfFonts::config()`** — الكنترولر يكتب `new Mpdf(PdfFonts::config() + [...])` والقالب `font-family: khalidart, dejavusans, sans-serif`. لا fontDir/fontdata في كنترولر.
- الملف `storage/fonts/khalid-art-mpdf.ttf` **نسخة معدّلة** من الأصلي (الشرح في docblock الكلاس): GDEF مضاف · liga/mset محذوفتان · أشكال `% , = 0-9` منقولة من DejaVu و`−` مضافة.
- ⚠️ **حرفٌ ناقص من الخط داخل خلية جدول يُرسم مربعاً ثم يتكرّر بخط الاحتياط** («0□%») — رمزٌ جديد يظهر في تقرير يُنقل شكله إلى الملف، لا يُترك للاحتياط. فُحصت قوالب الطباعة وملف اللغة والداتابيز المحلية كلها: لا ناقص.
- للخط وزنٌ واحد، و`bold` تعريضٌ صناعي من mpdf (كـWord). الأرقام في النصوص الثابتة **لاتينية** (طلب العميلة) — إلا بيان المخازن (عربية عمداً كالورقي) ومثال كود الصنف.
- ⚠️ **بعد أي تعديل على ملف الخط**: `rm storage/mpdf/mpdf/ttfontdata/khalidart.*` محلياً وعلى السيرفر — mpdf يخزّن بياناته بالاسم.
- صفحة طباعة المقر من المتصفح (`print/office.blade.php`، خط Cairo) خارج هذا — ليست mpdf.

## قاعدة البحث العربي (إلزامية)
**أي بحث نصي عربي لازم يستخدم `App\Support\ArabicText` — مايتكتبش `where('col','like',...)` مباشرة.**
- `ArabicText::normalize($term)` لكلمة البحث (PHP)، `ArabicText::sqlNormalize($col)` للعمود (SQL).
- يوحّد: الألف (`أ إ آ ٱ→ا`)، الياء (`ى→ي`)، التاء المربوطة (`ة→ه`)، ويزيل المسافات.
- الـ pagination يفضل في الداتابيز (مفيش سحب كل الصفوف). النمط:
  ```php
  ->when($this->search, fn($q) => $q->whereRaw(
      \App\Support\ArabicText::sqlNormalize('name').' LIKE ?',
      ['%'.\App\Support\ArabicText::normalize($this->search).'%']
  ))
  ```
- مطبَّق حالياً في: المقرات، السيارات، الاجتماعات، المستخدمين.

---

## UI Conventions (مهم — اتبعها دائماً)

### دليل التصميم الموحّد ✅ معتمَد 2026-11-24 (لم يُبنَ في الكود بعد)
**المرجع: [`documentation/design-guide.html`](documentation/design-guide.html)** (افتحه في المتصفح؛ ونسخته المنشورة https://claude.ai/artifact/Kh8aX8wBWjJd14noGdteoX). **وهو صفحةٌ في «إدارة النظام»** (`design-guide` · سوبر أدمن وحده · `App\Livewire\System\DesignGuide`): إطارٌ يعرض الملف نفسه من راوت `design-guide.file` بلا بيانات — **تعديل الملف يظهر في النظام فوراً**. الحارس `tests/Feature/DesignGuidePageTest.php` (٦ — 📌 كُسِرت حراساته الثلاثة وسقطت؛ واختبار إخفاء البند لم يسقط أولاً — الأدمن يأخذ ٤٠٣ على لوحة النظام — فصار بمستخدم `offices.settings`). وافقت المستخدمة على أقسامه التسعة كلها. سببه: كل موديول بطابعه (٦٢ شاشة بـ`<select>` وتسعة تعريفات ستايل منسوخة `$inp`/`$sel`/`$filterCls`…).
- **نفس الحالة = نفس القطعة في كل الموديولات** — التوحيد ليس شكلاً واحداً لكل شيء.
- **القوائم المنسدلة أربع قطع، كلٌّ لحالتها:** ١ عادية (قصيرة · اختيار واحد) · ٢ ببحث (طويلة: مقرات/عاملون/سيارات · بحث `ArabicText` في السيرفر) · ٣ متعدد — **قطعة واحدة** تعرض القصيرة (المحافظات) **٣ أعمدة على الكمبيوتر وعمودين على الموبايل** بلا سكرول، والطويلة (المقرات) قائمة ببحث والمختار **شارات بـ✕ تحت الزرّ** · ٤ أزرار ظاهرة (خياران أو ثلاثة). الزرّ ذهبيّ حين فيه اختيار. **لا بحث في كل القوائم.**
- **التبويبات أم الخطوات:** «ينفع المستخدم يبدأ من القسم التالت؟» نعم = تبويبات (عرض المقر · صفحة الوحدة) · لا = خطوات مرقّمة (فورم المقر). ⚠️ **إحصائيات المقر شكلها خطوات وهي أقسام مستقلة ← تتحوّل تبويبات.**
- **الأزرار:** ذهبي مصمت = الفعل الأساسي (**واحد في الصفحة**) · ذهبي بإطار = مهمّ غير أساسي · رمادي = إلغاء/ثانوي · أحمر = الحذف وحده وبمودال. أزرار الصف حبّات نصية بلون ثابت لكل فعل (أزرق تعديل · ذهبي نقل · رمادي إنهاء · أحمر حذف).
- ألوان الحالة ثابتة المعنى (أخضر تمّ · كهرماني تنبيه · أحمر خطر · أزرق معلومة) لا زينة. باقي الأقسام (رأس الصفحة · الحقول · الكروت · الجدول · التنبيهات) في الدليل.
- **الخطوة التالية:** بناء القطع Blade components تحت `resources/views/components/ui/` (`x-ui.select` · `x-ui.combobox` · …) بمتغيّرات CSS في مكان واحد ← تجربة على موديول واحد (المقرات) ← تحويل تدريجي ← اختبار يمنع `<select class="…">` يدوياً جديداً. **أي شاشة جديدة من الآن تتبع الدليل.** وتغيير الأدمن للطابع (طوابع جاهزة) فكرة مؤجَّلة اختيارية تُبنى فوق المتغيّرات.
- **نموذج مصوَّر قبل تنفيذ أي صفحة جديدة أو تغيير ظاهر** (الدليل يحدّد شكل القطع، والنموذج مكانها في الصفحة) — وعليه «اقتراحي» صريحاً لا بدائل.

### مبدأ «النموذج قبل الكود» (إلزامي — طلب المستخدمة 2026-11-24)
**لا يُكتب كودٌ يغيّر ما يراه المستخدم قبل الاتفاق على شكله.** القاعدة بحسب حجم التغيير:
| التغيير | ماذا أفعل |
|---|---|
| **أي تغيير ظاهر، كبيراً أو صغيراً** (صفحة · قسم · فورم · تقرير · عمود · زرّ · منسدلة · لون) | **أسأل أولاً: «تحبي نعمل نموذج قبل الكود؟»** — سطرٌ واحد قبل أي نموذج أو كود (تعديلها 2026-11-26: «تسأل الأول» — لا نموذج تلقائي حتى للصفحة الجديدة). «أيوه» ← نموذج عليه «اقتراحي» يُفتح لها فوراً، ولا كود قبل موافقتها · «ابدأ» ← تنفيذ مباشر |
| بلا أثر ظاهر (منطق · صلاحية · إصلاح عطل · اختبار · نصّ لغة بطلبها الحرفي) | أنفّذ مباشرةً |
- النموذج يتبع الدليل الموحّد، ويُبنى بـTailwind CDN أو برسم الشاشة الحقيقية ببيانات (انظر الذاكرة).
- ⚠️ **موافقتها على النموذج ليست موافقةً على غيره** — تغييرٌ ظاهر يطرأ أثناء التنفيذ ولم يكن في النموذج يرجع للقاعدة نفسها.

### ستايل الصفحات
```
max-w-4xl mx-auto p-6 space-y-6
```

### Header pattern (في كل صفحة)
```html
<div class="flex items-center justify-between gap-4">
  <div class="flex items-center gap-4">
    <!-- back button: w-8 h-8 rounded-lg border border-zinc-300 -->
    <h1 class="text-2xl font-semibold text-zinc-800 dark:text-zinc-100">...</h1>
  </div>
  <!-- action button: border border-[#c9a847] text-[#c9a847] hover:bg-[#c9a847]/10 -->
</div>
```

### Section header (داخل كل قسم)
```html
<div class="flex items-center gap-3 mb-5">
    <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
    <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">...</h3>
</div>
```

### Tabs pattern
```html
<div class="border-b border-zinc-200 dark:border-zinc-700">
    <nav class="flex gap-1">
        <button class="px-4 py-2.5 text-sm font-medium border-b-2 transition
            {{ active ? 'border-[#c9a847] text-[#c9a847]' : 'border-transparent text-zinc-500 ...' }}">
```

### Card read-only pattern (للـ Show page)
```html
<div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 shadow-sm p-5">
  <!-- section header -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
      <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">التسمية</p>
      <p class="text-sm text-zinc-800 dark:text-zinc-100">القيمة أو —</p>
    </div>
  </div>
</div>
```

### أحجام الخط في الشاشات الإدارية (2026-11-07)
`layouts/app/sidebar.blade.php`: `html { font-size: 17px; }` و**فئات `text-*` تعمل** (حتى 2026-11-07 كان معها `* { font-size: inherit; }` فيصير كل نصٍّ ١٧px — أُزيلت بقرار المستخدمة بعد صور قبل/بعد).
- **حدٌّ أدنى للصغير** في الـlayout نفسه (خارج طبقات Tailwind فيغلبها): `--text-xs: 0.8125rem` (≈١٤px) · `--text-sm: 0.9rem` (≈١٥px) · و`text-[10px]`/`text-[11px]` تُرفع إلى xs. بدونه نزلت رؤوس الأعمدة وأزرار الصفوف إلى ١٢.٧٥px.
- الأحجام `inline` القديمة (صفحتا الشئون المالية) باقية وسليمة.

### Input classes المستخدمة في Create
```php
$inp = 'w-full border border-zinc-300 dark:border-zinc-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-zinc-800 ...'
$lbl = 'block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1'
```

### Keepalive (إلزامي في كل صفحات الإدخال)
**كل صفحة يقضي فيها المستخدم وقتاً في كتابة بيانات** (create, edit, statistics, وأي صفحة إدخال جديدة) يجب أن تحتوي على هذا السطر قبل الـ `</div>` الأخير:
```html
{{-- keepalive: يجدد الـ snapshot والـ CSRF كل 10 دقائق --}}
<div x-data x-init="setInterval(() => $wire.$refresh(), 600000)" class="hidden"></div>
```
**السبب:** يمنع مشكلة "This page has expired" (419) التي تظهر بعد وقت طويل من الإدخال بدون إرسال request للسيرفر.

---

## جداول النظام: الفلاتر والترتيب وعدد الصفوف (بنية مشتركة) ✅

بنية واحدة تخدم أي شاشة جدول جديدة — لا تُكتب فلاتر ولا ترتيب من الصفر.

```
app/Support/TableSort.php                    ← تطبيق الترتيب بقائمة بيضاء (يقرأه FeedbackSort أيضاً)
app/Livewire/Concerns/WithTableSorting.php   ← $sortBy/$sortDir في الرابط + دورة الضغط
app/Livewire/Concerns/WithPerPage.php        ← عدد الصفوف في الرابط (١٥/٢٥/٥٠/١٠٠)
app/Livewire/Concerns/WithDateRange.php      ← فلتر فترة + اختصارات جاهزة + دالتا التطبيق
resources/views/components/filter-bar.blade.php       ← إطار الفلاتر + زر المسح + منتقي الصفوف
resources/views/components/filter-select|filter-input ← عناصر الفلتر بستايل موحّد
resources/views/components/period-shortcuts.blade.php ← أزرار الفترة
resources/views/livewire/partials/sortable-th.blade.php ← رأس عمود قابل للترتيب (مشترك)
```

**الاستعمال:** المكوّن يوفّر `sortableColumns()` (خريطة مفتاح الرابط ← عمود SQL) و`defaultOrder()`
و`resetFilters()` و`hasActiveFilters()`، والقالب:
```blade
<x-filter-bar :active="$this->hasActiveFilters()" :per-page-options="$this->perPageOptions()">…</x-filter-bar>
@include('livewire.partials.sortable-th', ['column' => 'name', 'label' => __('home.…')])
```

### ⚠️ قواعد لا تُكسر
- **اسم عمود الترتيب يأتي من الرابط** — لا يُمرَّر لـ`orderBy` إلا بعد خريطة `sortableColumns()`. المفتاح المجهول يسقط إلى **الترتيب الافتراضي للشاشة** لا إلى عمود عشوائي.
- **الترتيب الافتراضي ذو معنى تنظيمي** (المخازن: المستوى ثم المحافظة · الأصناف: القسم ثم ترتيب الصنف)، ولذلك **دورة الضغط ثلاثية**: تصاعدي ← تنازلي ← الافتراضي. بلا الحالة الثالثة يفقده المستخدم بضغطة ولا يستعيده إلا بمسح الرابط. مصدر ترتيب المخازن الواحد: `Warehouse::scopeApplyDefaultOrdering` (و`ordered()` = `withOrderingJoins()` + هي).
- **كل قيمة فلتر تصل من الرابط تُفحَص**: `ctype_digit` للمعرّفات، وقائمة بيضاء لأنواع الحركة، وعدد الصفوف يُحصر في `PER_PAGE_OPTIONS`. القيمة التالفة **تُهمَل ولا تُمرَّر** — تمريرها يُخرج شاشة فارغة بلا سبب ظاهر للمستخدم.
- **لعمود التاريخ دالتان لا واحدة، والخلط بينهما يخفي صفوفاً:**
  - `applyTimestampRange` للحظة مخزَّنة UTC (`warehouse_movements.created_at`) — طرفا اليوم يُحوَّلان من توقيت القاهرة عبر `LocalTime::dayStart/dayAfter`. **حركة الواحدة فجراً بالقاهرة محفوظة في اليوم السابق بـUTC**، وكانت تغيب عن فلتر يومها.
  - `applyDayRange` ليوم كتبه المستخدم (`received_at` · `transferred_at` المصبوبان `'date'`) — بلا تحويل توقيت.
  - وكلاهما **نطاق مفتوح على الأعلى** (`< اليوم التالي`) لا `whereDate` ولا `<=`: الدالة على العمود تمنع الفهرس، و`<=` تُسقط يوم النهاية حين يُخزَّن اليوم كـ`'... 00:00:00'` (يقع على sqlite في الاختبارات).
- **فئات Tailwind لا تُركَّب بالنص** (`lg:grid-cols-{{ $n }}`) — البناء لا يراها. الفئات صريحة في `match` داخل `filter-bar`. وأي تعديل يحتاج `npm run build`.

### ترتيب الأصناف: مصدر واحد
**`Item::statementOrder()`** (وscope `inStatementOrder()` لاستعلامٍ على الأصناف) = **ترتيب الدفتر الورقي**:
القسم (`order` ثم الاسم) ← `items.order` داخل القسم ← الاسم، والأصناف بلا قسم في الآخر.
⚠️ **هو الافتراضي في كل عرضٍ للأصناف** — شاشة الأصناف · الأرصدة (داخل كل مخزن) · تاب أرصدة البروفايل ·
منسدلات الفلترة والإدخال — لأن **البيان المطبوع يجب أن يطابق الدفتر**، والأبجدي وحده يزيح سطوره مع كل صنف
جديد. ومَن أراد الأبجدي يضغط رأس عمود «الصنف».
⚠️ الاستعلام يجب أن يضمّ `item_categories`، و`is_active` **يُؤهَّل بـ`items.`** بعد الضمّ (العمود موجود على
جدول الأقسام أيضاً، فيصير ملتبساً).

### الشاشات المطبَّق عليها (المخازن)
إدارة المخازن · الأصناف · الأرصدة · سجل الحركات · الوارد · النقل — كلها فلاترها في الرابط
(`?q=&wh=&category=&type=&from=&to=&sort=&dir=&per=`) فرابط «الرئيسي + المستديم» صار قابلاً للمشاركة.
الوارد والنقل يعدّان الأصناف بـ`withCount('items')` (لا تحميل البنود لعدّها) والعدد عمود قابل للترتيب.

**شاشة الأرصدة** فيها فوقها: القسم · الوحدة · «أكبر من صفر / صفر» · «تحت الحد الأدنى فقط» · وبحثٌ يشمل **رقم الصنف** (بـ`ArabicDigits` كشاشة الأصناف).
⚠️ **فلتر الحد الأدنى وشارته مشروطان بنوع مخزن الصف نفسه (`level=1`)** لا بالصنف مطلقاً: الحد الأدنى قيمة واحدة للصنف تُقاس على الرئيسي، فصفٌّ في فرعٍ تحت الحد ليس تنبيهاً. نفس القاعدة في الداشبورد وبروفايل المخزن — ثلاثة مواضع تقرأها فلا تُخالف بينها.

**وبروفايل المخزن** (`Manage\Show`) بتاباته الأربعة على النمط نفسه، وفيه ثلاث خصوصيات:
- **التاب نفسه في الرابط** (`?tab=`) ويُفحص في `mount()` لا في `setTab()` وحدها — الرابط لا يتجاوز قاعدة «الوارد للرئيسي فقط».
- **فلاتر موحّدة بين التابات** (`search`/`itemFilter`/`typeFilter`/`dateFrom`/`dateTo`) لا فلتر لكل تاب: تابٌ واحد معروض في كل لحظة، و`setTab()` يمسح الفلاتر والترتيب — سطر البحث في الأرصدة اسم صنف وفي النقل اسم مخزن، وإبقاؤه بين التابين يُخرج شاشة فارغة بلا سبب ظاهر. (اختصر ١١ خاصية إلى خمس.)
- ⚠️ **الصفحة مُرقِّم مسمّى لكل تاب** (`stockPage`…) والـtraits تنادي `resetPage()` بلا اسم — فالمكوّن يعيد تعريف `resetPage()` (بـalias `basePaginationReset`) ليوجّهها لمُرقِّم التاب المعروض. بدونه يُصفَّر مُرقِّم `page` الذي لا يستعمله أحد ويبقى المستخدم على صفحة ٣ من نتيجةٍ صارت صفحة واحدة.
- و`sortableColumns()`/`defaultOrder()` تتفرّعان بالتاب، فعمود ترتيبٍ من تابٍ آخر يصل من الرابط يسقط إلى الافتراضي.
- **فلاتر تاب الأرصدة**: القسم · الوحدة · «أكبر من صفر / صفر» · خانة «تحت الحد الأدنى فقط». ⚠️ الأخيرة **للمخزن الرئيسي وحده** (نفس قاعدة الشارة)، والفحص في الاستعلام لا في القالب فقط — الخانة تصل من الرابط (`?low=1`). ومنسدلتا القسم والوحدة **مقصورتان على أصناف هذا المخزن**: خيارٌ بلا صفوف خلفه يُوهم المستخدم أن الشاشة معطّلة لا أن الصنف غائب.

### مرفقات مستندات المخازن (2026-09-29)
الوارد والنقل والصرف: **حتى ٥ ملفات للمستند، واحدٌ على الأقل إجباري، وتُضاف بعد الحفظ** (قرار العميلة).
جدول `warehouse_attachments` (`document_type` مفتاح قصير `incoming|transfer|issue` لا اسم كلاس · `document_id`) — هجرة `2026_09_29_000001` نقلت العمودين القديمين وحذفتهما بعد مطابقة العدد (مُجرَّبة ذهاباً وإياباً).
```
WarehouseAttachment (MAX_PER_DOCUMENT · FILE_RULES · DOCUMENTS)   Models\Concerns\HasWarehouseAttachments
Livewire\Warehouses\Concerns\CollectsAttachments                  Livewire\Warehouses\DocumentAttachments (لوحة العرض والإضافة)
views: warehouses/partials/attachments-picker · warehouses/document-attachments
```
- ⚠️ **الاختيار يُضاف ولا يستبدل**: الحقل مربوط بـ`pickedFiles` وما يصل يُنقل إلى `attachments` — `wire:model` على ملفات متعددة يستبدل القائمة مع كل اختيار.
- ⚠️ **الملفات تُخزَّن داخل المعاملة** ومساراتها تُحذف إن تراجعت (`discardStoredAttachments`)، وحذف الملف عند حذف المرفق **بعد الاعتماد** (`DB::afterCommit`).
- **الإضافة اللاحقة لمن ينشئ النوع** (`warehouses.incoming|transfer|issue`) فوق `warehouses.attachments`، وعلى مخزنه — **النقل من المصدر وحده**. والحدّ يُعاد حسابه عند الحفظ وتحت قفل.
- ⚠️ **لا حذف لمرفق بعد الحفظ** — هو سند الحركة؛ الخطأ يُصحَّح بإضافة الصحيح.
- **شريط نسبة الرفع** في المنتقي (أحداث `livewire-upload-*` تصعد من الحقل إلى غلافه — **لا `x-data` على الحقل نفسه**) + رسالة فشل الرفع، و**زرّ الحفظ مقفول أثناء الرفع** (`wire:target="pickedFiles,save"`) — وإلا ضغطه المفتش قبل وصول الملفات فجاءه «المرفقات مطلوبة» وهو يراها مختارة.
- ⚠️ **حقل الملف لا يُزال من الصفحة أبداً** (القائمة فوقه والزرّ يُخفيان بـ`display:none` لا بـ`@if`، وبـ`wire:key` ثابت): Livewire يُطلق `livewire-upload-finish` من الحقل **بعد** إعادة الرسم، فحقلٌ استبدلته إعادة الرسم تخرج منه الإشارة مفصولةً فلا تصعد — **فيبقى الشريط يدور وزرّ الحفظ مقفولاً** (بلاغ المستخدمة 2026-09-29 من أول رفع). ولا `hidden` مع `inline-flex` على عنصرٍ واحد — الغالب ترتيب الـCSS.
- الحارس: `tests/Feature/Warehouses/MultipleAttachmentsTest.php` (١٣) — كُسِرت ١٤ حراسة وسقطت ١٣؛ الباقية (فحص الحدّ تحت القفل) طبقة احتياط للتزامن، التحقق يسبقها.

## هيكل الملفات المهم
```
app/
  Livewire/Offices/
    Index.php
    Create.php          ← create + edit (نفس component)
    Statistics.php
    Show.php            ✅
    StatTab/            ← 7 sub-components للإحصائيات
      TransactionsSales.php
      FormsAndFolders.php
      Requests.php            ← group_key: shaher_requests
      MonthlyFormsAndFolders.php
      RegistryRequests.php
      RegistryFormsAndFolders.php
      Law9Registrations.php       ← group_key: law9_registrations ✅
      Law27FormsAndFolders.php    ← group_key: law27_forms_folders ✅ مضاف

resources/views/livewire/offices/
    index.blade.php
    create.blade.php
    statistics.blade.php
    show.blade.php       ✅
    includes/
        create-step1.blade.php      ← بيانات أساسية + عمل + موقع + تشغيل
        create-step2.blade.php      ← خدمات + أجهزة + عدادات + أجهزة معطلة
        create-step3.blade.php      ← تقييم + نصوص حرة
        create-step4.blade.php      ← وسائط
        create-step5.blade.php      ← إحصائيات قديمة (معلّقة)
        show-tab-basic.blade.php    ← تاب البيانات الأساسية
        show-tab-services.blade.php ← تاب الخدمات والأجهزة
        show-tab-assessment.blade.php ← تاب التقييم
        show-tab-media.blade.php    ← تاب الوسائط
    stat-tab/
        transactions-sales.blade.php
        forms-and-folders.blade.php
        requests.blade.php
        registry-requests.blade.php
        registry-forms-and-folders.blade.php
        monthly-forms-and-folders.blade.php
        law9-registrations.blade.php        ✅
        law27-forms-and-folders.blade.php   ✅ مضاف
        claims.blade.php                    ← موجود لكن غير مفعّل
```

---

## المتبقي من Features

### 1. صفحة Show `/offices/{id}` ✅ **منجزة**
- 4 tabs: البيانات الأساسية / الخدمات والأجهزة / التقييم / الوسائط
- زر إحصائيات → `/offices/{id}/statistics`
- زر تعديل للمستخدمين ذوي صلاحية edit

### 2. تقرير PDF للمقر ← **قيد التطبيق**
- PDF شامل لبيانات مقر واحد (بيانات أساسية + خدمات + تقييم + ملخص إحصائيات)
- الحزمة المقررة: `barryvdh/laravel-dompdf`
- route مقترح: `GET /offices/{office}/pdf` → controller عادي (ليس Livewire)
- التحدي: دعم العربية RTL في dompdf (يحتاج unicode_enabled + DejaVu font)

### 3. Export (قائمة)
- صلاحية `offices.export` موجودة لكن بدون تنفيذ
- المطلوب: Excel من صفحة Index (بعد PDF)

### 4. لوحة التحكم — Dashboard ✅ **منجزة**
الحزمة: `spatie/laravel-activitylog` (v4.12.3 — PHP لا يدعم v5). جدول `activity_log`.
المكوّن: `App\Livewire\Dashboard` + `resources/views/livewire/dashboard.blade.php`. Chart.js من CDN في `partials/head`.

**المكوّنات المنفّذة:**
- **KPI Cards**: إجمالي المقرات، المحافظات، المستخدمين، مقرات جديدة هذا الشهر
- **تنبيه**: مقرات لم تُزر منذ +6 أشهر (`visited_at`) + زر لقائمة المقرات بفلتر `needs_visit`
- **3 مخططات**: المحافظات (عمودي، كل المحافظات، tooltip بإحصائيات كل محافظة) / النوع (دائري) / الحالة الإنشائية (أفقي)
- **6 بطاقات إحصائية** بترتيب صفحة الإحصائيات: transactions, shaher_requests, law9_registrations, law27_registrations, registry_requests, forms_folders. كل بطاقة: آخر سنتين + نسبة تغيير. `forms_folders` بطاقة مفصّلة (بيع النماذج/الحوافظ منفصلين، من 2026 — حد أدنى `$statGroupMinYear`)
- **المتصلون الآن**: من جدول `sessions` (آخر 10 دقائق)
- **سجل النشاط**: إنشاء/تعديل/حذف/عرض مقر + دخول/خروج. `wire:poll.300s` (تحديث كل 5 دقائق). فلتر + بحث. pagination بـ `WithoutUrlPagination` + إزالة `scrollIntoViewJsSnippet` من pagination view. أداة حذف السجلات القديمة (super-admin، 3 أيام→شهر)

**النطاق حسب المستوى** (انظر "نظام المستويات الهرمي" أعلاه):
- super-admin: كل شيء | مشرف (level≥2): فريق محافظاته | مفتش: نشاطه + نفسه في المتصلين
- تسجيل العرض: `Show::mount()` يسجّل `event=viewed`؛ الدخول/الخروج: `AppServiceProvider` يضبط `event=login/logout`

### 5. تشكيل المكتب (موديول الموظفين)
- صفحة مستقلة `/offices/{id}/formation`
- جدول منفصل (مثل `office_employees`) — بيانات تتبع المقر، **ليسوا مستخدمين** ولا أدوار/مستويات لهم
- لا تزال في مرحلة التخطيط

---

## بوابة رأي المواطن (Citizen Feedback) ✅ **منجزة (جهة المواطن)**
بوابة عامة **بدون تسجيل دخول** تحت `/feedback`. (الجذر `/` كان يوجّه لها، وصار يوجّه لـ`/login` منذ 2026-10-04.) الموظفون يدخلون عبر `/login` مباشرة (لا رابط دخول في البوابة).

### الشاشات
- `feedback.landing` (blade) — **ثلاثة كروت**: **تقييم الخدمة** / **تقديم اقتراح** / **تقييم المنصات الرقمية** + **شريط إرشادي للشكاوى الرسمية** (منظومة الشكاوى الموحدة بمجلس الوزراء: 16528 · واتساب · shakwa.eg — لا منظومة شكاوى داخلية).
- `Feedback\Rating` (`/feedback/rating`) و `Feedback\Suggestion` (`/feedback/suggestion`) — مكوّنات Livewire عامة، **كشف تدريجي على صفحة واحدة**: قسم الهوية والمقر أولاً، وبمجرد اختيار المقر تظهر البنود (شرط: التحقق قبل استيفاء البنود). موبايل-أولاً (خط الإدخال 16px لمنع zoom iOS).
- **التقييم:** مدة الانتظار (4) + 6 محاور نجوم (السادس اختياري) + تقييم عام + ملاحظات. **المقترحات:** 5 مجالات × عناوين multi-select (chips) + "اقتراح آخر" حر (كتالوج في `Suggestion::DOMAINS`).

### البنية (layout + partials مشتركة)
- Layout عام موحّد: `resources/views/components/layouts/feedback.blade.php` — يخدم الـ landing (`<x-layouts.feedback>`) والمكوّنات (`#[Layout('components.layouts.feedback')]`). يحوي design tokens + topbar + footer + theme toggle + `digitsOnly()` (تنقية الأرقام: عربي→إنجليزي + إزالة الحروف). `body{overflow-x:hidden}`.
- Partials تحت `resources/views/livewire/feedback/includes/`: `form-styles` (ستايل الفورم بمتغيّر `--accent`؛ كل شاشة تحدد لونها)، `identity-fields` (الهوية والمقر — **الرقم القومي/الهاتف `wire:model.live` + `oninput="digitsOnly"`**؛ ⚠️ لا تضع `x-data` على input فيه `wire:model` — يكسر التفاعلية)، `star-row`.

### بوابة «تقييم المنصات الرقمية» ✅ **المرحلة الأولى (2026-09-14)**
طلب العميل: فورم **ثالث مستقل** بجانب التقييم والمقترح. `Feedback\DigitalPlatforms` (`/feedback/digital`) بلون أزرق (`--digital`)، والأسئلة **القسم الثاني من استمارة الوزارة الورقية** (`documentation/11.jpeg` و`22.jpeg`) **بصياغتها العامية كما هي** (قرار المستخدمة).
- **المصدر الواحد `FeedbackDigitalRating`**: `QUESTIONS` (النوع · النص · الاختيارات) و`SHOWN_WHEN` (ترجمة عمود «انتقل إلى») و`visibleQuestions()`. المكوّن يعرض ويتحقق ويحفظ **ما يظهر وحده**، والنتائج لاحقاً تحسب مقاماتها من الدالة نفسها.
- **الأنواع**: الأكواد الرقمية (١،٢) = `radio` · الحروف (A،B) = `checkbox` (q209 · q212) · مربعات الترميز = نص حر **اختياري** (q204 · q210) · q205 مقياس ٠–١٠. **q201 وحده إجباري دائماً**، وكل اختيار أو درجة **إجباري حين يظهر**.
- **المفاتيح أرقام الأسئلة** (`q201`…) في الأعمدة والكود — مطابقة الورقة ودليل الترميز فورية، وأسئلة القسم الثالث (٣٠١…) تمشي على النظام نفسه.
- ⚠️ **NULL = «لم يُسأل» لا «لا»** — كل عمود بعد q201 nullable. نسبة «قابلتهم مشاكل» تُحسب على مَن سُئل (الحاجزين) وحده.
- ⚠️ **السؤال المخفي يُحفظ NULL مهما بقي في حالة الفورم** — مَن اختار «حجزت» وأجاب ثم رجع لـ«بدون حجز» اختفت الأسئلة من الشاشة لا من الخصائص.
- ⚠️ **ظهور السؤال يتطلب ظهور ما يعتمد عليه** (السلسلة كاملة) — إجابة q211 باقية من مسار تُرك لا تُظهر q212.
- ⚠️ **الصفر درجة صحيحة في q205** — لا فحص «فارغ» بالقيمة الحقيقية (`$value ?`)، وإلا حُفظ الصفر NULL.
- **الاختيار المتعدد** في `feedback_digital_choices` (رأي × سؤال × اختيار): العدّ بـGROUP BY واحد على المحرّكين، وسؤال متعدد جديد = صفوف لا هجرة.
- **الحماية نفسها** بنوع ثالث `FeedbackGate::TYPE_DIGITAL` (قفل ٧ أيام منفصل عن التقييم والمقترح). ⚠️ **`FeedbackGate::modelFor()` يرمي استثناءً للنوع المجهول** — الكود القديم `suggestion ? … : Rating` كان سيفحص تكرار المنصات على جدول التقييمات صامتاً.
- **روابط الفورمين الآخرين** في شاشتي الشكر والحجب: `otherForms()` في الـtrait (حلّت محلّ `otherFormUrl/otherFormLabel`) + القالب `includes/other-forms-alt`.
- أنماط `.pills` (radio) و`.chips` (checkbox) **انتقلت إلى `form-styles` المشترك** — كانت في قالبي التقييم والمقترح.
- **معلّق على العميل**: «انتقل إلى ٣٠١» = الإرسال حالياً، والقسم الثالث يُضاف لـ`QUESTIONS`/`SHOWN_WHEN` حين يصل · تكرار q207 مع «مدة الانتظار» في فورم التقييم · اختيار B في q212 (اسم التطبيق مكرّر من ٢٠٢ — ربما نسخ خاطئ في الورقة).
- **المرحلة الثانية ✅** (النتائج) — انظر «نتائج تقييم المنصات الرقمية» في موديول النتائج. البوابة نفسها **لا تحتاج `npm run build`** (قالبها بلا Vite)، أما شاشات النتائج فتحتاجه.

### كروت البوابة الجديدة — طلب العميل 2026-11-23 (8 كروت في 4 مجموعات)
قيّم تجربتك (التقييم · الخدمات الإلكترونية) · شارك بأفكارك (اقتراح وداخله «فكرة لتطوير الخدمات» بلا مقر · أصحاب الهمم) · قبل زيارة المقر (المستندات المطلوبة) · بلّغ واشكر (الإبلاغ عن مشكلة · الإبلاغ عن سلوك غير لائق · شكر موظف). «تقييم المنصات الرقمية» صار «تقييم الخدمات الإلكترونية» و«اكتب تقييمك»/«اكتب مقترحك» (منشور `7247b69`؛ علامة الرجوع `before-feedback-cards`). **نموذج الـ8 كروت اعتمده العميل (2026-11-24) وطُبِّق**: ٤ أعمدة والمجموعة تأخذ أعمدةً بعدد كروتها (`--n` = عدد كروتها الظاهرة — يُحدَّث مع كل كارت جديد)، وكروت مضغوطة وتفصيل بخط رفيع (Cairo 300). تحت ٩٠٠px المجموعات تحت بعضها والكروت ثلث الصف، وتحت ٨٢٠ عمود واحد. المجموعة بلا كروت لا تظهر.
- **الرسائل النصية جدولٌ واحد `feedback_messages` بعمود `type`** (هجرة `2026_11_24_000001`)، وتعريف كل نوع في **`FeedbackMessage::TYPES`** (الهوية · المقر · اسم الموظف · النصوص · اللون · `access` · `icon`) — نوعٌ جديد إعدادٌ لا جدول ولا فورم. الفورم `Feedback\Message` (`/feedback/{messageType}` · `feedback.message`)، والنتائج `FeedbackResults\Messages` (`/feedback-results/messages/{messageType}`) فوق `MessagesQuery`، وبندٌ في القائمة لكل نوعٍ يفتحه المستخدم (`FeedbackAccess::viewableMessageTypes`).
- ⚠️ **`FeedbackGate::queryFor` يقصر فحص التكرار على النوع** (`ofType`) — الأنواع في جدولٍ واحد، فبلا ذلك يُحجب مَن شكر عن كتابة احتياجاته في المقر نفسه (مُختبَر بالكسر منذ وصل النوع الثاني).
- ⚠️ `messageType` **`#[Locked]`** في المكوّنين، و`access` = `super-admin` للبلاغات (قرار العميل: السوبر أدمن وحده يطّلع عليها).
- **شكر موظف ✅ (الجزء ٢)**: الهوية والمقر واسم الموظف ونص الرسالة إلزامية، والنتائج بـ`feedback.view` ونطاق المحافظات.
- **التصدير لكل الأنواع من الشاشة نفسها** (طلب المستخدمة: «يخلص بالمرة»): `FeedbackMessagesExport` (أعمدته من تعريف النوع: الهوية حين تكون اختيارية · الموظف حين يُطلب) + `FeedbackMessagesPdfController` (`feedback-results.messages.pdf`). ⚠️ **حارسان في الاثنين: `feedback.export` و`canViewMessages` للنوع** — وإلا صدّر صاحبُ التصدير بلاغاتٍ مقصورة على السوبر أدمن (والشاشة تُعيد تعريف `canExport()`).
- الحارسان `tests/Feature/Feedback/MessagesTest.php` (١٥) و`tests/Feature/FeedbackResults/MessagesResultsTest.php` (١١) — 📌 كُسِرت حراساتهما السبعة عشر وسقطت (وحارس النوع في تصدير الشاشة لم يسقط أولاً فأُضيف اختبار «سحب الصلاحية والشاشة مفتوحة»).
- **البحث في منسدلتي المحافظة والمقر** (طلب المستخدمة 2026-11-24، بشكل منسدلات «تقرير بحث متقدم»: تُفتح فتجد سطر الكتابة فوق الخيارات): فلاتر شاشات النتائج كلها (`includes/search-select` — المحافظة والمقر) وفورمات المواطن كلها (المقر وحده؛ المحافظة قائمة عادية). ⚠️ **المقر بعد المحافظة دائماً** (قرار المستخدمة: أسماء المقرات تتكرر بين المحافظات). ⚠️ **البحث في السيرفر بـ`ArabicText`** (`officeSearch`/`governorateSearch`) لا في Alpine كمنسدلة التقرير المتقدم، و**المختار يبقى في القائمة ولو لم يطابق**. والاختيار يمسح بحث منسدلته. `governorates()`/`offices()`/`updatedGovernorateId()` انتقلت من الفورمات الأربعة إلى `InteractsWithFeedbackGate` (كانت منسوخة). ⚠️ لوحة المنسدلة الإدارية `style="display:none"` لا `x-cloak` (لا قاعدة له في بناء الواجهة الإدارية). الحارس `tests/Feature/Feedback/OfficeSearchTest.php` (٧) — 📌 كُسِرت حراساته العشرة وسقطت (وحارس ربط سطر البحث بالقالب لم يسقط أولاً فقُوّي).
- **أصحاب الهمم ✅ (الجزء ٣، 2026-11-24)**: النوع `needs` (الهوية والمقر إلزاميان، بلا خانة موظف) و**`access` = `super-admin`** (اقتراحٌ طُبِّق لأن المستخدمة لم تحدّد: النص قد يكشف إعاقة صاحبه مع هويته) — تغييره إعدادٌ واحد. الحارس `tests/Feature/Feedback/NeedsMessagesTest.php` (٦) — 📌 كُسِرت حراساته الخمسة وسقطت (وحارس فلتر المرفوضات لم يسقط أولاً — الاسم في القائمة الجانبية — فصار يفحص الخيار نفسه). ونصّ بحث الشاشة يتبع النوع (بلا «اسم الموظف» حيث لا موظف).
- **فكرة لتطوير الخدمات ✅ (الجزء ٤، 2026-11-26)**: النوع `idea` على جدول الرسائل **بلا مقر** (`'office' => false` · `FeedbackMessage::needsOffice()`)، والهوية إلزامية، و`access` = `super-admin` (لا محافظة يُقصر عليها غيره). **اختيارٌ داخل «تقديم اقتراح» لا كارتٌ مستقل** (قرار المستخدمة بعد نموذج)، و**«تقديم اقتراح» ثلاث خطوات** (طلبها بعد التنفيذ الأول، بلا اختيارٍ مسبق — كان «لمقر» مختاراً فيكمل صاحب الفكرة العامة بلا انتباه): ١ **نوع الاقتراح** كارتان وحدهما (`includes/suggestion-kind` بـ`$kind = ''`) ← ٢ البيانات (والمقر للنوع الأول) ← ٣ العناوين أو الفكرة. «اقتراح لمقر» = `chooseOffice()` في الصفحة نفسها (`?kind=office` في الرابط، و`kindChosen()` تقارن بـ'office' حرفياً)، و«فكرة» = صفحة `feedback.message/idea`، وفي الخطوتين التاليتين سطر «تغيير نوع الاقتراح» يرجع للأولى. ⚠️ **الوصول بزرّ الانتقال بين الفورمات (`resume=1`) يتخطّى خطوة النوع** — معه محافظة ومقر. وسطر كارت الاقتراح في الرئيسية صار يذكر الفكرة العامة.
  - ⚠️ **الحماية بلا مقر**: `requiresOffice()`/`gateOfficeId()` في `InteractsWithFeedbackGate` — `duplicateMatch(?int $officeId)` يقفل على الصفوف بلا مقر (فكرة واحدة في الأسبوع) وسقف الـIP بمفتاح «0». **والحجب يظهر من فتح الصفحة** (`mount` يفحص بلا تسجيل رفض).
  - ⚠️ **مقرٌّ يصل من المتصفح لا يُحفظ** (`persist` يُصفّره للنوع بلا مقر)، و**`?gov=`/`?office=` لا يُطبَّقان على شاشته ولا الـPDF** (`showsOfficeFilters()` في `filterSet()` والكنترولر) — كان رابطٌ منسوخ يُفرغها. وExcel والـPDF والجدول بلا عمودي المحافظة والمقر.
  - و`.stage2 > .sec:first-child` صار بهامشٍ علوي — عنوان المرحلة الثانية كان يلتصق بآخر خانة على الموبايل (في الفورمات كلها).
  - الحارس `tests/Feature/Feedback/IdeaMessagesTest.php` (٩) — 📌 كُسِرت حراساته الثمانية وسقطت، وحراس الخطوات الخمسة (الخطوة الأولى · القيمة الغريبة · تخطّي الانتقال · رابط التغيير · `chooseOffice`) وسقطت. وتاسعٌ (`whereNull` في `duplicateMatch`) لم يسقط: Laravel يجعل `where(col, null)` نفسها `IS NULL`، فهو توضيحٌ لا حارس، والسلوك مغطّى باختبار القفل.
- **الإبلاغ عن مشكلة ✅ (الجزء ٥، 2026-11-26)**: النوع `problem` (الهوية والمقر إلزاميان، بلا خانة موظف، اللون `--problem` برتقالي في كتل الطابع الأربع) و**`access` = `super-admin`** (قرار العميل). كارتٌ أول مجموعة «بلّغ واشكر» (`--n:2`) — ⚠️ الصف الثاني نصفه فارغ على الكمبيوتر حتى يصل كارتا السلوك والمستندات. بلا رقم متابعة (مؤجَّل للتحديث القادم) **وبلا سطر 16528** (ينتظر العميل — يُضاف في قالب الرسالة). الحارس `tests/Feature/Feedback/ProblemMessagesTest.php` (٦) — 📌 كُسِرت حراساته الخمسة وسقطت.
- **الإبلاغ عن سلوك غير لائق ✅ (الجزء ٦، 2026-11-26)**: النوع `behavior` — المقر إلزامي، الهوية واسم الموظف اختياريان، `access` = `super-admin`، اللون `--danger`، والمجموعة `--n:3`. **`'confidential' => true`** (`FeedbackMessage::isConfidential`):
  - ⚠️ **لا IP ولا متصفح ولا بصمة جهاز مع البلاغ ولا مع رفضه** — `confidential()`/`gateDeviceToken()` في `InteractsWithFeedbackGate` (البصمة فارغة للحفظ والفحص والرفض)، و`Message::persist` يُصفّر الـIP والمتصفح، و`FeedbackGate::logRejection` يُصفّرها **مستقلاً عن المكوّن** (طبقة ثانية: سجلّ المرفوضات كان طريقاً إلى جهاز المُبلِّغ). وتفاصيل الشاشة سطر «بلاغ سرّي» بدل الـIP.
  - ⚠️ **فالمجهول بلا قفل أسبوع** (لا مفتاح يُقفل به) — يبقى عليه سقف الخط اليومي للمقر (`RateLimiter` في الذاكرة المؤقتة، لا مع البلاغ). والمُعرَّف يُقفل برقمه وهاتفه.
  - الحارس `tests/Feature/Feedback/BehaviorMessagesTest.php` (٧) — 📌 كُسِرت حراساته التسعة وسقطت.
- **قسم «رسائل المواطنين» في لوحة النتائج ✅ (2026-11-26، بنموذجٍ مصوَّر وافقت عليه)**: خانةٌ لكل نوع يفتحه المستخدم بعدده في فلاتر اللوحة، والخانة رابطٌ لشاشته بالفلاتر نفسها — والبلاغات أولاً (`DashboardReport::MESSAGES_ORDER`؛ نوعٌ جديد غير مرتَّب يُلحق آخراً لا يختفي). المصدر `DashboardReport::messagesSummary()` (الشاشة والـPDF وورقة ملخص الـExcel).
  - ⚠️ **الأنواع من `FeedbackAccess::viewableMessageTypes`** — صاحب العرض يرى «شكر الموظفين» وحده بأرقام محافظته، والبلاغات للسوبر أدمن، **في الملفّين أيضاً**.
  - ⚠️ **الفلاتر كما تطبّقها شاشة النوع** (`MessagesQuery::filtersFor`): بلا محافظة ولا مقر لأفكار التطوير («للجمهورية كلها» تحت رقمها) · وبلا فلتر هوية للأنواع ذات الهوية الإلزامية (وإلا صار «مجهول» صفراً). فالرقم هو ما يجده حين يفتح الشاشة.
  - لون النقطة من `FeedbackMessage::COLOR_HEX` (متغيّرات البوابة لا تصل الشاشات الإدارية) — ⚠️ يُحدَّث مع ألوان `layouts/feedback`.
  - الحارس `tests/Feature/FeedbackResults/DashboardMessagesTest.php` (٥) — 📌 كُسِرت حراساته السبعة وسقطت.
- **المستندات المطلوبة — الجزء ١: شاشة الإدخال ✅ (2026-11-29، بنموذجٍ وافقت عليه، لم تُنشر)**: «المستندات المطلوبة للمعاملات» في إدارة النظام (كان اسمها «معاملات البوابة» فغيّرته المستخدمة) (`portal-transactions.*` · `App\Livewire\PortalTransactions\{Index,Create}` · **سوبر أدمن وحده** — الراوت و`guard()` في كل إجراء) فوق جدول `portal_transactions` (هجرة `2026_11_29_000001`). المعاملة **نصٌّ حرّ كما في ملف العميل** (قرار المستخدمة): الاسم · المستندات · «خلي بالك» · **الفروع جملةٌ لا اختيارات** («كافة فروع التوثيق») + «الخدمة» اختيارية + رقم الملف (ترتيب العرض، `ordered()` بلا رقم آخراً) + `is_visible` (مسودّة تُنشر حين تكتمل — `scopeVisible`). البيانات تُكتب من الشاشة متى وصلت، فلا ينتظر الكود الملف. **والمعاملات السبع الأولى** في `PortalTransactionsSeeder` (`db:seed --class=PortalTransactionsSeeder --force`) — ⚠️ لا يعمل إن كان في الجدول صفّ، فلا يمحو ما عُدِّل من الشاشة. سطر «الرسوم: تُدرج بعد التحقق…» في ٠٣ · ٠٥ · ٠٦ **لم يُدخَل** (ليس من الخانات الأربع، وصيغته ملاحظة داخلية). **فرق رخصة القيادة نصٌّ في المستندات** لا حالات. الحارس `tests/Feature/PortalTransactionsTest.php` (١٠) — 📌 كُسِرت حراساته الثمانية وسقطت (وحارس البحث المطبَّع لم يسقط أولاً — الكلمة كانت مطبَّعة سلفاً — فصار البحث بهمزة). **التالي**: صفحة المواطن والكارت (أزرق، قائمة ببحث ← كارت التفاصيل).
- **المستندات المطلوبة — الجزء ٢: صفحة المواطن ✅ (2026-11-29، بالنموذج نفسه، لم تُنشر)**: `Feedback\Documents` (`feedback.documents` · `/feedback/documents`) صفحة قراءة **بلا هوية ولا حماية ولا حفظ**، بأزرق «معلومة» (`--info`). ⚠️ **ألوان البوابة على دليل التصميم** (قرار المستخدمة بنموذج): ألوان الحالة لمعناها وحده — أحمر السلوك · برتقالي المشكلة · أخضر الشكر · **أزرق المستندات (`--info`)**، و«تقييم الخدمات الإلكترونية» صار **نيليّاً** (`--digital` = `#5058b8`) لا أزرق زينة: منسدلة ببحثٍ في السيرفر (`ArabicText`، والمختارة تبقى) ← كارت (الاسم · الخدمة · المستندات · «خلي بالك» صندوق كهرماني يغيب حين يفرغ · الفروع)، والنص `white-space:pre-line` بسطوره كما كُتب. المعاملة في الرابط (`?t=`) — ⚠️ **من `visible()` وحدها** فالمسودّة لا تُفتح برقمها، والرقم `ctype_digit`. **كارت «قبل زيارة المقر» في الرئيسية يظهر حين توجد معاملة ظاهرة** (`--n:1`، قبل «بلّغ واشكر» فيملأ الصف الثاني ٤ أعمدة). الحارس `tests/Feature/Feedback/DocumentsPageTest.php` (٥) — 📌 كُسِرت حراساته السبعة وسقطت (البحث المطبَّع لم يسقط أولاً فصار بهمزة).
- **المتبقّي بالترتيب**: التقارير. ⚠️ **لا يُعرض 16528 (قرار المستخدمة 2026-11-29)**: لا سطر في فورم المشكلة، وشريط الشكاوى الرسمية في الرئيسية يبقى مُخفى (`show_complaints_bar = false`). رقم متابعة الشكوى مؤجَّل للتحديث القادم (قرار العميل).

### الجداول والموديلات
`feedback_ratings` · `feedback_suggestions` · `suggestion_domains` · `suggestion_topics` · `feedback_suggestion_topic` (pivot) · `feedback_rejected_attempts`. FK للمقر/المحافظة `nullOnDelete` (حفظ التاريخ). `SuggestionCatalogSeeder` يزرع 5 مجالات/20 عنوان من `Suggestion::DOMAINS` (idempotent، في DatabaseSeeder).

### بوابة الحماية (Anti-abuse)
- `config/feedback.php`: `window_days=7` · `ip_max_per_minute=10` · **`ip_max_per_day_per_office=30`** · **`ip_cluster_alert=10`** · `rejected_retention_days=30`.
- `App\Services\FeedbackGate`: `duplicateRetryDate` (يفحص **الرقم القومي أو الهاتف أو بصمة الجهاز** + المقر خلال المدة — لكل نوع منفصل) · `ipThrottled`/`hitIp` (RateLimiter نافذة 60ث، صمّام ضد البوت فقط) · **`officeIpCapExceeded`/`hitOfficeIpCap`** (نافذة يوم لكل IP+مقر) · `logRejection`.
- Trait `App\Livewire\Feedback\Concerns\InteractsWithFeedbackGate`: honeypot (حقل `website` مخفي visually-hidden) · `evaluateGate()` فحص تفاعلي (يحجب قبل البنود؛ **يسجّل duplicate_window مرة واحدة عند دخول الحجب فقط** لا مع كل re-check) · `submit()` (honeypot→validate→IP دقيقة→**سقف IP اليومي للمقر**→تكرار→حفظ في transaction) · `identityAttributes()` (أعمدة الهوية + البصمة، مشتركة بين الفورمين) · `formatArabicDate` · الانتقال بين الفورمين (تحت).
- **سبب مطابقة رفض التكرار** (2026-09-15، هجرة `2026_09_15_000003` بملء للصفوف القائمة): `FeedbackGate::duplicateMatch()` يرجع مع تاريخ السماح `matched_by` (المفاتيح التي طابقت) و`matched_id`/`matched_at` (الرأي السابق)، وتُحفظ على صفّ الرفض وتُعرض في الشاشة برابط لشاشة النوع مفلترة بالمقر. ⚠️ **الهوية على صفّ الرفض هي المكتوبة في المحاولة لا هوية الرأي السابق** — بلاغ من السيرفر: رفضٌ برقم وهاتف لا رأي لهما، والمطابقة كانت ببصمة الجهاز مع رأي بهوية أخرى.
- ⚠️ **الوصول بزرّ الانتقال (`resume=1`) لا يُسجَّل رفضاً** (`evaluateGate(logRejection: false)`) ويبقى الحجب — كانت كل ضغطة «قدّم اقتراحاً أيضاً» بعد الإرسال تُسجَّل محاولة. الحارس `tests/Feature/Feedback/RejectionMatchTest.php` (٤، كُسِرت حراساته الأربعة وسقطت).
- المكوّن يوفّر `feedbackType()`/`persist()`؛ Suggestion يربط العناوين بـ `topics()->sync`. `showRating`/`showTopics` = `office_id && !gateBlocked`.
- ⚠️ المشروع يستخدم **CarbonImmutable** — أي دالة ترجع تاريخ استخدم `CarbonInterface`.

### الهوية الاختيارية وبصمة الجهاز ✅ (2026-09-14)
**الاسم والرقم القومي والهاتف اختيارية** (قرار المستخدمة: مواطنون يريدون إخفاء هويتهم). ومنع التكرار انتقل من «مَن أنت» إلى «أي جهاز هذا»، والاستخدام **من هاتف المواطن الشخصي** لا جهاز مشترك:
- **بصمة الجهاز** `App\Support\FeedbackDevice`: رمز عشوائي (32 hex) في كوكي `feedback_device` **مشفَّر** بمفتاح التطبيق، عمره سنة، ويُحفظ في عمود `device_token`. الحجب نفسه **٧ أيام لكل مقر ولكل نوع** — عمر الكوكي ليس مدة الحجب.
- ⚠️ **البصمة تُقرأ من الطلب في كل مرة ولا تُحفظ في خاصية عامة** — خصائص Livewire تمرّ بالمتصفح فتُزوَّر.
- ⚠️ **البصمة تُكتب على كل صف، المُعرَّف والمجهول معاً** — وإلا صار مَن أرسل باسمه اليوم يعيد الإرسال مجهولاً غداً من الهاتف نفسه.
- ⚠️ **`duplicateRetryDate` بلا أي مفتاح ترجع null فوراً** — مجموعة `where` فارغة تطابق **كل** الصفوف، فيصير أول تقييم للمقر حاجزاً للجميع.
- **السقف اليومي للـIP لكل مقر** (٣٠): السور حين تُمسح الكوكيز أو يُفتح متصفح آخر. حدّ خشن لا قفل — شركات المحمول تجمع آلاف المشتركين على IP واحد (CGNAT)، ولذلك الرقم مرتفع. ⚠️ **يسري على المُعرَّف أيضاً**: الهاتف غير موثَّق، واستثناء المُعرَّف كان يفتح الباب لمن يكتب هاتفاً مختلَقاً في كل مرة. يُحتسب الإرسال **الناجح** وحده، وتجاوزه سبب رفض `ip_daily_cap`.
- **الحدود بصراحة:** متصفح آخر أو مسح الكوكيز أو التصفّح المتخفّي = بصمة جديدة. القفل يمنع **التكرار العادي** لا **التلاعب المصمَّم** (والقفل القديم بالرقم القومي كان يُتخطّى بتغيير خانة — الرقم غير موثَّق). التحقق الحقيقي الوحيد **OTP بالـSMS** مع تخزين بصمة HMAC للهاتف لا الرقم نفسه — **مؤجَّل** حتى تظهر حالة تلاعب فعلية (تكلفة رسائل + عزوف).
- ⚠️ **لو صارت البوابة على جهاز مشترك** (تابلت على الشباك) فقفل البصمة **يحجب المواطن التالي** — يلزم حينها إعادة التفكير (نافذة بالساعات أو تعطيل البصمة لذلك الجهاز).
- **«مجهول» = بلا رقم قومي وبلا هاتف** — الاسم وحده لا يُعرّف. التعريف الواحد في `App\Models\Concerns\HasFeedbackIdentity` (`scopeAnonymous`/`scopeIdentified`/`isAnonymous()`)، ويقرؤه الفلتر ومؤشر اللوحة وشارة الصف معاً.
- هجرة `2026_09_14_000001`: الأعمدة الثلاثة `nullable` + `device_token` وفهرس `['device_token','office_id']` على الجدولين + `device_token` على المرفوضات. جُرِّبت ذهاباً وإياباً على sqlite (الـ`down` يملأ NULL بفراغ قبل إرجاع NOT NULL).

### سلامة المدخلات (لا تُضعِفها)
الفورمان **عامان بلا auth**، فأي قيمة جاية من العميل غير موثوقة حتى لو الواجهة مابتسمحش بيها:
- `office_id` يُتحقق منه بـ **`App\Rules\PublicFeedbackOffice`** (وليس `exists:offices,id`) — يمنع تعليق رأي مواطن على مقر من نوع غير عام عبر طلب متلاعَب فيه. `scopePublicFeedback` وحده يخصّ **العرض** فقط.
- `governorate_id` **يُشتق من المقر** عبر `officeGovernorateId()` في الـ trait — لا يُحفظ كما أرسله العميل (وإلا فسد تجميع النتائج حسب المحافظة لاحقاً). **المقر هو مصدر الحقيقة.**
- فهارس `['national_id','office_id']` · `['phone','office_id']` · `['device_token','office_id']` على جدولي التقييم/المقترحات: `duplicateRetryDate` يبحث بالمفاتيح الموجودة `OR` والاستعلام يتنفّذ أثناء الكتابة (`wire:model.live`) ومع اختيار المقر.
- الرقم القومي والهاتف يدخلان مفاتيح الفحص التفاعلي **مكتملين فقط** (`completeNationalId`/`completePhone`) — نصف رقم يطابق بالمصادفة رقماً آخر.

### الإظهار حسب النوع
فلاج **`is_public` على `office_types`** (مش على المقر) — قابل للتعديل من شاشة إدارة الأنواع (checkbox + شارة "عام" + فلتر). الفورمان يعرضان مقرات الأنواع العامة فقط عبر `Office::scopePublicFeedback` (whereHas officeType is_public)، والمحافظات بلا مقرات عامة تُخفى. فلتر "الظهور للمواطن": toggle في شاشة المقرات (`public_only`)، select في شاشة الأنواع.

### الانتقال بين الفورمين بنفس البيانات
بعد الإرسال الناجح أو شاشة الرفض، زر «قيّم/قدّم اقتراح أيضاً» ينقل الهوية عبر الـ **session** ورابط `?resume=1`. `mount()→resumeFromCarry()` يقرأ الـ session **فقط عند resume=1** (لا تعبئة تلقائية عند الفتح اليدوي = آمن للأجهزة المشتركة)، يمسحها بعد قراءة واحدة، ويشغّل `evaluateGate()`.

### التنظيف التلقائي
أمر `feedback:prune-rejected` (مجدول يومياً 03:30 في `routes/console.php`) يحذف `feedback_rejected_attempts` الأقدم من `rejected_retention_days`.
⚠️ الجدولة تحتاج `schedule:run` في cron السيرفر — **أُضيف بالفعل** (2026-07-30):
`* * * * * cd /var/www/rern-offices && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`
نسخة احتياطية من الـ crontab السابق في `/root/crontab-backup-2026-07-30.txt`. أي `Schedule::command` جديد يشتغل تلقائياً من الآن.

### الاختبارات (Pest)
`php artisan test` — **١٠٩ اختبار، كلها ناجحة**. تشغيل اختبارات البوابة وحدها: `php artisan test tests/Feature/Feedback`.
- `tests/Feature/Feedback/FeedbackGateTest.php` — منع التكرار (بالرقم القومي/الهاتف، انتهاء المدة، لكل مقر ولكل نوع)، تسجيل الرفض مرة واحدة، honeypot، حد الـ IP، `is_public`، نقل الهوية بـ `resume=1`.
- `tests/Feature/Feedback/FeedbackValidationTest.php` — الرقم القومي بحالات رفضه الستة، صيغة الهاتف، سلامة المقر/المحافظة، أمر التنظيف.
- `tests/Feature/Feedback/DigitalPlatformsTest.php` (٢٧) — الكروت الثلاثة · المسارات الستة لـ`visibleQuestions` · حفظ المسارين · **عدم حفظ مسار تُرك** · إلزام الظاهر وحده · النص الاختياري · **الصفر درجة** · القوائم البيضاء · المقر العام · القفل (نفس الجهاز · **منفصل بين الأنواع** · المحذوف) · **النوع المجهول استثناء** · روابط الفورمين الآخرين · نقل الهوية. 📌 كُسِرت حراساته الثلاثة عشر عمداً وتأكّد سقوطها.
- `tests/Feature/Feedback/AnonymousFeedbackTest.php` (١٨) — الإرسال بلا هوية · **صفحتا الفورم تُصدران كوكي البصمة مع التحميل** (الباقي يحقن الكوكي فلا يكشف غيابه) · قفل البصمة (نفس الجهاز/جهاز آخر/انتهاء المدة/**مُعرَّف ثم مجهول**) · **حارس المفاتيح الفارغة** · الكوكي التالف · السقف اليومي (ولكل مقر، **وعلى المُعرَّف بهاتف مختلَق**) · فلتر الهوية وقائمته البيضاء · المجهول داخل المتوسطات ونسبته · مؤشرات التدقيق وحارسها. 📌 كُسِرت حراساته التسعة عمداً وتأكّد سقوطها.
- factories في `database/factories/` لـ Governorate / OfficeType / Office / FeedbackRating / FeedbackSuggestion (state `->public()` لنوع ظاهر للمواطن). الموديلات المستخدَمة في الاختبارات تحتاج `HasFactory`.
- **الاختبارات تعمل على sqlite في الذاكرة** (`phpunit.xml`) — لا تلمس قاعدة البيانات الحقيقية أبداً. لا تشغّلها على السيرفر.
- ⚠️ **عند تعديل منطق البوابة شغّل الاختبارات قبل الـ push** — هي الحارس الوحيد لمنطق منع التكرار.

### المتبقّي
- **قناة وصول المواطن للبوابة** — غير موجودة. المقترح: `?office={id}` يعبّي المحافظة والمقر تلقائياً + QR لكل مقر يُطبع ويُعلَّق على الشباك. بدونها البوابة منشورة لكن لا أحد يعرف كيف يصلها.
- شاشة المقترحات تقرأ المجالات من الـ const (المفاتيح مطابقة للكتالوج المزروع) — تُحوَّل لـ DB مع شاشة إدارة الكتالوج.

**⚠️ النشر:** موديول البوابة يحتاج `git pull` + `migrate --force` (جداول + is_public) + `config:cache` (مفاتيح feedback) + `route:cache` (توجيه الجذر) + `view:cache`.

---

## موديول نتائج رأي المواطن (الإدارة) ✅ **منجز**
فرع مستقل في السايدبار اسمه **«رأي المواطن»** (`config/branches.php` → مفتاح `feedback`). الشاشات تحت `App\Livewire\FeedbackResults\` وقوالبها في `resources/views/livewire/feedback-results/`.

```php
feedback-results.dashboard     → /feedback-results              (Dashboard)
feedback-results.ratings       → /feedback-results/ratings      (Ratings)
feedback-results.suggestions   → /feedback-results/suggestions  (Suggestions)
feedback-results.rejected      → /feedback-results/rejected     (RejectedAttempts)
```
كلها خلف `middleware('role_or_permission:super-admin|feedback.view')` + فحص ثانٍ في `mount()`.
⚠️ **لا تخلط** `feedback.*` (البوابة العامة بلا auth) مع `feedback-results.*` (الشاشات الإدارية) — أنماط الفرع تطابق الثانية فقط.

### الصلاحيات والنطاق ✅
أربع صلاحيات (`App\Support\FeedbackResults\FeedbackAccess` — المصدر الواحد، وهجرتا `2026_08_20_100000` و`100001`):

| الصلاحية | تفتح | الحارس |
|---|---|---|
| `feedback.view` | اللوحة + التقييمات + المقترحات | `mount()` + middleware الراوت |
| `feedback.export` | Excel + تقارير PDF الثلاثة | `guardExport()` + `guardPdf()` |
| `feedback.delete` | الحذف الجماعي والسلة والاسترجاع | `applyBulk()` |
| `feedback.rejected` | شاشة المحاولات المرفوضة + بطاقتها في اللوحة | `mount()` + `DashboardReport::rejectedSummary()` |

- ⚠️ **`feedback.rejected` مستقلة عن `feedback.view`** (قرار المستخدمة): الشاشة **أمنية لا تقريرية** (سبب الرفض · الـIP · بصمة المتصفح)، فمَن يتابع رضا المواطنين لا يلزمه سجل محاولات البوابة.
- **حارس بطاقة المرفوضات في `DashboardReport` لا في القالب** — اللوحة تُطبع وتُصدَّر من نفس الدالة، فإخفاء البطاقة من الشاشة وحدها كان يُخرج الأرقام في الملف.
- middleware الراوتات مصفاة خشنة (`super-admin|feedback.view|feedback.rejected`) والحارس الفعلي في `mount()` لكل شاشة — لأن المرفوضات تُفتح بصلاحيتها وحدها. ومعها `entries` ثانٍ في الفرع يهبط بصاحبها على شاشتها مباشرة بدل ٤٠٣ على اللوحة.
- كل إجراء داخل شاشة المرفوضات يشترط `feedback.rejected` **فوق** صلاحيته (`canDelete()`/`guardExport()` مُعاد تعريفهما في المكوّن).

- **النطاق محافظة** كالمقرات تماماً (نفس pivot `governorate_user`): صاحب `feedback.view` يرى بيانات محافظاته وحدها، وsuper-admin يرى الكل. التنفيذ في **`FeedbackScope::apply()` وحده** — يمرّ منه كل استعلام (شاشة · تصدير · حذف جماعي)، فلا تُكرَّر الفلترة في مكان آخر.
- ⚠️ **`FeedbackAccess::governorateIds()` ترجع `null` لبلا حدّ و`[]` لبلا رؤية** — الخلط بين المعنيين يفتح كل البيانات لمن لا محافظة له.
- ⚠️ **`feedback_rejected_attempts` بلا عمود محافظة** — النطاق يمرّ عبر علاقة المقر، وصفوفه **بلا مقر** (honeypot/rate_limit قبل اختيار مقر) لا تنتمي لمحافظة فيراها super-admin وحده.
- **قوائم الفلتر مقيَّدة بالنطاق أيضاً** (`governorateOptions`/`officeOptions`) — الأرقام كانت ستُفلتر على أي حال، لكن القائمة نفسها كانت ستسرّب أسماء مقرات محافظة أخرى لمن يعدّل `?gov=` في الرابط.
- ⚠️ **السلة لمن يملك الحذف**: `showTrashed` مربوطة بالـURL، فالقراءة تمرّ بـ`viewingTrash()` لا بالخاصية مباشرة (وكذلك `?trashed=1` في كنترولرات الـPDF).
- **بيانات المواطن تُعرض كاملة** لمن له `feedback.view` (قرار المستخدمة 2026-08-20) — والقفل الافتراضي يبقى على **الملف** المصدَّر لا الشاشة.
- `PermissionGroups::GOVERNORATE_BRANCHES` صارت **قائمة** (المقرات + رأي المواطن) — فدور بـ`feedback.view` وحدها يُظهر منتقي المحافظات في فورم المستخدم. بدونه يُحفظ المستخدم بلا محافظة فيجد الشاشة فارغة أبداً.
- ⚠️ **الأدوار تُنشأ من شاشة الأدوار لا من هجرة** — الهجرة تزرع الصلاحيات الثلاث وتمنحها لـ`super-admin`/`admin` فقط.

### طبقة الاستعلام المشتركة (`app/Support/FeedbackResults/`)
الشاشة مكوّن Livewire والتصدير كنترولر خارجه، ولو بنى كلٌّ منهما استعلامه لخرج الملف بأرقام تخالف الشاشة. فالاستعلام يُبنى مرة واحدة هنا ويقرأه الاثنان:

| الكلاس | الدور |
|---|---|
| `FeedbackFilterSet` | الفلاتر (محافظة/مقر/فترة) ككائن + `apply()` + `describe()` + `fromRequest()` |
| `FeedbackScope` | نطاق رؤية المستخدم — **نقطة التوسيع الوحيدة** للأدوار غير super-admin |
| `RatingsQuery` / `SuggestionsQuery` / `RejectedAttemptsQuery` | استعلام كل شاشة (فلتر + بحث + سلة) + ثابت `SORTABLE` |
| `FeedbackSort` | ترتيب بقائمة بيضاء إلزامية |
| `DashboardReport` | حسابات اللوحة كلها — الشاشة والتقرير يقرآن منه معاً |

- `WithFeedbackFilters` صار يفوّض لـ `FeedbackFilterSet` عبر `filterSet()`؛ الواجهة القديمة (`applyFilters`/`applyDateRange`/`parsedDate`) باقية كما هي.
- `bulkQuery()` في كل شاشة = استدعاء لكلاس الاستعلام — **مصدر واحد لما يُعرض ويُحذف ويُصدَّر**.
- ⚠️ فلترة المحافظات كلها في `FeedbackScope::apply()` وحده (يستدعيه كل كلاس استعلام) — أي توسيع مستقبلي يُكتب **هناك**، وإلا صار الملف المصدَّر يتجاوز نطاق الرؤية.
- جدول `feedback_rejected_attempts` **ليس فيه `governorate_id`** — `RejectedAttemptsQuery` يمرّر لـ `FeedbackFilterSet::apply()` closure يفلتر عبر علاقة المقر.
- القالب المشترك `includes/filters.blade.php` (ومعه اختصارات فترة: هذا الشهر / آخر ٣ شهور / هذه السنة).
- ⚠️ **`applyDateRange()` لا تستخدم `whereDate`** — `DATE(created_at) >= ?` يطبّق دالة على العمود فيمنع MySQL من استخدام الفهرس (تأكّد بـ EXPLAIN: `type=ALL` قبل، `type=range` بعد). النطاق مفتوح على الأعلى (`< اليوم التالي`) ليدخل يوم النهاية كاملاً. الداشبورد تستدعي نفس الدالة لجدول المرفوضات حتى لا يتفرّع المنطق. فهرس `created_at` على الجداول الثلاثة في هجرة `2026_08_02_120000`.
- التاريخ قادم من الـ URL فيُمرَّر على `parsedDate()` — قيمة تالفة تُهمَل ولا تُسقط الصفحة.

### الترتيب
`Concerns\WithFeedbackSorting` + القالب المشترك `livewire.partials.sortable-th` (انتقل من `includes/` ليخدم جداول المخازن معه). المكوّن يوفّر `sortableColumns()` من ثابت `SORTABLE` على كلاس الاستعلام، والتنفيذ في `FeedbackSort::apply()` (وهو نفسه يفوّض لـ`App\Support\TableSort`؛ يبقى فيه ما يخصّ الموديول: السقوط إلى `created_at` والاتجاه الافتراضي تنازلي).
⚠️ اسم العمود يأتي من الـ URL (الشاشة **ورابط الـ PDF** على السواء) — **لا يُمرَّر لـ `orderBy` إلا بعد التحقق من القائمة البيضاء**، وإلا صار حقن SQL عبر الرابط. مغطّى باختبارين.

### البحث
البحث في التقييمات يشمل الاسم و**نص الملاحظة**، وفي المقترحات الاسم و**الاقتراح الحر وعناوين الكتالوج** — كلها عبر `ArabicText` (تطبيع الألف/الياء/التاء المربوطة). الرقم القومي والهاتف بحث نصي مباشر.

### الهوية الاختيارية في النتائج (2026-09-14)
- **الآراء المجهولة داخلة في كل المتوسطات والترتيب** (قرار المستخدمة) **مع تمييزها**: شارة «مجهول» في الصف (`includes/citizen-cell`) · فلتر «الهوية» (الكل/معرَّف/مجهول) في الفلاتر المشتركة · عمود «الهوية» في Excel دائماً (ليس بيانات شخصية) · «مجهول» مكان سطر الرقم والهاتف في الـPDF **بلا عمود جديد** (عرض جدول التقييمات مقيس).
- فلتر الهوية جزء من **`FeedbackFilterSet`** (`?identity=`، قائمة بيضاء `IDENTITIES`) فيصل للشاشة والتصدير والـPDF واللوحة معاً. **يُطبَّق على الموديلين ذوي `HasFeedbackIdentity` وحدهما** — شاشة المرفوضات تخفيه (`showsIdentityFilter() = false`).
- ⚠️ **مفتاح اللوحة `identityShare` لا `identity`** — المكوّن فيه خاصية عامة `$identity` (الفلتر)، وLivewire يمرّر الخصائص العامة للقالب فتطغى على مفتاح بنفس الاسم (٥٠٠ على اللوحة).
- **اللوحة**: بطاقة «الآراء المجهولة» (النسبة مع عدّها) · و**«مؤشرات التدقيق»** (`DashboardReport::ipClusters`): خطوط IP جاء منها لمقر واحد `ip_cluster_alert` رأياً فأكثر، مع **عدد الأجهزة المختلفة** وأول/آخر إرسال. أجهزة ≈ عدد الآراء بأوقات متقاربة = مسح كوكيز متكرر. التلاعب لا يُمنع — **ينكشف**.
- ⚠️ **مؤشرات التدقيق خلف `feedback.rejected`** (الـIP بيانات أمنية) **والحارس في `DashboardReport` لا في القالب** — نفس نمط ملخص المرفوضات، لأن اللوحة تُصدَّر من الدالة نفسها.

### تقرير «آراء المواطنين» ✅ (2026-11-19، منشور `840a72b`)
`FeedbackResults\Opinions` (`feedback-results.opinions` · `/feedback-results/opinions`) + PDF `opinions.pdf` + Excel — طلب المستخدمة: **التقييمات والمقترحات في جدولٍ واحد** بالمواطن والمقر والمحافظة والرأي المكتوب (ملاحظة التقييم · «اكتب اقتراحك»)، **كل الصفوف حتى بلا نص** («لم يكتب شيئاً»، والمقترح بعناوينه المختارة)، بفلاتر الموديول نفسها (فترة · محافظة · مقر · هوية) + **النوع** (`?type=` قائمة بيضاء) + بحث. **بلا آراء المنصات الرقمية** (قرارها). قراءة وتصدير فقط — الحذف والسلة في الشاشتين الأصليتين.
- **`OpinionsQuery` اتحادٌ (`unionAll`) من `RatingsQuery`/`SuggestionsQuery` نفسيهما** — النطاق والفلاتر والبحث والسلة هناك. وأسماء المقر والمحافظة تُضمّ **خارج الاتحاد**: الضمّ داخله يجعل أعمدة الفلاتر غير المؤهَّلة ملتبسة.
- ⚠️ **الصفّ خام لا موديل**: `created_at` نصٌّ يحوّله `OpinionsQuery::hydrate()` (بدونه ٥٠٠ في `LocalTime`)، و«مجهول» من `OpinionsQuery::isAnonymous()`.
- بيانات المواطن في الملفّين **بخانة التصدير** كباقي الموديول. الحارس `OpinionsReportTest.php` (٩) — 📌 كُسِرت حراساته الخمسة وسقطت (القائمة البيضاء للنوع لم تسقط أولاً — النوع المجهول يعرض الكل أصلاً — فأُضيف حارس عنوان الـPDF).

### نتائج تقييم المنصات الرقمية ✅ (2026-09-14)
شاشتان تحت الفرع نفسه بصلاحياته نفسها (`feedback.view` · `export` · `delete`) ونطاق المحافظات نفسه — **بلا صلاحية جديدة**:
- **`DigitalRatings`** (`/feedback-results/digital`): قائمة بنمط التقييمات + فلتر **المسار** (حجز/بدون حجز، قائمة بيضاء `DigitalRatingsQuery::PATHS`) + بحث في النصين الحرّين (q204 · q210) بـ`ArabicText` + حذف جماعي وسلة. **صف التفاصيل يعرض الأسئلة التي سُئلها المواطن وحدها** (`askedQuestions()`) بنصّها كما رآه. **Excel وحده** — ثلاثة عشر عمود إجابة لا تدخل صفحة مطبوعة.
- **`DigitalSummary`** (`/feedback-results/digital/summary`) — **صفحة مستقلة** (قرار المستخدمة) لا قسم في اللوحة: مؤشرات · المحاور بترتيب الاستمارة · درجة المنصة (متوسط + توزيع ٠–١٠ + مقارنة المنصتين) · النصوص الحرة **قراءة وبحث فقط** (قرار المستخدمة: بلا تصنيف) · الاتجاه الشهري لنسبة الحجز · **مقارنة المقرات بنسبة الحجز** (قرار المستخدمة) بزرّ الأعلى/الأقل أولاً (`?order=` قائمة بيضاء). Excel بأوراق + PDF.
- **الحسابات كلها في `DigitalReport`** — الشاشة والملفّان يقرؤون منه.
- ⚠️ **مقام كل نسبة = مَن سُئل السؤال** عبر `FeedbackDigitalRating::scopeAsked()` **المشتقّ من `SHOWN_WHEN`** لا مكتوباً يدوياً في تقرير. «٥٪ قابلتهم مشاكل» من ألف رأي هي «٢٥٪» من مئتي حاجز. **وكل نسبة معروضة بمقامها** («من ١٢٠ ممن سُئلوا»).
- ⚠️ **الاختيار المتعدد مجموع نسبه قد يتجاوز ١٠٠٪** — مكتوب بجانبه في الشاشة والملفّين.
- ⚠️ **الصفر درجة** — المتوسط على `whereNotNull` لا على «أكبر من صفر».
- ⚠️ **ترتيب المقرات على النسبة الدقيقة** ثم عدد الآراء، والمقرات دون `min_ratings_for_ranking` **بعد المرتَّبة** في الاتجاهين.
- **ورقة «التوزيعات» في Excel طويلة لا عريضة** (سؤال · إجابة · عدد · مقام · نسبة) — الشكل الصالح لجدول محوري. وملف الآراء **خلية ما لم يُسأل فارغة** لا «—».
- **اللوحة الرئيسية**: كرت مختصر (عدد · نسبة الحجز · متوسط الدرجة) يودّي للملخص (`DashboardReport::digitalHeadline()`)، و**نسبة المجهول ومؤشرات التدقيق صارت تشمل آراء المنصات** — في الشاشة والـPDF والـExcel معاً.
- `DashboardReport::monthExpression()` صارت `public static` يقرؤها `DigitalReport`.
- 📌 **طبقتا احتياط لا يسقط اختبارٌ بحذفهما** (مُثبَت بالكسر): تتبّع سلسلة الشروط في `scopeAsked` (كل شرط حالي يذكر سلسلته صراحةً — هي لأسئلة القسم الثالث) · قصر عدّ الاختيارات على مَن سُئل (الاختيارات لا تُحفظ لسؤال مخفي أصلاً).
- ⚠️ **مفتاح `fr_ip` كان مكرَّراً في `home.php`** (أضفتُ نسخة ثانية في دفعة الهوية فغيّرت «عنوان الجهاز» في الشاشات القديمة) — مؤشرات التدقيق صارت `fr_ip_line`. **افحص التكرار بعد أي إضافة مفاتيح.**

### قواعد حسابية لا تُكسر
- **المحور السادس (ذوو الإعاقة) `nullable`** — المتوسط يُحسب على المجيبين فقط. في SQL نعتمد أن `AVG`/`COUNT` يتجاهلان NULL؛ وعلى مستوى الصف `FeedbackRating::criteriaAverage()`. احتسابه صفراً يبوّظ الرقم.
- **حد أدنى للعينة قبل ترتيب المقرات**: `config('feedback.min_ratings_for_ranking')` (افتراضي ٥). المقرات الأقل تُعرض في مجموعة «عينة غير كافية» **خارج الترتيب** — مقر بتقييم واحد بخمس نجوم ليس أفضل مقر.
- **التقييم العام ومتوسط المحاور رقمان مختلفان** — يُعرضان معاً، لا يُستبدل أحدهما بالآخر.
- **أولويات المقترحات** تُحسب من جدول الربط `feedback_suggestion_topic` مقيَّداً بـ subquery على المقترحات المفلترة (لا تحميل كامل للصفوف).
- **الاتجاه الشهري** (`monthlyTrend`) يجيب على «هل يتحسّن؟» وهو ما لا تقوله لقطة الفترة الواحدة. بلا فلتر فترة يقتصر على آخر ١٢ شهراً. ⚠️ تجميع الشهر يختلف بين المحرّكين — `monthExpression()` يختار `DATE_FORMAT` لـ MySQL و`strftime` لـ sqlite (الاختبارات)، فلا تكتب أياً منهما مباشرة.
- **ترتيب المحافظات** يستخدم نفس حدّ العينة، لكنه يعرض الجميع ويُعلِّم ناقصي العينة بدل استبعادهم (عدد المحافظات محدود فالإخفاء يضرّ).

### الحذف الجماعي وسلة المحذوفات
`Concerns\WithBulkDelete` + القوالب `includes/bulk-bar` · `bulk-th` · `bulk-td` · `trash-toggle`. نمط بريد إلكتروني: checkbox لكل صف، checkbox في الرأس يحدد الصفحة (بحالة وسيطة)، وشريط إجراءات يظهر عند أول تحديد.
- المكوّن يوفّر ثلاث دوال: `bulkModel()` · `bulkQuery()` · `bulkSubject()`. **`bulkQuery()` هو نفسه استعلام `render()`** — مصدر واحد لما يُعرض ولما يُحذف.
- ⚠️ **الحذف يمرّ دائماً عبر `bulkQuery()`** حتى مع التحديد اليدوي (`whereIn` فوقه) — معرّف يُدسّ من العميل خارج نطاق الفلتر/الصلاحية لا يُمسّ. مغطّى باختبار.
- ⚠️ **`FeedbackRating` و`FeedbackSuggestion` بـ`SoftDeletes`** (أول استخدام له في المشروع). `FeedbackGate::duplicateRetryDate` يقرأ بـ**`withTrashed()`** — بدونها يصير حذف رأي عبثي إذناً لصاحبه بإعادة إرساله فوراً. مغطّى باختبار، **لا تُزلها**.
- الصفوف المحذوفة خارج المتوسطات والإحصائيات تلقائياً (الـ global scope).
- **`feedback_rejected_attempts` بلا سلة** — حذفه نهائي مباشر (يُنظَّف تلقائياً أصلاً ولا علاقة له بمنع التكرار). `restore`/`forceDelete` عليه يرجع 403.
- **«حدّد كل الـN المطابقة للفلتر»** يظهر عند تحديد الصفحة كاملة ووجود صفوف خلفها — استعلام واحد لا تحميل معرّفات.
- ⚠️ **التحديد يُمسح عند أي تغيّر في الصفحة** عبر `updatedPaginators()`، والفلاتر/البحث كلها تمرّ بـ`resetPage()` فتغطّيها النقطة نفسها. بدونه يُحذف صف خرج من الشاشة.
- **التأكيد بالمودال المشترك `livewire.partials.delete-modal`** (نفس مودال حذف المقرات) لا بـ`wire:confirm`. المكوّن يوفّر `showDelete`/`deletingLabel`/`deletingWarning`/`deletingPrompt` + `deleteRow()`. النص يتغيّر بقابلية التراجع: الحذف للسلة بلا تنبيه أحمر، والنهائي (وحذف المرفوضات) بتنبيه «لا يمكن التراجع». **الاسترجاع بلا تأكيد** — فعل غير مدمّر.
- ⚠️ `deleteRow()` يتجاهل النداء لو `showDelete === false` — حتى لا يُنفَّذ إجراء مؤجَّل بطلب مستقل.
- القالب المشترك صار يقبل `$deletingPrompt` اختيارياً (يسقط للنص الافتراضي لو غائب/فارغ) — لا يؤثر على مستدعييه القدامى.
- سجل مساءلة: `activity('feedback')` بحدث `bulk_delete`/`bulk_restore`/`bulk_force_delete` وخصائص فيها العدد والفلتر. **بلا subject** حتى لا يظهر في سجلّي داشبورد المقرات وإدارة النظام (كلاهما يفلتر على `subject_type`).

### التصدير (PDF / Excel) ✅
`Concerns\WithFeedbackExport` + القالب `includes/export-bar.blade.php` (زر Excel + زر PDF + خانة «تضمين بيانات المواطن»). المكوّن يوفّر `exportBaseName()` · `excelExport()` · `pdfRouteName()`.

**القاعدة الحاكمة: الملف يخرج من نفس استعلام الشاشة** (`bulkQuery()` / `DashboardReport`) — بنفس الفلتر والبحث والترتيب وحالة السلة. ملف بأرقام تخالف الشاشة أسوأ من غياب التصدير.

- **Excel** يُبنى ويُنزَّل من المكوّن مباشرة (`Excel::download`). **PDF** يُفتح في تبويب جديد عبر كنترولر، والفلاتر تنتقل في الـ **query string** لا في الـ session (بخلاف تقارير المقرات/السيارات) — لأن فلاتر الموديول مربوطة بالـ URL أصلاً، فرابط التقرير صار قابلاً للمشاركة والحفظ.
- ⚠️ **بيانات المواطن (الاسم/الرقم القومي/الهاتف) مقفولة افتراضياً** (`exportPersonal = false`). قرار عرضها كاملة على الشاشة كان عن الشاشة داخل النظام؛ الملف يخرج منه. اللوحة تجميعية بالكامل فلا خانة فيها (`exportHasPersonalData() = false`).
- ⚠️ **حارس `feedback.export` داخل إجراء التصدير وداخل كنترولر الـ PDF** — التصدير يصل في طلب مستقل عن `mount`، والرابط قد يُفتح منسوخاً. التقرير المطبوع **تصدير لا عرض**: ملف يخرج من النظام، فيُفحص بـ`export` لا بـ`view`.
- **سجل مساءلة**: `activity('feedback')` بحدث `export` وخصائص فيها الصيغة والفلتر و**هل خرجت بيانات شخصية**. بلا subject (نفس سبب الحذف الجماعي).
- **سقف ٢٠٠٠ صف للتقرير المطبوع** (`RendersFeedbackPdf::MAX_ROWS`) مع تنبيه في رأس الصفحة — mpdf يبني الشجرة كلها في الذاكرة. مَن يريد الكل يستخدم Excel.
- الترتيب يُطبَّق **في المكوّن/الكنترولر لا في كلاس التصدير** — `FromQuery` يقطّع بـ`skip/take`، وبلا ترتيب ثابت يتكرّر صف ويسقط آخر.
- ملف المقترحات **ورقتان**: صف لكل مقترح (العناوين مجمّعة في خلية)، وورقة «العناوين تفصيلاً» بصف لكل (مقترح × عنوان) — الشكل الوحيد الصالح لجدول محوري.
- ملف اللوحة **ورقة لكل قسم**، وترتيب المقرات فيه **كامل** لا أعلى/أدنى خمسة (`DashboardReport::officesTable()`) — الشاشة تختصر لضيق المساحة، والملف لا يحتمل الاختصار.
- الرسوم في PDF **جداول وأشرطة** لا مخططات: mpdf لا يشغّل JS.
- ⚠️ **ثلاث مِزالق في شريط النسبة، كلها تُخرج عموداً يبدو فارغاً** (وقعت فيها الثلاث تباعاً — التفاصيل في `print/includes/feedback-bar.blade.php`):
  1. **الـ `div` الفارغ ذو `background-color` لا يرسمه mpdf أصلاً** → الشريط مبنيّ على **خلايا جدول**.
  2. **الجدول المتداخل داخل خلية لا تُحسب نسبته المئوية** → المستطيل يخرج بعرض `0.000` (قياساً في أوامر الرسم). لذلك العرض **مطلق بالمليمتر** (بارامتر `width`، ٤٥مم في التقرير)، وخليّة بعرض صفر تُحذف لا تُرسم.
  3. **لون الشريط `inline` لا بـ`class`** → قاعدة تخطيط الصفوف `.rt tbody tr:nth-child(even) td` مُحدِّد **نَسَبي** فتطال خلايا الجدول المتداخل، وأولويتها أعلى من `.bar-on`، فتصبغ الشريط بلون التخطيط: **يظهر صفاً ويختفي صفاً بالتناوب**. (CSS قياسية لا خصوصية mpdf — تقع في المتصفح أيضاً.)
- ⚠️ **اختبار الرسم يقيس أبعاد المستطيل المرسوم ولونه، لا مجرّد وجود اللون** (`PrintBarTest.php`، ويشمل حالة الصف المخطَّط). ثلاثة فخاخ أعطت «نجاحاً» كاذباً: فحص وجود اللون بينما العرض صفر · فحص **التقرير كاملاً** بينما رؤوس الجداول تستخدم نفس الذهبي (لذلك بيئة الاختبار **بلا `<thead>`**) · بيئة اختبار **بلا تخطيط صفوف** فلا تبلغ المِزلقة الثالثة.
- 📌 **القاعدة المستخلصة: أي اختبار انحدار اكسِر الكود عمداً وتأكّد أنه يسقط قبل اعتماده.** الفخاخ الثلاثة مرّت في اختبارات «ناجحة»، والمستخدمة هي التي اكتشفت العطل في كل مرة.
- **رأس العمود يشرح نفسه بلا حاشية** — هذه قاعدة تقرير لا تفضيل تسمية:
  - مسمّيات العدّ صريحة: «عدد الآراء» / «عدد المقترحات» / «عدد المحاولات» — لا «العدد» المجرّد، فالمعدود يختلف من جدول لآخر.
  - عمودا الشريط اسمهما «المتوسط بيانياً» / «النسبة بيانياً» لأنهما **لا يحملان معلومة جديدة** — هما رقم العمود المجاور مرسوماً (مصطلحا «المستوى»/«الحصة» أربكا القارئ).
  - عمود كفاية العينة يحمل الرقم المرجعي في رأسه: «كفاية العينة (٥ فأكثر)» — الحد من `config('feedback.min_ratings_for_ranking')`، ولا يُكتفى بذكره في الحاشية.
  - ⚠️ **mpdf يوزّع أعمدة الجدول حسب المحتوى ويتجاهل نِسَب `width` المعلَنة.** خلية المحور تحوي رقماً واحداً فيضيّقها لأضيق حد، فرأسها ينكسر سطرين فوق عرض نصّي معيّن (بلغ ٦٤.٩pt = ٤ أسطر بالعناوين الكاملة). **مقيسٌ أن كلاً مما يلي لا يمنعه**: توسيع العمود (٥٪/٥.٥٪/٦٪) · تصغير خط الرأس (٧.٥/٧pt) · تقليل الهوامش (٥مم) · `table-layout:fixed` · `keep_table_proportions` · `white-space:nowrap` · فرض عرض بالمليمتر على محتوى الخلية · حذف عمود بيانات المواطن.
  - **الحل: اسم مختصر مقيس** في `FeedbackRating::CRITERIA_SHORT` (السرعة · التعامل · الدور · النظافة · الوضوح · التيسير) و«التقييم العام» → «العام»، **مع بيان أسفل الجدول** بالعناوين الكاملة. ⚠️ الحدّ **عرض نصّي لا عدد حروف**: «التيسير» (٧) يسع بينما «الموظف» (٦) يكسر (ظ+ف عريضتان) — ولذلك «التعامل». **أي تعديل على هذه الكلمات يُقاس، لا يُقدَّر.**
  - ⚠️ **لا تقصّ عنواناً عربياً بـ`mb_substr` لتضييق عمود** — القصّ يقع وسط الكلمة بلا علامة قطع («سرعة إنجاز ا»).
  - ⚠️ **مجموع نِسَب `<th>` = ١٠٠٪ بالضبط** في كل تفريعة (مع/بلا بيانات المواطن) — الناقص يوزّعه mpdf عشوائياً.
  - الحارس: `RatingsPdfLayoutTest.php` **يبني الـPDF فعلاً ويقيس ارتفاع صف الرؤوس** (سطر واحد ≈ ١٨.٥pt، سطران ≈ ٢٨.٧pt). فحص الـHTML وحده لا يكشف الانكسار — الانكسار يقع في التخطيط لا في النص.
- المرفوضات **Excel فقط** — قيمتها تشغيلية لا تقريرية.

```
app/Exports/  FeedbackRatingsExport · FeedbackSuggestionsExport (+Sheet +TopicsSheet)
              FeedbackRejectedExport · FeedbackDashboardExport (+Sheet) · FormatsFeedbackSheet
app/Http/Controllers/  FeedbackDashboardPdfController · FeedbackRatingsPdfController
                       FeedbackSuggestionsPdfController · Concerns\RendersFeedbackPdf
resources/views/print/ feedback-dashboard-pdf · feedback-ratings-pdf · feedback-suggestions-pdf
                       includes/feedback-styles · includes/feedback-header
```
الراوتات داخل مجموعة `feedback-results.` نفسها: `dashboard.pdf` (`/feedback-results/pdf`) · `ratings.pdf` · `suggestions.pdf`.

### على دليل التصميم (2026-11-26، بنموذجٍ وافقت عليه)
- **«الهوية» أزرار ظاهرة** (ثلاثة خيارات = قطعة ٤) كـ«النوع» و«المسار» · **منسدلتا المحافظة والمقر ذهبيتان حين فيهما اختيار** (`search-select`) · **Excel وPDF ذهبي بإطار** · «النوع» في المرفوضات بتسمية فوقه و«كل الأنواع».
- **الجدول الفاضي** (`includes/empty-row` في الشاشات الست): «لا نتائج مطابقة للفلاتر المختارة» + زرّ «مسح الفلاتر» حين `isNarrowed()`، والرسالة الأصلية حين لا فلتر. ⚠️ **`isNarrowed()`/`clearNarrowing()` في `WithFeedbackFilters` تشمل البحث وفلاتر الشاشة** (`screenFilters()` — المرفوضات: السبب والنوع) لا `hasActiveFilters()` وحدها: تلك لا ترى البحث، فكان بحثٌ بلا نتيجة سيقول «لا توجد تقييمات».
- الحارس `tests/Feature/FeedbackResults/DesignGuideFiltersTest.php` (٩) — 📌 كُسِرت حراساته السبعة وسقطت. ⚠️ **في سكربت الكسر امسح `view:clear` بعد كل إرجاع**: الملف المُرجَع بـ`mv` أقدم من القالب المترجَم فيبقى المكسور مخزَّناً وتتراكم السقطات.

### قاعدة عرض الجداول (اتبعها في أي جدول جديد)
جدول بأعمدة كثيرة ونص عربي حقيقي يتجاوز عرض الشاشة بسهولة. الأعمدة الثابتة بالبكسل (`w-44`…) لا تحلّ المشكلة — تنقلها لشاشة أضيق. المطبَّق هنا:
- **`table-fixed` + نِسَب مئوية مجموعها ١٠٠٪** على الـ `<th>` — الجدول = عرض الحاوية بالضبط مهما طال المحتوى.
- **`truncate` + `title`** على كل خلية نصية (اسم مقر/مواطن/ملاحظة) — النص الكامل في الـ tooltip وفي صف التفاصيل.
- **إخفاء تدريجي حسب الأهمية**: `hidden xl:table-cell` للأعمدة الثانوية، `hidden 2xl:table-cell` لعمود الترقيم. الأساسي الظاهر دائماً ٥ أعمدة.
- **`sm:min-w-140 sm:table-fixed`** — الحدّ الأدنى والأعمدة الثابتة **من الشاشة الصغيرة فما فوق وحدها**. ⚠️ كان `min-w-140` على الموبايل تمريراً أفقياً، و**أُلغي (2026-10-13، طلب المستخدمة: «زي شاشة المقرات»)**.
- **على الموبايل (نمط شاشة المقرات، مطبَّق على فروع النظام كلها)**: العمود الأساسي يبقى وتحته سطرٌ صغير `sm:hidden` بما خُفي (التاريخ · المواطن · المحافظة…)، والأعمدة الثانوية `max-sm:hidden`، والأزرار `max-sm:flex-col`، وحشوة أضيق `max-sm:[&_td]:px-1.5`. ⚠️ **`truncate` يصير `sm:truncate`** — في التخطيط التلقائي يمدّ السطرُ غير الملتفّ عمودَه بطول نصّه كله. ⚠️ **التاريخ داخل سطرٍ عربي `<span dir="ltr" class="inline-block">`** والساعة بعده — `stamp()` كاملاً وسط نص عربي يقلب أجزاءه. ⚠️ **`colspan` في صفّ الإجمالي يزيح الأرقام** إن أُخفي عمودٌ يقع داخله — خليّتان بدله.
- **الاستثناءات المقصودة**: شبكة الحضور (يوم لكل عمود) وجداول التقارير المتقاطعة (بيان الأجهزة · مقارنة الإحصائيات · كشف المطالبات) — تتمرّر أفقياً داخل إطارها.
- **التحقق بالقياس لا بالعين**: رسم الشاشة ببيانات في اختبار مؤقت ثم Chrome بعرض ٣٩٠ وقياس `scrollWidth` لكل حاوية — انظر الذاكرة.
- ⚠️ **أي عمود يُخفى لازم محتواه يكون موجوداً في صف التفاصيل** — مدة الانتظار أُضيفت للتفاصيل لهذا السبب بالذات.
- ⚠️ الفئات دي محتاجة `npm run build` بعد أي تعديل.

### مصدر الحقيقة للمسمّيات
`FeedbackRating::WAIT_TIMES` و`FeedbackRating::CRITERIA` **على الموديل** (بيانات لا واجهة)، و`Livewire\Feedback\Rating` يشير إليهما (`const X = FeedbackRating::X`). عناوين المقترحات ومجالاتها من جدولي `suggestion_topics`/`suggestion_domains`. لا تُكرَّر هذه النصوص في `lang/ar/home.php`.
باقي نصوص الموديول **كلها مفاتيح `fr_*` في `lang/ar/home.php`** — استثناء اللغة يخصّ البوابة العامة فقط.

### بيانات تجريبية (محلي فقط)
```bash
php artisan db:seed --class=FeedbackDemoSeeder
```
`FeedbackDemoSeeder` يرفض العمل على production ولا يُستدعى من `DatabaseSeeder`. **يمسح بيانات البوابة الموجودة** قبل الزرع، ويولّد انحيازاً بين المقرات ومقرّين بعينة صغيرة عمداً + محوراً اختيارياً فارغاً في ~40% من الصفوف — أي أنه يختبر القاعدتين أعلاه بصرياً.

### الاختبارات
`php artisan test tests/Feature/FeedbackResults` — **١١٢ اختباراً** + `DigitalResultsTest.php` (٢١: الدخول والنطاق · المسار والبحث · التفاصيل · السلة والحذف النهائي مع الاختيارات · **المقامات** · المتعدد · الصفر · ترتيب المقرات بالاتجاهين · الاتجاه الشهري · فلتر الهوية · ملفّا Excel · حارس التصدير · توليد PDF · **عرض الملخص ببياناته** · اللوحة الرئيسية؛ ١٥ كسراً سقطت من ١٧ والاثنان طبقتا احتياط) (`BulkDeleteTest.php` ٢٠ للحذف الجماعي، `ExportTest.php` ٢٠ للتصدير، `PrintBarTest.php` ٤ لرسم أشرطة الـPDF، `RatingsPdfLayoutTest.php` ٦ لتخطيط جدول التقييمات المطبوع، `ScopeTest.php` ٢٨ للصلاحيات ونطاق المحافظات).

**النطاق والصلاحيات** (`ScopeTest.php`): فتح الشاشات الثلاث بـ`feedback.view` وحدها · **حجب المرفوضات وبطاقتها في اللوحة عمّن لا `feedback.rejected` له** · إتاحة الفرع لصاحبها · رؤية التقييمات/المقترحات/المحاولات في محافظاته وحدها · **استبعاد المحاولات بلا مقر** · أرقام اللوحة على نطاقه · صلاحية بلا محافظات = صفر · super-admin يرى الكل · **فلتر `?gov=` لمحافظة ليست له لا يُخرج شيئاً** · قوائم الفلتر لا تسرّب أسماء مقرات خارج النطاق · منع التصدير وراوتات الـPDF الثلاثة بلا `feedback.export` · الملف المصدَّر مقصور على النطاق · منع الحذف بلا `feedback.delete` · **معرّف مدسوس من محافظة أخرى لا يُحذف** ولا يمسّه «حدّد كل المطابق» · `?trashed=1` لا يفتح السلة لمن لا يحذف · `needsGovernorates` لدور رأي المواطن.
📌 كلها كُسِرت عمداً (٨ كسور: تعطيل النطاق · إضعاف الحُرّاس الأربعة · حذف الفرع من `GOVERNORATE_BRANCHES` · رفع قيد قائمة المقرات · رفع حارس بطاقة المرفوضات) وتأكّد سقوطها قبل الاعتماد.

**التصدير** (`ExportTest.php`): منع غير السوبر أدمن من راوتات الـ PDF الثلاثة · منع التصدير بعد سحب الدور والشاشة مفتوحة · **بيانات المواطن غائبة افتراضياً وحاضرة عند تفعيل الخانة** (بقراءة محتوى ملف xlsx فعلياً لا بمجرد نجاح الاستدعاء) · الملف يحترم فلتر المحافظة والبحث العربي المطبَّع · استبعاد المحذوف · تصدير السلة وحدها · التحذير بدل تصدير نطاق فارغ · ورقتا المقترحات · المرفوضات بلا PDF · توليد الـ PDF فعلياً (`%PDF`) · **رفض عمود ترتيب خارج القائمة البيضاء من الرابط** · تجاهل تاريخ تالف وفلتر يصل مصفوفةً · تسجيل النشاط ببيان خروج البيانات الشخصية.

**الحذف الجماعي** (`BulkDeleteTest.php`): السلة والاسترجاع والحذف النهائي مع صفوف الربط · بقاء منع التكرار بعد الحذف · خروج المحذوف من متوسطات الداشبورد · احترام الفلتر في «حدّد كل المطابق» · تجاهل معرّف مدسوس · تصفير التحديد · حذف المرفوضات نهائياً · تسجيل النشاط.
والباقي: منع غير السوبر أدمن من الشاشات الأربع · متوسط المحور الاختياري · حد العينة (للمقرات وللمحافظات) · فلاتر الفترة/المحافظة · **شمول يومَي طرفَي الفترة** · **تجاهل تاريخ تالف من الرابط** · تصفير المقر عند تغيير المحافظة · عدّ عناوين المقترحات مع الفلتر · البحث العربي المطبَّع **وداخل النصوص الحرة وعناوين الكتالوج** · **الترتيب وعكسه ورفض عمود خارج القائمة البيضاء** · **اختصارات الفترة** · **التجميع الشهري** · فلترة المرفوضات عبر علاقة المقر · المقر المحذوف · خروج الملاحظات من الجدول لصف التفاصيل.

**⚠️ نشر دفعة الحذف الجماعي:** `migrate --force` (عمود `deleted_at` على `feedback_ratings` و`feedback_suggestions`) + `view:cache`.
**⚠️ نشر دفعة التصدير:** لا هجرات — `route:cache` (راوتات الـ PDF الثلاثة) + `view:cache` + `config:cache`. الأصول مبنية ومرفوعة (`npm run build` اتنفّذ محلياً).
يحتاج السيرفر مجلد `storage/mpdf` قابلاً للكتابة (موجود أصلاً لتقارير المقرات).

### المتبقّي في هذا الموديول
- **ربط النتائج بصفحة المقر** (`/offices/{id}`) — تاب أو بطاقة بمتوسط تقييم المقر وآخر الآراء. **مؤجَّل بانتظار رأي العميل**؛ هو أعلى الإضافات قيمةً لأنه يضع المعلومة في سياق عمل المفتش بدل موديول منفصل.
- **إنشاء الدور نفسه من شاشة الأدوار** ثم ربط مستخدميه بمحافظاتهم — الصلاحيات مزروعة والدور لم يُنشأ بعد.

**⚠️ نشر دفعة الصلاحيات والنطاق:** `migrate --force` (زرع الصلاحيات الثلاث) + `config:cache` (تعريف الفرع) + `route:cache` (middleware الراوتات) + `view:cache`.

---

---

## موديول المراسلات 🔨 **قيد البناء — المرحلة أ منجزة**

**المرجع الواحد للبناء: [`documentation/correspondence-system.md`](documentation/correspondence-system.md)** — كل قرار وكل قاعدة وأثر كسرها مكتوب فيه. لا تبنِ من `plan-correspondence.md` (سجل اشتقاق).

### المُنجَز في الكود
```
app/Livewire/Correspondence/
  Entities/{Index,Create}.php        ← أطراف المراسلات (CRUD بنمط OfficeTypes)
  {Inbox,Outbox,Drafts,Assignments,Delegations}.php   ← سقالة بحراسة حقيقية
  Concerns/IsPlaceholderScreen.php   ← trait السقالة
  MenuCounters.php                   ← عدّادات المنيو (wire:poll.300s)
app/Support/
  CorrespondenceCounters.php         ← singleton memoized — المصدر الواحد للأرقام
  PermissionGroups.php               ← تجميع الصلاحيات: تقرأه شبكة الأدوار وفورم المستخدم
app/Models/CorrespondenceEntity.php
database/seeders/CorrespondenceRolesSeeder.php        ← ٣ أدوار
database/seeders/CorrespondenceDemoUsersSeeder.php    ← ٥ حسابات · يرفض production
```
- **الفرع** `correspondence` في `config/branches.php` · دخوله `correspondence.inbox`.
- **أطراف المراسلات تسكن فرع «إدارة النظام»** (`correspondence.settings`) كباقي القوائم المرجعية.
- **عمودان على `users`**: `correspondence_entity_id` (النطاق) + `job_title` (يُطبع في ختم الاعتماد).
- حسابات فحص محلية: `samir` `khaled` `mohamed` `yasser` `heba` — السر `1234`.

### ⚠️ قواعد لا تُكسر
- **المسمّى الوظيفي ليس الدور** — خالد وياسر نفس الدور بمسمّيين مختلفين.
- **مفتاح الأقسام المشروطة عنوان التصاريح لا بادئة الصلاحية** — البادئة تخطئ في اتجاهين: تفوّت دور `Vehicles` (يحتاج المحافظات بلا `offices.`) وتصطاد `offices.settings` خطأً (تحت إدارة النظام بلا نطاق).
- **super-admin: التجاوز يعطي صلاحية ولا يعطي طرفاً** — يرى كل الجهات ولا يُنشئ ولا يعتمد، فالرقم يُسحب من دفتر طرف و`from_entity_id = NULL` يفسد مفتاح الترقيم.
- **الرمز تابع صاحب الدفتر لا المكاتبة** — المكاتبة الواحدة برمزين (صادر الراسل · وارد المستلم).
- **لا بريد إلكتروني إطلاقاً** — التنبيه داخل النظام: عدّاد ثم جرس (بعد المرحلة د).
- **⚠️ أي `route()` في الـlayout يُحاط بحارس `Route::has`** — الظرف أوقع النظام بـ500 على **كل الصفحات** بـcache راوتات قديم.
- **الأدوار تُنشأ من الشاشة لا من الهجرات** — الكود لا يفحص اسم دور إلا `super-admin`.

### المتبقّي
1. **أ-٢ أنواع المكاتبات** — آخر قائمة مرجعية، نفس نمط الأطراف، بلا صلاحية جديدة. **التالي.**
2. **جدول `correspondences`** ⛔ **موقوف على س٦**: التسلسل واحد للجهة أم لكل نوع دفتره؟ (يحدّد الـ`UNIQUE`)، ومعه: هل الرقم عدد صحيح دائماً أم فيه «١٤١ مكرر»؟ — **صورة صفحة من دفتر الصادر تحسم الاثنين**.
3. مؤجَّل: المشاركة (قرار العميل) · الجرس · قفل رمز الطرف · دين الأدوار القديم (`Boss` فاضي · صلاحيات ميتة مسنَدة · أسماء إنجليزية).

### الاختبارات
`php artisan test tests/Feature/Correspondence` — **٤٩ اختباراً** (`EntitiesTest` · `UserScopeFieldsTest` · `RolesSeederTest` · `BranchScaffoldTest`) + `tests/Feature/BranchContextTest.php`.
📌 كلها كُسِرت عمداً وتأكّد سقوطها قبل الاعتماد — انظر قاعدة الكسر في `.claude` memory.

---

## موديول العاملين بالتعاقد ✅ **منجز (أ → هـ)**

**المرجع الواحد للبناء: [`documentation/contractors-system.md`](documentation/contractors-system.md)** — كل قرار وقاعدة وأثر كسرها مكتوب فيه.

طلب عميل (2026-09-04، ومراجعته 2026-09-05): الشهر العقاري متعاقد مع شركات توفّر **عاملين** موزّعين على المقرات. المطلوب موديول **مستقل عن المقرات**: المفتش يسجّل أسماءهم وهواتفهم لكل مقر، ثم يتابع **حضورهم وغيابهم وإجازاتهم** (يعرفها بمكالمة مع رئيس الفرع يومياً أو أسبوعياً)، ويطلع تقارير أسبوعية/شهرية/سنوية للفرد أو المقر أو المحافظة أو الجمهورية.

### إعادة التسمية «مدخلو البيانات» ← «العاملون بالتعاقد» (2026-09-06)
الموديول يضمّ **مدخل بيانات · مترجم · عامل · سائق · مساحي**، فالاسم القديم أضيق منه. الصفة الجامعة **طريقة التعاقد** لا المهنة، ولذلك اسم الفرع «العاملون بالتعاقد» والبادئة في الكود `contractors.*`.
- **الجداول أُعيدت تسميتها لا نُسخت** (هجرة `2026_09_06_000001`): `RENAME TABLE` عمليةٌ على البنية لا على الصفوف، والمفاتيح الأجنبية تتبعها. والنسخ إلى جداول جديدة كان يترك **توأماً بائتاً** في الداتابيز يبدو حيّاً وقد بطل تحديثه — والنسخ الاحتياطي مكانه خارجها.
- ⚠️ **أسماء الصلاحيات تتغيّر ومعرّفاتها لا**، و`role_has_permissions` يربط بالمعرّف — فالأدوار تحتفظ بصلاحياتها. ولذلك **تمسح الهجرة كاش Spatie في آخرها**: بدونه تبقى الأسماء القديمة في الكاش فيصير أصحابها بلا صلاحية (٤٠٣).
- ⚠️ **الهجرات الأقدم تبقى بأسمائها القديمة** — هي سجلّ تاريخي: داتابيز جديدة (الاختبارات) تُنشئ `data_entry_*` ثم تمرّ من هنا. وتعديلها يجعل هجرة إعادة التسمية تبحث عن جدولٍ غير موجود.
- ⚠️ **الهجرة تعدّ الصفوف قبل وبعد وترمي استثناءً إن اختلف الرقم.** وقد جُرِّبت على **نسخة السيرفر الحقيقية** (٢٧٦ عاملاً · ٢٧٩ تسكيناً): تطابقت الأعداد **ومجاميع المعرّفات** (٣٨٩٩٦ · ٣٩٨٤٥ · ٥٠٩٥٤ للمقرات) ذهاباً وإياباً مع `migrate:rollback`.
- ⚠️ **`attendable_type` يخزّن اسم الكلاس** — كان `attendance_days` فارغاً وقت التسمية (شاشة التسجيل لم تُبنَ)، ولذلك كان ذلك **أرخص وقت ممكن** للتسمية.
- 📌 والدرس التقني: `strtr` يطابق **الأطول عند الموضع** لا حسب ترتيب الخريطة، فـ`App\Support\DataEntryScope` صار `ContractorsScope`؛ وهو **حسّاس لحالة الأحرف**، فـ`forOperator` لم يطابق `scopeForOperator`. الاثنان سقطا في الاختبارات لا في المراجعة.

### صفة العامل (جدول `professions`)
قائمة مرجعية تحت **«إدارة النظام»** (`App\Livewire\Contractors\Professions\*` · راوتات `professions.*` · صلاحية `contractors.settings` نفسها، بلا صلاحية جديدة)، مزروعة بالخمس، و«مدخل بيانات» **`is_system`**.
- ⚠️ **الصفة على الشخص لا على تسكينه** (قرار العميلة): تقريرٌ عن شهرٍ مضى يعرض صفته الحالية. ولو لزم تأريخها فمكانها عمودٌ على `contractor_assignments`، وحينها لكل مدة تسكينٍ صفتُها.
- ⚠️ **الأساسية لا تُحذف ولا تُعطَّل، والمستعمَلة لا تُحذف** — والحُرّاس الثلاثة **في الإجراء لا في القالب**.
- **الهجرة عبّأت الـ٢٧٦ القائمين «مدخل بيانات»** — هم فعلاً كذلك، فلا صفّ بلا صفة.
- المعطَّلة تختفي من فورم الإضافة وتبقى على أصحابها، **وتظهر في فورم التعديل لصاحبها وحده** — وإلا بدا الحقل فارغاً فغيّرت الصفةَ حفظةٌ عابرة.

### الاستيراد بعد إضافة الصفة
- ⚠️ **الأعمدة تُقرأ بأسماء رؤوسها لا بمواضعها**: إضافة «الصفة» أزاحت المقر من `C` إلى `D`، و**قالبٌ قديم مملوء عند المفتش كان سيصير كلّ صفوفه «المقر مطلوب»** بلا سبب ظاهر له. والقراءة بالرأس تقبل القالبين معاً (والرؤوس البديلة في `ContractorsImport::HEADERS`).
- **القالب الجديد ينزل وعمود الصفة معبّأ «مدخل بيانات»** في صفوفه كلها — أغلب المتعاقدين كذلك، فالمفتش يغيّرها في الاستثناء وحده.
- ⚠️ **ولذلك يُقاس الصفّ الفارغ بالاسم والهاتف والمقر لا بالصفة** — وإلا صارت صفوف القالب غير المستعمَلة **ثلاثمئة خطأ «الاسم مطلوب»** في ملفٍ سليم.
- **الصفة الفارغة تُقرأ «مدخل بيانات»** (الملفات الموزَّعة سلفاً ترجع بالتصميم القديم بلا عمود صفة)، و**المعاينة تعرض عمود الصفة لكل صفّ** فالافتراضي مرئيّ لا صامت. و**المجهولة صفُّ خطأ** لا تجاهلٌ صامت ولا صفةٌ تُخترع.
- ⚠️ **الافتراضية تُعرَف بـ`is_system` لا بأول الترتيب** (في القارئ والقالب معاً): الترتيب حقلٌ يعدّله المدير من شاشة الصفات، فلو صار «مترجم» أوّلَه لصارت ملفات المفتشين تُستورد مترجمين بلا أثرٍ ظاهر.
- ⚠️ **الصفة تُعاد قراءتها من الجدول قبل الحفظ** كالمقر — صفةٌ عُطِّلت بين المعاينة والحفظ لا تُكتب.
- **قائمة الصفات في نطاق مسمّى ثانٍ** (`ProfessionList`) في الورقة المخفية، العمود `B` — والعمود `C` محجوز لبصمة المحافظة.

### قرارات العميلة — لا تُراجَع بلا سؤالها
- **أقلّ داتا ممكنة**: يُسجَّل **الغياب والإجازات فقط**، و**كل يوم عملٍ بلا سجلّ حضورٌ بالاشتقاق**. الكشف يأتي من المكتب شهرياً لكل مدخل على حدة.
- النطاق **محافظة** (نفس pivot `governorate_user`)، ولا عمود مقر على `users`.
- ⚠️ **قرار «المفتش وحده يسجّل» أُلغي (2026-09-05)**: مَن مُنح `contractors.attendance` يسجّل — مفتشاً كان أو **حساب شركة** بصلاحيات `contractors.*` وحدها ومحافظاته من فورم المستخدم (بلا كود جديد). و**لا كيان «شركات»**: الأدمن ينشئ الحسابات ويحدّد نطاقها.
- البادئة **`contractors.*`** والفرع اسمه «العاملون بالتعاقد».
- **التقرير عدٌّ لا نسبة**: «حضر ٢٠ · غاب ٢ · إجازة ٤». ولذلك **لا عمود «طبيعة الحالة»** على جدول الحالات — وأي نسبة مئوية لاحقاً تستلزم عموداً يحدّد أي الحالات تدخل المقام، وهو سؤال يُطرح عليها وقتها لا يُفترض.
- **التأخير والانصراف المبكر مؤجَّلان** («مش مهم دلوقتي») — ولا أعمدة وقت. وحين يُطلبان يُضاف صفّ «حضر متأخر» من شاشة الحالات **بلا تعديل كود**.

### الصلاحيات (سبع) والنطاق
| الصلاحية | تفتح | ملاحظة |
|---|---|---|
| `contractors.index` | قائمة العاملين + التقارير + دخول الفرع | |
| `contractors.attendance` | تسجيل الحضور | **مفصولة عن `edit` عمداً**: مَن يسجّل يومياً ليس بالضرورة مَن يعدّل الأسماء والهواتف |
| `contractors.create` / `.edit` / `.delete` | إدارة بيانات العاملين | لا تفتح الفرع وحدها |
| `contractors.export` | Excel + PDF | تحرس الملف لا الشاشة |
| `contractors.settings` | **حالات الحضور** (تحت «إدارة النظام») | بلا نطاق محافظات |

- ⚠️ **لا صلاحية لمستوى التقرير** (فرع/محافظة/جمهورية) — النطاق يتكفّل به: مَن له محافظتان يجد «الجمهورية» محافظتيه.
- ⚠️ العنوان في **`PermissionGroups::GOVERNORATE_BRANCHES`** — بدونه يُحفظ المستخدم بلا محافظة فيجد الشاشة فارغة أبداً.
- ⚠️ و`contractors.settings` **مستثناة** من بادئة الفرع (`except`) لأنها تحت «إدارة النظام» — ولولا الاستثناء لطالبت مديرَ القوائم المرجعية بمحافظاتٍ لا معنى لها.
- **الأدوار تُنشأ من شاشة الأدوار لا من هجرة** — الهجرة تزرع الصلاحيات وتمنحها لـ`super-admin`/`admin` فقط.

### الشاشات
```
app/Livewire/DataEntry/
  Operators.php · Attendance.php · Reports.php   ← سقالة بحراسة حقيقية
  Concerns/IsPlaceholderScreen.php
  Statuses/{Index,Create}.php                    ← حالات الحضور (قائمة مرجعية) ✅
app/Models/AttendanceStatus.php
resources/views/livewire/contractors/{placeholder,statuses/*}.blade.php
```
راوتات الفرع `contractors.{index,attendance,reports}`، وشاشة الحالات `attendance-statuses.*` **داخل فرع إدارة النظام** (نمط الراوت مختلف عن نمط الفرع فلا يلتبسان).
- صاحب `attendance` وحده **يهبط على شاشة الحضور مباشرة** (`entries` في الفرع) لا على قائمةٍ تردّه ٤٠٣.

### جدول `attendance_statuses`
`name` (فريد) · `color` (سداسي، **inline** لا فئة Tailwind) · `order` · `is_active` · `is_system`.
مزروع: حاضر · غائب · إجازة (الثلاثة `is_system`).
- ⚠️ **الأساسية لا تُحذف ولا تُعطَّل** — حذف «حاضر» يترك المفتش بلا حالةٍ يسجّل بها، والحارسان **في الإجراء لا في القالب** (الزرّ مخفيّ، والنداء يصل بلا زرّ).
- ⚠️ **`AttendanceStatus::isInUse()` تفحص وجود جدول `attendance_days` أولاً** — فحارس «الحالة المستعملة» يصير حقيقياً **لحظة إنشاء الجدول** بلا تعديلٍ يُنسى.
- المعطَّلة تختفي من شاشة التسجيل (`scopeSelectable`) وتبقى في السجلات القديمة.

### الجداول وحاسبة أيام العمل ✅ **المرحلة (أ)**
```
official_holidays        name · starts_on · ends_on            ← العطلات الرسمية (قومية)
contractors     name · phone · notes                  ← بلا مقر ولا محافظة ولا شركة
contractor_assignments   contractor_id · office_id · started_on · ended_on · end_reason
attendance_days          attendable_* · date · status_id · recorded_by   ← استثناءات فقط
app/Support/WorkingDays.php                                    ← المصدر الواحد للمعادلة
```
```
أيام العمل  = أيام المدى − الجُمَع − العطلات الرسمية
أيام الحضور = أيام العمل − الغياب − الإجازات
```
- ⚠️ **العطلة الواقعة يوم جمعة لا تُخصم مرتين** — الدولة تُرحّل العطلة وقد تقع على جمعةٍ مخصومةٍ أصلاً. الجمعة تُستبعد أولاً ثم العطلات.
- ⚠️ **الحساب لحظي لا مخزَّن** — عطلةٌ تُضاف متأخرة تصحّح تقارير الشهر الماضي معها. وهو المقصود: **شاشة العطلات مفتوحة** (تُضاف وتُعدَّل في أي وقت؛ الترحيل = تعديل تاريخ) لأن القرار يصل بعد وقوعه، وزرّ زرع السنة اختياريّ.
- ⚠️ **الحساب مقصور على مدة الخدمة** (من `contractor_assignments`): مَن التحق يوم ١٥ لا يُحسب حاضراً من يوم ١.
- ⚠️ **لا يُحتسب استثناءٌ وقع في يوم غير عامل** (جمعة · عطلة · خارج الخدمة) — اليوم مخصوم أصلاً، فاحتسابه غياباً يخصمه مرة ثانية. يقع فعلاً حين تُضاف عطلةٌ **بعد** تسجيل ذلك اليوم.
- ⚠️ **التسكين تاريخيّ لا عمود مقر واحد**: تقرير مقرٍّ عن فترة ماضية ينسب أيامها إلى مقر المدخل **وقتها**. والجدول يستوعب الالتحاق والنقل وإنهاء الخدمة معاً، و**لا حذف لمدخل بل أرشفة** (إغلاق التسكين).
- ⚠️ **تداخل مدد التسكين لا يُعبَّر عنه في المحرّك** — حارسه `ContractorAssignment::overlapsExisting()` قبل كل حفظ.
- ⚠️ **CarbonImmutable**: حلقات الأيام تُكتب `$day = $day->addDay()` — الصيغة المعتادة تُنتج حلقة لا نهائية.
- ⚠️ **شاشة العطلات للسوبر أدمن وحده** (قرار العميل) — أضيق من `contractors.settings` عمداً: القائمة قومية، وعطلةٌ خاطئة تغيّر تقارير الجمهورية كلها.
- **خيار «الرقم الشهري»** (إدخال «أيام العمل في سبتمبر ٢٥» بدل شاشة عطلات) نوقش و**رُفض**: النظام لا يعرف حينها أي يومٍ هو العطلة، فإجازةٌ تُسجَّل فيه تُخصم مرة ثانية بلا وسيلة اكتشاف.

### شاشة العطلات الرسمية ✅ **(ب-١)**
`App\Livewire\OfficialHolidays\{Index,Create}` · راوتات `official-holidays.*` **خلف `role:super-admin`** داخل فرع إدارة النظام · بندها في السايدبار تحت «إعدادات العاملين بالتعاقد».
- **الشاشة مفتوحة**: إضافة وتعديل وحذف في أي وقت، والترحيل تعديلُ تاريخٍ لا صفٌّ جديد.
- زرّ **زرع العطلات الثابتة** (٧ ميلادية، بلا شمّ النسيم لأنه يتبع القيامة القبطي) يزرع في **السنة المعروضة في الفلتر** ويتجاهل المزروع فلا يُكرِّر.
- ⚠️ **حارس الإضافة بأثر رجعي**: عطلةٌ تُضاف على يومٍ فيه غياب/إجازة مسجَّل تعرض العدد ولا تُحفظ إلا بموافقة تحذف تلك السجلات — وإلا خُصم اليوم مرتين. والحارسان (عرض المودال · شرط `showConflict` في التأكيد) **في الإجراء لا في القالب**.
- ⚠️ سنة الفلتر تصل من الرابط فتُفحَص بـ`ctype_digit`، و**استخراج السنة يتفرّع بالمحرّك** (`YEAR()` لـMySQL و`strftime` لـsqlite).

### شاشة العاملين ✅ **(ب-٢)**
`App\Livewire\Contractors\{Index,Create}` · راوتات `contractors.index` (القائمة) و`contractors.{create,edit}`.
- **النطاق في `App\Support\ContractorsScope`** — نقطة التوسيع الوحيدة (شاشة · منسدلة · تقرير · تسجيل · تصدير)، و**ثلاث حالات**: `null` بلا حدّ · `[]` لا يرى شيئاً · `[...]` محافظاته. النطاق عبر **مقر التسكين** لا عمود محافظة.
- ⚠️ **كل معرّف من العميل يُقرأ عبر النطاق** (`scopedContractor`/`allowsOffice`) لا بـ`findOrFail` — وإلا نُقل مدخلُ محافظةٍ أخرى بمعرّفٍ مدسوس. والمنسدلات مفلترة كالصفوف.
- **النقل يُغلق التسكين السابق في اليوم السابق** ثم يفتح الجديد — فلا يومَ بمقرّين (تقرير المقر هو الذي كان سيعدّه مرتين، لا عدّ أيام المدخل).
- **الفلاتر والترتيب على البنية المشتركة** (`x-filter-bar` + `WithTableSorting` + `WithPerPage`) — خمسة فلاتر في **شبكة من ثلاثة أعمدة** (قرار العميلة): بحث · محافظة · مقر في صفّ، ورأس العمل · **نوع المقر** في الذي يليه، وترتيب بقائمة بيضاء (الاسم · الهاتف · تاريخ الالتحاق كعمود محسوب).
- ⚠️ **فلترا المحافظة والنوع يضيّقان منسدلة المقرات** (`ContractorScope::officeOptions($gov, $type)`) **ويُصفّران المقر المختار** — وكلاهما يُهمَل في الاستعلام حين يُختار مقرٌّ بعينه (المقر أخصّ منهما).
- **الهاتف سطرٌ ثانٍ تحت الاسم في عمودٍ واحد** لا عموداً مستقلاً (بيانا تعريفٍ لشخصٍ واحد، والعمود المستقل كان يضيّق ما بعده). ولذلك زال رأسُ ترتيب الهاتف من الشاشة و**بقي `phone` في القائمة البيضاء** (`?sort=phone` من رابطٍ قديم ما زال صالحاً). ونِسَب الأعمدة الستة مجموعها ١٠٠٪.
- **الجدول خمسة أعمدة**: الهاتف سطرٌ تحت الاسم، و**تاريخ الالتحاق سطرٌ تحت المقر** (قرار العميلة 2026-09-06: هو تاريخ بدء التسكين في المقر لا بيانَ تعريفٍ بالشخص، فمكانه تحت المقر). وأزرار العمليات الأربعة **نصية ظاهرة بهيئة حبّات بلا حدود** (خلفية باهتة بلونها: **أزرق للتعديل · ذهبي للنقل وإعادة التسكين · رمادي لإنهاء الخدمة · أحمر للحذف**، ولون واحد لفعلين متجاورين يجعلهما كتلة واحدة في العين) — أربعة إطارات في خلية واحدة ضجيج بصري. وجُرِّبت قائمة «⋯» ورُفضت. ونِسَب الأعمدة مجموعها ١٠٠٪.
- ⚠️ **الحبّة الرمادية `zinc-200` — درجتان أغمق من خلفية الصفّ**، البيضاء والمؤرشَفة (`zinc-50`) معاً. بدرجةٍ واحدة (`zinc-100`) لا تبدو زرّاً أصلاً: بلّغت العميلة أن «تعديل» و«إنهاء الخدمة» **بلون الخلفية**.
- **الصفّ المؤرشَف بخلفية باهتة**، فلا يختلط بالعامل في فلتر «الكل».
- ⚠️ **`phone` و`started_on` باقيان في قائمة ترتيبٍ بيضاء بلا رأسٍ في الشاشة** (`?sort=` من رابطٍ قديم يظلّ صالحاً)، ولذلك يبقى العمود المحسوب `current_started_on` في `render()`.
- ⚠️ **الجدول الفارغ يفرّق بين «لا مدخلين بعد» و«الفلتر لم يطابق»**، و**الفرق يُقرأ من النطاق لا من `hasActiveFilters()`**: فلتر الحالة الافتراضي (على رأس العمل) يُخفي المؤرشَفين وهو ليس فلتراً مفعّلاً، فشاشةٌ فيها مؤرشَفون وحدهم كانت ستعرض «لا مدخلين» وزرَّ الإضافة. المؤشّر `hasAnyOperator` واستعلامه لا يقع إلا على صفحة فارغة.
- ⚠️ **اسم المقر في المنسدلة مقصوص** بـ`ArabicText::shorten` والكامل في `title` — الاسم يبلغ ١٣٦ حرفاً والمنسدلة تتّسع لأطوله فيخرج جزؤها عن الشاشة.
- **مودالا النقل وإعادة التسكين بمنتقي محافظة** يحصر المقرات، يفتحان على محافظة المقر الحالي، وتغييرها يُصفّر المقر — وقائمتاهما مستقلتان عن فلتر الشاشة.
- **منسدلات التسكين تعرض ما تُسكَّن به عمالة متعاقدة وحده** (`Office::scopeWithContractWorkers` ← `office_types.has_contract_workers`): استراحة · تحت الإنشاء · معلَّق بقرار · منتهي العمل به · غير مستغل · أراضٍ ليست مقارَّ عمل (١٧٦ مقراً من ١١٣٠). **خانة على النوع بنمط `is_public`** تُدار من شاشة أنواع المقرات — لا قائمةَ أسماءٍ في الكود: الأسماء تُكتب بإملاءات مختلفة ونوعٌ جديد يحتاج تعديلاً. والهجرة تطابق بالتطبيع.
- ⚠️ **الاستيراد مستثنى** (قرار العميلة): القالب والقارئ يقرآن `officeOptions()` لا `assignableOffices()` — تضييق القالب يجعل مقراً مكتوباً في ملفٍ موزَّع سلفاً «غير معروف».
- ⚠️ **والمقر الذي لا عمالة به يبقى في شاشة المقرات وتقاريره وعلى مَن سبق تسكينه فيه** — الحدّ للاختيار لا للعرض؛ إخفاؤه من السجلّ يُخفي تاريخاً صحيحاً.
- ⚠️ **النقل وإعادة التسكين مفتوحان على محافظات الجمهورية كلها** (قرار العميلة 2026-09-07) — والعامل يبقى مرئياً لناقله لأن له تسكيناً سابقاً في نطاقه. والحارس `allowsAssignment(withinScope: false)`، بينما **الإضافة تبقى داخل النطاق**.
- ⚠️ **مقرات المودالين لا تُحمَّل قبل اختيار محافظة**: القائمة مفتوحة على أكثر من ألف مقر، وتحميلها في كل عرضٍ للشاشة تكلفةٌ بلا فائدة — ومنسدلةٌ بألف خيار لا تُستعمل.
- **إعادة التسكين** على الصفّ المؤرشَف وحده (عودة المدخل · تصحيح إنهاءٍ بالخطأ) — **تسكين جديد لا فتحٌ للقديم**، وتاريخه يتجاوز نهاية آخر تسكين قطعاً فلا تتداخل المدد.
- **تعديل البيانات لا يمسّ التسكين** (التغيير من زرّي «نقل» و«إنهاء خدمة»)، و**الحذف لتصحيح إدخال خاطئ فقط**: مَن له سجل حضور تُنهى خدمته ولا يُحذف.

### استيراد دفعة من Excel ✅ **(ب-٣)**
`App\Livewire\Contractors\Import` + `App\Support\Contractors\{ContractorsTemplate,ContractorsImport}` · راوت `contractors.import` بصلاحية `contractors.create`.
- **قالب لكل محافظة يُبنى لحظة التنزيل**: الاسم · التليفون · قائمة منسدلة بمقرات المحافظة.
- ⚠️ **عمود التليفون `FORMAT_TEXT`** — Excel يقرأ `01012345678` رقماً فيسقط الصفر الأول، والتنسيق يُطبَّق **قبل** الكتابة.
- ⚠️ **قائمة المقرات في ورقة مخفية بنطاق مسمّى** لا قائمةً مضمّنة في التحقق: المضمّنة محدودة بـ٢٥٥ حرفاً واسم المقر الواحد يبلغ ١٣٦.
- **قراءة ← عرض (جاهز/مكرَّر/خطأ) ← حفظ بموافقة**، واسم المقر يُطابَق بالتطبيع داخل مقرات المحافظة وحدها، والمكرَّر يُتجاوَز.
- ⚠️ **المقر يُعاد فحصه على النطاق قبل الحفظ** — الصفوف تعيش في حالة المكوّن بين طلبين.
- ⚠️ **`disconnectWorksheets()` بعد كل بناء وقراءة** (مراجع PhpSpreadsheet الدائرية)، ومعها `memory_limit=512M` في `phpunit.xml`: توليد xlsx في حزمة اختبارات واحدة يتجاوز ١٢٨م.

### شبكة تسجيل الحضور ✅ **(ج-١) 2026-09-15**
`App\Livewire\Contractors\Attendance` (اختيار وحراسة) + **`App\Support\Contractors\AttendanceSheet`** (المنطق كله: الأعمدة · الصفوف · البصمة · الحفظ) + `resources/js/attendance-grid.js` (`Alpine.data('attendanceGrid')`، مستورَد من `app.js`).
**محافظة ← مقر ← شهر**، صفٌّ لكل مَن خدم في المقر خلال الشهر × عمودٌ لكل يوم. الخلية تبدأ «حاضر» **بصبغة باهتة من لونها في جدول الحالات** (١٢٪ — طلب المستخدمة 2026-09-17؛ الأخضر المصمت جُرِّب بلقطة مقارنة ورُفض: يُغرق الغياب والإجازة ويخلط الأحمر بالأخضر لمن لا يميّزهما)، والتعليم بأداة (إجازة/غائب/… **بترتيب جدول الحالات**، و«إجازة» قبل «غائب» بهجرة `2026_09_17_000001` لا تُبدِّل إلا الترتيب المزروع كما هو) بالضغط أو السحب داخل الصفّ، والحفظ **دفعةً واحدة**. فلتر «العامل» داخلها بدل شاشة مستقلة، وبحثٌ بالاسم عابرٌ للمقارّ يفتح مقرّه وشهره. **استيراد الإكسيل (ج-٢) منجز بصيغةٍ مبسَّطة — انظر أدناه.**
- **«وصل الكشف» على المقر** (قرار العميلة): زرّ للمقر وخانة لكل صفّ، ويُخزَّن في **`attendance_reviews`** بمفتاح (العامل · المقر · الشهر) — المنقول في منتصف الشهر يصل كشفا نصفيه منفصلين. غير المعلَّم يخرج في التقارير «غير مراجَع» لا «حاضر».
- ⚠️ **`attendance_statuses.is_default`** يعلّم «حاضر» — لا تُخزَّن ولا تظهر أداةً (`scopeMarkable`)، لأن صفّاً بها يُحسب استثناءً فيُنقص الحضور. **عمودٌ لا مطابقة اسم** (الاسم قابل للتعديل)، **وليس «طبيعة الحالة»** المؤجَّلة.
- ⚠️ **الأيام المفتوحة = أيام العمل ∩ تسكينه في هذا المقر** (`WorkingDays::contractorCalendar(…, officeId:)`). يومٌ في مقرٍّ آخر مقفول، **ولا يُحذف غيابه** بحفظ هذه الشبكة — «الشبكة مصدر الحقيقة» محصورة بما تعرضه.
- ⚠️ **بصمة الكشف**: الحفظ يُرفض إن تغيّرت الحالة المخزَّنة بعد الفتح — الخلية الراجعة «حاضر» تحذف ما تحتها، فبلا البصمة يمحو المستخدمُ غيابَ زميلٍ سجّله في الأثناء.
- ⚠️ **ما يصل من العميل يُصفّى في `sanitizeMarks`**: يومٌ مفتوح لهذا الصفّ · حالةٌ من `markable` **أو الحالة المخزَّنة نفسها في الخلية** (المعطَّلة تبقى ولا تُكتب جديدة) · صفٌّ لم يُرسله العميل **لا يُمسّ** · عاملٌ ليس في الشبكة يُهمَل · المقر يُفحص بالنطاق عند الحفظ (٤٠٣).
- ⚠️ **الحذف والتعديل بمعرّف الصفّ لا بـ`where('date', 'Y-m-d')`** — العمود المصبوب `'date'` يُكتب `'Y-m-d 00:00:00'` على sqlite. و`month` في المراجعات بنطاق مفتوح لا مساواة.
- ⚠️ **الإعداد يُقرأ مرة من `data-config`** لا من وسيط `x-data`، و**مفتاح الشبكة = المقر · الشهر · `$version`** (يزيد بعد الحفظ و«تجاهل التغييرات») — لا البصمة: الـkeepalive وفلتر العامل يُعيدان العرض فلا تُمحى تغييرات لم تُحفظ.
- ⚠️ **`Alpine.data` يُسجَّل فوراً إن وُجد `window.Alpine`، وإلا عند `alpine:init`** (بلاغ السيرفر 2026-09-17: خلايا بيضاء لا تُعلَّم). **Livewire لا يُعيد تحميل الصفحة عند تغيّر اسم الأصل (هاش Vite)** — `data-navigate-track` يُعيد التحميل لتغيّر الـquery string وحده — فتبويبٌ مفتوح قبل النشر يحقن `app.js` الجديد بعد بدء Alpine و`alpine:init` مضى. **أي `Alpine.data` جديد في الحزمة يتبع النمط نفسه.** مُثبَت بإعادة إنتاج (بناء فارغ ← فتح صفحة ← بناء جديد ← wire:navigate) سقط قبل الإصلاح ونجح بعده.
- **الاختيارات مقفولة ما دام في الكشف تغييرات**، والخروج بـwire:navigate يُعترض (`livewire:navigate` قابل للإلغاء) بمودال، و`beforeunload` للمتصفح.
- **«وصل الكشف» في عمودٍ بجوار الاسم** لا في آخر الصفّ (يحتاج تمريراً فيُنسى)، والجدول **الاستثناء الوحيد من «يدخل عرض الشاشة»**: تمرير داخل البطاقة والاسم `sticky`. وحدود الخلايا **بيضاء عريضة** — بلونٍ قريب تذوب الأيام في كتلة. ونصّ الخلية **حرفان** («غا» · «إج»): «إ» منفردةً تُقرأ «!».
- منسدلة المقرات **ما خدم فيه عاملٌ خلال الشهر** وحده. و**«وصل الكشف» يمنع حذف العامل** (`Index::deleteRow`) كسجل الحضور.
- مُعايَنة فعلياً في Chrome على نسخة البيانات المحلية: التعليم بالسحب · شريط التغييرات · الحفظ وبقاؤه بعد إعادة التحميل · مودال الخروج — بلا أخطاء JS.


### كشف الشهر بالإكسيل ✅ **(ج-٢) 2026-09-17**
**`App\Support\Contractors\AttendanceMonthFile`** (بناء · قراءة · معاينة · حفظ) فوق `AttendanceSheet`، في **صفحةٍ مستقلة** `App\Livewire\Contractors\AttendanceFile` (`contractors.attendance-file` · `/contractors/attendance/file` · صلاحية `contractors.attendance` · بندٌ في منيو الفرع **بحارس `Route::has`**) — طلب العميلة 2026-09-17 فصلها عن الشبكة. زرٌّ في رأس الشبكة يفتحها **على المحافظة والشهر المعروضين** (`?gov=&month=`)، وبعد الحفظ رابط «افتح كشف الشهر على الشاشة». طلب العميلة: **«أسهل طريقة بلا تعقيد»** — فالملف **صورة الشبكة بقواعدها**:
- **ملفٌّ للمحافظة عن شهر** (قرار العميلة): صفٌّ لكل (عامل × مقر) × عمودٌ لكل يوم. **حرف الحالة** أول حرف من اسمها («غ» · «إ»، وحرفان إن تكرّر) · الفارغ حاضر · المقفول «-» ويُهمَل ما كُتب فيه. الهمزة والاسم الكامل مقبولان.
- **رفع الملف = وصل كشف كل صفٍّ صالحٍ فيه** (قرار العميلة) — والعامل الغائب عن الملف **لا يُمسّ ويبقى «غير مراجَع»**، فلا مانعَ لاختلاف قائمة العاملين ولا عمود «وصل الكشف» في الملف.
- ⚠️ **ملفُّ شهرٍ/محافظةٍ غير المعروضين يُرفض**، وكذلك ما ليس كشفاً من النظام (ورقة «بيانات» مخفية: إصدار · محافظة · شهر) أو تغيّرت أعمدة أيامه (تُطابَق بأرقامها في الرأس).
- ⚠️ **المطابقة بمعرّفَي العامل والمقر (عمودان مخفيان) ورقمٍ خالص `ctype_digit`** — «12x» بالتحويل المجرّد عاملٌ حقيقي. وصفٌّ أُضيف باليد خطأ: الملف لا يُنشئ عاملاً.
- ⚠️ **صفٌّ فيه حرفٌ مجهول يُرفض كاملاً** (لا نصف شهر)، والباقي يُحفظ.
- ⚠️ **الحفظ كلٌّ أو لا شيء عبر المقرات**: بصمة كل مقر عند المعاينة في خاصية `#[Locked]`، ومقرٌّ تغيّر يُلغي الحفظ كله (استثناءٌ داخل transaction). **والملف يُعاد قراءته عند الحفظ** — العلامات لا تعيش في حالة المكوّن.
- **القالب معبّأٌ بالمسجَّل** فرفعه لا يمحو، والخلية الراجعة فارغة **تحذف** — والمعاينة تعرض «سيُحذف» صريحاً.
- المعاينة تُصفَّر بتغيير المحافظة أو الشهر.
- **قائمة منسدلة في خانات الأيام** (`STOP`): المفتوحة بحروف الحالات المفعَّلة **ثم صور الألف الأخرى** («إ,غ,ا,أ,آ» — طلب العميلة: مَن يكتب بالكيبورد يكتب «ا»، وتحقق Excel حرفيّ بينما القارئ يطبّع)، و**المقفولة (جمعة · عطلة · خارج التسكين) لا تقبل إلا «-»** — بلاغ العميلة 2026-09-17: تحققٌ واحد على الكتلة كلها كان يقبل «غ» في الجمعة فيُهمَل صامتاً. النطاقات **رأسية متصلة لكل عمود** (شمال القاهرة ١٣٩ عاملاً = ٣٠ نطاقاً · ٢٧KB).
- **ملخّص كل صفّ بعد الأيام كالشبكة** (طلب العميلة): أيام العمل **رقمٌ ثابت** (حساب النظام) · الحاضر `= أيام العمل − (COUNTA − COUNTIF("-"))` · عددُ كل حالة `COUNTIF` بصور ألفها كلها — معادلاتٌ تتغيّر بالكتابة **ولا تُقرأ عند الرفع**.
- ⚠️ **المعاينة تُسمّي أيام العلامات المُهمَلة** («الأيام: ٤، ١٦») لا عددها وحده — عطلةٌ أُضيفت بعد تنزيل الملف تبدو فيه يوماً عادياً مفتوحاً.
- **الأيام المفتوحة أخضر «حاضر» الباهت** (لون الحالة ممزوجاً بالأبيض ١٢٪ — Excel بلا شفافية)، والحرف يغطّيه بتنسيقٍ شرطي بلون حالته.
- ⚠️ **اسم العامل والمقر يلتفّان** (أسماء المقرات حتى ١٣٦ حرفاً كانت تسيل فوق الأيام)، و**ارتفاع الصفّ يُقدَّر بعدد الأسطر** — Excel لا يعيد حسابه عند الفتح.
- ⚠️ **رفع ملفٍّ قديم يحذف ما سُجِّل بعد تنزيله** (الملف مصدر الحقيقة، ولا بصمة وقت التنزيل — أُسقطت للتبسيط). الحارس الوحيد «سيُحذف N» الأحمر في المعاينة. وقع فعلاً في المعاينة المحلية 2026-09-17: ملفٌّ نُزِّل قبل رفعٍ آخر حذف علاماته الثلاث.
- ⚠️ **النطاق**: المحافظة تُفحص في `scopedGovernorate()` للتنزيل والرفع معاً.
- **سقط من التصوّر الأول** (§٦ بند ٢-أ): حماية الورقة · المعادلات · تكرار عناوين الطباعة · تنبيه الشهر (صار رفضاً).
- مُعايَن في Chrome: تنزيل ← تعبئة ← رفع ← «سيُضاف ٣» ← حفظ ← الشبكة بعلاماتها و«وصل الكشف» لكل من في الملف.

### الكشف المختصر ✅ **2026-09-24**
**`App\Support\Contractors\AttendanceCompactFile`** — ملفٌّ ثانٍ **بجوار** كشف الأيام لا بدلاً منه (قرار العميلة)، في الصفحة نفسها بزرّ تنزيلٍ ثانٍ. صفٌّ لكل (عامل × مقر) وخانةٌ لكل حالة («أيام إجازة» · «أيام غائب») تُكتب فيها **أرقام الأيام بينها فاصلة**، والحضور = أيام العمل − ما كُتب. المشترك بين الملفين (المقرات · البصمة · المعاينة · الحفظ كلٌّ أو لا شيء · رفض الشهر الآخر · مطابقة المعرّفات) صار في **`AttendanceWorkbook`** الأب.
- **مكان رفعٍ واحد**: نوع الملف يُقرأ من بصمته (`AttendanceWorkbook::kindOf` — ورقة البيانات وحدها)، والمفتش لا يختار شيئاً. والنوع المُرسَل للتنزيل بقائمةٍ بيضاء (`KINDS`).
- ⚠️ **أيامٌ مفردة فقط** (قرار العميلة: «مراعاة قلة فهم المستخدم»): «١٠-١٤» و«١٠ إلى ١٤» تُرفض برسالة. الشَرطة بالذات لو قُرئت فاصلاً لصارت يومين بدل خمسة **بلا أثرٍ ظاهر**.
- ⚠️ **القاعدة: يُقبل ما له معنى واحد ويُرفض ما له معنيان.** مقبول: أرقام عربية/فارسية/إنجليزية · الفاصل «،» «,» «؛» «و» المسافة · فواصل زائدة · تكرار اليوم في خانته · «07». مرفوض: فترة · حروف · رقم خارج الشهر · يومٌ في خانتين.
- ⚠️ **اليوم المقفول يرفض الصفّ برسالةٍ تسمّي سببه** (جمعة · اسم العطلة · خارج هذا المقر) — لا يُهمَل كما في كشف الأيام: هنا الرقم مكتوبٌ صراحةً، وإهماله صامتاً يُسقط غياباً ظنّه المفتش مسجَّلاً.
- ⚠️ **Excel يُنبّه ولا يمنع**: عمود «ملاحظات» بمعادلة + خلفية حمراء للخانة. التحقق المانع يحتاج معادلةً فوق حدّ ٢٥٥ حرفاً ليقبل الأرقام العربية، وسلوكه على الموبايل غير مضمون فقد **يرفض إدخالاً صحيحاً**. الحارس الحقيقي `readMarks` عند الرفع، والمعادلات لا تُقرأ.
- ⚠️ **`SUMPRODUCT(MAX(…))` يُرجع صفراً في Excel** (مُثبَت على Excel 16) — العدّ بـ`SUMPRODUCT`، و**الأيام كلها لا أولها** في الملاحظة («أيام ٤، ١١ لا تُكتب») بسلسلة `REPT` لكل يوم — لا `TEXTJOIN` (غائبة في Excel 2016 وتقييم مصفوفتها يختلف بين البرامج). مُجرَّب على Excel الحقيقي بكشف شمال القاهرة (١٣٩ صفّاً)، وعلى Google Sheets (العميلة).
- ⚠️ **خانات الإدخال `FORMAT_TEXT` قبل الكتابة** — وإلا «3,7» تصير 37 و«5/8» تاريخاً.
- ⚠️ **الورقة مقفولة إلا خانات الأيام** (طلب العميلة): الكتابة فوق «ملاحظات» أو «حاضر» تمحو معادلتهما فيختفي التنبيه، وإظهار الأعمدة المخفية يكشف المعرّفات. **بلا كلمة سرّ** — الغرض منع الكتابة بالخطأ، وعرض الأعمدة وارتفاع الصفوف مسموحان. مُجرَّب على Excel.
- **سطر الجُمَع والعطلات أحمر بخطٍّ أكبر** (طلب العميلة) — هو ما لا يُكتب لأي عامل.
- **الأرقام الظاهرة عربية** (طلب العميلة: الملاحظات والتعليمات و«أيام لا تُكتب» والمسجَّل) — إلا «أيام العمل» و«حاضر»: أرقامٌ تحسب بها المعادلة.
- **عمود الحالة بمعرّفها في سطرٍ مخفي (٥)** ويُطابَق بترتيب ورقة البيانات: عمودٌ أُضيف أو حُذف يُزيح الغياب إلى الإجازة، فيُرفض الملف (`template_changed`).
- ⚠️ **الحالة المعطَّلة تأخذ عموداً إن كانت لها أيامٌ مسجَّلة في الملف** — بلا عمودها يمحو الرفعُ أيامَها.
- «أيام لا تُكتب» بالكلمات: الجُمَع والعطلات داخل مدة التسكين، وما خارجها مدىً واحد («قبل ١٥» · «من ٢١ لآخر الشهر» + «(خارج هذا المقر)»).
- **معاينة الرفع مقرّاً مقرّاً** (طلب المستخدمة 2026-09-27، للملفين معاً — `AttendanceWorkbook::preview()`): سطرٌ مطويٌّ لكل مقر بأرقامه (عمال · أيام كل حالة · سيُحذف · صفوف مرفوضة)، ويُفتح عن عماله وأيامهم: **عريضٌ سيُضاف · رماديٌّ مسجَّلٌ باقٍ · أحمرُ مشطوبٌ سيُحذف** — والباقي معروضٌ أيضاً لأن المفتش يقارن غياب الشهر كله بورقة المقر. كله **قبل الحفظ**. ⚠️ **لا «المتغيّر وحده»**: أغلب العمال يغيبون يوماً في الشهر على الأقل (رصيد الإجازات — ملاحظة المستخدمة)، فأول رفعٍ للشهر كله تغيير. ⚠️ **المقرّ الذي فيه حذفٌ أو صفٌّ مرفوض مفتوحٌ ومرتَّبٌ أولاً** (شمال القاهرة ٦٢ مقراً). الصفّ المرفوض يُعرض في مقرّه (`office_id` على الخطأ) وما لا يُعرف مقرّه فوق المقرات. ⚠️ **«ليسوا في الملف» يُحسب من كشف المقر نفسه ويستثني أصحاب الصفوف المرفوضة** (`worker_id` على الخطأ) — كان يعدّهم غائبين عن الملف، ومقرٌّ رُفضت صفوفه كلها كان لا يُعدّ أصلاً (اختبارٌ أول لم يسقط بالكسر فقُوّي). بحثٌ بالاسم بـ`ArabicText` يفتح مقرّ مَن وُجد.
- الاختبارات: `AttendanceCompactFileTest` (٢٨) — 📌 كُسِرت حراساته الأربعة والعشرون وسقطت كلها.

### تقارير الحضور ✅ **(د) 2026-09-22**
**ثلاث شاشات منفصلة** (قرار العميلة) فوق محرّك واحد **`App\Support\Contractors\AttendanceReport`** — المصدر الواحد للأرقام تقرأ منه الشاشات والملفّ معاً. والطبقة المشتركة `Reports\Concerns\BuildsAttendanceReport` (المدى الحرّ · الحراسة · النطاق · التصدير).
```
contractors.reports.governorates → /contractors/reports/governorates  (وهو البيان العددي)
contractors.reports.office       → /contractors/reports/office
contractors.reports.contractor   → /contractors/reports/contractor
contractors.reports              → تحويلةٌ للأولى (الرابط القديم لا يكسر)
```
- **الوحدة الذرّية صفٌّ لكل (عامل × مقر)**، وكل تقريرٍ جمعٌ لها — فلا يتفرّع حسابٌ عن حساب.
- **المعادلة مغلقة**: `أيام العمل = حضر + غير مراجَع + (غاب + إجازة + …)` مع **تفكيكها في رأس التقرير** (`٣٠ − ٤ جُمَع − عطلة = ٢٦`). **عدٌّ لا نسبة.**
- ⚠️ **لا عمود «غير مراجَع»** (طلب المستخدمة 2026-09-22): المصطلح من اختراع الكود لا يعرفه مَن يقرأ التقرير، **والعمود يكون صفراً لكل الصفوف في الشهر العادي** فهو ضجيجٌ لا معلومة. فأيامه تدخل «حضر» (`AttendanceReport::attended()` — دالةٌ واحدة يقرؤها الثلاثة)، وتبقى المعادلة مقفولة.
- **وما بقي من الفرق تنبيهٌ يظهر حين يقع وحده**: «٣ عاملين لم تُرصد أيام حضورهم… وأيامهم محسوبة حضوراً» (`unrecordedContractors()` — **عددُ عاملين لا أيام**: الإجراء أن يسأل المفتش عن كشفٍ لم يصل). في الشاشة والـPDF معاً. بدونه تصير خانة «وصل الكشف» في الشبكة بلا أثرٍ في التقارير.
- **والغياب والإجازة المسجَّلان يبقيان كما هما** رُصد الكشف أو لم يُرصَد — واقعةٌ مكتوبة لا اشتقاق، فلا يبتلعها «حضر».
- ⚠️ **`scopedOfficeIds()` حارس تسرّب النطاق**: `applyToContractors` يُبقي العامل مرئياً بتسكينٍ واحدٍ داخل النطاق، **فصفوفه تحمل تسكيناته في محافظاتٍ ليست لي**. بدونه تظهر أيامُ مَن نُقل خارج نطاقي — **تسرّبٌ صامت لا يمسكه فلتر العاملين**.
- ⚠️ **اليوم الواحد لا يُعدّ مرتين** (أول تسكينٍ بالتاريخ يملكه)، و**الأيام تُوزَّع قبل فلتر المقر لا بعده**.
- **تقرير العامل يفصّل التواريخ** («غاب يوم ٢») ولا يعرض يوماً خرج من الحساب.
- ⚠️ **المحافظة إلزامية في تقرير المقر وحده** (طلب المستخدمة 2026-09-22): بلا تحديدٍ كان يجمع عاملي **كل مقرات النطاق** فيخرج جدولٌ بمئات الصفوف — وهو تقرير **مقر** لا تقرير جمهورية. والرفض **يُصفّر المعروض** لا يُبقيه (نتيجةٌ قديمة تحت محدداتٍ جديدة تُقرأ على أنها نتيجتها). و`search()` يُعاد تعريفه في المكوّن بـalias `runSearch`.
- **تقرير المقر يقبل أكثر من محافظة** (2026-09-24) **وأكثر من مقر** (2026-09-27) بالمنسدلة نفسها (`includes/multi-picker` — المحافظات `layout=grid` والمقارّ `layout=list`). المقارّ بمئاتها: **صفٌّ كامل تحت المحافظة وقائمتها بعرضه** (ثلاثة أعمدة بسكرول — في العمود الأخير كانت تخرج عن يسار الشاشة، بلاغ المستخدمة)، **والمختار شاراتٌ تحت الزرّ بـ«×»** فيبقى ظاهراً والقائمة مغلقة. `AttendanceReportQuery::$officeFilter` قائمةٌ (كان `$officeId`)، ورابط الـPDF `office=1,2`، ورأسه يسمّي المقارّ كلها. ⚠️ **المقارّ المدسوسة تُسقط وحدها ويبقى السليم** (`array_intersect` مع مقرات النطاق) — **وحارسها الحقيقي حالة المنقول**: العامل مرئيٌّ لي بتسكينه القديم فطبقة العاملين لا تحجبه، ومعرّف مقرّه الجديد بين المختارة كان يُظهر أيامه هناك (اختبارٌ أول بعاملٍ لم يكن عندي قط لم يسقط بالكسر). ⚠️ تغيير المحافظات يُسقط من المقارّ **ما خرج منها وحده**.
- **منسدلة المحافظات واحدةٌ في اللوحة وتقريري المحافظات والمقر** (طلب المستخدمة 2026-09-27) — `includes/governorate-picker`: زرٌّ يُظهر المختار (**اسمه إن كان واحداً، وعدده إن كانوا أكثر**) وتحته خانات **وبحثٌ داخلها**. البحث في السيرفر (`governorateSearch` + `governorateChoices()` في الـtrait، فوق `filterOptions` التي صارت تقبل مختاراً متعدداً) **والمختارة تبقى ظاهرةً ولو لم تطابق**. ⚠️ **الخانات `.live` دائماً** (حتى في تقرير المحافظات الذي كان يطبّق بزرّ «عرض») — الزرّ يقرأ المختار من حالة السيرفر فيتأخّر عنها بلا تحديثٍ فوري. ⚠️ **البحث يُمسح عند إغلاق المنسدلة**. وحلّت محلّ شبكة المحافظات المفتوحة في التقريرين. الإلزام صار «واحدة على الأقل». ⚠️ **المقر المختار يُصفَّر حين تُلغى محافظته فقط** لا مع كل تغيير — إضافة محافظةٍ لا تُضيّع مقراً اختاره المستخدم. و`ContractorScope::officeOptions()` صارت تقبل معرّفاً أو قائمة.
- **شبكة المحافظات كلها ظاهرة بلا تمرير** (طلب المستخدمة): الصندوق القصير بسكرول داخليّ كان يُخفي أغلبها، فلا يرى المستخدم ما اختاره ولا ما بقي. صارت شبكةً بخمسة أعمدة تملأ عرض الشريط + زرّ «مسح التحديد». (2026-09-27: صارت منسدلةً — انظر «منسدلة المحافظات واحدةٌ…» — **والقاعدة باقية داخلها**: الخيارات بثلاثة أعمدة بلا سكرول لا عمودٌ واحد يُمرَّر.)
- **منسدلتا المقر والعامل فوقهما سطر بحث** (`x-contractors.searchable-select`): البحث **في السيرفر بـ`ArabicText`** لا في المتصفح — تكراره في JS يجعل ما يجده المستخدم هنا مخالفاً لبقية الشاشات. ⚠️ **والخيار المختار يبقى في القائمة ولو لم يطابق البحث** وإلا بدا أنه ضاع أو انتقل صامتاً، **والبحث يُمسح عند تغيير المحافظة** وإلا خرجت قائمةٌ فارغة بلا سببٍ ظاهر.
- ⚠️ **الحالة الفارغة تفرّق بين «لم تختر» و«لا بيانات»** — رسالةٌ واحدة لحالتين كانت تقول للمستخدم إن العامل بلا أيام وهو لم يختر عاملاً أصلاً.
- ⚠️ **ثلاثة أعطالٍ في الـxlsx كشفها فحص محتوى الملف** (لا نجاح التنزيل): **الصفر يُكتب خانةً فارغة** (`0 == null` — العلاج `WithStrictNullComparison`) · **الصفّ الفاصل الفارغ يُسقطه الكاتب فيزيح رأس الجدول عمّا يحسبه التنسيق** (القيم سليمة فلا يكشفه فحص البيانات — **الاختبار يقيس لون خلية الرأس**) · **الصفّ المجمَّع كان بلا اسم** فيطبع رقم المحافظة مكانها.
- **تقرير PDF** ✅ (2026-09-22): كنترولر واحد `Contractors\AttendanceReportPdfController` للمستويات الثلاثة (المستوى في الرابط بقائمةٍ بيضاء)، والفلاتر في الـ**query string** فالرابط قابل للمشاركة. **والأرقام من `AttendanceReportQuery` نفسه الذي تقرأ منه الشاشة** — كلاسٌ استُخرج في هذه الدفعة ليقرأ منه المكوّن والكنترولر معاً (الكنترولر خارج المكوّن، ولو بنى استعلامه لخالف الشاشة). سقف ٢٠٠٠ صفّ بتنبيه، والحارس `contractors.export` **داخل الكنترولر** (الرابط يُفتح منسوخاً).
- ⚠️ **`white-space: nowrap` على رأس الجدول المطبوع — مقيسٌ لا مقدَّر**: **اسم حالةٍ من كلمتين** («إجازة مرضية») في عمودٍ ضيّق يكسر **صفّ الرؤوس كله** سطرين (٢٨.٦٥pt بدل ١٨.٤٥)، والاسم يكتبه المدير من شاشة الحالات فلا يُقصَر من الكود. ومقيسٌ أن **تصغير الخط لا يمنعه** (٧.٥pt ← ٢٦.٢٥ · ٧pt ← ٢٥.٠٥) ولا تقليل الهوامش، **وأن `nowrap` لا يُخرج الجدول عن الصفحة** (٧٩٥.٨pt في الحالتين). ⚠️ **ولا تُعمَّم على تقارير رأي المواطن**: هناك الرأس المنكسر في عمودٍ رقميٍّ ضيّق و`nowrap` لم ينفع — الفرق في المحتوى لا في mpdf، **فيُقاس لكل جدول**.
- ⚠️ **الوضع (رأسي/أفقي) مقيسٌ أيضاً**: بحالتين (٧ أعمدة) يسع الرأسيُّ سطراً واحداً، وحالةٌ ثالثة فأكثر تحوّله أفقياً.
- 📌 **فرضيةٌ سقطت بالقياس**: ظننتُ أن «عدد العاملين» و«غير مراجَع» هما اللذان ينكسران فبنيتُ التقرير أفقياً دائماً — وقياسُ خمس صيغ للرؤوس أعطى ٢٨.٦٥pt لكلها، فتبيّن أن الكاسر اسمُ الحالة لا رؤوسي.

### لوحة الفرع ✅ **(هـ) 2026-09-23**
`App\Livewire\Contractors\Reports\BranchDashboard` (`contractors.dashboard`) + `App\Support\Contractors\DashboardReport`. **صفحة دخول الفرع** (قرار العميل)، و**بلا سجل نشاط المستخدمين** — وهو ما يميّزها عن لوحة المقرات.
- ⚠️ **الفلتر يسبق ما يفلتره**: وُضع أسفل الصفحة مرةً ليترك أول شاشةٍ للأرقام (طلب المستخدمة)، **فصار المستخدم يقرأ نتيجةً مفلترة ولا يرى ما فلترها** — فصحّحته هي نفسها. والحلّ أنه يبقى فوق **ويصغر**: شريطٌ في سطر واحد بلا عنوان قسمٍ ولا شبكةِ مربعات مفتوحة، والمحافظات في **منسدلةٍ تُظهر عدد المختار** فيبقى النطاق معلوماً بلا سطرٍ يشرحه.
📌 والدرس: عَرَضٌ عولج بسطرٍ إضافي («الأرقام معروضة لـ…») كان سببه **الترتيب** نفسه — فلمّا صحّ الترتيب زال السطر.
- **المحافظات مخطط أعمدة، والصفات بطاقات** (قرارا المستخدمة): المخطط لا خريطة، و**الصفات خمسٌ معدودة فالبطاقة تقول ما يقوله المخطط بلا قراءة محور** — بخلاف المحافظات التي يجعل عددُها المقارنةَ البصرية هي المعلومة. وحارسه يعدّ الـ`canvas` (واحدٌ لا اثنان): `assertSee` على الاسم لا يفرّق لأن المخطط يكتب أسماءه في الـHTML أيضاً، وأربع بطاقات (على رأس العمل · مقرات بها عاملون · محافظات · منتهية خدمتهم)، وحضور الفترة.
- **منتقي فترة كالتقارير** (قرار المستخدمة) — الطبقة المشتركة نفسها، لكن ⚠️ **اللوحة تعرض فوراً لا بعد ضغط زرّ**: `mount()` يستدعي `search()`، وكل تغيّر للمدى يعيد الحساب (`x-contractors.report-filters` بـ`:auto` تُخفي زرّ العرض وتجعل الحقلين `.live`).
- ⚠️ **أرقام الحضور مفوَّضة لـ`AttendanceReportQuery`** لا محسوبة في اللوحة — لوحةٌ تحسب حضورها بنفسها تخالف تقرير الفترة نفسها فيرى المستخدم رقمين لشيءٍ واحد. و**«على رأس العمل» = `Contractor::inService()`** حرفياً كشاشة العاملين.
- ⚠️ **«أيام العمل» كلمةٌ بوحدتين**: في التقارير أيامُ **عاملٍ واحد** (٢٦)، وعلى اللوحة **مجموع أيام كل العاملين** (٢٩٣٣٦ على السيرفر = ١٥٤٤ عاملاً × ١٩ يوماً). فالرقم الكبير **ليس بطاقةً مفردة** على اللوحة: العنوان **الغياب والإجازات** (أرقامٌ صغيرة تُقرأ كما هي)، والمجموع تحتها **مقاماً يشرح وحدته** («من أصل … يوم عمل لـ… عاملاً»). بلاغ المستخدمة 2026-09-23.
- ⚠️ **المحافظة بصفرٍ تبقى في المخطط** — «لا عاملين في بني سويف» ليس «بني سويف غير موجودة»، وحذفُها يُخفي الثغرة التي يبحث عنها المفتش. (والصفة الخالية تُسقَط: صفةٌ لا أحد عليها ليست ثغرة.)
- ⚠️ **المخطط بـ`wire:ignore` ومعه `wire:key` يحمل بصمة البيانات**: بلا `wire:ignore` يُتلِف Livewire المخطط في كل عرض، وبه وحده **يتجمّد على أرقام أول تحميل ولا يتبع منتقي الفترة** — رقمٌ قديم بجوار فلترٍ جديد يُقرأ على أنه نتيجته.
- 📌 **خريطة `entries` في `config/branches.php` هي «اسم الراوت => الصلاحية» لا العكس** — وتطابقُ الطرفين في الصيغة القديمة (`contractors.index => contractors.index`) كان يُخفي الاتجاه، فقلبُها أهبط صاحبَ العرض على شاشة الحضور. أمسكه `BranchScaffoldTest`.

### المتبقّي
1. سؤال مفتوح: أيام العمل من `offices.working_days` لو اختلف مقرٌّ عن مقر؟

### الاختبارات
`php artisan test tests/Feature/Contractors` — **٣١٥ اختباراً**، منها `AttendanceCompactFileTest` (٢٨ — انظر «الكشف المختصر») و`AttendanceReportTest` (١٩: المعادلة · «غير مراجَع» بمقرّه وشهره · بقاء الغياب المسجَّل · نسبة اليوم لمقرّه · **تداخل التسكين** · مدة الخدمة · العطلة المتأخرة · فلتر المقر · **التوزيع قبل الفلتر** · العاملون المتمايزون · أعمدة الحالات · المدى المقلوب؛ 📌 خمسة كسور سقطت) و`AttendanceReportScreensTest` (٣٠: الحراسة · النطاق و**تسرّب المنقول** · المقر المدسوس · تفصيل التواريخ · التصدير و**محتوى الـxlsx ولون رأسه**؛ 📌 كُسِرت حراساته وسقطت، **واثنان لم يسقطا أولاً فأُضيف لهما اختبارا «المنقول» الحقيقيان**)، منها `AttendanceMonthFileTest` (١٤: القالب · الحفظ ووصل الكشف · الهمزة · الحذف · الغائب عن الملف · الصفّ المجهول · المقفول · الشهر الآخر · ليس قالباً · بلا معرّف ومدسوس · **كلٌّ أو لا شيء بمقرّين** · **المعرّف التالف** · النطاق · التنزيل؛ 📌 كُسِرت حراساته العشرة وسقطت، واثنان منها لم يسقطا أولاً فقُوّي اختباراهما) و`AttendanceGridTest` (٢٤): العرض والأيام المقفولة · حصر المقر · الحفظ والحذف والتعديل · اليوم المقفول · غياب المقر السابق · الافتراضية والمجهولة · المعطَّلة · المدسوس · الصفّ غير المُرسَل · **البصمة** · وصل الكشف ومفتاح المقر · منع الحذف · النطاق (رابط · حفظ · بحث لمنقولٍ خارج النطاق) · منسدلة المقرات · الشهر التالف. 📌 **كُسِرت حراساته الأحد عشر عمداً وسقطت كلها** (وكشف الكسر أن اختبار البحث الأول لم يبلغ حارسه فأُضيف اختبار المنقول).
📌 كُسِرت حراساتها عمداً وتأكّد سقوطها قبل الاعتماد — الست الأولى (حارس الأساسية · شرط التأكيد المسبق · تعطيل الأساسية · `except` · تطبيع البحث · حارس الصلاحية)، وست المرحلة (أ) (خصم الجمعة · العطلة الواقعة في جمعة · حصر مدة الخدمة · تجاهل الاستثناء في يوم غير عامل · امتداد التسكين المفتوح · قيد `UNIQUE`).

**⚠️ النشر:** الأربعة كاملة — الهجرات (٣ سابقة + ٤ جديدة) + فرع في config + ١٢ راوتاً **ينادي السايدبار إحداها** + `npm run build` (منفَّذ محلياً، و`git add public/build` صراحةً).
**⚠️ نشر شبكة الحضور:** ثلاث هجرات (`is_default` · `attendance_reviews` · ترتيب «إجازة» قبل «غائب») + `npm run build` (**أول JS في `app.js`** — بدونه الشبكة صفحةٌ بلا تفاعل) و`git add public/build resources/js` صراحةً + الأربعة.

---

## السيارات المتنقلة — طلبات العميل ✅ (2026-10-14/15، منشورة `2f32d06`)

`App\Livewire\Vehicles\{Create,Show}` · تاب الإحصائيات `Vehicles\StatTab\Documentation` · أعمدة التقارير `App\Reports\VehicleColumns`.

### البيانات الأساسية
- **رقم الموتور** `engine_number` — **نصّ لا رقم** (الصفر الأول جزء منه)، أرقام فقط: الحقل يحذف غير الأرقام ويحوّل الهندية أثناء الكتابة (`oninput` — **لا `x-data` على حقل `wire:model`**)، والسيرفر يوحّد بـ`ArabicDigits::toLatin` ثم `regex:/^[0-9]+$/`.
- **العمل أيام الجمع** `works_on_friday` boolean nullable (`Vehicle::FRIDAY_WORK`). ⚠️ **NULL = «لم يُحدَّد» لا «لا تعمل»** — الحقل أُضيف والسيارات قائمة، واحتسابها «لا تعمل» يُخرج تقريراً كاذباً.
- ⚠️ **تعارضه مع مواقع التمركز** (قرار العميل): «لا تعمل» + موقع تمركز يوم الجمعة **يُرفض** برسالة `friday_location_conflict` ولا يُصحَّح تلقائياً (حذف الجمعة من المواقع قد يمحو موقعاً حقيقياً). و«تعمل» بلا موقع جمعة **مسموح**. الموقع يُحسب بعنوانٍ غير فارغ فقط (الصفّ بلا عنوان لا يُحفظ أصلاً).
- **شنطة التنقلات** ثلاث قيم (`Vehicle::MOBILITY_BAG`: توجد · لا توجد · معطلة) — **مصدر التسميات الوحيد** للفورم والعرض والـPDF والـExcel وفلتر التقرير (كانت «يوجد» في الشاشة و«متاح» في التقارير). ⚠️ العمود **enum** — قيمة جديدة تحتاج هجرة توسيع، وإلا ٥٠٠ على MySQL (sqlite يكشفه بـCHECK).
- ⚠️ **علاقة `workingHour()` تحدّد المفتاح `working_hours_id` صراحةً** — بدونه يُستنتج `working_hour_id` من اسم الدالة فتعود فارغة: ساعات العمل كانت تظهر في التعديل (يقرأ العمود) وتغيب عن العرض والتقرير المتعدد (يقرآن العلاقة). الحارس `WorkingHoursDisplayTest`.
- ⚠️ **كل خروج من تاب في فورم السيارة يفحص قبل الحفظ** (`prevTab`/`goToTab` كانا يحفظان بلا فحص — فتمرّ حروف في رقم الموتور وهواتف بصيغة خاطئة).

### تاب الإحصائيات (بالترتيب، و`Show` يقرأ الترتيب والتسميات من التاب نفسه)
1. **المتوسطات اليومية** (رقم واحد لكلٍّ على `vehicles`): المعاملات `avg_daily_transactions` · الدعم `avg_daily_support` · الانتقال `avg_daily_trips` — كارت واحد بمودال واحد (`includes/daily-averages` مشترك مع العرض).
2. **عدد الانتقالات العادية** شهري — نوع إحصائية بمجموعة `vehicle_trips` (**معرّفه يختلف بين القواعد** → `VehicleColumns::tripsTypeId()` لا رقم ثابت). كان اسمه «عدد الانتقالات» وأرقامه بقيت كما هي.
2-ب. **عدد الانتقالات الفورية** شهري (طلب العميل 2026-10-18، هجرة `2026_10_18_000001`) — مجموعة `vehicle_instant_trips` و`VehicleColumns::instantTripsTypeId()`. **يظهر بجوار العادية في كل موضع** (قرار المستخدمة): التاب · العرض · تقرير إحصائيات السيارات (عمود + إجماليات + ترتيب، شاشة وPDF وExcel) · عمود التقرير المتعدد وسطر الـPDF الشامل · كارت الداشبورد (الشبكة صارت `xl:grid-cols-6`). **متوسط الانتقال اليومي بقي واحداً** بلا تقسيم (قرار المستخدمة).
3. **معاملات التوثيق** بقاعدة **`App\Support\VehicleTransactionPeriods`** (المصدر الواحد، قرار العميل):
   ```
   ٢٠٢٠ … ٢٠٢٥   رقم سنوي (month = NULL)
   ٢٠٢٦          رقم «يناير–سبتمبر» (month = NULL) + رقم لكل شهر من أكتوبر
   ٢٠٢٧ فصاعداً   رقم لكل شهر
   ```
   **إجمالي أي سنة = مجموع صفوفها** — فكل ما يجمع «آخر سنة» صحيح بلا معرفة بالقاعدة. ⚠️ **نوع المعاملات (`stat_types.id=1`) مشترك مع المقرات** — القاعدة في كود السيارات لا في `stat_types.period`. ⚠️ **حارسان**: خيارات منسدلة الشهر في الفورم + `Periods::allows()` عند الحفظ (الفورم يُزوَّر: `formPeriod` خاصية عامة). ⚠️ **فحص التكرار بالشهر** (`whereNull`/`where`) — القديم كان يتجاهل الشهر للنوع السنوي فيرفض أكتوبر بعد «يناير–سبتمبر».
4. بيع النماذج والحوافظ كما هما.

### التقارير
- **«السيارات العاملة أيام الجمع»** `reports.vehicle-friday` (`App\Reports\VehicleFridayWork`): ملخص محافظة × (تعمل · لا تعمل · لم يُحدَّد) لا يتأثر بفلتر الفئة + قائمة السيارات بفلتر الفئة (قائمة بيضاء) + PDF + Excel بورقتين.
- **«إحصائيات السيارات»** `reports.vehicle-statistics` (`App\Reports\VehicleStatistics`): سيارة × سنة تحت محافظتها — المتوسطات الثلاثة + الانتقالات والمعاملات في السنة + معاملات السنة السابقة، وإجمالي لكل محافظة وعام. ⚠️ **المتوسطات لا تُجمع** · ⚠️ **«—» (لم يُسجَّل) غير 0 (صفر مسجَّل)** في الشاشة والملفين · ⚠️ **السنة الجارية بلا عمود مقارنة** (قرار المستخدمة: تسعة أشهر بجوار سنة كاملة تُقرأ هبوطاً). Excel أرقام خالصة (`WithStrictNullComparison`).
  - **عمود «إجمالي الانتقالات»** (2026-10-22، طلب المستخدمة) = العادية + الفورية، في الشاشة والـPDF والـExcel وقابل للترتيب (`trips_all`). المجموع عبر **`VehicleStatistics::sumOrNull()`** (لا شيء مسجَّل = «—»، والصفر المسجَّل صفر) ويقرؤه التقرير التفصيلي أيضاً.
  - ⚠️ **على الموبايل كل الأعمدة ظاهرة والجدول يتمرّر أفقياً والاسم ثابت يميناً** (`max-sm:sticky`، وخلفيةٌ معتمة لصفوف الإجمالي، واسم المحافظة `sticky` داخل صفّها) — **استثناءٌ من نمط «سطرٌ تحت الاسم»** بطلب المستخدمة 2026-10-22: الإخفاء ترك «إجمالي الانتقالات» و«المعاملات» وحدهما على التطبيق. وقبلها كان الإطار `overflow-hidden` فقصّ الجدول بلا تمرير. مقيسٌ بعرض أندرويد ٣٦٠ **بسحب إصبع حقيقي** (`Input.dispatchTouchEvent` — `synthesizeScrollGesture` لا يعمل في headless، فجُرِّب على صفحة ضابطة أولاً).
- **«إحصائيات السيارات التفصيلية»** `reports.vehicle-statistics-breakdown` (`App\Reports\VehicleStatisticsBreakdown`، 2026-10-22، لم يُنشر): **مؤشرٌ واحد** (معاملات · عادية · فورية · إجمالي الانتقالات · نماذج · حوافظ) × **التجميع** (محافظة · سيارة تحت محافظتها) × **الفترة** (سنوي = عمود لكل سنة · شهري = شهور سنة) + عمود الإجمالي. المتوسطات اليومية خارجه (رقمٌ على السيارة لا سلسلة).
  - ⚠️ **مؤشرٌ واحد في المرة** (قرار المستخدمة): ١٢ شهراً × ستة مؤشرات لا تدخل شاشة ولا صفحة. والجدول **متقاطع** فيتمرّر داخل إطاره والاسم `sticky` (الاستثناء المقصود)، والـPDF أفقي دائماً.
  - ⚠️ **المعاملات تتبع `VehicleTransactionPeriods`**: شهري لسنة ≤ ٢٠٢٥ **مرفوضٌ برسالة** (`isUnavailable()`) لا جدولٌ فارغ، و٢٠٢٦ تبدأ بعمود «يناير–سبتمبر» (`month = NULL` ← مفتاح `PARTIAL_COLUMN = 0`).
  - **التجميع والفترة أزرارٌ ظاهرة لا منسدلات** (`reports/includes/segmented-radio` بنمط منتقي مستوى الدور، طلب المستخدمة 2026-10-22): خياران لكلٍّ منهما فيُريان معاً. أسماء الفترة قصيرة («سنوي» · «شهري») بلا سطر شرح (طلب المستخدمة) — الأسماء الطويلة كانت تنكسر أربعة أسطر.
  - **مدى الشهور في الشهري «من شهر … إلى شهر»** (`monthFrom`/`monthTo` · `monthRange()`): الشهر نفسه في الاثنين = شهرٌ واحد، والفارغ كل الشهور، والمقلوب يُعدَل. ⚠️ **عمود «يناير–سبتمبر» لمعاملات ٢٠٢٦ لا يُقسَم شهوراً**: يظهر **كاملاً باسمه** إن مسّه المدى (`includesPartialColumn()`) ويغيب إن لم يمسّه. ⚠️ **شهورٌ لم تأتِ بعد** (نوفمبر في أكتوبر) = رسالة `vbd_no_months_yet` في الشاشة والـPDF لا جدولٌ بلا أعمدة. والتجميع **ظاهرٌ مقفول** حين تُختار سيارة. صفّ الفلاتر الأول ثلاثة أعمدة لا أربعة.
  - **مدى المقارنة السنوية «من سنة … إلى سنة»** (`yearFrom`/`yearTo` · `yearRange()`، طلب المستخدمة 2026-10-22): الفارغ تلقائي، والتالف وخارج `FIRST_YEAR…الجارية` يُهمَل، والمقلوب يُعدَل، و«إلى» وحدها قبل أول رقم يبدأ المدى منها. يُطبَّق على الأعمدة والرأسي و**ملف البيانات الطويل** (`whereBetween` في `statQuery`).
  - السنوي التلقائي يبدأ من **أول سنةٍ فيها رقمٌ للمؤشر داخل النطاق** (لا أعمدة فارغة من ٢٠٢٠)، والشهري في السنة الجارية **حتى الشهر الحالي** بتوقيت القاهرة.
  - ⚠️ **«سُجِّل لها»** (عدد السيارات التي لها رقم في الفترة) بجوار «عدد السيارات» — إجمالي محافظةٍ ناقصة البيانات يبدو منخفضاً، والعمود يفرّق. وفي مستوى السيارة سطرٌ تحت إجمالي المحافظة.
  - Excel ورقتان: **الجدول** كالشاشة + **البيانات طويلةً** (محافظة · سيارة · مؤشر · سنة · شهر · قيمة)، و«إجمالي الانتقالات» يخرج فيها نوعين منفصلين ليجمعهما الجدول المحوري.
  - الفلاتر من الـsession (`vehicle_statistics_breakdown_filters`) تُفحص في `make()` بقوائم بيضاء (`METRICS`/`LEVELS`/`PERIODS`). صلاحيته `vehicles.export` كالقديم. **بلا ترتيب بالأعمدة** (لم يُطلب).
  - **الشكل الرأسي** (`isVertical()`، قرار المستخدمة: «كنت فاكرة الشهور رأسية»): **سيارةٌ واحدة** (فلتر «السيارة» الجديد، أياً كان التجميع) **أو محافظةٌ واحدة بتجميع المحافظة** ← الفترات صفوف من فوق لتحت، والأعمدة **عائلة المؤشر** (`FAMILIES`): العادية · الفورية · الإجمالي معاً، أو النماذج والحوافظ، أو المعاملات وحدها. الـPDF طولي فيه. والمتقاطع باقٍ للمقارنة بين محافظات/سيارات كثيرة — لا تعرض صفوفاً كثيرة رأسياً (٢٧ × ١٢ سطراً).
  - ⚠️ **منسدلة السيارات مقصورة على النطاق والمحافظات المختارة**، و**تضييق المحافظات يُسقط سيارةً خرجت منها** (`updatedGovernorateIds`)، وسيارةٌ مدسوسة من خارج النطاق لا تُرجع شيئاً (`whereKey` فوق النطاق في `vehicles()`).
  - **«إجمالي الانتقالات» في العرضي: ثلاثة أعمدة تحت كل فترة وتحت الإجمالي** (عادية · فورية · إجمالي — `splitSeries()`، طلب المستخدمة 2026-10-22). الصفوف تحمل `split[مؤشر] = {cells, total}` وإجماليات المحافظة والعام تجمعها. الشاشة والـPDF برأسين (الفترة `colspan=3` ثم الثلاثة)، والـExcel **صفّ رأسٍ واحد** («سبتمبر — عادية») ليبقى صالحاً للفلترة. باقي المؤشرات والرأسي بعمودٍ واحد.
  - **منسدلة المحافظات هي منسدلة لوحة العاملين بالتعاقد** (طلب المستخدمة): `contractors/reports/includes/multi-picker` بنصوص المحافظة، والبحث في السيرفر بـ`AttendanceReportQuery::filterOptions` (`governorateSearch`). وفيها **«تحديد الكل»** — بارامتر `selectAll` **اختياري مطفأ افتراضياً** في `multi-picker`، فشاشات العاملين لم تتغيّر. يحدّد **الظاهر بعد البحث** ويُبقي المختار من قبل. (الفارغ = كل المحافظات أصلاً، والزرّ لمن يريد التحديد صريحاً.)
  - الحارس `tests/Feature/Vehicles/VehicleStatisticsBreakdownTest.php` (٢٥). 📌 كُسِرت حراسات الرأسي الستة (السيارة · المحافظة الواحدة · العائلة · فلتر السيارة · إسقاطها · نطاق المنسدلة) وسقطت — **وأولها لم يسقط أولاً** (السيارة بالتجميع الافتراضي محافظةٌ واحدة أصلاً) فأُضيف اختبار «السيارة مع تجميع السيارة». وكُسِرت حراساته السبعة (الرفض · «يناير–سبتمبر» · النطاق · «سُجِّل لها» · نوعا الإجمالي · حدّ الشهر الحالي · أول سنة) وسقطت، ومعها حارسا العمود الجديد في القديم (الترتيب · الصفر).
- كلاهما: **المصدر الواحد يقرأ منه الشاشة والـPDF والـExcel**، والفلاتر من الـsession تُفحص في `make()` كأنها من العميل، والنطاق `allowedGovIdsFor()` (**`null` بلا حدّ · `[]` لا شيء**).
- **التقرير المتعدد**: أعمدة متوسطَي الدعم والانتقال + «الانتقالات (آخر سنة)». و**`VehicleColumns::lastYearStat()` مصدر «آخر سنة» الوحيد** (الـPDF الشامل كان يحسبها بنفسه).
- **«حتى الآن»** لآخر سنة إن كانت الجارية — في الأعمدة والداشبورد. ⚠️ **السنة الجارية بتوقيت القاهرة** (`VehicleColumns::currentYear()`) لا UTC.
- **الداشبورد**: كارت «عدد الانتقالات» بترتيب التاب + «حتى الآن». الكارت يعرض **آخر سنة فيها رقم** — فأول رقم ٢٠٢٦ يُسجَّل لسيارة واحدة يحلّ محلّ مجموع ٢٠٢٥ كله.
- بنود التقارير في السايدبار خلف **`Route::has`** (`@continue`).

### الترتيب بالضغط على الأعمدة (2026-10-15)
البنية المشتركة نفسها (`WithTableSorting` + `TableSort` + `sortable-th`) على قائمة السيارات وخمسة تقارير:
- **قائمة السيارات**: الاسم · المحافظة · النوع · نظام العمل · الحالة — والافتراضي صار **المحافظة بترتيبها المعتمد ثم الاسم** (كان «الأحدث»؛ قرار المستخدمة).
- **التقارير** (الافتراضي كما كان): العمل أيام الجمع · التراخيص (الافتراضي تاريخ الانتهاء) · التغطية · المتعدد · إحصائيات السيارات.
- ⚠️ **إحصائيات السيارات تُرتَّب داخل كل محافظة** (ترتيب في PHP لا SQL) — صفوف الإجمالي مقسومة بالمحافظة، والترتيب العابر لها يُفقدها معناها. و**«—» آخراً في الاتجاهين**.
- ⚠️ **الترتيب يصل للـPDF والـExcel**: الفلاتر + `sort`/`dir` في الـsession وتُفحص في `make()`/`rowsFor()` بقائمة بيضاء. **التراخيص والتغطية صار لهما `rowsFor()` ثابتة** يقرؤها الـPDF (كان يكرّر الاستعلام بنفسه فيخالف الشاشة). و**PDFا التقرير المتعدد يحفظان ترتيب المعرّفات** المرسَلة (مأخوذة من استعلام الشاشة المرتَّب) بدل ترتيبهما الخاص.
- **تاريخ انتهاء الترخيص ليس عمود ترتيب** (التراخيص والمتعدد): ترتيبه التنازلي يضع «بلا تاريخ» أولاً على MySQL، وهو الافتراضي في تقرير التراخيص أصلاً (الضغطة الثالثة تعود إليه).
- **`TableSort::related($table, $column, $base, $fk)`** — عمود جدول مرتبط كاستعلام فرعي (المحافظة بـ`order`). استعمله بدل كتابة الـsprintf يدوياً (كانت ثلاث نسخ).
- **`sortable-th` يقبل `activeClass`/`hoverClass`** لرأسٍ ذهبي الخلفية (الذهبي النشط الافتراضي يختفي عليه) — فئات حرفية في القالب المستدعي.
- الحرّاس: `VehiclesIndexSortingTest` (٦) · `VehicleReportsSortingTest` (١٠) · `LicensesCoverageSortingTest` (١٠) · `MultiVehicleSortingTest` (٥ — يلتقط بيانات قالب الـPDF بـ`View::composer`). 📌 كُسِر كل حارس فسقط.
- ✅ **الترتيب الطبيعي لأسماء السيارات** (`App\Support\NaturalSort`): «سيارة … 2» قبل «سيارة … 10» — كانت تُرتَّب نصياً (10 · 11 … 19 · 2 · 20 … 9) وأسماء السيرفر كلها «سيارة التوثيق المتنقل N». المعنى: النص بلا **الرقم الأخير** ← الرقم كعدد ← الاسم. **يتفرّع بالمحرّك**: REGEXP في MySQL (8.0+؛ السيرفر 8.0.46 والمحلي 8.4) و`rtrim` بالأرقام في sqlite. مطبَّق على الترتيب بالاسم **والافتراضي** في القائمة والتقارير الخمسة ومنسدلة السيارات في المتعدد، و`strnatcmp` في ترتيب إحصائيات السيارات (PHP). ⚠️ **أي ترتيب جديد بأسماء السيارات يستعمل `NaturalSort::columns()`/`orderBy()`**. الحارس `NaturalNameSortTest` (٤)، وفرع MySQL جُرِّب على المحلي والسيرفر بالأسماء الحقيقية.
- 📌 **الاختبارات على sqlite والسيرفر MySQL**: استعلامات الترتيب (استعلامات فرعية) شُغِّلت على السيرفر بسكربت يُقلع Laravel — الصفحات بلا دخول تردّ ٣٠٢ فلا تبلغ الـSQL.

### ✅ نطاق المحافظات: «بلا محافظات = لا شيء» في التقارير (2026-10-15)
كان `->when($allowedGovIds, …)` في ٣٠ موضعاً (١٧ ملفاً: ٩ تقارير مقرات وسيارات + مصفوفتا عدد الأجهزة + كنترولرات الـPDF) — **المصفوفة الفارغة تُقرأ «بلا حدّ»** فيرى مستخدمٌ بصلاحية وبلا محافظات الجمهورية كلها. صار `!== null` (لم تُستغلّ على السيرفر قبل الإصلاح).
- ⚠️ **أي نطاق جديد يُكتب `->when($ids !== null, …)`** — `null` بلا حدّ (super-admin) · `[]` لا شيء.
- **قائمتا المقرات والسيارات كانتا سليمتين** — نطاقهما `Collection` (`pluck('id')` بلا `->all()`)، والكائن الفارغ «صادق» في PHP. 📌 الفرق بين السليم والمعيب كان `->all()` وحده.
- **تنبيه `livewire.partials.no-governorates-notice`** أول ١٧ شاشة (التقارير كلها + القائمتان): «حسابك غير مربوط بأي محافظة» — الشاشة الفارغة بلا سبب تُقرأ عطلاً. لا يظهر لـsuper-admin.
- **لا منع في فورم المستخدم** (قرار المستخدمة): قد تأتي صلاحية مستقبلاً لا تعتمد على المحافظات.
- **صفحات السجلّ الواحد تفحص المحافظة** (`App\Support\GovernorateScope::allows`): عرض المقر · **إحصائيات المقر** (صفحة إدخال) · PDF المقر · عرض السيارة — كانت تفحص الصلاحية وحدها، فيفتح صاحب `offices.view` مقرّ أي محافظة برقمه. الفحص **قبل تسجيل العرض** فلا يُسجَّل عرضٌ مرفوض. ⚠️ **أي صفحة جديدة تفتح سجلاً بمعرّفه في الرابط تستدعيها.** (سجلّ النشاط وقتها: ١٥ عرضاً لمستشارٍ لمقرات المنيا وأسيوط قبل أن تُرفعا من محافظاته في أكتوبر — لا تسرّب.)
- الحارسان `tests/Feature/Reports/NoGovernoratesScopeTest.php` (٢٠ — التقارير التسعة بلا محافظات وبمحافظته · القائمتان · super-admin) و`tests/Feature/RecordPagesScopeTest.php` (١٧ — الصفحات الأربع: محافظته · أخرى · بلا محافظات · super-admin · لا تسجيل للمرفوض؛ 📌 حُذف كل حارس على حدة فسقط). 📌 أُرجِع الكود القديم فسقطت التسعة، وحُذف التنبيه فسقطت عشرة. كنترولرات الـPDF مُصلَحة بالاستبدال نفسه (عُدَّ) بلا اختبار مستقل.

### الاختبارات
`php artisan test tests/Feature/Vehicles` — **٩٣ اختباراً** (`EngineNumberAndFridayTest` · `MobilityBagTest` · `FridayWorkReportTest` · `VehicleStatisticsTest` · `VehicleStatsReportsTest` · `VehicleStatisticsReportTest` · `SavedNameBarTest`). 📌 كُسِرت حراساتها عمداً وسقطت — وثلاثة لم تسقط أولاً فقُوّيت: كسرٌ لم يُطبَّق (نمط sed لم يطابق — **تأكّد من عدد الاستبدالات**)، و`Periods::allows()` محجوبة خلف تحقق الفورم فأُضيف اختبارها المباشر، وصفر الـExcel يُفحص في الملف لا في `array()`.

---

## موديول الشئون المالية 🔨 **قيد البناء — المرحلة أ منشورة (2026-11-07، `c4cbda7`)**

**المرجع الواحد للبناء: [`documentation/finance-system.md`](documentation/finance-system.md)** (مصدره ورقة العميل `documentation/new.jpeg` ورسائله). صفحة شرح: https://claude.ai/artifact/KLRa4TEAJS83c2Tck2oRp6
- فرعٌ مستقل بأربع صفحات: **أبنية المحاكم** (مجموع ٨ عناصر إلزامية) · **الميكنة (الوزير)** · **اتصالات** (رصيد افتتاحي + إيراد ومنصرف ورصيد مرحَّل لا يكون سالباً) · **وزارة المالية**.
- رقمٌ واحد للجمهورية (بلا محافظات) · جنيه صحيح · من أكتوبر ٢٠٢٦ **بترتيب الشهور** · السنة المالية يوليو–يونيو.
- **أمر الدفع وصورته الإجبارية** في فورم الشهر · **الشهر يُقفل لحظة حفظه** والتصحيح بـ`finance.edit` وحدها (لا مدة ولا اسم دور) بسببٍ إجباري في سجلّ قبل/بعد · بلا اعتماد · الملاحظات على الشهر وتُقفل معه.
- أربع صلاحيات `finance.view/create/edit/delete`.
- **سبع مراحل** (القسم ٧ في المرجع): أ الهيكل · ب الإدخال على الحسابين البسيطين (بأوامر الدفع والقفل) · ج التصحيح والسجلّ · د أبنية المحاكم · هـ اتصالات · و الملاحظات · ز التقارير.
- **المرحلة أ (الهيكل) ✅**: هجرة `2026_11_07_000001` (جدول `finance_accounts` بأربعة صفوف ثابتة `key`+`kind` — الاسم في `fin_account_{key}` لا في الجدول · `court_building_items` بالثمانية · الصلاحيات الأربع). فرع `finance` دخوله `finance.court-buildings` بـ`finance.view` وحدها. أربع صفحات (`App\Livewire\Finance\{CourtBuildings,Mechanization,Telecom,MinistryOfFinance}` فوق trait `Concerns\IsAccountPage`) سقالةٌ بحراسة حقيقية. عناصر أبنية المحاكم `court-building-items.*` تحت «إدارة النظام» **سوبر أدمن وحده** (نمط العطلات الرسمية — لا صلاحية خامسة).
  - ⚠️ `CourtBuildingItem::isInUse()` يفحص وجود جدول `finance_month_items` (عمود `court_building_item_id`) — **المرحلة د تُنشئه بهذا الاسم** فيصير الحارس حقيقياً. ولا يُعطَّل ولا يُحذف آخر عنصر مفعَّل.
  - الحارس `tests/Feature/Finance/FinanceFoundationTest.php` (١٧) — 📌 كُسِرت حراساته الاثنا عشر وسقطت، وحارس `role:super-admin` على الراوت طبقة احتياط خلف `mount()`.
- **المرحلة ب (إدخال الميكنة ووزارة المالية) ✅ منشورة 2026-11-07 (`e4f81d1`)**: هجرة `2026_11_07_000002` (`finance_months` بـ`UNIQUE(account, month)` و`amount` nullable · `finance_payment_orders` · `finance_attachments`). صفحة الحساب جدول شهور **السنة المالية** (`?year=` يُفحص) وإجماليها بالتفقيط، و`Finance\MonthEntry` (`finance.entry` · `/finance/{slug}/entry`) فورم ← **شاشة تأكيد** بالتفقيط وتنبيه القفل ← حفظ. المصدران الواحدان `App\Support\Finance\FinanceCalendar` (الشهر التالي · السنة المالية · الشهر الجاري **بتوقيت القاهرة**) و`AmountInWords`.
  - ⚠️ **الشهر يحسبه النظام** (`nextMonth`) ويُعاد حسابه عند الحفظ تحت قفل صفّ الحساب — شهرٌ أدخله غيره في الأثناء يُرفض. **ولا يُدخَل شهرٌ لم يبدأ** (الجاري مسموح).
  - ⚠️ **المبلغ**: الأرقام العربية وفواصل الآلاف تُقبل، و**النقطة لا تُحذف** — «12.5» كانت ستصير 125 صامتة.
  - ⚠️ **صور أوامر الدفع على قرص `finance` الخاص** (`storage/app/private/finance`، في `config/filesystems.php`) لا `public`، وتُقرأ عبر `FinanceAttachmentController` بحارس `finance.view`. الملفات تُخزَّن داخل المعاملة وتُحذف إن تراجعت.
  - **اسم الصورة عند تنزيلها من بياناتها** (`FinanceAttachment::downloadName()` — «الحساب - الشهر - أمر الرقم - ن.jpg»)، يُحسب لحظة التنزيل فيتبع تصحيح الرقم، والأصلي (اسم الكاميرا) باقٍ في `original_name` للمراجعة. ⚠️ «/» في رقم الأمر تصير «-».
  - **صفحة الحساب** (طلب المستخدمة بعد نموذج مصوَّر): كارتا ملخّص (إجمالي السنة بالتفقيط وشريط «ن من ٩ شهور مُدخَلة» · الشهر التالي وزرّ إدخاله، أو «يُفتح من أول أيامه») ثم الجدول: المُدخَل بقفلٍ صغير · الشهر التالي إن بدأ بزرّ · **وما بعده سطرٌ واحد مطويّ** («٧ شهور تالية (ديسمبر 2026 – يونيو 2027)») — سبعة أسطر «لم يبدأ» كانت تملأ الصفحة. صور الأمر مصغّرةٌ متراكبة تفتح العارض (`partials/payment-orders-cell` + `attachment-links`)، والتاريخ في `<span dir="ltr">` منفصلاً عن الساعة (كانا يُقلبان).
  - **صفحة الإدخال «ورقة واحدة»** (طلب المستخدمة بعد نموذجين مصوَّرين): كارتٌ واحد — الشهر رأسه، والمبلغ وأمر الدفع متجاوران، و«حفظ الشهر» في تذييله — **والتأكيد نافذةٌ فوق الفورم** (`$reviewing`) لا صفحةٌ تحلّ محلّه. الصور مربعاتٌ مصغّرة برقمها و✕ (الخمس في صفٍّ واحد).
  - **صور فقط في أمر الدفع** (قرار العميل 2026-11-07: لا PDF) — `FinanceAttachment::FILE_RULES` = `image` + `jpg,jpeg,png,webp`. ⚠️ **فحص `isPreviewable()` باقٍ في القالب**: ملفٌّ غير صورة يصل مباشرةً في `orderFiles` فتُسقط معاينتُه الصفحة (والحفظ يرفضه). **ورقم أمر الدفع أرقام فقط** (قرار المستخدمة) — `oninput` يحذف غيرها ويوحّد العربية، والخادم `regex:/^\d{1,30}$/`. **وخانة المبلغ** تحذف الحروف أثناء الكتابة **وتُبقي النقطة** (يرفضها الخادم).
  - **الشهر بمبلغ صفر بلا أمر دفع** (قرار المستخدمة 2026-11-07): خانة `noOrder` تظهر للصفر وحده، وتُفكّ تلقائياً إن تغيّر المبلغ، و⚠️ **الخادم يرفضها مع مبلغٍ غير الصفر** (القيمة تصل من المتصفح). **وأمر الدفع بمبلغ الشهر كله** (لا مبلغ على الأمر — «أظن»، يُؤكَّد مع العميل).
  - **تنبيهات شاشة المراجعة** (`MonthEntry::reviewWarnings`) — **تنبّه ولا تمنع**: رقم أمر دفع مسجَّل من قبل (أي حساب) · مبلغ يتجاوز ٣ أضعاف الشهر السابق أو ينزل عن ثلثه (`AMOUNT_JUMP_FACTOR`) · أمر دفع أقدم من الشهر بأكثر من شهر. ⚠️ الشهر السابق يُقرأ **بنطاق لا مساواة** (`'Y-m-d 00:00:00'` على sqlite) — المساواة أسقطت التنبيه في الاختبار.
  - **التصحيح والحذف للسوبر أدمن وحده** (هجرة `2026_11_07_000003` تسحب `finance.edit`/`finance.delete` من `admin` — الأولى منحته الأربع كباقي الموديولات).
  - ⚠️ **صور أوامر الدفع في النسخ الاحتياطي** (2026-11-07): `/usr/local/bin/db-backup.sh` على السيرفر يضمّ `storage/app/private/finance` إلى tar الوسائط (ويُنشئه بـ`install -d -o www-data` — `mkdir` من root يتركه بلا كتابة لـPHP؛ النسخة السابقة `/root/db-backup.sh.before-finance`)، و`D:\Projects\Rern\backup-offices.ps1` يسحبه إلى `storge.officesinance` **بلا `-delete`** وخارج اللقطات (مزامنة اللقطة بـ`-delete` كانت ستمحوه). **أي قرصٍ خاص جديد يُضاف للسكربتين.**
  - **عارض الصور في صفحة الحساب** (طلب المستخدمة): الضغط على «صورة ن» يفتحها فوق الصفحة (الصورة أو الـPDF في iframe)، ويتنقّل بين صور الأمر الواحد (الأسهم والكيبورد)، وزرّ **الإغلاق على الصورة نفسها أعلاها في المنتصف**، و«تنزيل» يطلب `?download=1` (مرفقاً لا معروضاً). الروابط في `finance/partials/attachment-links` للشاشة والموبايل معاً. ⚠️ `chaperone('month')`/`chaperone('paymentOrder')` على العلاقتين — اسم الصورة يقرأ أمرها وشهره، وبدونهما استعلامٌ لكل صورة (ولا يُخمَّن اسم العكس فيلزم ذكره).
  - **صفحة الإدخال** (طلب المستخدمة: «حاسة إنها عشوائية»): الشهر كبيراً في رأسها مع السنة المالية وخطوتين مرقّمتين، والمبلغ وأوامر الدفع في كارتٍ واحد، وكل أمر سطرٌ (رقم · تاريخ · صورة).
  - ⚠️ **الرفع على مسار متداخل** (`wire:model="picked.{i}"`) لكل أمر، و`updatedPicked` ينقل كل ما وصل إلى `orderFiles` ثم يُفرّغ.
  - 📌 **لا تُقدِّم الساعة في اختبارٍ فيه رفع ملفات**: `travelTo` لتاريخٍ مستقبلي يجعل Livewire يعدّ ملفاته المؤقتة منتهية فيضيع اسمها الأصلي (يخرج بايتات مشوّهة). الاختبار على **٥ نوفمبر ٢٠٢٦** — ماضٍ يبقى صالحاً.
  - ⚠️ **حذف الشهر (المرحلة ج) يحذف صوره بالموديل لا بـ`cascadeOnDelete` وحده** — الأخير لا يُطلق حدث `deleted` فتبقى الملفات يتيمة.
  - الحارس `tests/Feature/Finance/MonthEntryTest.php` (٣١) — 📌 كُسِرت حراساته التسعة عشر وسقطت.
- **المرحلة ج (التصحيح والحذف والسجلّ) ✅ 2026-11-08، لم تُنشر** — بلا هجرة:
  - **التصحيح في `MonthEntry` نفسه** (`finance.correct` · `/finance/{slug}/{Y-m}/correct` · `finance.edit`): الفورم معبّأٌ بالمحفوظ، والصور المحفوظة في `kept` بجوار الجديدة، و**سببٌ إجباري** (٥ أحرف فأكثر)، ونافذة التأكيد تعرض المبلغ القديم مشطوباً. الشهر نفسه لا يتغيّر.
  - ⚠️ **`kept` يصل من المتصفح فيُصفّى في `validateEntry`** على صور أمر هذا الصفّ فعلاً — معرّفٌ مدسوس من شهرٍ آخر كان يُعدّ صورةً فيمرّ أمرٌ بلا صورة. ومعرّف الأمر الغريب يُعامَل أمراً جديداً.
  - ⚠️ **تصحيحٌ لا يغيّر شيئاً يُرفض** (`ValidationException` داخل المعاملة يُرجعها) — وإلا امتلأ السجلّ بأسبابٍ بلا تغيير.
  - ⚠️ **صار الحذف لأي شهر** (طلب المستخدمة 2026-11-19، بـ`finance.delete` وهي للسوبر أدمن وحده): `FinanceCalendar::nextMonth` = **أول شهرٍ ناقص** فالمحذوف من الوسط يعود أولاً للإدخال · اتصالات: الحذف يُرفض إن صار ما بعده سالباً (`TelecomLedger::firstNegative(skip:)`)، وإعادة إدخال الثغرة مرحَّلها `balanceBefore` لا رصيد آخر شهر ويُفحص ما بعدها (`insert:`) · الشهر من دفتر الصفحة (`monthOfPage`) · الملاحظة على شهرٍ مقفول بعد الثغرة مقبولة لصاحب التصحيح. الحُرّاس في `MonthCorrectionTest`/`TelecomLedgerTest`/`FinanceUnitsPagesTest` — 📌 كُسِرت ستة وسقطت، وحارس ملاحظة ما بعد الثغرة أُضيف له اختبار. **وما يلي القرار القديم:**
  - **الحذف لآخر شهرٍ مُدخَل وحده** (قرار المستخدمة 2026-11-08 — أُلغي 2026-11-19) من صفحة الحساب (`confirmDelete`/`deleteRow` في `IsAccountPage`) بسببٍ إجباري — **وخانة السبب في المودال المشترك** (`delete-modal` يقبل `$deletingReasonModel` اختيارياً). و«آخر شهر» يُعاد فحصه **تحت قفل الحساب** (شهرٌ أُدخل والمودال مفتوح يجعله في الوسط).
  - ⚠️ **الصور تُحذف بالموديل** (`FinanceMonth::booted` ← الأوامر ← `FinancePaymentOrder::booted` ← الصور) — `cascadeOnDelete` وحده يترك الملفات يتيمة.
  - **السجلّ `App\Support\FinanceHistory`** على `activity_log` باسم `finance` و**بلا subject** (الحساب والشهر في الخصائص) — سجلّ داشبورد المقرات يعرض كل subject غير المستخدم والدور. يُعرض في صفحة الحساب: علامة «عُدِّل N» تفتح صفّاً تحت الشهر (مَن · متى · السبب · المبلغ مشطوباً ← الجديد · الأمر · الصور)، **ويبقى على الشهر المحذوف** حين ينتظر إعادة إدخاله.
  - **العلامة تعدّ الاثنين** («عُدِّل ١ · حُذف ١»). **السجلّ الأحدث أولاً، ولكل حدثٍ رقم وقوعه** (ثابت) وشارة «الأحدث»، و**سطر «الأصل»** (أول ما أُدخل ومُدخِله) تحت تصحيحات الصفّ الحالي — `splitAtDeletion` يقسم عند آخر حذف **بالترتيب لا بالوقت** (الأوقات تتساوى في الاختبارات). يراه كل صاحب `finance.view` (قرار: الرقم المصحَّح لا يُعرض كأنه الأصل).
  - الحارس `tests/Feature/Finance/MonthCorrectionTest.php` (١٩) — 📌 كُسِرت حراساته وسقطت (وحارس رقم الحدث لم يسقط أولاً — «2» مجرّدةً تطابق أي مكان — فقُوّي بفحص الدائرة نفسها).
- **المرحلة د (أبنية المحاكم) ✅ 2026-11-08، لم تُنشر** — بنموذجٍ مصوَّر وافقت عليه:
  - هجرة `2026_11_08_000001`: جدول `finance_month_items` (الشهر cascade · العنصر `restrictOnDelete` · `UNIQUE` باسمٍ قصير `fin_month_items_unique` — ⚠️ **المولَّد تلقائياً تجاوز حدّ MySQL (٦٤ حرفاً) وsqlite لم يكشفه**؛ جُرِّبت ذهاباً وإياباً على MySQL المحلي). فصار حارس حذف العنصر (`isInUse`) حقيقياً.
  - **`finance_months.amount` يبقى الإجمالي** محسوباً عند الحفظ — صفحة الحساب والسنة والتنبيهات تقرأ عموداً واحداً للحسابات كلها.
  - `MonthEntry`: `itemIds` (`#[Locked]`) + `items` [معرّف ← قيمة]. **العناصر من `itemIds` لا من مفاتيح ما وصل** (مفتاحٌ مدسوس يُهمَل، والمحذوف من المتصفح يبقى مطلوباً). الإدخال: المفعَّلة بترتيبها · **التصحيح: عناصر الشهر نفسه وما أُضيف بعده من المفعَّلة** (المعطَّل بعده يبقى بقيمته، والجديد يظهر فارغاً **واختيارياً** (`optionalItemIds`): فارغه لا يُحفظ ولا يدخل الإجمالي فلا يتغيّر الشهر — «اللي دخل ميتأثرش» — وقيمته تُنشأ بـ`updateOrCreate` — بلاغ المستخدمة 2026-11-17: عناصر أُضيفت على السيرفر لم تظهر في تصحيح شهر الإسماعيلية). الإجمالي يُحسب حيّاً مع التفقيط.
  - ⚠️ **علاقة `FinanceMonth::items()` فيها join** (للترتيب بترتيب العنصر) — فالتحديث بـ`FinanceMonthItem::where` لا عبرها (sqlite لا يقبل UPDATE بـjoin).
  - **أمر الدفع بالإجمالي كله** (أكّدته المستخدمة 2026-11-10).
  - السجلّ يحفظ العناصر **بأسمائها وقت الحفظ** ويسمّي المتغيّر منها قبل الإجمالي. صفحة الحساب: زرّ «العناصر» يفتح الثمانية في عمودين (١–٤ · ٥–٨) والصفر باهت.
  - الحارس `tests/Feature/Finance/CourtBuildingsEntryTest.php` (٨) — 📌 كُسِرت حراساته العشرة وسقطت.
- **المرحلة هـ (اتصالات) ✅ 2026-11-10، لم تُنشر** — بنموذجٍ مصوَّر وافقت عليه:
  - هجرة `2026_11_10_000001`: `finance_months.income` + `finance_accounts.opening_balance/opening_set_by/opening_set_at` (جُرِّبت ذهاباً وإياباً على MySQL). **في الشهر `amount` المنصرف و`income` الإيراد** — فما يغطيه أمر الدفع وخانة «بلا أمر دفع» وتنبيه المبلغ البعيد تعمل كما هي على المنصرف.
  - ⚠️ **أمر الدفع «بالمنصرف» افتراض** (المستخدمة: «نسأل العميل»)، والتغيير صغير إن اختلف.
  - **`App\Support\Finance\TelecomLedger` المصدر الواحد للمرحَّل**: `chain()` (السلسلة من الافتتاحي **لحظيةً لا مخزَّنة**) · `closingBalance` · `carriedInto` · `firstNegative($overrides, $opening)` لفحص تصحيحٍ قبل حفظه.
  - ⚠️ **الرصيد لا يكون سالباً**: الإدخال (المنصرف ≤ المرحَّل + الإيراد) يُفحص عند المراجعة **ويُعاد داخل المعاملة بعد قفل الحساب** · تصحيح الشهر وتصحيح الافتتاحي يفحصان السلسلة كلها والرسالة تسمّي أول شهرٍ سالب · الحذف لآخر شهرٍ وحده فلا يُنتج سالباً. ⚠️ **قفل الحساب أولاً في التصحيح أيضاً** (ترتيب الإدخال والحذف) — وإلا تعارض قفلين.
  - **الرصيد الافتتاحي** في صفحة الحساب (`saveOpening` بـ`finance.create` **مرة واحدة تحت قفل** · `correctOpening` بـ`finance.edit` وسبب وسجلّ بمفتاح `FinanceHistory::OPENING`). لا شهر يُفتح قبله (`FinanceAccount::needsOpening()` في الفورم وزرّ الإدخال).
  - الفورم: إيراد ومنصرف + مربع حساب حيّ (المرحَّل + الإيراد = المتاح − المنصرف = الرصيد، والسالب أحمر). الصفحة: كارت الرصيد الحالي وإيراد السنة ومنصرفها، وجدول بالمرحَّل والإيراد والمنصرف والرصيد وصفّ الافتتاحي أوله (partials `ledger-*`).
  - الحارس `tests/Feature/Finance/TelecomLedgerTest.php` (١١) — 📌 كُسِرت حراساته الخمسة عشر وسقطت. وإعادة الفحص داخل المعاملة طبقة احتياط للتزامن خلف فحص المراجعة.
- **المرحلة و (الملاحظات) ✅ 2026-11-10، لم تُنشر** — بلا نموذج (طلبت التنفيذ مباشرة) وبالاقتراحات الثلاثة التي وافقت عليها:
  - هجرة `2026_11_10_000002`: جدول `finance_notes` **على الحساب والشهر لا على صفّ الشهر** (ملاحظة على شهرٍ لم يُدخَل · تبقى إن حُذف وأُعيد).
  - **الحُرّاس في `FinanceNote`** (`canAdd` · `canBeEditedBy` · `canBeDeletedBy`) والإجراءات تستدعيها: والشهر مفتوح يضيف صاحب `finance.create` **ويعدّل ويحذف كاتبها وحده**؛ وبعد قفل الشهر الإضافة والتعديل بـ`finance.edit` والحذف بـ`finance.delete`. والإضافة على شهرٍ بين أول شهر والشهر التالي وحدهما.
  - ⚠️ **الصلاحية تُعاد عند الحفظ**: تعديلٌ بدأ والشهر مفتوح ثم قُفل يُرفض. ومعرّف الملاحظة من المتصفح يُقرأ **مقصوراً على حساب الصفحة** (`noteOf`).
  - **خانة ملاحظة اختيارية في فورم الإدخال** (الإدخال وحده) — تُحفظ مع الشهر في معاملته.
  - **تعديل/حذف ملاحظة شهرٍ مقفول يُسجَّل** في سجلّ الشهر (`FinanceHistory::recordNote` · `note_edited`/`note_deleted`) **بلا سبب**، والعلامة «ملاحظات N». ⚠️ **«الأصل» يُقرأ من أقدم تصحيح أرقام** لا أقدم حدث، و**حذف الملاحظة لا يقسم السجلّ** (حذف الشهر وحده).
  - الصفحة: زرّ 💬 بعددها بجوار الشهر يفتح صفّها تحته (التعديل في مكانه · الحذف بالمودال المشترك بلا خانة سبب).
  - الحارس `tests/Feature/Finance/FinanceNotesTest.php` (٩) — 📌 كُسِرت حراساته الخمسة عشر وسقطت (وحارس «الأصل» لم يسقط أولاً — حدث الملاحظة كان أحدث من التصحيح — فقُدِّم في الاختبار).
- **الوحدات الحسابية (ملف العميل `documentation/الشئون المالية.docx` 2026-11-11)** — أبنية المحاكم صار مجموع ست وحدات، كلٌّ تُدخل العناصر الثمانية لنفسها. الخطة ثلاث دفعات (١ الأساس · ٢ شهور الوحدات وصفحة الإجمالي · ٣ التقارير PDF وExcel)، ثم رسالةٌ للعميل بإنشاء ثلاثة أدوار (الحسابات العامة + وحدة القاهرة · وحدة حسابية لخمسة مستخدمين · عرض فقط) وربط كل مستخدم بوحدته.
  - **الدفعة ١ (جزءان منها)**: صفحة `finance-units.*` تحت «إدارة النظام» (سوبر أدمن · هجرة `2026_11_11_000001` تزرع الست · `FinanceUnit::isInUse` يفحص عمود `finance_months.finance_unit_id` الآتي في الدفعة ٢). و**الصلاحيات الثماني** (هجرة `2026_11_11_000002`): `finance.accounts.view/create` · `finance.court-total.view` · `finance.units.view/create` · `finance.edit/delete` · `finance.reports` — **والمصدر الواحد `App\Support\Finance\FinanceAccess`** (`canView`/`canEnter` بحساب الصفحة). ⚠️ الهجرة لا تُفقد دوراً شيئاً (العرض ← الثلاث · الإدخال ← الاثنتان · الأربع كلها ← + التقارير) ثم تحذف `finance.view/create`. ⚠️ أبنية المحاكم تُدخل بـ`units.create` **مؤقتاً** حتى شهور الوحدات. ⚠️ `units.view` ليست في `permissions` الفرع بعد — لا صفحة وحدة يهبط عليها.
  - الأدوار على السيرفر قبل التقسيم (2026-11-11): super-admin · Head of · Boss · مستشار المخازن (عرض) · «الشئون المالية» (عرض + إدخال، **بلا تصحيح ولا حذف**).
  - الحارسان `FinanceUnitsTest` (٨) و`FinanceFoundationTest` (٢٦) — 📌 كُسِرت حراسات الجزأين العشرون وسقطت.
  - **وجزء الوحدات في فورم المستخدم** (هجرة `2026_11_11_000003` جدول `finance_unit_user` · `User::financeUnits()` · `PermissionGroups::needsFinanceUnits` بصلاحيتي الوحدات بعينهما): القسم يظهر لدور الوحدات وحده، **إلزامي** (الفارغ = لا وحدة)، ويُصفَّر بتغيير الدور وعند الحفظ لدورٍ بلا وحدات. الحارس في `FinanceUnitsTest` (١٣) — 📌 كُسِرت حراساته التسعة وسقطت.
  - **الدفعة ١ اكتملت** (منشورة `47364a6` + `7e8fe2a`).
  - **الدفعة ٢ (شهور الوحدات وصفحة الإجمالي) ✅ 2026-11-12، لم تُنشر** — بنموذج «الشهور × الوحدات» الذي اختارته:
    - هجرة `2026_11_12_000001`: `finance_months.finance_unit_id` (`restrictOnDelete` — صار `FinanceUnit::isInUse` حقيقياً) + `finance_notes.finance_unit_id`. ⚠️ **التفرّد (الحساب · `unit_key` · الشهر)** و`unit_key` عمودٌ مولَّد `COALESCE(finance_unit_id, 0)`: MySQL يعدّ NULL متمايزة فقيدٌ على العمود مباشرةً كان يقبل شهرين للحساب ذي المبلغ الواحد (جُرِّب على MySQL: التكرار بلا وحدة وبوحدة مرفوض، ووحدتان في الشهر نفسه مقبولتان). والقيد الجديد يُنشأ قبل حذف القديم (فهرس المفتاح الأجنبي).
    - **الدفتر = الحساب + الوحدة**: `FinanceMonth::scopeForUnit` و`FinanceCalendar::nextMonth($account, $unitId)` — كل وحدة ماشية بشهورها، وآخر شهرٍ يُحذف **داخل الوحدة**، والسجلّ (`properties.unit`) والملاحظات بالوحدة.
    - `FinanceAccess`: `canViewUnit`/`canEnterUnit` (الصلاحية **و** الربط؛ السوبر أدمن بلا ربط؛ المعطَّلة لا تُدخل) · `viewableUnits` · `canViewMonth` لصور الأوامر (عارض الإجمالي أو صاحب الوحدة). و`canEnter` على أبنية المحاكم صار لملاحظات صفحة الإجمالي وحدها (عرضه + إدخال الوحدات).
    - صفحة الوحدة `Finance\Unit` (`finance.unit`) بالـtrait نفسه (`unitId` #[Locked])، والإدخال والتصحيح `finance.unit-entry`/`finance.unit-correct` بـ`MonthEntry` (`?FinanceUnit`). ⚠️ **أبنية المحاكم لا تُدخَل بلا وحدة** (`finance.entry/court-buildings` ← ٤٠٤).
    - صفحة الإجمالي `CourtBuildings` (render خاصّ · `court-total.blade.php`): **الوحدات صفوف والشهور أعمدة** (قُلبت 2026-11-12 بطلب المستخدمة، `f76e263`) + صفّ «الإجمالي» وعمود «إجمالي السنة» · حالة الشهر في رأس عموده (مكتمل · ٥ من ٦ · لم ينتهِ) · صفّا «العناصر» و«الملاحظات» أزرارٌ تفتح **لوحاتٍ تحت الجدول لا صفوفاً داخله** (صفٌّ بعرض الجدول المتمرّر يقع خارج شاشة الموبايل؛ المحتوى في `partials/items-sum-panel` و`notes-panel`) · أقدم شهرٍ **منتهٍ** لم يكتمل · رابط الوحدة على اسمها لما يفتحه المستخدم وحده. «مكتمل» = الوحدات **المفعَّلة**، والتأخير على الشهر المنتهي وحده. الجدول يتمرّر أفقياً داخل إطاره وعمود الوحدة `sticky` (الاستثناء المقصود — مقيس بعرض ٣٩٠ داخل iframe: Chrome headless لا ينزل عن ~٥٠٠). ⚠️ **ملاحظات الإجمالي بلا وحدة** — غير ملاحظات صفحات الوحدات.
    - الفرع: `finance.units.view` في `permissions`، و`finance.my-unit` يحوّل صاحب الوحدات وحدها إلى أول وحدةٍ له. القائمة الجانبية: وحدات المستخدم تحت أبنية المحاكم.
    - الحارس `tests/Feature/Finance/FinanceUnitsPagesTest.php` (١٤) + إعادة كتابة `CourtBuildingsEntryTest` على الوحدة — 📌 كُسِرت حراساته الستة عشر وسقطت (واثنان لم يسقطا أولاً: كسرٌ لم يُطبَّق، وملاحظةٌ على شهرٍ لا يظهر صفّه في الوحدة الأخرى فقُدِّمت لأكتوبر).
    - ⚠️ **بعد النشر**: دور «الشئون المالية» على السيرفر معه صلاحيتا الوحدات ومستخدمه **بلا وحدة** — يُربط من فورم المستخدم. ثم رسالة العميل بالأدوار الثلاثة.
- **الحسابات الأربعة على الوحدات (طلب العميل 2026-11-15)** — الميكنة ووزارة المالية واتصالات تُدخلها الوحدات الست «زي أبنية المحاكم بالظبط»، كل وحدة حساباتها الأربعة. قرارات المستخدمة:
  - **الإجمالي العام**: صفحة واحدة فيها **أربعة جداول تحت بعض، جدولٌ لكل حساب** بشكل صفحة أبنية المحاكم الحالية (الوحدات صفوف × الشهور أعمدة + الإجمالي)، واختيار السنة المالية واحدٌ فوقها. ⚠️ **لا** جدول «الوحدات × الحسابات لفترة» (نموذجٌ عُرض فرفضته).
  - **صفحة الوحدة**: صفحةٌ واحدة بتبويبات الحسابات. **المنيو**: «الإجمالي العام» + «وحدتي» (مستخدم الوحدة «وحدتي» وحدها) — لا قائمة وحدات في المنيو.
  - **اتصالات**: رصيد افتتاحي لكل وحدة (ستة أرقام بتاريخ آخر سبتمبر ٢٠٢٦) · أمر الدفع بالمنصرف (كما بُني) · **شكل جدول اتصالات في الإجمالي يُقرَّر ساعة التنفيذ**. لا بيانات على السيرفر (مؤكَّد).
  - **الصلاحيات ستٌّ بدل ثمانٍ**: عرض الإجمالي · عرض الوحدات · إدخال الوحدات · تصحيح · حذف · تقارير — صلاحيتا «الحسابات العامة» تُلغيان بهجرةٍ لا تُفقد دوراً شيئاً، وسطرُ شرحٍ تحت كل صلاحية في فورم الدور. الأدوار: الوحدة بالقاهرة (الثلاث الأولى) · وحدة حسابية (الوحدات عرضاً وإدخالاً) · عرض فقط (الإجمالي + عرض الوحدات، ويُربط بالست).
  - **المراحل**: ١ صفحة الوحدة بالتبويبات + الميكنة والمالية على الوحدات · ٢ اتصالات على الوحدات · ٣ الإجمالي العام بالجداول الأربعة (يحلّ محلّ صفحات الإجمالي المنفصلة) · ٤ الصلاحيات الست والمنيو ونقل الأدوار · ٥ التقارير. **يُنشر ١–٤ معاً** (حالةٌ وسطى على السيرفر تربك المستخدم).
  - **المرحلة ١ ✅ 2026-11-15، غير مُلتزَمة (في شجرة العمل)**: `FinanceAccount::UNIT_ACCOUNTS`/`byUnits()`/`unitSlugs()`/`unitAccounts()` (اتصالات تُضاف للقائمة في المرحلة ٢) · راوتات `finance/units/{وحدة}/{حساب?}` و`…/{حساب}/entry` و`…/{حساب}/{شهر}/correct` (`finance.unit` · `unit-entry` · `unit-correct` — **الحساب صار معاملاً إلزامياً في الأخيرين**) · `Finance\Unit` بـ`tabKey` #[Locked] وتبويبات (`fin_tab_*` بلا «حساب» لتتسع الموبايل — مقيسة بعرض ٣٩٠) · منطق الإجمالي انتقل إلى trait `Concerns\BuildsUnitsTotal` (`IsAccountPage::render` يحوّل إليه حين لا وحدة والحساب بالوحدات) فصارت صفحتا الميكنة والمالية إجماليين · `FinanceAccess::canEnter` لحسابات الوحدات = إدخال الوحدات + عرض الحساب، و`canViewMonth` لشهر وحدة = عرض حسابه أو فتح وحدته · `FinanceNote::isTotalPage` بـ`byUnits`.
    - اختبارات الميكنة/المالية القديمة نُقلت للوحدة (`finCairo()` في `tests/Pest.php`)، والحارس الجديد `tests/Feature/Finance/FinanceUnitAccountsTest.php` (٩) — 📌 كُسِرت حراساته التسعة وسقطت (وحارس ملاحظات الإجمالي لم يسقط أولاً فقُوّي بملاحظة الشهر الجاري). الحزمة كاملة ١٤٨٣: نجح ١٤٨٢ و`AttendancePdfTest` سقط مرةً ونجح منفرداً (متقلّب، لا علاقة).
  - **المرحلة ٢ — اتصالات على الوحدات ✅ 2026-11-15، غير مُلتزَمة**: هجرة `2026_11_15_000001` — جدول `finance_openings` (الحساب · الوحدة `restrictOnDelete` · `amount` · `set_by/set_at` · تفرّد باسمٍ قصير) **وحذف أعمدة `opening_*` من `finance_accounts` بلا نقل** (لا بيانات اتصالات على السيرفر؛ جُرِّبت ذهاباً وإياباً على MySQL المحلي). `FinanceAccount::openingFor($unitId)`/`needsOpening($unitId)` (بلا وحدة = لا يُطلب)، و`TELECOM` في `UNIT_ACCOUNTS`.
    - `TelecomLedger` كل دواله بـ`$unitId` بعد الحساب (السلسلة `forUnit`) — **دفتر وحدة لا يختلط بغيره**. الافتتاحي يُكتب ويُصحَّح من تبويب اتصالات في صفحة الوحدة: الكتابة بـ`canEnterUnit`، والتصحيح بـ`finance.edit` وسجلّه بالوحدة. ⚠️ **صفحة إجمالي اتصالات لا تكتب رصيداً** (`ledgerAccountOrFail` ← ٤٠٤) وخلاياها **المنصرف** مؤقتاً بسطر شرح (`fin_total_ledger_note`) حتى يُقرَّر شكلها في المرحلة ٣. و`FinanceUnit::isInUse` يشمل الرصيد الافتتاحي.
    - الحارس `TelecomLedgerTest` (١٥، أُعيد كتابته على الوحدة: استقلال سلسلتي القاهرة وطنطا · الافتتاحي لا يمسّ وحدةً أخرى · الإجمالي ٤٠٤ · حارس الحذف) — 📌 كُسِرت حراساته التسعة وسقطت. الحزمة كاملة ١٤٨٦ ناجحة.
    - **شريط «المطلوب إدخاله الآن» ✅** (وافقت على النموذج 2026-11-15): `IsAccountPage::unitStrip()` + `partials/unit-strip` أعلى صفحة الوحدة فوق التبويبات — كارت لكل حساب بثلاث حالات: `pending` (شهرٌ بدأ · زرّ «إدخال {الشهر}») · `opening` (اتصالات بلا رصيد · «كتابة الرصيد» يفتح تبويبها) · `done` (مُدخَل حتى الشهر الجاري · آخر مبلغ، واتصالات رصيدها · «{التالي} يُفتح من أول أيامه»). ⚠️ **الأزرار لمن يُدخل الوحدة وحده** (`canEnterUnit`). حارساه في `FinanceUnitAccountsTest` (٢) — 📌 كُسِرت حراساته الأربعة وسقطت. `npm run build` منفَّذ (كلاسات جديدة) — **`git add public/build` صراحةً**.
    - والقرار الأصلي: **شريط «الشهر ده» أعلى صفحة الوحدة** (قرار المستخدمة 2026-11-15): كارتٌ لكل حساب بحالة شهره التالي (✓ أُدخل · ⏳ وزرّ «إدخال» يفتح فورمه)، والتبويبات تحته للتفاصيل — **نموذج مصوّر قبل التنفيذ**. (فورمٌ واحد للحسابات الأربعة نوقش ورُفض: لكل حسابٍ أمر دفعه وقفله وسجلّه، واتصالات شكلٌ آخر.)
  - **المرحلتان ١ و٢ والشريط منشورة 2026-11-15 (`92045a7`)** — بطلبها قبل ٣ و٤ رغم خطة النشر معاً.
  - **المرحلة ٤ — الصلاحيات الست ✅ 2026-11-15، غير مُلتزَمة** (بُنيت قبل ٣ بطلبها): هجرة `2026_11_15_000002` — `finance.court-total.view` **يُعاد تسميته** `finance.total.view` (المعرّف نفسه)، ومَن له `accounts.view` يأخذ `total.view`، و`accounts.create` يأخذ `units.create`، ثم تُحذفان (جُرِّبت على MySQL المحلي: الأدوار الأربعة قبل/بعد مطابقة، والـ`down` تقريبيّ — يعطي `accounts.create` لكل صاحب `units.create`).
    - `FinanceAccess`: `TOTAL_VIEW` يفتح إجمالي الحسابات الأربعة · `canEnter` = إدخال الوحدات + عرض الإجمالي (ملاحظات صفحة الإجمالي وحدها). الفرع: `total.view` + `units.view`، والهبوط أبنية المحاكم أو `finance.my-unit`.
    - فورم الدور: أسماءٌ قصيرة **وسطر شرحٍ تحت كل صلاحية** (`$hints` في `permissions-grid`).
    - القائمة: صفحات الإجمالي الأربع لعارض الإجمالي (تُستبدل بـ«الإجمالي العام» في المرحلة ٣) · **«وحدتي»** لمن يفتح وحدةً واحدة · ومَن يفتح أكثر (الأدمن · عارض الإجمالي) **وحداته تحت عنوان «الوحدات» بأسمائها كاملة** والمفتوحة معلَّمة (قرار المستخدمة 2026-11-15 بعد أن أخفاها النشر الأول: الوحدات خلف صفحة الإجمالي غير عملية — **وألّا تُختصر الأسماء**).
    - ⚠️ اختبارات هجرتي `2026_11_07_000003`/`2026_11_11_000002` (منشورتان) حُذفت — إعداداتها تكتب الأسماء القديمة — وحلّت محلّها اختبارات الدمج. الحارس `FinanceFoundationTest` — 📌 كُسِرت حراساته الثمانية وسقطت. الحزمة كاملة ١٤٨٩ ناجحة.
    - ⚠️ **بعد النشر**: دور «الشئون المالية» على السيرفر يصير (إجمالي · وحدات عرضاً وإدخالاً) ومستخدمه يلزمه ربطٌ بوحدة.
    - **منشورة 2026-11-15 (`f017d9c` ثم `c0570d9` للقائمة).**
  - **المرحلة ٣ — «الإجمالي العام» ✅ 2026-11-17، غير مُلتزَمة** (نموذج وافقت عليه، واتصالات بالشكل «ب»): `Finance\Total` (`finance.total` · `/finance/total` · `finance.total.view`) — أربع كروت (إجمالي السنة، واتصالات «الرصيد الآن»، وأقدم شهرٍ منتهٍ لم يكتمل أو آخر شهرٍ مكتمل) ثم جدول «الوحدات × الشهور» لكل حساب تحت بعضها (`partials/units-total-table`)، والأسماء القصيرة `fin_tab_*` في الكروت والعناوين وأسماء الوحدات **كاملة** في الجداول.
    - **المصدر الواحد `App\Support\Finance\UnitsTotal::build($account, $year, $units)`** (حلّ محلّ trait `BuildsUnitsTotal`). اتصالات: الخلية رصيد آخر الشهر وتحته **+ الإيراد** و**− المنصرف** (`partials/ledger-cell`) · عمود «الافتتاحي 30 سبتمبر» في السنة الأولى و«رصيد أول السنة» بعدها (⚠️ **المرحَّل من آخر شهرٍ قبلها لا الافتتاحي**) · عمود السنة: رصيد آخر شهرٍ مُدخَل وحركة السنة · وحدةٌ بلا افتتاحي «—» · «الرصيد الآن» في الكارت = مجموع أرصدة الوحدات.
    - **الملاحظات صارت trait `Concerns\HandlesNotes`** (صفحة الوحدة والإجمالي): المكوّن يحدّد `noteTarget($key)` · `noteAccountKeys()` · `noteUnitId()`. مفتاح خانة الإجمالي **`حساب@Y-m`** (الجداول الأربعة في صفحة واحدة)، والحساب بقائمةٍ بيضاء (`UNIT_ACCOUNTS`) وإلا ٤٠٤. ⚠️ ملاحظات الإجمالي `whereNull(finance_unit_id)` — ملاحظة الوحدة لا تظهر فيه.
    - **حُذفت** الصفحات الأربع (`CourtBuildings` · `Mechanization` · `Telecom` · `MinistryOfFinance`) وقالب `court-total`؛ وراوتاتها **تحويلةٌ** إلى `finance.total#fin-{slug}` (الروابط المحفوظة لا تنكسر). الفرع يهبط على `finance.total`، والقائمة بندٌ واحد «الإجمالي العام» ثم «الوحدات».
    - الحارس `GeneralTotalTest` (٧) + تحديث اختبارات الصفحات القديمة — 📌 كُسِرت ثمانية حُرّاس فسقطت ستة؛ **حارس تسرّب ملاحظة الوحدة لم يسقط أولاً فأُضيف اختباره**، والثامن (تصفية «—» من مجموع أول السنة) لم يكن حارساً فبُسِّط. الحزمة كاملة ١٥٠٢ ناجحة.
  - **المرحلة ٥ — التقارير ✅ منشورة 2026-11-19 (`ba0cd6d`)** (نموذج وافقت عليه 2026-11-17، ومن ملف العميل: «على مستوى الوحدة شهري أو مجموعة أشهر أو سنة مالية — وتقارير إجمالية»): `Finance\Reports` (`finance.reports` · `/finance/reports` · `finance.reports`) + `Finance\FinanceReportPdfController` (`finance.reports.pdf`، أفقي) + `Exports\FinanceReport{Export,TableSheet,DataSheet}`.
    - **المصدر الواحد `App\Support\Finance\FinanceReport`**: `fromInput()` يفحص الرابط (النوع والفترة بقائمةٍ بيضاء · الشهر داخل [أول شهر · الجاري] · المقلوب يُعدَل · وحدةٌ تالفة = null) · `unitReport()` (الشهور صفوف × الحسابات، اتصالات إيراد/منصرف/رصيد، وعدد أوامر الدفع) · `totalReport()` (الوحدات صفوف بمجموع الفترة، رصيد آخر الفترة، «المُدخَل» = (شهر × حساب) المسجَّل من المطلوب) · `items()` العناصر الثمانية للفترة · `dataRows()` لورقة البيانات.
    - ⚠️ **نطاق الشهور مفتوح على الأعلى** (`< الشهر التالي`) لا `whereBetween` — سقط نوفمبر في الاختبار (sqlite يكتب العمود `Y-m-d 00:00:00`). ⚠️ «—» لما لم يُسجَّل (`sumOrNull`) ولوحدةٍ بلا افتتاحي، لا صفر.
    - الفلاتر في الرابط وتتطبّق فوراً (بلا زرّ «عرض»)، والـPDF برأسٍ و«إجمالي الفترة بالحروف» لكل حساب، والـExcel ورقتان (الجدول كالشاشة · البيانات طويلة). الحارس `finance.reports` في `mount()` والتصدير والكنترولر، وبندٌ في القائمة لصاحبها.
    - الحارس `FinanceReportsTest` (١٠) — 📌 كُسِرت حراساته الاثنا عشر فسقطت إحدى عشرة؛ **خانة «لم يُدخَل» للحسابات العادية لم يسقط حارسها أولاً** (النص نفسه في خانة اتصالات) فقُوّي بعدّ المرّات. الحزمة كاملة ١٥١٣ ناجحة.
- **القروش وأمر الدفع (2026-11-25، طلب المستخدمة على الحسابات كلها)**:
  - **المبالغ بالقروش**: التخزين عددٌ صحيح بالقروش (١٬٢٣٤٫٥٠ = 123450) لا كسراً — المجاميع والسلسلة وفحص السالب حسابٌ صحيح. **المصدر الواحد `App\Support\Finance\Money`**: `parse` (الأرقام العربية · «٫» · حذف فواصل الآلاف · خانتا قروش على الأكثر) · `format` (القروش تظهر حين توجد وحدها: 1,234 · 1,234.50) · `input` (تعبئة حقل التصحيح) · `pounds` (خلايا Excel، بصيغة `#,##0.00`). و`AmountInWords::pounds()` **صار يأخذ القروش** («… جنيه مصري وخمسون قرشاً»).
  - هجرة `2026_11_25_000001`: كل المبالغ ×١٠٠ (الشهور · العناصر · الأرصدة الافتتاحية) **ومبالغ سجلّ التصحيح في `activity_log`** (`amount` · `income` · `items` قبل/بعد) — بلاها يُعرض التاريخ القديم مقسوماً على مئة. والـ`down` قسمةٌ صحيحة. الحارس `FinanceMoneyMigrationTest`.
  - ⚠️ **أي مبلغٍ جديد في الموديول يمرّ بـ`Money`** — لا `number_format` ولا `(int)` على ما كتبه المستخدم.
  - **رقم أمر الدفع أرقامٌ وحروف** و«/» «-» بلا مسافات (`FinancePaymentOrder::NUMBER_PATTERN`)، وكان أرقاماً فقط.
  - **أمر الدفع ليس إجبارياً**: خانة «لا يوجد أمر دفع» لأي مبلغ (كانت للصفر وحده)، و**الخانات المتروكة فارغةً كلها = بلا أمر**؛ وأمرٌ بدأت كتابته يبقى رقمه وتاريخه وصورته إلزامية. وحُذف سطر «بالإجمالي كله» تحت أمر دفع أبنية المحاكم.
  - 📌 كُسِرت إحدى عشرة حراسة وسقطت. الحزمة كاملة ١٥٨٧ ناجحة.
  - **عنصر أبنية المحاكم المتروك فارغاً يُحفظ صفراً** (2026-11-25، بعد رفض حفظ أكتوبر لوحدة الإسماعيلية — العناصر صارت ١١ وتركوا ما لا قيمة له عندهم): في `validateEntry`، وخانة كل عنصر عليها «0» باهتة. ⚠️ **إلا المضاف بعد الشهر في تصحيحه** — فارغه لا يُحفظ أصلاً. 📌 كُسِر الاثنان وسقطا.
  - **وعمّت القاعدة الحسابات كلها** (2026-11-26): مبلغ الميكنة ووزارة المالية وإيراد اتصالات ومنصرفها — المتروك فارغاً `'0'` في `validateEntry`، بلا نجمة «مطلوب» وعليها «0» باهتة، و`fin_amount_hint` صار يذكر القروش. 📌 كُسِر الحارسان وسقطا.
- ⚠️ ما بعد المرحلة و لا يبدأ قبل أن تطلبه المستخدمة. المتبقّي: التقارير (ز، شكلها لم يُحدَّد). **وقبل التشغيل: رقم الرصيد الافتتاحي بتاريخ آخر سبتمبر ٢٠٢٦.**

---

## الدومين والسيرفر (2026-10-05)
- **العنوان الرسمي: `https://rern-online.com`** (Cloudflare، DNS only — السحابة رمادية). `www` يحوّل إليه.
- `https://rern-offices.duckdns.org` و`http://62.238.42.83` يحوّلان إليه بـ301 مع المسار. شهادة duckdns باقية وتتجدد حتى لا تنكسر الروابط القديمة.
- nginx: `sites-available/rern-online` يخدم التطبيق · `sites-available/rern-offices` تحويل فقط.
- الشهادات `certbot certonly --webroot` (لا `--nginx`) وتتجدد تلقائياً.
- `.env`: `APP_URL=https://rern-online.com` · `SESSION_SECURE_COOKIE=true` · `SESSION_DOMAIN=null` عمداً · `QUEUE_CONNECTION=sync` (لا workers).
- منع الفهرسة: هيدر `X-Robots-Tag: noindex, nofollow` من nginx، و`robots.txt` يسمح بالزحف عمداً ليرى المحرّك الهيدر. لا Google Search Console (قرار: نظام داخلي).
- الوصول بالـIP مباشرةً بـHTTP غير مدعوم: الكوكي Secure.

## أوامر السيرفر المعلقة
بعد كل `git push` يجب تذكير المستخدم بتشغيل على السيرفر:
```bash
cd /var/www/rern-offices && git pull
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
⚠️ **الأربعة دائماً — لا تُختصر بحسب نوع الدفعة.** 2026-08-19: أُبلغت المستخدمة أن دفعة ملف لغة تحتاج `view:cache` وحده (صحيح لها)، فصار ذلك ما نُفِّذ في الدفعة التالية — التي أضافت راوتات وفرعاً في config. النتيجة: **٥٠٠ على كل الصفحات**.
📌 **تكلفة أمر cache زائد صفر، وتكلفة أمر ناقص النظام واقف.**
📌 **للتشخيص:** `grep -a ERROR storage/logs/laravel.log | tail -3 | cut -c1-500` — الرسالة في أول السطر، و`tail` وحده يعطي الـstack trace بلا الرسالة.
📌 **وللتحقق:** قارن `ls -l bootstrap/cache/` بـ`git log -1 --format=%cd` — cache أقدم من آخر commit يعني نشراً ناقصاً.
`composer install --no-dev` عند إضافة حزم فقط · `npm run build` يُنفَّذ **محلياً** و`public/build` متتبَّع في الريبو.

---

## ملاحظات مهمة
- `debt_amount` موجود في `$fillable` لكن غير مستخدم في الواجهة بعد
- `avg_daily_transactions` نُقل من step1 إلى صفحة الإحصائيات (معلّق في step1)
- `parent_office_id` موجود في الموديل لكن مخفي من الـ wizard حالياً
- `claims.blade.php` موجود لكن غير مفعّل في تابز الإحصائيات
- تحقق step3 مُعلَّق حالياً في `nextStep()`
