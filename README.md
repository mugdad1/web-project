# web-project

Project management site for the Web Programming subject — a small ClickUp-style
workspace with multiple teams, team-scoped tasks, notes and chat.

**Status: M1–M4 complete (2026-12-05).** HTML, CSS and JavaScript are finished,
and the PHP + database application is built, deployed and tested. Only final
touches and end-to-end testing remain.

**Stack:** HTML, CSS, JavaScript, PHP 8 + MariaDB. No framework, no bundler, no
Composer dependency.

## Two parts

| Part | Where | What |
|---|---|---|
| Static pages | repo root (`*.html`, `css/`, `js/`) | the M1–M3 mockup, kept for reference and grading |
| Real application | `php/` | the M4 app: sessions, database, teams, tasks, chat, email |

The PHP app is the live site. The static pages still use `method="get"` demo
forms and browser-local `localStorage`; they are not the backend.

## Static pages

| File | What it is |
|---|---|
| `index.html` | Landing page — gradient background, hero, feature cards, steps |
| `signup.html` | Registration form |
| `signin.html` | Login form |
| `home.html` | Home screen: sidebar, welcome hero, priorities, dashboard + task list, chat composer, add-task form, members, notifications |
| `dashboard.html` | Dashboard: stats, priorities, task board, chat link |
| `profile.html` | Own profile |
| `edit-profile.html` | Edit own profile |
| `settings.html` | Light / Dark appearance switch |
| `new-task.html` | Create a task |
| `new-team.html` | Create a team |
| `chat.html` | Team chat |
| `task-details.html` | Single task view |
| `layout.html` | Shared nav/footer template — **reference, not a real page** |

The static pages use the purple M2 palette. The PHP app uses the final green
theme.

## PHP application (`php/`)

| Page | What it does |
|---|---|
| `index.php` | Public landing page at `/` |
| `signup.php`, `signin.php`, `signout.php` | Accounts and sessions |
| `forgot.php`, `reset.php` | Password reset by email |
| `home.php` | My tasks across teams, my progress, my teams |
| `teams.php`, `new_team.php` | Team hub and team creation |
| `team.php?id=…` | Members, roles, add/remove, leave, delete |
| `dashboard.php` | Cross-team dashboard, or one team with `?team=…` |
| `crud.php` | My tasks, or a team board with `?team=…` |
| `task.php?id=…` | Task details, status, priority, progress, notes |
| `chat.php?team=…` | Team-only chat (`general`, `project-updates`) |
| `profile.php`, `edit_profile.php` | Profile and stats |
| `settings.php` | Theme and password change |
| `about.php` | About the project, the four layers and the team |
| `admin.php` | Basic-Auth read-only database viewer |
| `layout.php`, `lib.php`, `db.php`, `config.php`, `mailer.php` | Shared shell, helpers, connection, config, mail |
| `install.php`, `schema.sql` | Schema, migrations and seed admin |

Roles are checked on the server: a site admin opens `admin.php`; the **team
owner** (`teams.created_by`) can change roles and delete the team; other team
admins manage tasks and regular members; a member sees only their own tasks.

## Shared assets

| Path | What it is |
|---|---|
| `css/style.css` | Static stylesheet — tokens, layout, cards, forms, tables, chat, dark theme, responsive rules |
| `js/app.js` | Static script — nav, validation, dashboard bars/totals, notifications, chat, profile preview, demo role switch, theme |
| `php/css/style.css`, `php/css/app.css` | The app's stylesheet and its PHP-only additions |
| `manual/` | Code guides for every layer |

Both static assets are linked from every static page. No framework, no bundler.

### The demo role is not security

`home.html` and `new-team.html` have an **Admin / Member** switch. `app.js`
hides `[data-admin-only]` blocks, but anyone can change it in DevTools. It is a
UI mockup only. The PHP app checks the real role on the server
(`team_access()`, `can_manage_team()`, `can_own_team()`).

## Docs

| Path | What it covers |
|---|---|
| `manual/README.md` | Index of the code guides (English + Arabic) |
| `manual/html/html.md`, `html-ar.md` | HTML structure and site flow |
| `manual/html/pages/` | Per-page notes (Arabic under `ar/`) |
| `manual/css/css.md`, `css-ar.md` | CSS tokens, shells, components, dark theme |
| `manual/js/js.md`, `js-ar.md` | `js/app.js` features, storage keys, start-up order |
| `manual/php/php.md`, `php-ar.md` | PHP + database: stack, auth, permissions, schema, testing |

## Running it

Live site: **`http://100.92.54.61:8080/`** (Apache + PHP-FPM on the `asus` host,
document root `/srv/web-project/php`).

Local PHP app:

```bash
php php/install.php          # first run: tables, migrations, seed admin
php -S 127.0.0.1:8080 -t php
# → http://127.0.0.1:8080/
```

Database settings come from `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`,
`DB_PASS`; mail settings from `SMTP_*` and `MAIL_*`. With no SMTP configured,
mail is appended to `php/storage/mail.log`.

Static pages, without PHP:

```bash
python3 -m http.server 8080
# → http://127.0.0.1:8080/index.html
```

Opening the static files directly with `file://` also works, but a server is
closer to how they are graded.
