# دليل JavaScript — موقع إدارة المشاريع

طبقة JavaScript هي **ملف واحد مشترك، `php/js/app.js`**، يُحمَّل بوسمة `defer`
من `layout.php` (الصفحات المسجّلة وصفحات الدخول) و`index.php`. بدون إطار عمل،
بدون مجمّع (bundler)، بدون npm — JavaScript متصفح خالص.

```js
(function () {
    "use strict";
    // المساعدات والميزات هنا
    document.addEventListener("DOMContentLoaded", function () {
        // ابدأ كل شيء
    });
}());
```

تطبيق PHP يملك كل البيانات والتحقق والصلاحيات على الخادم. `app.js` يحسّن
الواجهة فقط؛ وإذا فشل تحميله يبقى الموقع يعمل.

---

## 1. المساعدات

```js
function $(selector, root)   // أول تطابق (querySelector)
function $$(selector, root)  // كل التطابقات كمصفوفة حقيقية
```

كل دالة ميزة تتحقق أولًا من وجود العناصر التي تحتاجها، لذلك يمكن تشغيلها في
كل صفحة بأمان.

---

## 2. الميزات

| الميزة | الدوال | أين تراها |
|---|---|---|
| السمة الفاتحة/الداكنة محفوظة في `localStorage` (`pm-theme`) | `readTheme()`، `applyTheme()`، `wireThemeSwitch()` | الإعدادات وكل صفحة |
| قائمة الحساب في الشريط العلوي (نقر، نقر خارجي، Escape) | `wireAvatarMenu()` | كل صفحة بعد الدخول |
| تحديث الدردشة كل 4 ثوانٍ مع تثبيت التمرير قرب الأسفل | `wireChatPolling()` | الدردشة |
| التحقق من النماذج في المتصفح مع رسائل inline وفحص تطابق كلمتي المرور | `wireFormValidation()`، `validationMessage()`، `showFieldError()`، `clearFieldError()` | كل نماذج POST |
| تأكيد قبل الحذف/المغادرة بدون `onsubmit` مضمّن | `wireConfirmForms()` عبر `data-confirm` | أزرار الحذف/المغادرة/الإزالة |
| ترشيح فوري لبحث المهام | `wireTaskSearch()` | لوحة المهام (`crud.php`) |
| تحريك أشرطة التقدم إلى العرض الذي حدده الخادم | `wireProgressAnimation()` | الرئيسية، لوحة المعلومات، الملف الشخصي، المهام |

يبقى الخادم يتحقق من كل قيمة مرة أخرى بعد POST.

---

## 3. خطافات HTML

- `data-theme-btn="light|dark"` — أزرار السمة في الإعدادات.
- `data-confirm="الرسالة"` — يسأل `window.confirm()` قبل إرسال النموذج.
- `table[data-task-table]` + `form.task-search input[name="q"]` — ترشيح فوري
  للمهام في لوحة المهام.
- `#avatar-btn` / `#avatar-dropdown` — قائمة الحساب في الشريط العلوي.
- `#feed` — محتوى الدردشة الذي يحدّثه `app.js` كل 4 ثوانٍ.
- `#theme-label` — نص السمة الحالية في الإعدادات.

في `<head>` سكربت مضمّن صغير يطبّق السمة المحفوظة قبل الرسم، لمنع وميض الوضع
الفاتح عند استخدام الوضع الداكن.

---

## 4. القواعد

- **لا معالجات أحداث مضمّنة** (`onclick`، `onsubmit`)؛ استخدم سمات `data-*`
  ومستمعي الأحداث في `app.js`.
- **تحقق من وجود العناصر** قبل إضافة المستمعين.
- **لا تثق بفحوصات المتصفح للأمان** — الصلاحيات تُفحص مرة أخرى على خادم PHP
  (`team_access()`، `can_manage_team()`، `can_own_team()`).
- **لا أسرار في `localStorage`** — المفتاح الوحيد المستخدم هو `pm-theme`.
- أبقِ الدوال صغيرة ومسماة بما تفعله.

---

## 5. ترتيب بدء التشغيل

```js
document.addEventListener("DOMContentLoaded", function () {
    applyTheme(readTheme());
    wireThemeSwitch();
    wireAvatarMenu();
    wireChatPolling();
    wireFormValidation();
    wireConfirmForms();
    wireTaskSearch();
    wireProgressAnimation();
});
```

يعمل `wireFormValidation()` قبل `wireConfirmForms()` حتى لا يظهر تأكيد لنموذج
غير صالح.
