# web-project — project management workspace

A ClickUp-style team workspace built for the Web Programming course:
accounts, teams with roles, tasks with priority / progress / notes, per-team
chat, notifications, and a dashboard with completion statistics.

The application is in **`code/`** — PHP 8 + MariaDB, no framework, no bundler,
no Composer dependency.

**Live site:** <http://100.92.132.38:8080/>

## Run locally

### Windows, macOS or Linux — Docker (easiest)

Install [Docker Desktop](https://www.docker.com/products/docker-desktop/) and
run this from the project folder:

```bash
docker compose up --build
```

Open <http://localhost:8080/>. The first start automatically creates the
MariaDB database, imports the schema, seeds the admin account and sample
tasks, then serves the site. Nothing else to install.

- Stop: `Ctrl+C` (or `docker compose down`)
- Reset all data: `docker compose down -v`, then run the command again

### Windows — XAMPP (without Docker)

1. Install [XAMPP](https://www.apachefriends.org/) with PHP 8.1+.
2. Copy `code/` to `C:\xampp\htdocs\web-project\code`.
3. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
4. Open <http://localhost/phpmyadmin>, create a database named `web_project`
   with collation `utf8mb4_unicode_ci`.
5. Open **XAMPP Shell** and run:

   ```bat
   cd C:\xampp\htdocs\web-project
   C:\xampp\php\php.exe code\install.php
   ```

6. Open <http://localhost/web-project/code/>.

The default local DB settings are `localhost:3306`, user `root`, empty
password, database `web_project` — the XAMPP defaults. If your setup differs,
set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` before running.

### Existing PHP + MariaDB

Requires PHP 8.1+ with the `mysqli` extension and a running MariaDB/MySQL
server.

```bash
# create the database once (or use phpMyAdmin)
mariadb -u root -e "CREATE DATABASE web_project CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# create tables + seed admin/sample data (safe to re-run)
DB_USER=root DB_PASS='' php code/install.php

# start the PHP development server
DB_USER=root DB_PASS='' php -S 127.0.0.1:8080 -t code
```

Open <http://127.0.0.1:8080/>. With Apache, point the document root at
`code/` instead of using `php -S`.

### Fresh-install admin account

Created only when the `users` table is empty:

- **Email:** `alhammad5057@gmail.com`
- **Password:** `password123`

Change it before deploying. The live server and Docker setup also use this
account for grading.

## Standalone HTML/CSS/JS (M1–M3)

The original static mockup is kept separately in **`old-code/`** so the HTML,
CSS and JavaScript work stays visible alongside the PHP application:

- Pages: `old-code/index.html`, `signup.html`, `signin.html`, `home.html`,
  `dashboard.html`, `profile.html`, `edit-profile.html`, `settings.html`,
  `new-task.html`, `new-team.html`, `chat.html`, `task-details.html`
- Assets: `old-code/css/style.css`, `old-code/js/app.js`

It uses browser demo data (`localStorage`) and is not the live backend.
Open `old-code/index.html` directly, or serve it with:

```bash
python3 -m http.server 8090 -d old-code
```

The dynamic PHP + MariaDB application is in **`code/`**.

## What the site does

- **Accounts** — sign up, sign in/out, profile, settings (light/dark, password),
  password reset by email.
- **Notifications** — latest updates on Home and all updates on
  `notifications.php`, with read/unread controls and a sidebar unread badge.
- **Teams** — anyone can create a team and becomes its owner; the owner or a
  site admin manages roles and deletes the team; a team admin manages members
  and tasks from the team page; members see only their own tasks and can leave
  from the Teams hub. The team management page is admin-only.
- **Tasks** — belong to one team: title, assignee, priority, due date, status,
  progress, notes; searchable task board plus task details.
- **Chat** — every team starts with `# general` and `# project-updates`;
  team admins can add, rename or delete channels and delete messages.
- **Dashboard** — completion pie and statistics, per team or across teams,
  plus completion by member on each team dashboard.
- **JavaScript** — shared `code/js/app.js`: theme, avatar menu, live chat
  refresh, client-side form validation, confirm prompts, instant task search
  and progress-bar animation.
- **Admin panel** — `admin.php` behind HTTP Basic Auth (site-admin account
  only): database overview plus user role changes and user deletion.

## Pages

| Page | What it does |
|---|---|
| `index.php` | Public landing page |
| `signup.php`, `signin.php`, `signout.php` | Accounts and sessions |
| `forgot.php`, `reset.php` | Password reset by email |
| `home.php` | Signed-in home: latest notifications, my tasks, my teams, my progress |
| `notifications.php`, `notification.php` | All notifications; mark read and follow a link |
| `teams.php`, `team.php`, `new_team.php` | Teams, members, roles, leaving and deletion |
| `dashboard.php` | Cross-team dashboard, or one team with `?team=…` |
| `crud.php` | “My tasks”, or a team task board with `?team=…` |
| `task.php`, `new_task.php` | Task details + notes; redirect to task board |
| `chat.php` | Team-only chat |
| `profile.php`, `edit_profile.php`, `settings.php` | Profile, stats, editing, theme/password |
| `about.php` | Public about page |
| `admin.php` | Basic-Auth database overview + user management |

## Admin panel

Open `admin.php`. The browser asks for a username and password (HTTP Basic
Auth), checked against `users` with `password_verify()` and
`role = 'admin'`.

- **Username:** the admin account email
- **Password:** the admin account password

Site admins can change another user's role and delete users. Self-demotion,
self-deletion and removing the last admin are blocked. Deleting a user removes
their owned teams, memberships, notes, messages and notifications and clears
them from assigned tasks. Use HTTPS or a trusted network because Basic Auth
sends credentials on every request.

## Password reset and email

1. Open `forgot.php` and enter the account email.
2. With no SMTP configured, mail is appended to `storage/mail.log`. For local
   development, run with `APP_DEBUG=1` to also show the reset link on the page.
   When SMTP is configured and `APP_DEBUG=0` (the live server), reset links are
   sent by email only and are **not** written to the log.
3. Open the link, choose a new password, then sign in.

To send real mail, configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`,
`SMTP_SECURE` (`tls` for STARTTLS on 587, `ssl` for port 465) and either
`SMTP_PASS` or `SMTP_PASS_FILE` (a file outside the web root containing only
the password). `MAIL_FROM` and `MAIL_FROM_NAME` set the sender. Keep
`APP_DEBUG=0` on any shared server.

Example with Gmail: `smtp.gmail.com`, port `587`, `SMTP_USER` = full Gmail
address, and an App Password. The `From` address must be the same account.

## Project layout

- `code/` — the application
  - `config.php`, `db.php`, `lib.php`, `layout.php` — config, DB connection, helpers, shared shell
  - `schema.sql`, `install.php` — schema, migrations and seed data
  - `css/style.css`, `css/app.css`, `js/app.js` — styles and shared JavaScript
  - `storage/` — mail fallback log (not web-accessible). The Docker config and
    the live Apache config deny `storage/`, `schema.sql`, markdown/log files and
    dotfiles, and disable directory listings. The repository's `.htaccess`
    files provide the same protection on Apache servers that allow overrides.
- `old-code/` — standalone M1–M3 HTML/CSS/JS pages
- `Dockerfile`, `compose.yaml`, `docker/` — automatic local setup for Windows/macOS/Linux
- `README.md` — this guide

## Notes

- `password_hash()` / `password_verify()` are used; passwords never touch a URL.
- Reset tokens are stored as SHA-256 hashes, expire after 1 hour, and are
  single-use; reset emails are limited to one per account every 5 minutes.
- `install.php` only runs from the command line; browser requests get 403.
  Re-running it is safe (it only seeds empty tables).
