# JavaScript Guide — Project Management Site

The JavaScript layer is **one shared file, `php/js/app.js`**, loaded with
`defer` by `layout.php` (signed-in + auth pages) and `index.php`. No framework,
no bundler, no npm — plain browser JavaScript.

```js
(function () {
    "use strict";
    // helpers + features live here
    document.addEventListener("DOMContentLoaded", function () {
        // start everything
    });
}());
```

The PHP application owns all data, validation and permissions on the server.
`app.js` only improves the interface; if it fails to load, the site still works.

---

## 1. Helpers

```js
function $(selector, root)   // first match (querySelector)
function $$(selector, root)  // every match as a real array
```

All feature functions start by checking that the elements they need exist, so
they are safe to run on every page.

---

## 2. Features

| Feature | Functions | Where you see it |
|---|---|---|
| Light / dark theme, saved in `localStorage` (`pm-theme`) | `readTheme()`, `applyTheme()`, `wireThemeSwitch()` | Settings + every page |
| Account dropdown in the topbar (click, outside click, Escape) | `wireAvatarMenu()` | Every signed-in page |
| Team chat refresh every 4 seconds, sticky scroll near the bottom | `wireChatPolling()` | Chat |
| Client-side form validation with inline field messages + password match check | `wireFormValidation()`, `validationMessage()`, `showFieldError()`, `clearFieldError()` | Every POST form |
| Confirmation prompts without inline `onsubmit` | `wireConfirmForms()` via `data-confirm` | Delete / leave / remove buttons |
| Instant task search filter | `wireTaskSearch()` | Task board (`crud.php`) |
| Progress bars animate to their server-rendered width | `wireProgressAnimation()` | Home, dashboard, profile, task pages |

The server still validates every value again after POST.

---

## 3. Markup hooks

- `data-theme-btn="light|dark"` — theme buttons in Settings.
- `data-confirm="Message"` — asks `window.confirm()` before submitting a form.
- `table[data-task-table]` + `form.task-search input[name="q"]` — instant task
  filtering on the task board.
- `#avatar-btn` / `#avatar-dropdown` — topbar account menu.
- `#feed` — chat message feed polled by `app.js`.
- `#theme-label` — current theme label in Settings.

The server-rendered layout also has a tiny inline script in `<head>` that
applies the saved theme before paint, avoiding a light flash in dark mode.

---

## 4. Rules

- **No inline event handlers** (`onclick`, `onsubmit`); use `data-*` hooks and
  listeners in `app.js`.
- **Guard for missing elements** before adding listeners.
- **Never trust client-side checks** for security — permissions are enforced
  again on the PHP server (`team_access()`, `can_manage_team()`,
  `can_own_team()`).
- **No secrets in `localStorage`** — the only key used is `pm-theme`.
- Keep functions small and named after what they do.

---

## 5. Start-up order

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

`wireFormValidation()` runs before `wireConfirmForms()` so an invalid form
never shows a confirm dialog.
