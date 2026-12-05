# دليل JavaScript — موقع إدارة المشاريع

طبقة JavaScript هي **ملف واحد مشترك، `js/app.js`**، مرتبط بكل صفحة. بدون إطار
عمل، بدون مجمّع (bundler)، بدون npm — JavaScript متصفح خالص.

الملف مغلّف في دالة واحدة حتى لا يتسرب شيء إلى النطاق العام:

```js
(function () {
    // كل المساعدات والميزات هنا
    document.addEventListener("DOMContentLoaded", function () {
        // ابدأ كل شيء
    });
}());
```

تطبيق PHP لا يعتمد على هذا الملف في سلوكه الحقيقي — الخادم يملك البيانات.
`app.js` يجعل **صفحات M2 الثابتة** حيّة ويضيف تفاعلات صغيرة على صفحات PHP.

---

## 1. مساعدان مستخدمان في كل مكان

```js
function $(selector, root)  // أول تطابق  (مثل querySelector)
function $$(selector, root) // كل التطابقات  (مثل querySelectorAll، كمصفوفة)
```

كل شيء آخر مبني عليهما، فلا يكرر الملف `document.querySelector`.

---

## 2. ماذا تفعل كل ميزة

| الميزة | الدوال الرئيسية | أين تراها |
|---|---|---|
| تمييز رابط التنقل النشط | `markCurrentPage()` | كل صفحة |
| التحقق من النماذج قبل الإرسال | `wireForms()`، `validateField()`، `showError()`، `clearError()` | تسجيل الدخول / الإنشاء / النماذج |
| رسم أشرطة التقدم من صفوف الجدول | `buildProgressBars()` | لوحة المعلومات، الملف الشخصي |
| إعادة حساب الأرقام الإحصائية | `updateDashboardStats()` | لوحة المعلومات |
| رسم دائرة الإنجاز | `buildProjectPie()` | لوحة المعلومات |
| تبديل قراءة/عدم قراءة الإشعار | `wireNotifications()` | الرئيسية |
| دردشة تجريبية + إرسال | `renderFeed()`، `wireChat()` | الدردشة |
| تبديل قنوات الدردشة | `wireChannels()` | الدردشة |
| معاينة حية للملف الشخصي | `wireProfilePreview()` | تعديل الملف |
| ملء صفحة المهمة من `?task=…` | `fillTaskFromQuery()` | تفاصيل المهمة |
| تذكّر أولوية المهمة | `readTaskPriorities()`، `applyStoredPriorities()`، `wireTaskPriority()` | بطاقات المهام |
| تذكّر حالة المهمة | `readTaskStatuses()`، `applyStoredStatuses()`، `wireTaskStatus()` | بطاقات المهام |
| تذكّر تقدم المهمة | `readTaskProgress()`، `applyStoredProgress()` | لوحة المعلومات |
| زر الإنهاء | `syncFinishButton()`، `wireTaskFinish()` | تفاصيل المهمة |
| الملاحظات: إضافة، تعديل، حذف | `wireNotes()`، `renderTaskNotes()`، `startNoteEdit()` | تفاصيل المهمة |
| مفتاح Admin / Member التجريبي | `readRole()`، `applyRole()`، `wireRoleSwitch()` | الرئيسية، فريق جديد |
| تعديل/إضافة قائمة الأعضاء | `wireMemberList()`، `fillMemberItem()`، `startMemberEdit()` | الرئيسية |
| نافذة إسناد المهام | `readAssignments()`، `openAssignDialog()`، `saveAssignments()`، `wireAssignDialog()` | الرئيسية |
| لوحات الرئيسية (نماذج المهام والأعضاء) | `wireHomePanels()` | الرئيسية |
| السمة الفاتحة/الداكنة | `readTheme()`، `applyTheme()`، `wireThemeSwitch()` | الإعدادات، الشريط العلوي |
| مرشحات المهام والبحث | `applyTaskFilters()`، `wireTaskScope()`، `searchTaskEntries()`، `wireTaskSearchBox()` | لوحة المعلومات، المهام |
| قائمة الصورة الرمزية | `wireAvatarMenu()` | كل صفحة بعد الدخول |
| بطاقات الأولوية + مربعات اختيار المهام | `wirePriorityCards()`، `wireTaskChecks()`، `setRowCompletion()` | لوحة المعلومات |

---

## 3. كيف تُخزَّن البيانات التجريبية

لا تملك الصفحات الثابتة قاعدة بيانات، لذلك يحتفظ `app.js` بحالة العرض في
`localStorage`. كل مفتاح مسبوق بـ`pm-`:

| المفتاح | ما يخزنه |
|---|---|
| `pm-task-priority` | معرّف المهمة → Low / Medium / High |
| `pm-task-status` | معرّف المهمة → Todo / Working / Done |
| `pm-task-progress` | معرّف المهمة → 0–100 |
| `pm-task-notes` | عنوان المهمة → قائمة الملاحظات |
| `pm-task-assignee` | عنوان المهمة → اسم العضو |
| `pm-demo-role` | `admin` أو `member` |
| `pm-demo-user` | اسم العرض التجريبي |
| `pm-theme` | `light` أو `dark` |

**هذه بيانات تجريبية محلية في المتصفح، وليست قاعدة البيانات الحقيقية.** مسح
بيانات الموقع يعيدها. تطبيق PHP في `php/` يخزّن كل شيء في MariaDB بدلًا من ذلك.

---

## 4. مفتاح الدور التجريبي ليس أمانًا

تحتوي `home.html` و`new-team.html` على مفتاح **Admin / Member**. يخفي
`app.js` كل عنصر يحمل `[data-admin-only]` عندما يكون الدور التجريبي member:

```html
<div data-admin-only>…يراه المدير التجريبي فقط…</div>
```

هذا **نموذج واجهة فقط**. أي شخص يستطيع تغييره من DevTools، لذلك يجب ألا يُعامل
أبدًا كتحكم في الصلاحيات. تطبيق PHP يتحقق من الدور الحقيقي على الخادم
(`team_access()`، `can_manage_team()`، `can_own_team()`).

---

## 5. السمة

تستخدم `settings.html` والشريط العلوي في PHP السمة
`[data-theme-btn="light|dark"]`.

```js
function applyTheme() {
    var theme = readTheme();                 // "pm-theme"
    document.body.setAttribute("data-theme", theme);
    // علّم الزر النشط
}
```

يُحفظ الاختيار في `localStorage` ويُعاد تطبيقه في الصفحة التالية. كما يطبّقه
هيكل PHP **قبل الرسم** بسكربت inline صغير، فلا يوجد وميض فاتح.

---

## 6. ترتيب بدء التشغيل

كل شيء يُربط داخل مستمع `DOMContentLoaded` واحد:

```js
document.addEventListener("DOMContentLoaded", function () {
    markCurrentPage();
    wireForms();
    buildProgressBars();
    applyStoredProgress();
    applyDemoUser(readDemoUser());
    applyStoredAssignments();
    updateDashboardStats();
    buildProjectPie();
    wireNotifications();
    wireChat();
    wireChannels();
    wireProfilePreview();
    fillTaskFromQuery();
    wireTaskStatus();
    wireTaskFinish();
    wireTaskPriority();
    wireNotes();
    wireRoleSwitch();
    wireMemberList();
    wireHomePanels();
    wireAssignDialog();
    wireThemeSwitch();
    wireTaskScope();
    wireTaskSearchBox();
    wireAvatarMenu();
    wirePriorityCards();
    wireTaskChecks();
    applyStoredPriorities();
    applyStoredStatuses();
    wireTaskLinks();
});
```

الترتيب مهم عندما تقرأ ميزة شيئًا تكتبه أخرى. أضف الربط الجديد هنا ليعمل بعد
وجود DOM.

---

## 7. القواعد والأخطاء الشائعة

- **لا `onclick` مضمّن في HTML.** أضف مستمعًا في `app.js` بدلًا منه.
- **استخدم سمات `data-*` كخطافات**، مثل `data-task`، `data-channel`،
  `data-admin-only`. لا تستخدم المعرّفات للسلوك.
- **احمِ من العناصر المفقودة.** الدالة تعمل في كل صفحة، لذلك تبدأ معظمها بـ
  `var el = $("#x"); if (!el) return;`.
- **لا تثق أبدًا بالدور التجريبي.** فحوصات الخادم هي الأمان الحقيقي.
- **`localStorage` لكل متصفح.** لا يتزامن بين الأجهزة ولا يعوّض قاعدة البيانات.
- **لا تخزّن أسرارًا** (كلمات مرور، رموز) في `localStorage`.
- أبقِ الدوال صغيرة ومسماة بما تفعله؛ الملف طويل أصلًا.
