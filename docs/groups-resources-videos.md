# دليل النظام: المجموعات، والموارد الإلكترونية، وتشغيل الفيديو

> **لمن هذا الملف؟** لمن يدير المنصة أو يطوّرها ويريد أن يفهم — بلغة واضحة ومع الإشارة إلى الكود — كيف تعمل
> **المجموعات**، وكيف تصل **الموارد الإلكترونية** إلى الطالب، وبالتفصيل **كيف يُرفع الفيديو ويُشغَّل ويُحمى**.
>
> يصف الملف الكود كما هو في **2 ديسمبر 2026** (بما فيه بث HLS بنسختين، ومفاتيح المرور، وسجلات رفض الوصول).
> تفاصيل مكتبة المرفقات الكاملة (الـ API، الترحيلات، فحص الجودة، التراجع) موجودة في [resource-library.md](resource-library.md)
> وهذا الملف يلخّصها ويحيل إليها بدل تكرارها.

---

## المحتويات

1. [الصورة الكبيرة](#1-الصورة-الكبيرة)
2. [المجموعات](#2-المجموعات)
3. [الموارد الإلكترونية](#3-الموارد-الإلكترونية)
4. [الفيديو: من الرفع إلى التشغيل](#4-الفيديو-من-الرفع-إلى-التشغيل)
5. [ملاحظات ومخاطر اكتُشفت أثناء إعداد هذا الدليل](#5-ملاحظات-ومخاطر-اكتشفت-أثناء-إعداد-هذا-الدليل)
6. [مرجع سريع](#6-مرجع-سريع)

---

## 1) الصورة الكبيرة

المنصة لها ثلاث بوابات لكل منها تسجيل دخول مستقل (guard): **الإدارة** (`admin`)، **المدرس** (`teacher`)، **الطالب** (`student`)،
إضافة إلى بوابة ولي الأمر.

### الهيكل الأكاديمي (أين يعيش المحتوى)

```
البرنامج (Program)
  └─ المادة (Subject)                     ← وحدة البيع والتسجيل
       ├─ المجموعات (Group)               ← «من» يدرس: صف بمعلم وأيام ووقت
       └─ المراحل (EducationalStage)
            └─ الوحدات (EducationalUnit)
                 └─ الدروس (EducationalLesson)
                      └─ الموارد (SubjectResource)  ← فيديو / ملف / صورة / رابط / Zoom
```

### كيف يرتبط الطالب بكل هذا

```
الطالب ──(تسجيل Registration)──► المادة
                │
                └── group_id ──► المجموعة   (قد يكون فارغاً: «بانتظار التوزيع»)
```

* **التسجيل** (`registrations`) هو عقد الطالب مع المادة، وعليه الدفعات. الحالات التي تعتبر «فعّالة»:
  `pending` و`partially_paid` و`fully_paid`.
* **المجموعة** تُحدَّد بحقل `group_id` على التسجيل نفسه. لذلك نقل الطالب بين المجموعات لا يمس دفعاته.
* **ما يراه الطالب من محتوى** يتقرر من مجموعته (وأي منح شخصية واستثناءات) — انظر §3.4.

---

## 2) المجموعات

### 2.1 ما هي المجموعة

النموذج: [app/Models/Group.php](../app/Models/Group.php) — الجدول `groups`.

| الحقل | المعنى |
|---|---|
| `subject_id` | المادة التي تتبع لها المجموعة |
| `teacher_id` | المدرس (اختياري) |
| `name`، `image` | الاسم والصورة |
| `days` | أيام اللقاء (مصفوفة JSON من `sat, sun, mon, tue, wed, thu, fri`) |
| `start_time` / `end_time` | وقت المحاضرة |
| `max_capacity` | السعة القصوى |
| `current_count` | عدّاد الطلاب (يُحدَّث يدوياً عند النقل — انظر §5) |
| `start_date` / `end_date` | تاريخ البدء والانتهاء. **`start_date` فارغ = «لم تبدأ بعد»** |
| `zoom_link` | رابط المحاضرة المباشرة |
| `is_active` | مفتاح تفعيل المجموعة |

### 2.2 دورة حياة المجموعة

تُحسب الحالة في [WeeklySchedule::status](../app/Services/WeeklySchedule.php#L69) من التواريخ فقط:

| الحالة | الشرط |
|---|---|
| `not_started` — لم تبدأ بعد | لا يوجد `start_date` (المجموعة قيد التعبئة؛ يمكن وضع طلاب فيها) |
| `upcoming` — قادمة | اليوم قبل `start_date` |
| `active` — جارية | بين البدء والانتهاء (أو بلا تاريخ انتهاء) |
| `ended` — منتهية | اليوم بعد `end_date` |

إضافة إلى ذلك: `remainingLectures()` تحسب عدد اللقاءات المتبقية حتى `end_date` حسب أيام المجموعة،
و`isLiveNow()` تشغّل مؤشر «مباشر الآن» في الجدول الأسبوعي.

> ترحيل [2026_10_10_100000_backfill_start_date_of_running_groups](../database/migrations/2026_10_10_100000_backfill_start_date_of_running_groups.php)
> أعطى المجموعات الجارية القديمة التي بلا تاريخ بدء تاريخَ أول حضور (أو تاريخ الإنشاء)، كي لا تظهر فجأة «لم تبدأ بعد».

### 2.3 إنشاء المجموعة وتعديلها

الشاشة: الإدارة ⟵ المادة ⟵ المجموعات ⟵ إضافة/تعديل (`/admin/subjects/{subject}/groups/...` أو القائمة العامة `/admin/groups`).
قواعد التحقق في [GroupRequest](../app/Http/Requests/Admin/GroupRequest.php):

* الاسم، يوم واحد على الأقل، وقت بدء وانتهاء (`end_time` بعد `start_time`)، سعة ≥ 1.
* مفتاح **«لم تبدأ بعد»** يُفرغ تاريخ البدء حتى لو بقي في الحقل.
* `end_date` يجب ألا يسبق `start_date`، و`zoom_link` يجب أن يكون رابطاً صحيحاً.
* **منع تعارض المعلم** ([GroupRequest::after](../app/Http/Requests/Admin/GroupRequest.php#L51)): إذا كانت المجموعة فعّالة ولها مدرس،
  يُرفض الحفظ إن تقاطع وقتها مع مجموعة فعّالة أخرى غير منتهية لنفس المدرس في يوم مشترك، برسالة تذكر المجموعة المتعارضة واليوم والوقت.

#### لوحة الأوقات المتاحة (الجدولة)

[TeacherSchedulePlanner](../app/Services/TeacherSchedulePlanner.php) يقسّم يوم الأكاديمية (10:00 – 18:30) إلى خانات من 30 دقيقة.
كل خانة في أسبوع المدرس في حالة واحدة:

| الحالة | المعنى | اللون |
|---|---|---|
| `available` | المدرس حدّدها متاحة ولا توجد محاضرة فيها | أخضر |
| `lecture` | إحدى مجموعاته الجارية تلتقي فيها | أحمر |
| `busy` | المدرس حدّدها مشغولة | أحمر مخطط |
| `unset` | المدرس لم يملأ هذا اليوم | رمادي |

* **المحاضرة = ساعتان** ⟵ الموعد الصالح = 4 خانات متاحة متتالية.
* المدرس يملأ أوقاته من **«أوقاتي المتاحة»** ([Teacher/AvailabilityController](../app/Http/Controllers/Teacher/AvailabilityController.php)) — الجدول `teacher_availabilities`.
* الإدارة ترى كل المدرسين من شاشة **الجدولة** (`/admin/scheduling`، صلاحية `admin.scheduling.view`)، ونفس البيانات تظهر كلوحة جانبية
  في نموذج إضافة المجموعة.
* ربط المدرسين بالفروع عبر الجدول الجديد `branch_teacher`.

### 2.4 كيف يدخل الطالب المجموعة

الطالب لا يختار مجموعته عند الشراء (السلة تتجاهل `group_id`). يدخلها بإحدى طريقتين:

**أ) الإدارة توزّعه** من شاشة طلاب المادة/المجموعة (نقل — انظر §2.5).

**ب) كود الانضمام** ([Student/GroupsController::joinByCode](../app/Http/Controllers/Student/GroupsController.php#L41)):

1. الإدارة تولّد كوداً من تفاصيل المجموعة (صلاحية `admin.groups.generate_code`): 8 أحرف/أرقام كبيرة،
   مع **عدد استخدامات أقصى** و**تاريخ انتهاء** (حتى نهاية اليوم). الجدول `group_join_codes`.
2. الطالب يُدخل الكود في صفحة «مجموعاتي». يُقبل فقط إذا تحقق **كل** ما يلي:
   * الكود موجود، لم تُستنفد استخداماته، ولم ينتهِ.
   * المجموعة فعّالة، والمادة فعّالة، ونحن ضمن فترة التسجيل في المادة (`reg_start_date` – `reg_end_date`).
   * المجموعة فيها سعة ([Group::hasAvailableCapacity](../app/Models/Group.php#L98) — تَعُدّ التسجيلات الفعّالة مقابل `max_capacity`).
   * حساب الطالب فعّال.
   * **الطالب مسجّل مسبقاً في المادة** (الكود لا يُنشئ تسجيلاً ولا يتجاوز الدفع).
   * ليس في نفس المجموعة أصلاً.
3. ثم يُنفَّذ «النقل» نفسه (§2.5) ويزيد عدّاد استخدام الكود.

### 2.5 نقل الطالب بين مجموعتين

الخدمة: [StudentGroupTransferService::transfer](../app/Services/StudentGroupTransferService.php#L25) — تُستعمل من الإدارة ومن كود الانضمام.

* يجب أن تكون المجموعة الجديدة من **نفس المادة**.
* داخل معاملة (transaction) واحدة:
  1. **منح شخصية للمحتوى السابق:** كل مورد كان الطالب يراه في مجموعته القديمة ولا تراه المجموعة الجديدة يُمنح له شخصياً
     (`student_content_grants`)، وكذلك الامتحانات المنشورة للمجموعة القديمة (`student_exam_grants`). فلا يفقد الطالب ما درسه.
     الاستثناءات تبقى أقوى من المنح.
  2. **العلامات** (`grades`) الخاصة بالمجموعة القديمة تُنقل إلى الجديدة.
  3. `current_count` ينقص في القديمة ويزيد في الجديدة.
  4. `group_id` على التسجيل يتغيّر ⟵ **الدفعات تتبع تلقائياً** لأنها على التسجيل.

**إزالة الطالب من المجموعة** (بدون نقل): تجعل `group_id = null` فقط، ويبقى التسجيل والدفعات كما هي («بانتظار التوزيع»).

### 2.6 حالة الطالب داخل المجموعة

على التسجيل حقل `group_status`: `active` (فعّال) / `suspended` (موقوف) / `deferred` (مؤجل).
شاشة طلاب المجموعة في الإدارة فيها مفتاح سريع فعّال/موقوف؛ الحالات الثلاث كاملة من شاشة التسجيلات.

* الطالب **الموقوف** لا يستطيع فتح صفحة المجموعة؛ يرى رسالة «تم إيقاف حالتك… لحين تسديد الرسوم المتبقية البالغة …».
* ⚠️ لكنه **ما زال يستطيع** فتح الموارد وتشغيل الفيديوهات من صفحة «الموارد» ومن الروابط المباشرة — انظر §5.

### 2.7 التعطيل والحذف

* **تعطيل** (`is_active`) من مفتاح الحالة: المجموعة تخرج من حسابات تعارض المدرس، والكود لا يقبل الانضمام إليها.
* **الحذف** مرفوض إذا كان في المجموعة أي تسجيل. وعند الحذف: الامتحان المنشور لعدة مجموعات يُسلَّم لمجموعة أخرى قبل الحذف كي لا يُحذف معها.

### 2.8 ماذا يرى كل طرف

| الطرف | الشاشة | المحتوى |
|---|---|---|
| **الإدارة** | `/admin/groups`، تفاصيل المجموعة، طلاب المجموعة | الجدول مع الحالة والسعة والبدء، الطلاب مع حالة الدفع، النقل، الإزالة، توليد الكود |
| **المدرس** | `/teacher/groups` و`/teacher/groups/{group}` ([Teacher/GroupsController](../app/Http/Controllers/Teacher/GroupsController.php)) | مجموعاته فقط مرتبة حسب أول يوم ووقت؛ في الصفحة: **المحتوى كما يراه طلاب المجموعة فعلاً** (من نفس بوابة الطالب)، قائمة الطلاب، الإعلانات، الامتحانات، أفضل 5 طلاب، أكثر 5 غياباً |
| **الطالب** | «مجموعاتي» و`/student/groups/{group}` ([Student/GroupsController::show](../app/Http/Controllers/Student/GroupsController.php#L109)) | مجموعاته + التسجيلات بانتظار التوزيع + حقل الكود؛ في صفحة المجموعة: شجرة المحتوى (وحدات ⟵ دروس ⟵ موارد + «عام»)، إعلانات المجموعة وملاحظات المدرس الشخصية له، جدول الامتحانات (بما فيها الممنوحة بالنقل)، علاماته |

### 2.9 الصلاحيات

`admin.groups.view` · `admin.groups.add` · `admin.groups.edit` (يشمل النقل والإزالة) · `admin.groups.status` · `admin.groups.delete` ·
`admin.groups.generate_code` · `admin.scheduling.view`. المسارات في [routes/groups.php](../routes/groups.php) و[routes/scheduling.php](../routes/scheduling.php).

---

## 3) الموارد الإلكترونية

### 3.1 الأنواع

من [config/resource_library.php](../config/resource_library.php):

| النوع | يُخزَّن كـ | يُعرض عند الطالب عبر |
|---|---|---|
| `video` فيديو | ملف MP4 (أو رابط يوتيوب/درايف) | المشغّل الآمن (§4) |
| `document` ملف / PDF | ملف (pdf, doc(x), ppt(x), xls(x)) | عارض PDF على canvas + علامة مائية؛ باقي الصيغ تُفتح بتطبيقها |
| `image` صورة | ملف | عارض الصور الآمن + علامة مائية |
| `link` رابط | URL | يوتيوب/درايف داخل المشغّل؛ غيره يُفتح بعد التحقق |
| `zoom` Zoom | URL | زر «فتح الرابط الآمن» بعد التحقق |

### 3.2 أين تُحفظ الملفات

* القرص الخاص `protected_videos` ⟵ `storage/app/private/protected_videos/` (**ليس** داخل `public`، ولا يوجد رابط مباشر لأي ملف).
  * `incoming/` — ملفات رُفعت ولم تُربط بمورد بعد (مع ملف جانبي `.json` لكل رفع).
  * `resources/<uuid>.<ext>` — الملفات المربوطة بموارد.
* الروابط الخارجية تُخزَّن كـ URL في عمود `url` نفسه.
* كل مورد يحمل: الحجم، النوع (mime)، **بصمة** (SHA-1 للحجم + أول وآخر 1MB) لكشف الفيديو المرفوع مرتين.

### 3.3 ثلاثة أسئلة تحدد كل مورد

مبدأ المكتبة: **«ارفع مرة واحدة — اعرض في أي مكان»**. المورد الواحد (صف واحد في `subject_resources`) يُجيب عن:

| السؤال | أين يُخزَّن | ملاحظات |
|---|---|---|
| **أين يظهر؟** (المكان) | `resource_placements` — درس، أو وحدة مباشرة، أو «عام» | يمكن وضع نفس الفيديو في عدة دروس بلا إعادة رفع. مورد **بلا مكان = غير مرئي** |
| **من يراه؟** (الجمهور) | `is_shared` (كل مجموعات المادة) أو روابط صريحة بمجموعات `group_subject_resource` | الرابط الموقوف (`is_active=false`) = «موقوف عن هذه المجموعة» ويتغلّب على `is_shared` |
| **من المستثنى؟** | `student_content_exclusions` — على مورد أو درس أو وحدة | الاستثناء **يتتالى**: وحدة ⟵ كل دروسها ⟵ كل مواردها |

ومفاتيح الإيقاف على خمسة مستويات: المورد، رابط المورد بمجموعة، المكان، الدرس، الوحدة — بالإضافة إلى زر **«إيقاف كل الفيديوهات»**.
كل فعل قابل للتراجع (توست 5 ثوانٍ، والخادم يقبل التراجع حتى 15 دقيقة) ويُسجَّل في سجل النشاط.

### 3.4 قاعدة الظهور للطالب (المرجع الوحيد)

**بوابة واحدة** هي [StudentContentGate](../app/Services/StudentContentGate.php) — تُستعمل في كل قائمة وكل رابط مباشر (تشغيل، ملف، رابط، تحميل).
يرى الطالب `S` المورد `R` إذا تحقق **كل** ما يلي:

1. `R` غير محذوف و`is_active = 1` (والفيديو جاهز `processing_status = ready`).
2. `S` غير مستثنى من `R`.
3. **الجمهور:** `R` مشترك مع كل المجموعات ولم يُوقف عن مجموعة `S`، **أو** مربوط بمجموعة `S` برابط فعّال، **أو** ممنوح لـ`S` شخصياً (بالنقل).
4. **المكان:** له مكان فعّال واحد على الأقل مساره مفتوح (وحدة فعّالة ومرحلة فعّالة ودرس فعّال، و`S` غير مستثنى من الدرس/الوحدة).
   «عام» مفتوح دائماً.

يُطبَّق في موضعين متطابقين: SQL في `App\Support\Library\StudentVisibility` (للقوائم)، وPHP في
[StudentContentGate::canAccess](../app/Services/StudentContentGate.php#L70) (للروابط المباشرة). النتيجة: **رابط منسوخ قبل استثناء الطالب
يتوقف فوراً** لحظة حفظ الاستثناء.

### 3.5 أين يدير الأدمن والمدرس الموارد

| الشاشة | المسار | الوظيفة |
|---|---|---|
| محتوى المادة (المدرس) | `/teacher/content/{مادة}` | شجرة وحدات ⟵ دروس ⟵ موارد؛ رفع، أماكن، نطاق العرض، استثناءات، إيقاف، «كما يراها الطالب»، «لماذا لا يراه؟» |
| مكتبة الموارد (المدرس) | `/teacher/library` | كل موارده في جدول + مصفوفة توزيع (موارد × مجموعات) |
| محتوى المادة (الأدمن) | `/admin/subject-content/...` | نفس شاشة المدرس بنطاق كل المجموعات |
| مكتبة المرفقات (الأدمن) | `/admin/resource-library` | جدول كل الموارد + مرشحات + مصفوفة التوزيع |
| الأرشيف | `resource_archive` | استرجاع / حذف نهائي |

**حدود المدرس:** يصل إلى مواده ومجموعاته وطلابه فقط. يعدّل/يحذف المورد فقط إذا كان جمهوره كله داخل مجموعاته؛ وإلا يصبح الإيقاف والحذف عنده
«إيقاف عن مجموعاتي» ولا يمس مجموعات زملائه.

> التفاصيل الكاملة (الخدمات، الـ API، الترحيلات، فحص الجودة `library:audit`) في [resource-library.md](resource-library.md).

---

## 4) الفيديو: من الرفع إلى التشغيل

### 4.1 المسار الكامل في صورة واحدة

```
 المدرس/الأدمن                         الخادم                                     الطالب
 ─────────────                         ──────                                     ──────
 اختيار الفيديو
   │  resumable.js: قطع ≈5MB
   ├──── POST upload-chunk ──────►  فحص الحجم من أول قطعة (≤4GB)
   │        (تكرار لكل قطعة)         تجميع القطع في storage/app/private/chunks
   │                                  آخر قطعة ⟵ دمج ⟵ incoming/<uuid>.mp4 (+ .json)
   │◄──── {path} ────────────────
   │  ping كل 5 دقائق (إبقاء الجلسة + CSRF)
   │
 حفظ نموذج المورد
   ├──── POST resources ─────────►  ingest: نقل إلى resources/<uuid>.mp4
                                      حساب الحجم/النوع/البصمة
                                      processing_status = ready (فوراً — الطالب يشاهد MP4 أثناء التحويل)
                                      hls_status = queued ⟵ Job ProcessLessonVideo (طابور videos)
                                      أماكن + جمهور + سجل نشاط
                                                                         فتح الدرس ⟵ نقر الفيديو
                                    ◄──── GET resources/{id}/resolve ─────────── mountSecureMediaPlayer
                                      بوابة الظهور ⟵ {kind: "mp4"}  (resolve لا يفرّق HLS)
                                    ◄──── POST videos/{id}/start ──────────────
                                      بوابة الظهور + الملف موجود + جاهز
                                      فحص الجهاز + حد الأجهزة المتزامنة
                                      إنشاء video_access_logs (session_token, expires_at)
                                      إن hls_status=ready ⟵ {kind:"hls", master_url, heartbeat_url}
                                      وإلا                ⟵ {kind:"mp4", stream_url, heartbeat_url}
                                                                         hls.js أو <video src=stream_url>
                                    ◄──── GET …/hls/master.m3u8?st=  أو  …/stream?st= (Range)
                                      نفس فحوصات البوابة + Referer + الجلسة + الجهاز
                                      ──── قائمة مُعادة الكتابة / مقاطع TS / أو بايتات MP4 ────►  تشغيل + علامة مائية
```

### 4.2 الرفع (المدرس أو الأدمن)

* **المكتبة في المتصفح:** resumable.js داخل [rl-forms.js](../public/assets/js/resource-library/rl-forms.js). الرفع مجزأ وقابل للاستئناف.
* **الاستقبال:** [HandlesChunkedUploads::receiveChunkedUpload](../app/Traits/HandlesChunkedUploads.php#L23) (حزمة `pion/laravel-chunk-upload`):
  * يرفض الملف الأكبر من الحد (**4GB** افتراضياً، `LIBRARY_MAX_VIDEO_BYTES`) **من أول قطعة**، لا بعد رفع غيغابايتات.
  * الامتدادات المسموحة للرفع المجزأ: `mp4, mov, avi, webm, mkv` (ومعها صيغ المستندات).
  * حجم القطعة = الأصغر بين 5MB وحدود PHP (`upload_max_filesize`/`post_max_size`) ناقص هامش — كي لا تفشل على خادم حدوده صغيرة.
  * عند آخر قطعة يُدمج الملف ويوضع في `incoming/<uuid>.<ext>` ويُسجَّل له ملف جانبي (الاسم الأصلي، الحجم، من رفعه، متى).
* **الحفاظ على الجلسة:** طلب `ping` كل 5 دقائق أثناء الرفع، وتجديد CSRF تلقائياً عند 419.
* **الإلغاء:** إغلاق النموذج دون حفظ يحذف الفيديو المرفوع. ما يبقى في `incoming/` يُحذف بعد 7 أيام بالأمر المجدول `library:cleanup-incoming` (03:30 يومياً).
* **الحفظ:** [ResourceFileStore::ingest](../app/Services/ResourceLibrary/ResourceFileStore.php#L33) ينقل الملف إلى `resources/<uuid>.<ext>`،
  ويحسب الحجم والنوع والبصمة، ثم [ContentManager](../app/Services/ResourceLibrary/ContentManager.php) يُنشئ المورد بحالة **`ready` مباشرة**
  ويضعه في أماكنه ويعطيه جمهوره، ثم يُرسل [ProcessLessonVideo](../app/Jobs/ProcessLessonVideo.php) إلى طابور `videos`
  (`hls_status = queued`). `processing_status` لا يتغيّر: الطالب يشاهد الـ MP4 إلى أن يصبح التحويل جاهزاً.

### 4.3 التحويل إلى HLS (نسختان)

بعد الحفظ يعمل Job واحد ([ProcessLessonVideo](../app/Jobs/ProcessLessonVideo.php)) يبني أمر FFmpeg من `config/resource_library.php` → `video.renditions`
(عملية `split` + `var_stream_map` واحدة، ليس ثلاث جودات قديمة):

| النسخة | الغرض | الإعداد الافتراضي |
|---|---|---|
| **low** | توفير البيانات (~1 ميغابت) | 480p، 600k، صوت أحادي 64k |
| **high** | جودة عالية (4–8 ميغابت) | سقف 1080p بلا تكبير، CRF 21، سقف معدل 3500k |

الناتج مشفّر AES-128 بمفتاح واحد لكل فيديو (`keys/{uuid}.key` خارج مجلد المقاطع). الأصل يبقى (`keep_original = true`).
المجلد المؤقت `tmp/{uuid}/` يُحذف بعد النجاح وبعد الفشل.

الحالات في العمود `hls_status`: `none` → `queued` → `processing` → `ready` أو `failed`. الفشل **لا** يضع `processing_status = failed` حتى لا يُحجب الـ MP4.
الأدمن/المدرس يريان شارة الحالة وزر «إعادة المحاولة» عند الفشل. الفيديوهات القديمة: `php artisan library:transcode-hls --all`.

قفل واحد لكل الخادم (`WithoutOverlapping` عبر flock) + عامل Supervisor واحد (`numprocs=1`) لطابور `videos`. اتصال الطابور `database_videos` يجعل `retry_after` أطول من مهلة التحويل (4 ساعات).

مدة الفيديو (`duration_seconds`) تُحسب عند أول تشغيل بـ ffprobe إن لم تكن معروفة، وتُستعمل لحساب صلاحية رابط التشغيل.

### 4.4 التشغيل عند الطالب خطوة بخطوة

الطالب يصل إلى الفيديو من **صفحة المجموعة** ([student/groups/show](../resources/views/student/groups/show.blade.php)) أو **صفحة الموارد**
([student/resources/index](../resources/views/student/resources/index.blade.php))؛ كلاهما يستدعي نفس المشغّل
[mountSecureMediaPlayer](../public/assets/js/student-secure-media-player.js#L503).

كل مسارات الطالب محمية بـ `auth:student` + `student.verified` + `student.device-lock`.

**الخطوة 1 — التعرّف على نوع الوسائط:** `GET /student/resources/{id}/resolve`
([SecureResourceController](../app/Http/Controllers/Student/SecureResourceController.php)) يمر على بوابة الظهور ثم يرجع النوع:
`mp4` لملف مرفوع، `youtube` (معرّف الفيديو فقط، لا الرابط)، `drive` (رابط معاينة)، أو `external`.

**الخطوة 2 — فتح جلسة تشغيل:** `POST /student/videos/{id}/start`
([VideoStreamController::startSession](../app/Http/Controllers/Student/VideoStreamController.php#L101)):

| الفحص | عند الفشل |
|---|---|
| بوابة الظهور (§3.4) | 403 مع كود `E-GATE-*` |
| الملف موجود على القرص | **410** «هذا الملف غير متاح حالياً، تواصل مع المدرس.» |
| فيديو وجاهز | 409 «الفيديو غير جاهز للعرض بعد.» |
| كوكي الجهاز موجود | 403 «الجهاز غير معرّف — أعد تسجيل الدخول.» (`E-DEV-01`) |
| الجهاز من أجهزة الطالب المسموحة | 403 «هذا الجهاز غير مصرّح له بتشغيل الفيديو.» (`E-DEV-02`) |

ثم:
1. تُغلق أي جلسة مفتوحة سابقة **على نفس الجهاز**، وأي جلسة انتهت صلاحيتها.
2. **حد البث المتزامن:** عدد الجلسات المفتوحة على الأجهزة الأخرى لا يتجاوز `max_devices − 1`؛ الزائد يُغلق **الأقدم أولاً**.
   (طالب بجهاز واحد: فتح الفيديو في تبويب جديد يُنهي التبويب القديم.)
3. يُنشأ صف في `video_access_logs`: رمز عشوائي 48 حرفاً، الجهاز، IP، المتصفح، وقت الانتهاء.
4. إن كان `hls_status = ready`: `{ kind: "hls", master_url, heartbeat_url, session_token, expires_at }`.
   وإلا: `{ kind: "mp4", stream_url, heartbeat_url, … }` كما كان.

**الخطوة 3 — البث:** نفس فحوصات `stream` (بوابة، Referer فارغ/نفس النطاق، جلسة، انتهاء، جهاز) على **كل** طلب MP4 أو HLS.
المسار يُستخرج في `assertPlayableSession`. قوائم `.m3u8` على القرص لا تُرسل كما هي: كل URI يُعاد كتابته إلى المسارات التالية مع نفس `st`.

| الطلب | ماذا يُرجع |
|---|---|
| `GET …/stream?st=` | MP4 Range (`video/mp4`, `Cache-Control: no-store, private`) |
| `GET …/hls/master.m3u8?st=` | القائمة الرئيسية بعد إعادة الكتابة (`no-store`) |
| `GET …/hls/{low\|high}/index.m3u8?st=` | قائمة النسخة |
| `GET …/hls/{low\|high}/seg_NNNN.ts?st=` | مقطع `video/mp2t` (`private, max-age=3600`) — `rendition` و`segment` بقائمة بيضاء فقط |
| `GET …/hls/key?st=` | مفتاح AES-128 (`no-store`) |
| `POST …/heartbeat?st=` | تمديد `expires_at` (كل 120 ثانية من المشغّل، جسم خفيف). السقف المطلق 8 ساعات من أول `start` يبقى |

Nginx/Apache: إن ضُبط `VIDEO_ACCEL=x-accel` أو `x-sendfile` تُسلَّم الملفات عبر `X-Accel-Redirect` / `X-Sendfile` بعد الفحوصات؛ وإلا `response()->file()`.

**الخطوة 3ب — MP4 (قبل جاهزية HLS):** المتصفح يضع `stream_url` في `<video>` ويطلب أجزاء الملف بطلبات `Range` متكررة. كل طلب
([VideoStreamController::stream](../app/Http/Controllers/Student/VideoStreamController.php#L179)) يفحص من جديد:

| الفحص | رسالة الرفض (403) |
|---|---|
| بوابة الظهور | (إيقاف أو استثناء أثناء المشاهدة يقطع البث فوراً) |
| `Referer` من نطاق آخر (الفارغ مقبول) | «لا يمكن تشغيل هذا الملف من خارج المنصة.» (`E-REF-01`) |
| جلسة الرمز موجودة ومفتوحة | «انتهت هذه الجلسة — على الأرجح تم تشغيل الفيديو من جهاز آخر أو انتهت صلاحية الرابط.» |
| لم تنتهِ صلاحيتها | «انتهت صلاحية رابط التشغيل حسب مدة الفيديو — أعد فتح الدرس.» |
| نفس الجهاز الذي فتح الجلسة | «رابط التشغيل مربوط بجهاز آخر ولا يمكن استخدامه هنا.» |

ثم يُحدَّث `last_seen_at` (مرة كل 10 ثوانٍ على الأكثر) ويُرسل الملف بـ `response()->file()` مع
`Content-Type: video/mp4` و`Accept-Ranges: bytes` و`Cache-Control: no-store, private`.

### 4.5 صلاحية رابط التشغيل

من [tokenExpiresAt](../app/Http/Controllers/Student/VideoStreamController.php#L46):

| الحالة | المدة |
|---|---|
| مدة الفيديو معروفة | المدة + 25% (والإضافة لا تقل عن 30 دقيقة) |
| مدة الفيديو غير معروفة | 4 ساعات |
| الحد الأقصى في كل الأحوال | 8 ساعات |

مثال: فيديو ساعة ⟵ 60 + 30 = 90 دقيقة. فيديو ساعتين ⟵ 120 + 30 = 150 دقيقة.
المشغّل المفتوح يرسل `heartbeat` كل دقيقتين لتمديد `expires_at` بنفس المعادلة، دون تجاوز السقف المطلق (8 ساعات من أول `start`).
إن رجع 403 لانتهاء الجلسة يطلب المشغّل `start` جديداً بصمت ويكمل من نفس الموضع. بعد السقف يكفي أن يعيد الطالب فتح الدرس.

### 4.6 قفل الأجهزة

* **هوية الجهاز** = كوكي عشوائي `fma_student_device_id` يعيش 10 سنوات ([StudentDeviceLock](../app/Support/StudentDeviceLock.php)) — **وليس IP**،
  فتغيير الشبكة (Wi-Fi/بيانات) على نفس الهاتف لا يخرج الطالب.
* **عند تسجيل الدخول** ([LoginController](../app/Http/Controllers/Student/Auth/LoginController.php) + [StudentDeviceLock](../app/Support/StudentDeviceLock.php)): الكوكي **غير مشفّر** (قيمة UUID عشوائية، ليست سراً) حتى لا يُفسَّر تدوير `APP_KEY` كجهاز جديد. الجلسة تحتفظ بنفس المعرّف وتُعيد طباعة الكوكي إن سقطت. `max_devices` يُقصّ إلى 5 في مكان واحد. كلمة المرور الصحيحة **دائماً تدخل**؛ إذا امتلأت الأماكن يُستبدل الأقدم وتُخرج جلساته (`force_logout_after`). **مقايضة أمنية مُصرَّح بها:** من يعرف كلمة المرور يخرج الجهاز السابق بدل أن يُرفض بـ«جهاز آخر» عند ضياع الكوكي (إنستغرام/فيسبوك داخل التطبيق، www مقابل النطاق).
* **في كل طلب** ([EnforceStudentDeviceLock](../app/Http/Middleware/EnforceStudentDeviceLock.php)): إن لم يعد الجهاز ضمن المسموح، أو حُدّث `force_logout_after` بعد بدء الجلسة ⟵ خروج «تم تسجيل خروجك — تم فتح هذا الحساب من جهاز آخر». الكوكي الناقص مع جلسة صالحة يُستعاد ولا يُخرج الطالب. ويحدّث `last_seen_at` كل دقيقة لشاشة «من المتصل الآن».
* **«حذف الجهاز»** من شاشة الأجهزة النشطة في الإدارة (صلاحية `admin.students.edit`): يفرّغ الأجهزة ويُخرج الجلسات القديمة، فيستطيع الطالب الدخول من جهازه الجديد.
* **مفاتيح المرور (Passkeys / WebAuthn):** الحزمة الرسمية `laravel/passkeys` على حارس `student`. التسجيل من الملف الشخصي، والدخول من شاشة تسجيل الدخول. بعد الدخول الناجح يُطبَّق نفس قفل الجهاز. **يتطلب HTTPS** على الموقع الفعلي (localhost مستثنى). أصل المتصفح يجب أن يطابق `APP_URL` أو `PASSKEYS_EXTRA_ORIGIN`.

### 4.7 المشغّل في المتصفح

الملف: [student-secure-media-player.js](../public/assets/js/student-secure-media-player.js) مع [hls.js 1.5.20](../public/assets/vendor/hls/hls.min.js) محلياً (لا CDN). خمسة «محركات»:

| المحرك | متى | كيف |
|---|---|---|
| **hls** (`engineHls`) | فيديو مرفوع و`start` رجع `kind: "hls"` | hls.js يبدأ بـ «توفير البيانات» (`startLevel: 0`). Safari بدون MSE يستخدم HLS الأصلي في `<video>` |
| **mp4** (`engineMp4`) | فيديو مرفوع وHLS غير جاهز | `start` ثم `<video src=stream_url>` |
| **youtube** (`engineYoutube`) | رابط يوتيوب | IFrame API من `youtube-nocookie.com` بدون أزرار يوتيوب (`controls:0`)، الإطار لا يستقبل النقرات، ودروع شفافة فوق الشعار وروابط «شاهد على يوتيوب» |
| **drive** (`engineDrive`) | Google Drive/Docs | إطار المعاينة داخل `sandbox` مع دروع فوق زر «فتح في نافذة جديدة»؛ زر ملء الشاشة فقط (درايف لا يسمح بالتحكم) |
| **external** (`engineExternal`) | Zoom وروابط أخرى | زر «فتح الرابط الآمن» بعد التحقق؛ الرابط لا يوجد في HTML الصفحة أصلاً |

**أزرار التحكم (موحّدة):** تشغيل/إيقاف، تأخير وتقديم 10 ثوانٍ، شريط تقدّم، الوقت، السرعة (1، 1.25، 1.5، 2، 0.5، 0.75)، كتم، ملء الشاشة داخل المنصة.
لـ HLS يُضاف: **الجودة** (تلقائي / توفير البيانات / جودة عالية — تُحفظ في `localStorage`)، **تحضير المحاضرة** (يرفع المخزن المؤقت ويعرض الوقت الجاهز)، **متابعة من …** (موضع المشاهدة كل 5 ثوانٍ). عند انقطاع الشبكة تظهر «جاري إعادة الاتصال…» دون خطأ نهائي إلا بعد فشل المحاولات.

**وسائل الحماية في المتصفح:**

* لا أزرار تحكم أصلية للمتصفح (`controls` محذوفة) ⟵ لا زر «تنزيل»؛ مع `controlsList="nodownload noremoteplayback"` وتعطيل «صورة داخل صورة».
* منع القائمة اليمنى والسحب فوق المشغّل.
* **إيقاف الفيديو تلقائياً عند إخفاء التبويب** (تبديل التبويب أو تصغير المتصفح).
* **علامة مائية متحركة** ([secure-watermark.js](../public/assets/js/secure-watermark.js)) باسم الطالب وصورته على canvas فوق الفيديو:
  صغيرة وشفافة، تستقر على الحواف ثم تنتقل بهدوء بين الزوايا (دون عبور وسط الدرس) حتى يُعرف مصدر أي تسجيل شاشة مسرَّب. نفس العلامة على PDF والصور.
* مؤشر تحميل «جاري تجهيز المشغّل الآمن» يتعلم متوسط زمن التحميل على جهاز الطالب (`localStorage`) ويعرض الوقت المتبقي تقديرياً.
* رسائل الخطأ العربية القادمة من الخادم تُعرض كما هي؛ غيرها يُستبدل برسالة عامة.

### 4.8 المستندات والصور والتحميل (للمقارنة)

* **PDF:** `GET resources/{id}/file` يرجع البايتات (مع فحص Referer)، و[student-document-viewer.js](../public/assets/js/student-document-viewer.js) يرسم كل صفحة
  على canvas بـ pdf.js — لا يُفتح عارض PDF الخاص بالمتصفح (الذي فيه زر تنزيل). يمنع Ctrl+S/Ctrl+P أثناء التركيز، ويضع العلامة المائية.
  كل فتح يُسجَّل في `document_access_logs`.
* **Word/PowerPoint/Excel:** لا يوجد عارض داخلي، فتُرسل `inline` ليفتحها تطبيقها.
* **التحميل:** `GET resources/{id}/download` يعمل **فقط** إذا فعّل المدرس/الأدمن «السماح بالتحميل» (`allow_download`) للمورد.

### 4.9 معاينة الأدمن والمدرس

داخل المكتبة: `GET {admin|teacher}/library/resources/{key}/file` ([LibraryApiController::file](../app/Http/Controllers/Library/LibraryApiController.php))
— يدعم Range للفيديو **الأصلي (MP4)** حتى بعد جاهزية HLS، مع `X-Frame-Options: SAMEORIGIN` و`no-store`. لا يمر على قفل الأجهزة ولا على جلسات التشغيل (هذه للطلاب فقط). شارة HLS وزر إعادة المحاولة يظهران بجانب الفيديو؛ المعاينة لا تتحوّل إلى HLS.

### 4.10 دليل سريع: الطالب يقول «الفيديو لا يعمل»

| ما يراه الطالب | السبب المرجّح | الحل |
|---|---|---|
| لا يظهر الفيديو في القائمة أصلاً | موقوف / غير مشارك مع مجموعته / مستثنى / بلا مكان / الدرس أو الوحدة موقوفة | في المكتبة: «لماذا لا يراه؟» مع اختيار الطالب |
| «هذا الملف غير متاح حالياً، تواصل مع المدرس.» (410) | الملف محذوف من القرص (مثلاً استرجاع قاعدة بيانات بلا الملفات) | «فحص الجودة» ⟵ `missing_file` ⟵ استبدال الملف |
| «الفيديو غير جاهز للعرض بعد.» (409) | `processing_status` ليس `ready` | تحقق من الحالة؛ أعد الرفع إن كانت `failed` |
| «هذا الجهاز غير مصرّح له…» / «الجهاز غير معرّف» | يحاول من جهاز آخر أو مُسحت الكوكيز | «حذف الجهاز» من شاشة الأجهزة النشطة، أو رفع `max_devices` |
| «انتهت هذه الجلسة — على الأرجح تم تشغيل الفيديو من جهاز آخر…» | فتح الفيديو في تبويب/جهاز آخر فأُغلقت هذه الجلسة | إغلاق التبويبات الأخرى وإعادة فتح الدرس |
| «انتهت صلاحية رابط التشغيل حسب مدة الفيديو» | الصفحة مفتوحة أطول من المدة المسموحة | إعادة فتح الدرس |
| «رابط التشغيل مربوط بجهاز آخر» | نُسخ رابط البث إلى جهاز آخر | — (مقصود) |
| Invalid Referer / `E-REF-01` | رابط البث فُتح من موقع آخر. **Referer الفارغ مقبول** | التشغيل من داخل المنصة؛ شاشة «حالات رفض الوصول» في الإدارة |
| تسجيل خروج مفاجئ | الإدارة حذفت أجهزته، أو دخل من جهاز آخر | تسجيل الدخول مجدداً |
| بطء شديد قبل بدء الفيديو | HLS غير جاهز بعد (`hls_status` ليس `ready`) والـ MP4 بجودة الرفع، أو بيانات `moov` في آخر الملف | انتظر التحويل أو `library:faststart`؛ على HLS اختر «توفير البيانات» |

### 4.11 حدود الحماية — بصراحة

ما سبق **يصعّب** السرقة ويجعلها **قابلة للتتبع**، لكنه لا يمنعها تماماً:

* الطالب المسجَّل يستطيع تسجيل الشاشة؛ الرادع هو العلامة المائية باسمه وصورته.
* ملف MP4 غير مشفّر؛ من يملك جلسة صالحة ويعرف أدوات المطوّر يمكنه — بصعوبة — حفظ البايتات أثناء صلاحية الجلسة ومن نفس الجهاز. حزمة HLS مشفّرة AES-128 ومفتاحها لا يُخزَّن؛ المقاطع وحدها تُخزَّن ساعة في المتصفح (`private`).
* فحص `Referer` رادع بسيط يمكن تزويره بأدوات مثل curl.
* روابط يوتيوب/درايف: الحماية واجهة فقط؛ من يقرأ تبويب الشبكة يستطيع استخراج المعرّف.

---

## 5) ملاحظات ومخاطر اكتُشفت أثناء إعداد هذا الدليل

مرتبة من الأهم. لم يُعدَّل أي كود — هذه للعلم واتخاذ القرار.

| # | الملاحظة | الأثر | الاقتراح |
|---|---|---|---|
| 1 | **الطالب الموقوف (`group_status = suspended`) يستطيع تشغيل الفيديوهات.** صفحة المجموعة تمنعه، لكن `StudentContentGate::groupIds()` و`isEnrolled()` لا تفحصان `group_status`، فصفحة «الموارد» وروابط `start/stream/file` تعمل له | الإيقاف لعدم الدفع لا يحجب المحتوى فعلياً (موثّق كقرار عمل قديم في resource-library.md §2 بند 15) | إن كان المقصود الحجب: استبعاد التسجيلات الموقوفة في الدالتين المذكورتين في [StudentContentGate](../app/Services/StudentContentGate.php) |
| 2 | **لا يوجد تحويل للفيديو؛ خط HLS معطّل.** [ProcessLessonVideo](../app/Jobs/ProcessLessonVideo.php) لا يُستدعى. الفيديو يُرسل بجودته الأصلية كملف واحد، ويخدمه PHP نفسه | استهلاك عالٍ لباقة الطالب وبطء على الشبكات الضعيفة؛ كل مشاهد يشغل عملية PHP أثناء التحميل؛ لا جودات متعددة | **عُولج (كانون الأول 2026):** تحويل بنسختين (low 480p / high CRF 21) بعد الرفع دون حجب الـ MP4، مسارات HLS محمية بنفس فحوصات الجلسة، مشغّل hls.js محلي، `library:transcode-hls` للفيديوهات القديمة، و`library:faststart` لـ `moov` |
| 3 | **سجلات المشاهدة لا تُعرض في أي مكان.** `video_access_logs` و`document_access_logs` تُكتب في كل تشغيل/فتح، لكن لا توجد شاشة تقرؤها | ميزة «تتبع التسريب» ناقصة: لا يمكن للإدارة معرفة من شاهد ماذا ومتى ومن أي IP دون استعلام يدوي | **عُولج جزئياً (كانون الأول 2026):** شاشة أدمن «مشاهدات الفيديو» + «حالات رفض الوصول» (`student_access_denials`) مع أكواد `E-GATE-*` / `E-DEV-*` / `E-SES-*` / `E-REF-01`. `document_access_logs` ما زالت بلا شاشة |
| 4 | **عدّاد `current_count` ينحرف.** «إزالة من المجموعة» ([postRemoveFromGroup](../app/Http/Controllers/Admin/GroupsController.php#L296)) لا ينقصه، بينما النقل يعدّله. والسعة الفعلية في [hasAvailableCapacity](../app/Models/Group.php#L98) تُحسب من عدد التسجيلات لا من هذا العدّاد | أي شاشة تعرض `current_count` قد تُظهر رقماً أكبر من الحقيقي | الاعتماد على `registrations` count في العرض، أو إنقاص العدّاد عند الإزالة |
| 5 | **عدّاد استخدام كود الانضمام ليس ذرياً.** الفحص `isValid()` ثم الزيادة بعد النقل؛ طالبان في نفس اللحظة قد يتجاوزان `max_uses` بواحد. وكذلك فحص السعة | نادر وأثره صغير | قفل الصف (`lockForUpdate`) داخل معاملة عند الاستعمال |
| 6 | **حد الأجهزة غير متطابق.** المشغّل يقصّ `max_devices` إلى 5 كحد أعلى، بينما تسجيل الدخول لا يقصّه | لو وُضع 6+ يستطيع الطالب الدخول من 6 أجهزة لكن البث المتزامن يبقى 5 | **عُولج (كانون الأول 2026):** `StudentDeviceLock::cap()` موحّد (1–5) لتسجيل الدخول والبث. فقدان الكوكي لم يعد يرفض الدخول؛ آخر تسجيل بكلمة المرور يستبدل الأقدم |

---

## 6) مرجع سريع

### الملفات الأساسية

| الموضوع | الملف |
|---|---|
| نموذج المجموعة | [app/Models/Group.php](../app/Models/Group.php) |
| إدارة المجموعات | [app/Http/Controllers/Admin/GroupsController.php](../app/Http/Controllers/Admin/GroupsController.php) |
| مجموعات المدرس / الطالب | [Teacher/GroupsController.php](../app/Http/Controllers/Teacher/GroupsController.php) · [Student/GroupsController.php](../app/Http/Controllers/Student/GroupsController.php) |
| قواعد إنشاء المجموعة وتعارض المعلم | [app/Http/Requests/Admin/GroupRequest.php](../app/Http/Requests/Admin/GroupRequest.php) |
| النقل بين المجموعات | [app/Services/StudentGroupTransferService.php](../app/Services/StudentGroupTransferService.php) · [StudentContentGrantService.php](../app/Services/StudentContentGrantService.php) |
| حالة المجموعة والجدول الأسبوعي | [app/Services/WeeklySchedule.php](../app/Services/WeeklySchedule.php) |
| أوقات المعلمين والجدولة | [app/Services/TeacherSchedulePlanner.php](../app/Services/TeacherSchedulePlanner.php) · [Admin/SchedulingController.php](../app/Http/Controllers/Admin/SchedulingController.php) · [Teacher/AvailabilityController.php](../app/Http/Controllers/Teacher/AvailabilityController.php) |
| نموذج المورد | [app/Models/SubjectResource.php](../app/Models/SubjectResource.php) |
| بوابة ما يراه الطالب | [app/Services/StudentContentGate.php](../app/Services/StudentContentGate.php) |
| خدمات المكتبة | [app/Services/ResourceLibrary/](../app/Services/ResourceLibrary/) |
| استقبال الرفع المجزأ | [app/Traits/HandlesChunkedUploads.php](../app/Traits/HandlesChunkedUploads.php) |
| حفظ الملفات | [app/Services/ResourceLibrary/ResourceFileStore.php](../app/Services/ResourceLibrary/ResourceFileStore.php) |
| بث الفيديو والملفات للطالب | [app/Http/Controllers/Student/VideoStreamController.php](../app/Http/Controllers/Student/VideoStreamController.php) |
| تحديد نوع الوسائط | [SecureResourceController.php](../app/Http/Controllers/Student/SecureResourceController.php) · [Concerns/AuthorizesStudentResourceAccess.php](../app/Http/Controllers/Student/Concerns/AuthorizesStudentResourceAccess.php) |
| قفل الأجهزة | [app/Support/StudentDeviceLock.php](../app/Support/StudentDeviceLock.php) · [app/Http/Middleware/EnforceStudentDeviceLock.php](../app/Http/Middleware/EnforceStudentDeviceLock.php) |
| سجل جلسات التشغيل | [app/Models/VideoAccessLog.php](../app/Models/VideoAccessLog.php) |
| سجلات رفض الوصول | [app/Models/StudentAccessDenial.php](../app/Models/StudentAccessDenial.php) · [StudentAccessDenialService.php](../app/Services/StudentAccessDenialService.php) · [StudentAccessError.php](../app/Support/StudentAccessError.php) |
| شاشات الأدمن للسجلات | [StudentAccessLogsController.php](../app/Http/Controllers/Admin/StudentAccessLogsController.php) |
| المشغّل / العلامة المائية / عارض PDF | [student-secure-media-player.js](../public/assets/js/student-secure-media-player.js) · [hls.min.js](../public/assets/vendor/hls/hls.min.js) · [secure-watermark.js](../public/assets/js/secure-watermark.js) · [student-document-viewer.js](../public/assets/js/student-document-viewer.js) |
| إعدادات المكتبة والفيديو | [config/resource_library.php](../config/resource_library.php) (`video.renditions` + طابور `videos`) |
| تحويل HLS | [app/Jobs/ProcessLessonVideo.php](../app/Jobs/ProcessLessonVideo.php) · [app/Services/Video/](../app/Services/Video/) |

### مسارات الطالب الخاصة بالموارد ([routes/student.php](../routes/student.php))

| الطريقة | المسار | الوظيفة |
|---|---|---|
| GET | `/student/resources` | كل ما يحق للطالب فتحه مقسماً حسب المادة |
| GET | `/student/resources/{id}/resolve` | نوع الوسائط (mp4 / youtube / drive / external) — لا يفرّق HLS |
| POST | `/student/videos/{id}/start` | فتح جلسة تشغيل ⟵ `kind: hls` أو `mp4` |
| GET | `/student/videos/{id}/stream?st=` | بث MP4 (Range) قبل جاهزية HLS |
| GET | `/student/videos/{id}/hls/master.m3u8?st=` | القائمة الرئيسية (بعد إعادة الكتابة) |
| GET | `/student/videos/{id}/hls/{low\|high}/index.m3u8?st=` | قائمة النسخة |
| GET | `/student/videos/{id}/hls/{low\|high}/seg_NNNN.ts?st=` | مقطع مشفّر |
| GET | `/student/videos/{id}/hls/key?st=` | مفتاح AES-128 |
| POST | `/student/videos/{id}/heartbeat?st=` | تمديد صلاحية الجلسة أثناء المشغّل المفتوح |
| GET | `/student/resources/{id}/file` | بايتات PDF/صورة/مستند للعارض |
| GET | `/student/resources/{id}/link` | الرابط الخارجي بعد التحقق |
| GET | `/student/resources/{id}/download` | التحميل (إن سُمح) |
| GET | `/student/secure-embed/{id}` | صفحة تضمين قديمة (احتياطية) |

`{id}` في كل المسارات معرّف **مشفّر** وليس رقماً.

### الجداول المهمة

| الجدول | المحتوى |
|---|---|
| `groups` | المجموعات |
| `registrations` | تسجيل الطالب في المادة + `group_id` + `group_status` |
| `group_join_codes` | أكواد الانضمام (`code`, `max_uses`, `used_count`, `expires_at`) |
| `teacher_availabilities` · `branch_teacher` | أوقات المعلمين المتاحة · ربط المعلمين بالفروع |
| `subject_resources` | الموارد (الملف أو الرابط + الحالة + الحجم + البصمة + `hls_status` / `hls_path`) |
| `resource_placements` | أين يظهر المورد |
| `group_subject_resource` | روابط المورد بالمجموعات (فعّال / موقوف) |
| `student_content_exclusions` · `student_content_grants` | الاستثناءات · المنح الشخصية |
| `video_access_logs` | جلسات التشغيل (الرمز، الجهاز، IP، آخر ظهور، الانتهاء) |
| `document_access_logs` | فتح المستندات |
| `resource_audit_logs` | سجل نشاط المكتبة + بيانات التراجع |

### أوامر مفيدة

```bash
php artisan library:audit [--subject=ID]     # فحص جودة المكتبة (ملفات مفقودة، موارد بلا مكان، HLS…)
php artisan library:doctor                   # فحص الخادم: PHP، المساحة، FFmpeg، عامل طابور videos
php artisan library:transcode-hls --dry-run --all   # تحويل الفيديوهات الموجودة إلى HLS
php artisan library:faststart --dry-run --all       # نقل moov لأول الملف (نسخ بلا إعادة ترميز)
php artisan library:prune-originals --dry-run --all # حذف الأصل بعد التحقق من حزمة HLS (يدوي)
php artisan library:cleanup-incoming --dry-run -v   # الملفات المرفوعة غير المربوطة
php artisan queue:work database_videos --queue=videos --timeout=14500 --tries=2
php artisan schedule:run                     # يجب أن يعمل كل دقيقة (cron / Task Scheduler)
```
