# CSS Guide — Project Management Site

The CSS layer is **one shared stylesheet, no framework and no build step**.
Every page links the same file, so changing a colour or a card once changes it
everywhere.

This guide covers both copies:

| File | Used by | Notes |
|---|---|---|
| `css/style.css` | the static M2 pages (`index.html`, `home.html`, …) | the original M2 stylesheet |
| `php/css/style.css` | the PHP app in `php/` | same structure, final **green** palette |
| `php/css/app.css` | the PHP app in `php/` | small additions for PHP-only pieces (flash messages, team cards, admin tables, task details) |

The two `style.css` files started identical. The `php/` copy now carries the
final theme (green accents, green sidebar, green dark mode), while the static
pages keep the earlier purple palette. **New work goes in `php/css/`.**

---

## 1. Design tokens

Everything colour- and shape-related is a CSS variable on `:root`:

```css
:root {
    --bg: #f5f7fa;          /* page background */
    --surface: #ffffff;     /* cards, topbar, inputs */
    --text: #1f2933;        /* main text */
    --muted: #667085;       /* secondary text */
    --border: #e3e8ef;      /* hairlines */
    --accent: #6eb75a;      /* buttons, active nav, links */
    --accent-dark: #4f8f3f; /* hover / gradient end */
    --accent-text: #4f8f3f; /* readable accent text (light theme) */
    --accent-soft: #eaf6e5; /* tinted backgrounds */
    --ok / --ok-soft        /* done */
    --warn / --warn-soft    /* in progress / due soon */
    --danger                /* destructive actions */
    --radius: 10px;
    --shadow: ...;
}
```

**Rule:** use `var(--token)` in new rules. Do not hard-code a colour unless it
is a one-off overlay such as `rgba(255, 255, 255, .7)`.

The dark theme only re-declares these tokens — it does not rewrite components:

```css
body[data-theme="dark"] {
    --bg: #0b0f0d;
    --surface: #141a16;
    --text: #e9f1e7;
    --accent: #6eb75a;
    --accent-text: #8fd47a;
    ...
}
```

That is why a component written once works in both themes.

---

## 2. Page shells

There are two shells, both in the same file.

### 2.1 Simple pages (M1/M2)

```
<header>  title + <nav>
<main>    sections and cards
<footer>  team names
```

The static pages and the sign-in/sign-up pages use this.

### 2.2 Workspace shell (the app)

The signed-in PHP pages use a sidebar + topbar layout:

```
body.app-shell
├── aside.sidebar        (green gradient, workspace name, .side-nav, .sidebar-foot)
└── .app-body
    ├── header.topbar    (page title + .role-badge + avatar menu)
    └── main             (content)
```

Key classes:

| Class | What it is |
|---|---|
| `.sidebar` | dark-green vertical bar, fixed on desktop |
| `.workspace` | “PM / Team Workspace” block at the top |
| `.side-nav a` | nav links; `[aria-current="page"]` marks the active one |
| `.topbar` | sticky white/dark bar with the page title and avatar |
| `.role-badge` | small pill next to the title (admin / team admin / member) |
| `.app-body` | the content column to the right of the sidebar |

On small screens the sidebar collapses and the topbar stays sticky.

---

## 3. Components

### Cards

`.card`, `.settings-card`, `.chart-card` are the white rounded surfaces.
`.card-head` is the row with an `h3` and an optional “Open →” link.

### Buttons

| Class | Use |
|---|---|
| `.btn` | primary action |
| `.btn-secondary` | neutral action |
| `.btn-danger` | destructive action |
| `.btn-small` | compact button inside tables |

`.linklike` is a `<button>` styled as a text link (used for Sign out).

### Forms

Labels sit above inputs. Inputs use `var(--surface)` and `var(--border)`.
Validation messages use `.error-text` / `.flash.error`.

### Tables

Wrap wide tables in `.table-wrap` so they scroll instead of breaking the page.
`.status` and `.priority` pills use the `ok / warn / danger` tokens.

### Progress

```html
<div class="progress">
    <div class="progress-track">
        <div class="progress-fill" style="width: 60%"></div>
    </div>
    <span class="progress-value">60%</span>
</div>
```

`.progress-fill.is-done` switches to the success colour.

### Chat

`.chat-layout` puts the channel list next to the room. Messages use
`.message`, `.message-author`, `.message-body`. The composer is a normal form
at the bottom.

### Dashboard pie

The completion pie is a `conic-gradient` set inline by the page (PHP) or by
`app.js` on the static dashboard. `.pie-wrap` and `.pie-legend` lay it out.

### Team cards

`.team-grid` + `.team-card` render the ClickUp-style workspace cards:
initial badge, team name, role/member count, task counts, action buttons.

### Task details

`.task-summary`, `.task-meta`, `.task-editors` and `.note-list` style the
task page: meta list, the three editor forms, and the note feed.

---

## 4. Dark theme

- Toggled by `data-theme="dark"` on `<body>`.
- Saved in `localStorage` under `pm-theme`.
- Applied before paint by a tiny inline script in `layout.php`, so the page
  does not flash light first.
- The switch on `settings.php` and the topbar uses `[data-theme-btn]`.

Dark mode is **not** a second stylesheet. It swaps tokens and overrides a few
hard surfaces (inputs, topbar, code blocks). If you add a component, style it
with tokens and it will follow automatically.

---

## 5. Responsive rules

Breakpoints are at the bottom of the file (`@media`). The main behaviour:

- Sidebar becomes a top block on narrow screens.
- `.home-grid` goes from two columns to one.
- Tables scroll inside `.table-wrap`.
- Buttons wrap instead of overflowing.

Test at ~375 px wide and at desktop width.

---

## 6. Conventions

- Class names are lowercase with hyphens: `.team-card`, `.task-summary`.
- State classes are `is-*`: `.is-active`, `.is-done`.
- Theme state is an attribute, not a class: `[data-theme="dark"]`.
- No IDs for styling; IDs are for labels and JS hooks.
- No `!important` unless overriding a browser default.
- Keep one blank line between rule groups and a comment before each section.

---

## 7. Adding a new page or component

1. Reuse the workspace shell: copy the `<aside>` + `.app-body` structure from
   `layout.php`.
2. Build with existing classes first (`.card`, `.btn`, `.table-wrap`, `.pill`).
3. If you need something new, add a section to `php/css/app.css` with a comment,
   and use tokens.
4. Check it in light **and** dark mode.
5. Check it at phone width.

---

## 8. Common mistakes

- Hard-coding `#fff` for a card background — it stays white in dark mode.
- Styling `body` instead of tokens — the dark theme will not follow.
- Forgetting `.table-wrap` — wide tables push the page sideways.
- Adding a second stylesheet — there is one shared file on purpose.
- Using `!important` to beat a rule you do not understand; find the selector
  that is actually winning instead.
