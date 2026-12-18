# Web Project — PHP + MySQL backend

A small, working backend for the site that covers today's tasks:

| Task | Where |
|---|---|
| INSERT query | `crud.php` → `action=create` |
| UPDATE query | `crud.php` → `action=update` |
| DELETE query | `crud.php` → `action=delete` |
| Handle dates | `crud.php` → `due_date` validation + display |
| SELECT + `fetch_assoc()` | `crud.php` → task list loop |
| Sign up / sign in (sessions) | `signup.php`, `signin.php`, `signout.php` |
| Reset password + email | `forgot.php`, `reset.php`, `mailer.php` |
| Home / dashboard / chat / profile / settings | `home.php`, `dashboard.php`, `chat.php`, `profile.php`, `settings.php` |
| Teams (create, members, tasks, chat) | `teams.php`, `team.php`, `new_team.php` |

All mutations are **POST** with a CSRF token, and every user value is sent
through a **prepared statement**. The course examples use `mysqli`, so this
uses `mysqli` too.

## Teams, tasks and chat

The site works like a small ClickUp:

- **Home notifications** — in-app updates for team invites, task assignments,
  status/progress changes and task notes, with read/unread controls.

- **Every account can own several teams.** The creator is that team's admin.
- **A team admin** adds members by email, removes regular members, and
  creates, edits or deletes the team's tasks. Only the **team owner** (the
  creator) or a site admin can change roles or delete the team.
- **A member** sees only the tasks assigned to them, can change their status
  and progress, and can add notes.
- **Each team has its own tasks and its own chat**; nothing is shared across
  teams.
- **Leaving is allowed.** A member can leave from the team page; the team
  admins get an email saying who left.
- **Adding someone emails them** so they know which team they were added to.
- The site-wide `admin` role is only for `admin.php` (the database viewer and
  user-management panel). Team power comes from `team_members.role`.

## 1. Database

MariaDB/MySQL must be running. Create the database and a user once:

```sql
CREATE DATABASE web_project CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'webuser'@'127.0.0.1' IDENTIFIED BY 'webpass';
GRANT ALL PRIVILEGES ON web_project.* TO 'webuser'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Defaults live in `config.php`; override with `DB_HOST`, `DB_PORT`, `DB_NAME`,
`DB_USER`, `DB_PASS`.

## 2. Install

```bash
php install.php
```

Creates the tables and seeds an admin (fresh install only — change the
password before deploying):

- **Email:** `alhammad5057@gmail.com`
- **Password:** `password123`

## 3. Run

With Apache + PHP-FPM, point the document root at `web-project/php` and open
`/`. The landing page is public; signing in opens the dashboard.

For a quick local check without Apache:

Run this from the folder that holds these files:

```bash
php -S 127.0.0.1:8080
# → http://127.0.0.1:8080/
```

## 4. Pages

| Page | What it does |
|---|---|
| `index.php` | Public landing page |
| `home.php` | Signed-in home: latest notifications, my tasks across teams, my progress, my teams |
| `notifications.php` | All notifications for the signed-in user, with mark-read controls |
| `notification.php` | Marks a notification read and opens its link |
| `teams.php` | My teams hub; create or open a team |
| `team.php?id=…` | Team members, roles, add/remove, leave, delete |
| `dashboard.php?team=…` | One team's completion pie, per-member completion, task cards and table |
| `crud.php?team=…` | Team task board (admin: all tasks; member: own tasks) |
| `crud.php` | “My tasks” across every team I belong to |
| `task.php?id=…` | Task details, status/priority/progress, notes |
| `chat.php?team=…` | Team-only chat with `# general` and `# project-updates` |
| `profile.php`, `edit_profile.php` | Profile, task stats and profile editing |
| `settings.php` | Theme and password change |
| `about.php` | About page (public): what the site does, who built it, the stack |
| `new_team.php` | Create a team (optionally add one member) |
| `new_task.php` | Redirects to the team task board |
| `admin.php` | Basic-Auth database viewer, role changes and user deletion |

## 5. Reset password

1. Sign in, or go to `forgot.php`.
2. Enter the account email.
3. With no SMTP configured, the email is appended to `storage/mail.log`.
   For a local demo, start with `APP_DEBUG=1 php -S 127.0.0.1:8080` to also
   show the reset link on the page.
4. Open the link, choose a new password, then sign in.

To send real mail, set `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_SECURE`
(`tls` for STARTTLS on 587, `ssl` for 465) and either `SMTP_PASS` or
`SMTP_PASS_FILE` (a file outside the web root containing only the password).
`mailer.php` talks SMTP directly with PHP streams, so no extra library is
needed.

Example with Gmail: `smtp.gmail.com`, port `587`, `SMTP_USER` = the full
Gmail address, and an App Password (Google Account → Security → 2-Step
Verification → App passwords). The `From` address must be the same account.

Keep `APP_DEBUG=0` (the default) on any shared server.

## 6. Admin panel

Open `admin.php`. The browser asks for a username and password (HTTP Basic
Auth), checked with `header('WWW-Authenticate: Basic ...')`,
`$_SERVER['PHP_AUTH_USER']`, `$_SERVER['PHP_AUTH_PW']`, `password_verify()`,
and `role = 'admin'` in the database. There is no hard-coded password.

- **Username:** the admin account email
- **Password:** the admin account password

The page shows users, password-reset status, tasks, task notes, chat messages,
notifications, teams and team members. Site admins can also change another
user's role (promote/demote) and delete users. The current admin cannot demote
or delete themselves, and the last remaining admin is protected. Deleting a
user removes their owned teams and memberships, deletes their notes, messages
and notifications, and clears them from assigned tasks. Because Basic Auth
sends the credentials on every request, use it over HTTPS or a trusted network.

## Files

- `config.php` — DB + mail settings
- `db.php` — one shared `mysqli` connection
- `lib.php` — escaping, POST helper, CSRF, sessions, `require_login()`
- `layout.php` — shared HTML shell (sidebar/topbar design)
- `index.php` — public landing page at `/`
- `css/style.css` — the project stylesheet
- `css/app.css` — small additions for the PHP pages
- `js/app.js` — shared vanilla JavaScript (theme, avatar menu, chat polling, form validation, search)
- `schema.sql` — users, password_resets, teams, team_members, tasks, notes, messages, notifications
- `install.php` — create tables, upgrade older tables + seed
- `crud.php` — team task insert / update / delete / select / dates
- `home.php`, `dashboard.php`, `task.php`, `new_task.php` — task views
- `teams.php`, `team.php`, `new_team.php` — teams, members, leave + email
- `chat.php` — team-only chat
- `profile.php`, `edit_profile.php`, `settings.php`, `new_team.php` — account pages
- `admin.php` — Basic-Auth protected table dump + user role/delete controls
- `signup.php`, `signin.php`, `signout.php` — accounts
- `forgot.php`, `reset.php`, `mailer.php` — password reset
- `storage/mail.log` — local mail catch (created on first send)

## Notes

- `password_hash()` / `password_verify()` are used; passwords never touch a URL.
- Reset tokens are stored as SHA-256 hashes, expire after 1 hour, and are
  single-use.
- A reset email is sent at most once per account every 5 minutes, so refreshing
  the form does not spam the mailbox.
- `install.php` only runs from the command line (`php install.php`); a browser
  request gets 403. It is safe to run again (it only seeds empty tables), but
  deleting it after setup is cleaner.
