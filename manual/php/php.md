# PHP + Database Guide — Project Management Site

This is the **M4** layer: the site is now a real application. Pages are `.php`,
data is stored in MariaDB, and every action is checked on the server.

**Status: complete.** Built, deployed and tested on 2026-12-05. Only final
touches and end-to-end testing remain.

The app lives in the **`php/`** folder (it was called `m4/` during the
milestone). It is the complete deliverable: PHP pages, green stylesheet and the
shared `php/js/app.js` script.

---

## 1. Stack

| Layer | Choice |
|---|---|
| Server language | PHP 8 |
| Database | MariaDB / MySQL (`web_project`, `utf8mb4`) |
| DB access | `mysqli` with **prepared statements** |
| Web server | Apache `httpd` + PHP-FPM |
| Frontend | `php/css/style.css` + `php/css/app.css`, `php/js/app.js` |
| Mail | SMTP (Gmail STARTTLS) with a local `storage/mail.log` fallback |

No framework, no Composer package is required.

---

## 2. Files

| File | What it does |
|---|---|
| `index.php` | Public landing page at `/` |
| `signup.php` / `signin.php` / `signout.php` | Accounts and sessions |
| `forgot.php` / `reset.php` | Password reset by email |
| `home.php` | Signed-in home: latest notifications, my tasks, my teams, my progress |
| `notifications.php` | All notifications for the current user + mark-read controls |
| `notification.php` | Marks one notification read and opens its link |
| `teams.php` | My teams hub; create, open, delete (owner) or leave |
| `new_team.php` | Create a team, optionally add one member |
| `team.php?id=…` | Members, roles, add/remove, leave, delete |
| `dashboard.php` | Cross-team “My dashboard” |
| `dashboard.php?team=…` | One team’s stats, pie and task cards |
| `crud.php` | “My tasks” across every team |
| `crud.php?team=…` | Team task board (admin: all, member: own) |
| `task.php?id=…` | Task details, status, priority, progress, notes |
| `chat.php?team=…` | Team-only chat (`general`, `project-updates`) |
| `profile.php` / `edit_profile.php` | Profile, stats, editing |
| `settings.php` | Theme and password change |
| `admin.php` | Basic-Auth database viewer, user roles and deletion |
| `new_task.php` | Redirects to the team task board |
| `layout.php` | Shared page shell (sidebar, topbar, footer) |
| `lib.php` | Helpers: escaping, POST, CSRF, sessions, permissions |
| `db.php` | One shared `mysqli` connection |
| `config.php` | DB + mail settings from environment variables |
| `mailer.php` | SMTP sender + `storage/mail.log` fallback |
| `install.php` | Creates tables, runs migrations, seeds the admin |
| `schema.sql` | The full schema |

Every page starts with the same three lines:

```php
require __DIR__ . '/db.php';      // connection
require __DIR__ . '/lib.php';     // helpers
require __DIR__ . '/layout.php';  // HTML shell
```

---

## 3. Request flow

```
browser
  -> Apache + PHP-FPM
  -> db.php        one mysqli connection
  -> lib.php       helpers + session + permission checks
  -> page code     require_login(), read POST, run queries
  -> layout.php    page_header() / page_footer()
  -> HTML back to the browser
```

Mutations follow **POST → validate → redirect** (PRG), so refreshing never
re-submits a form.

---

## 4. Accounts and sessions

- `signup.php` validates the fields, hashes the password with
  `password_hash()`, inserts the user, and signs them in.
- `signin.php` looks the user up by email and checks
  `password_verify()`; it uses one generic error so it does not reveal whether
  an email exists.
- The session stores the user id; `require_login()` loads the user row on every
  private page and redirects to `signin.php` if there is no session.
- `signout.php` clears the session (POST + CSRF).
- Passwords **never** appear in a URL.

Password reset:

1. `forgot.php` creates a random token, stores only its **SHA-256 hash**, and
   emails the link.
2. Tokens expire after **1 hour**, are **single-use**, and are throttled to one
   email per account every **5 minutes**.
3. `reset.php` verifies the token, sets the new hash, and marks the token used.

---

## 5. Safety rules used everywhere

| Rule | How |
|---|---|
| SQL injection | every user value goes through a prepared statement |
| XSS | output is escaped with `e()` (`htmlspecialchars`) |
| CSRF | every POST includes `csrf_field()` and calls `check_csrf()` |
| Session fixation | session id is regenerated on sign-in |
| Caching private data | pages send `Cache-Control: no-store, private` |
| Permissions | checked on the server, not only hidden in the UI |

`post()` trims and returns a string; `e()` escapes for HTML. Both live in
`lib.php`.

---

## 6. Data model

| Table | Purpose | Key columns |
|---|---|---|
| `users` | accounts | `id`, `first_name`, `last_name`, `email`, `password_hash`, `major`, `role` |
| `password_resets` | reset tokens | `user_id`, `token_hash`, `expires_at`, `used_at` |
| `teams` | workspaces | `id`, `name`, `created_by` |
| `team_members` | membership + team role | `team_id`, `user_id`, `role`, `joined_at` |
| `items` | tasks | `team_id`, `name`, `due_date`, `description`, `status`, `priority`, `assignee`, `assignee_id`, `progress` |
| `task_notes` | notes on a task | `item_id`, `user_id`, `body` |
| `messages` | team chat | `team_id`, `user_id`, `channel`, `body` |
| `notifications` | in-app home notifications | `user_id`, `message`, `link`, `is_read` |

Deleting a team cascades to its members, tasks, notes and messages. Deleting a
user clears their task assignments.

The table is still called `items` for continuity with the earlier milestones;
the UI calls it **Tasks**.

---

## 7. Roles and permissions

There are three levels:

1. **Site role** — `users.role` (`admin` / `member`). Only `admin` opens
   `admin.php`.
2. **Team owner** — `teams.created_by`. The creator.
3. **Team role** — `team_members.role` (`admin` / `member`).

| Action | Site admin | Owner | Team admin | Member |
|---|---|---|---|---|
| Open `admin.php` | yes | no | no | no |
| See all team tasks | yes | yes | yes | own only |
| Create/edit/delete tasks | yes | yes | yes | no |
| Assign tasks | yes | yes | yes | no |
| Change priority | yes | yes | yes | no |
| Change own status/progress | yes | yes | yes | yes |
| Add notes | yes | yes | yes | yes |
| Add a member (as member) | yes | yes | yes | no |
| Remove a regular member | yes | yes | yes | no |
| Change roles | yes | yes | no | no |
| Delete the team | yes | yes | no | no |
| Leave | yes | only if alone | yes | yes |

Extra protections:

- The owner’s row shows **Owner** and cannot be removed or demoted.
- An owner cannot leave while others remain; they delete the team instead.
- A member who POSTs `set_role`, `delete`, `assign` or `priority` directly is
  refused.

Helpers: `team_access()`, `team_role()`, `can_manage_team()`,
`can_own_team()`, `can_view_task()` in `lib.php`.

---

## 8. Tasks

- A task belongs to exactly one team (`items.team_id`).
- A team admin sees every task in the team; a member sees only tasks where
  `assignee_id` is their id.
- Status: `todo`, `progress`, `done`.
- Progress: 0–100. On create it follows the status (0 / 50 / 100); the board
  and task page can fine-tune it.
- Priority: `low`, `medium`, `high` — **admin-only** to change.
- Assignment: a dropdown of team members; `assignee` keeps the readable name
  and `assignee_id` is the real link.
- Notes live in `task_notes` and show the author.

---

## 9. Teams and chat

- Every signed-in user can create any number of teams; the creator is the team
  admin/owner.
- A team admin adds an existing account by email directly. The person is
  emailed and joins immediately.
- A member can leave; every team admin is emailed.
- Chat is per team and per channel (`general`, `project-updates`). Messages are
  never visible to another team.

---

## 9b. Notifications

`notifications` stores one row per recipient (`notify_user()` in `lib.php`).
The home page shows the latest 15 with an unread count, a **Mark read** button
per item, and **Mark all read**. Clicking a notification goes through
`notification.php`, which marks it read and follows the saved internal link.

Notifications are created when someone is added to a team, when a task is
assigned to someone, when the assignee (or an admin) changes a task's status or
progress, and when a note is added to a task. The actor never notifies
themselves.

---

## 10. Email

`mailer.php` talks SMTP directly with PHP streams — no extra library.

| Event | Recipient |
|---|---|
| Added to a team | the new member |
| Member left | every team admin |
| Password reset | the account email |

Configure with environment variables: `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`,
`SMTP_SECURE`, and either `SMTP_PASS` or `SMTP_PASS_FILE`. Set
`MAIL_FROM` / `MAIL_FROM_NAME` to the sending account. With no SMTP configured,
mail is appended to `storage/mail.log`.

---

## 11. Admin panel

`admin.php` uses **HTTP Basic Auth**:

```php
header('WWW-Authenticate: Basic realm="..."');
// then check $_SERVER['PHP_AUTH_USER'] / PHP_AUTH_PW
// against users.role = 'admin' with password_verify()
```

There is no hard-coded password. The page shows users, reset status, tasks,
notes, messages, notifications, teams and members. Site admins can also change
another user's role and delete users (never their own account or the last
admin). Deleting a user cascades their teams, memberships, notes, messages and
notifications, and clears them from assigned tasks.

Basic Auth sends the password on every request, so use HTTPS or a trusted
network (Tailscale) in real use.

---

## 12. Running it

Local, without Apache:

```bash
php -S 127.0.0.1:8080 -t /home/mugdad/projects/web-project/php
# → http://127.0.0.1:8080/
```

First run:

```bash
php php/install.php
```

It creates the tables, runs migrations, and seeds an admin account. Set the
database with `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.

On the server the document root is `/srv/web-project/php`. The folder was
renamed from `m4` and the Apache virtual host was updated to match.

---

## 13. Testing checklist

- Every signed-in page returns **200**; private pages redirect (**302**) when
  signed out.
- `admin.php` returns **401** without credentials and **200** with an admin.
- Admin role changes and user deletion require POST + CSRF; self-demotion,
  self-deletion and removing the last admin are rejected.
- Zero PHP warnings/fatals in the PHP-FPM log.
- Member isolation: only own tasks, own count, no assign/priority/role/delete;
  direct POSTs rejected.
- Non-owner admin: can manage tasks/members but cannot change roles or delete.
- Owner / site admin: full control.
- Emails: add-member and leave notifications delivered.
- In-app notifications appear on Home and on `notifications.php` for team
  invites, assignments, status changes and notes; mark read, mark all read and
  click-through work, and the sidebar shows the unread count.
- Team dashboard shows completion by member alongside project completion.
- Light and dark themes on desktop and phone width.

---

## 14. Remaining work

- Final visual polish and responsive checks.
- One full end-to-end pass (sign up → team → member → task → status → notes →
  chat → dashboard → leave/delete).
- Presentation split across all 4.
- No new features planned for M4.
