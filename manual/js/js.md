# JavaScript Guide — Project Management Site

The JavaScript layer is **one shared file, `js/app.js`**, linked from every
page. No framework, no bundler, no npm — plain browser JavaScript.

It is wrapped in one function so nothing leaks into the global scope:

```js
(function () {
    // all helpers and features live here
    document.addEventListener("DOMContentLoaded", function () {
        // start everything
    });
}());
```

The PHP app does not depend on this file for its real behaviour — the server
owns the data. `app.js` makes the **static M2 pages** feel alive and adds small
interactions on the PHP pages.

---

## 1. Two helpers used everywhere

```js
function $(selector, root)  // first match  (like querySelector)
function $$(selector, root) // all matches  (like querySelectorAll, as an array)
```

Everything else is built from these, so the file never repeats
`document.querySelector`.

---

## 2. What each feature does

| Feature | Main functions | Where you see it |
|---|---|---|
| Mark the active nav link | `markCurrentPage()` | every page |
| Validate forms before submit | `wireForms()`, `validateField()`, `showError()`, `clearError()` | sign up / sign in / forms |
| Draw progress bars from table rows | `buildProgressBars()` | dashboard, profile |
| Recalculate stat numbers | `updateDashboardStats()` | dashboard |
| Draw the completion pie | `buildProjectPie()` | dashboard |
| Notification read/unread toggle | `wireNotifications()` | home |
| Demo chat feed + send | `renderFeed()`, `wireChat()` | chat |
| Switch chat channels | `wireChannels()` | chat |
| Live profile preview | `wireProfilePreview()` | edit profile |
| Fill the task page from `?task=…` | `fillTaskFromQuery()` | task details |
| Remember task priority | `readTaskPriorities()`, `applyStoredPriorities()`, `wireTaskPriority()` | task cards |
| Remember task status | `readTaskStatuses()`, `applyStoredStatuses()`, `wireTaskStatus()` | task cards |
| Remember task progress | `readTaskProgress()`, `applyStoredProgress()` | dashboard |
| Finish button | `syncFinishButton()`, `wireTaskFinish()` | task details |
| Notes: add, edit, delete | `wireNotes()`, `renderTaskNotes()`, `startNoteEdit()` | task details |
| Demo Admin / Member switch | `readRole()`, `applyRole()`, `wireRoleSwitch()` | home, new team |
| Member list edit/add | `wireMemberList()`, `fillMemberItem()`, `startMemberEdit()` | home |
| Assign tasks dialog | `readAssignments()`, `openAssignDialog()`, `saveAssignments()`, `wireAssignDialog()` | home |
| Home panels (task + member forms) | `wireHomePanels()` | home |
| Light / dark theme | `readTheme()`, `applyTheme()`, `wireThemeSwitch()` | settings, topbar |
| Task filters and search | `applyTaskFilters()`, `wireTaskScope()`, `searchTaskEntries()`, `wireTaskSearchBox()` | dashboard, tasks |
| Avatar dropdown | `wireAvatarMenu()` | every signed-in page |
| Priority cards + task checkboxes | `wirePriorityCards()`, `wireTaskChecks()`, `setRowCompletion()` | dashboard |

---

## 3. How the demo data is stored

The static pages have no database, so `app.js` keeps the demo state in
`localStorage`. Each key is namespaced with `pm-`:

| Key | What it stores |
|---|---|
| `pm-task-priority` | task id → Low / Medium / High |
| `pm-task-status` | task id → Todo / Working / Done |
| `pm-task-progress` | task id → 0–100 |
| `pm-task-notes` | task title → list of notes |
| `pm-task-assignee` | task title → member name |
| `pm-demo-role` | `admin` or `member` |
| `pm-demo-user` | the demo display name |
| `pm-theme` | `light` or `dark` |

**This is browser-local demo data, not the real database.** Clearing site data
resets it. The PHP app in `php/` stores everything in MariaDB instead.

---

## 4. The demo role switch is not security

`home.html` and `new-team.html` have an **Admin / Member** switch. `app.js`
hides every element marked `[data-admin-only]` when the demo role is member:

```html
<div data-admin-only>…only the demo admin sees this…</div>
```

This is a **UI mockup**. Anyone can change it in DevTools, so it must never be
treated as permission control. The PHP app checks the real role on the server
(`team_access()`, `can_manage_team()`, `can_own_team()`).

---

## 5. Theme

`settings.html` and the PHP topbar use `[data-theme-btn="light|dark"]`.

```js
function applyTheme() {
    var theme = readTheme();                 // "pm-theme"
    document.body.setAttribute("data-theme", theme);
    // mark the active button
}
```

The choice is saved in `localStorage` and re-applied on the next page. The PHP
layout also applies it **before paint** with a tiny inline script, so there is
no light flash.

---

## 6. Start-up order

Everything is wired inside one `DOMContentLoaded` listener:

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

Order matters when one feature reads something another writes. Add new wiring
here so it runs once the DOM exists.

---

## 7. Rules and pitfalls

- **No inline `onclick` in the markup.** Add a listener in `app.js` instead.
- **Use `data-*` attributes as hooks**, e.g. `data-task`, `data-channel`,
  `data-admin-only`. Do not use IDs for behaviour.
- **Guard for missing elements.** A function runs on every page, so most start
  with `var el = $("#x"); if (!el) return;`.
- **Never trust the demo role.** Server-side checks are the real security.
- **`localStorage` is per browser.** It does not sync between devices and does
  not replace the database.
- **Do not store secrets** (passwords, tokens) in `localStorage`.
- Keep functions small and named after what they do; the file is already long.
