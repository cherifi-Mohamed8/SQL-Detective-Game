# SQL Detective

A detective game for learning SQL. The player reads a case, queries its small
database, and submits the answer. In single player the score counts; in
multiplayer the first correct answer wins.

Plain HTML, CSS, JavaScript, PHP and MySQL. No framework and no build step.

## Install with XAMPP

You need Apache, PHP 8.1 or newer with `pdo_mysql` and `sqlite3`, and MariaDB
10.4 or newer. Multiplayer needs Linux: Windows cannot limit a process the way it
does. On Windows, `sqlite3` may have to be enabled in `php.ini` (`extension=sqlite3`).

1. Put the project in XAMPP's `htdocs` folder and start Apache and MySQL
   (Linux: `sudo /opt/lampp/lampp start`).
2. Copy `backend/config.example.php` to `backend/config.php` and set the database
   login. The example matches a default XAMPP.
3. Create the tables, build the case files and add the cases. On Linux use `/opt/lampp/bin/php`,
   on Windows `C:\xampp\php\php.exe`:

   ```bash
   php backend/bin/migrate.php
   php backend/bin/build-cases.php   # makes the case databases from their source files
   php backend/bin/seed.php          # add --demo for demo accounts and scores
   ```

4. Open `http://localhost/SQL-Detective-Game2/frontend/`.

**Administrators:** register on the site, then run
`php backend/bin/make-admin.php <username>`.

**Demo accounts** (`--demo`) use `<username>@example.com` and the public password
`detective123`, for example `demo-admin` and `demo-partner`, two administrators to try multiplayer in two browsers.
Never create them on a public server.

**Emails** need a mail account, so on your computer their links are written to the
PHP error log instead (`/opt/lampp/logs/error_log`).

**Online:** see `docs/DEPLOY.md`.

Both scripts can be run again safely, also to upgrade from version 1. `migrate.php` also removes expired sessions
and the guests that belonged to them, so run it now and then.

## Folders

```text
frontend/
  pages/<page>/       one folder per page: its own html, css and js
  shared/api.js       every request to the backend
  shared/session.js   account area of the header, redirects after sign-in
  shared/theme.js     night mode, remembered in the browser
  shared/sql-view.js  editor, tables, results and history of a case
  shared/sql-colors.js  colours for SQL text
  shared/sql-suggest.js  suggestions while typing SQL
  shared/lesson.js    guided steps of the tutorial cases
  shared/sql-help.js  explains SQL errors in plain words
  shared/versus.js    small pieces of the multiplayer pages
  workers/            SQL engine: sql.js in a worker, with a 3 second limit
  vendor/, assets/    sql.js, fonts, icon and drawings
backend/
  api/                one file per endpoint, the only public folder
  core/               shared functions
  sandbox/run.php     runs one multiplayer query in a limited process
  bin/                command line scripts
  database/           numbered migrations and the source files of the cases
deploy/, Dockerfile   the online server
docs/                 design rules, how to go online, the email script
tests/
```

## Files kept off GitHub

This repository is public, so the files that contain case answers are not in it.
Ask a team member for them before installing, and put them in the same places:

- `backend/database/seed/cases/`: one source file for each case
- `tests/unit.php`, `api.php`, `versus.php`, `accounts.php`, `cases.php` and `tests/fixtures/`

`.gitignore` keeps them from being added by accident.

## Writing cases

Cases are sorted into fields such as Modern Crime or History (`FIELDS` in
`backend/core/cases.php`). The 12 tutorial cases give 1000 points together, without penalties.
Each case is one PHP file in `backend/database/seed/cases/<field>/` with its story, hints,
solution and the code that makes its data. A single-player file is called `013-name.php`,
a multiplayer file `m013-name.php`. After a change:

```bash
php backend/bin/build-cases.php        # writes seed/built/; --fields=crime,history for some only
php tests/cases.php 027                # checks one case or field; without a name, all of them
php backend/bin/seed.php --update      # loads changed cases, keeps all progress
```

## How it works

- **Case files** are stored in the database. The server keeps copies in its
  temporary folder and makes them again when they are gone.
- **Single player** runs in the browser on a copy of the case, so players can
  never touch the MySQL database.
- **Multiplayer** runs on the server. Each player has a private copy, and each query runs
  in its own PHP process without passwords, without other files, and with limits
  on time, memory, size and rows (`core/sandbox.php`, `sandbox/run.php`).
- **Matches.** Both pages ask `versus/state.php` every 2 seconds. The database
  clock decides who was first. There is no background job: the next request ends a
  match whose time is up or whose player is gone.
- **Multiplayer is locked** below 1000 single-player points (`VERSUS_MIN_SCORE`) and needs
  a confirmed email. Ranked matches use a case neither player has met.
- **Rating** works like in chess: everyone starts at 1000. Matches with a friend
  do not count.
- **Administrators** are players like everyone else: they are in both rankings, and their
  ranked matches count. Multiplayer is open to them from the start.
- **Accounts** use a password or Google. Emails are sent after the answer, so
  "forgot password" takes equally long for known and unknown addresses.
- **Answers and hints** stay on the server. A hint is sent once it is paid for.
- **Score.** Easy 100, medium 200, hard 300 points. Each hint costs 10% and each
  wrong answer 5%, down to 40% at the lowest. Ties go to fewer wrong
  answers, then to whoever got there first. Time does not count.
- **Case numbers** (001, 002, ...) can change when a field grows. Progress belongs to the
  case itself, so nobody loses anything. The cases page finds a case by name or by number, and Enter opens it.
- **Guests** can play right away. Opening a case creates a guest whose progress
  moves into the account when they register or sign in.
- **Publishing.** New cases are drafts. A case can be published once its solution
  query returns an accepted answer. Played cases are archived instead of deleted,
  so scores stay correct.

## API

Every path starts with `backend/api/`. Writes are `POST` with JSON and need the
`X-Requested-With: sql-detective` header. Errors look like
`{ "error": { "code", "message", "fields"? } }`.

| Endpoint | Purpose |
|---|---|
| `GET auth/session.php` | the current user, or null |
| `POST auth/register.php`, `login.php`, `logout.php` | accounts |
| `POST auth/verify.php`, `verify-send.php` | confirm the email, send the link again |
| `POST auth/reset-request.php`, `reset.php` | forgot password |
| `GET auth/google-start.php`, `google-callback.php`, `google-finish.php` | sign in with Google |
| `GET cases/list.php` | published cases with own progress |
| `POST cases/open.php` | start or resume a case |
| `GET cases/file.php?slug=` | the SQLite file |
| `POST cases/hint.php`, `cases/answer.php` | next hint, submit an answer |
| `GET leaderboard.php`, `profile.php` | both rankings, own cases and matches |
| `GET versus/lobby.php` | access, rating and recent matches |
| `POST versus/queue.php`, `challenge.php`, `join.php` | find an opponent, invite a friend, accept |
| `POST versus/state.php` | the match as this player may see it |
| `POST versus/query.php`, `answer.php`, `leave.php` | run SQL, answer, give up |
| `GET admin/cases.php`, `admin/stats.php` | administration data |
| `POST admin/case-save.php` | create or edit (multipart form) |
| `POST admin/case-verify.php`, `case-status.php`, `case-delete.php` | test, publish, archive, delete |

## Tests

```bash
php tests/unit.php          # answers, scoring and the solutions
php tests/check-theme.php   # every page uses the theme of docs/DESIGN.md
php tests/sandbox.php       # attacks the multiplayer sandbox

# With a test database:
export SQLDG_CONFIG=/path/config.php
php tests/api.php http://localhost/SQL-Detective-Game2
php tests/versus.php http://localhost/SQL-Detective-Game2
php tests/accounts.php http://localhost/SQL-Detective-Game2   # settings: see the file
php tests/load.php http://localhost/SQL-Detective-Game2       # how many matches fit
```

These change data, so they refuse to run unless `db_name` ends in `_test`.
Apache must use that same configuration: set `SQLDG_CONFIG` for Apache too.
