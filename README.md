# web-project — project management workspace

A ClickUp-style team workspace built for the Web Programming course:
accounts, teams with roles, tasks with priority / progress / notes,
per-team chat and a dashboard with completion statistics.

The application is in **`php/`** — PHP 8 + MariaDB, no framework, no bundler,
no Composer dependency.

## Run it

```bash
cd php
php install.php                 # creates the tables and seeds an admin
php -S 127.0.0.1:8080           # → http://127.0.0.1:8080/
```

The database is `web_project` on MariaDB/MySQL (`DB_HOST`, `DB_PORT`,
`DB_NAME`, `DB_USER`, `DB_PASS` override the defaults in `php/config.php`).

Seeded admin account (fresh install only — change before deploying):
`alhammad5057@gmail.com` / `password123`.

## What the site does

- **Accounts** — sign up, sign in/out, profile, settings (light/dark, password),
  password reset by email.
- **Notifications** — home page shows the latest in-app updates for team
  invites, task assignments, status/progress changes and notes; the
  Notifications page lists them all, with read/unread controls and an unread
  badge in the sidebar.
- **Teams** — anyone can create a team and becomes its owner; the owner
  manages roles and can delete the team; a team admin manages members and
  tasks; members see only their own tasks.
- **Tasks** — belong to one team: title, assignee, priority, due date, status,
  progress, notes; searchable task board plus task details.
- **Chat** — every team has `# general` and `# project-updates`.
- **Dashboard** — completion pie and statistics, per team or across teams,
  plus completion by member on each team dashboard.
- **JavaScript** — shared `php/js/app.js`: theme, avatar menu, live chat
  refresh, client-side form validation, confirm prompts, instant task search
  and progress-bar animation.
- **Admin panel** — `admin.php` is a Basic-Auth database overview (site-admin
  account only) where admins can change user roles and delete users.

Full page list, setup and notes: [`php/README.md`](php/README.md).
