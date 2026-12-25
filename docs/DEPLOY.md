# Put the game online

Everything here is free. The site runs on Render, the database on TiDB Cloud,
and emails are sent by a Gmail account made for the game.

**Passwords and keys** go only into Render's settings page and, for steps 1, 2
and 6, into a file outside the project. Never into git, a chat or a screenshot.

The buttons on these websites change their names now and then. The settings stay.

## 1. Database: TiDB Cloud

1. Create an account at https://tidbcloud.com and create a **Starter** instance
   in Frankfurt. Set the monthly spending limit to 0.
2. Open **Connect**, choose the public endpoint, and generate a password.
3. On your computer, copy `backend/config.example.php` to a file **outside the
   project**, for example `~/sql-detective-online.php`, and fill in the host, the
   user (it looks like `abc123.root`) and the password. Set `db_port` to 4000 and
   `db_ca` to `/etc/ssl/certs/ca-certificates.crt`.

## 2. Load the cases

The code on GitHub is public, so the files with the answers are not in it (see
"Files kept off GitHub" in the README). Load the cases from a computer that has
them. With XAMPP, `php` is `/opt/lampp/bin/php`.

```bash
export SQLDG_CONFIG=~/sql-detective-online.php
php backend/bin/migrate.php
php backend/bin/build-cases.php
php backend/bin/seed.php
```

`seed.php --update` also loads changed cases and keeps the progress of all players.
`--replace` archives every single-player case that is not among the loaded ones. Single cases
can be added on the site's admin page too. In both ways, the answers never reach GitHub.

## 3. Site: Render

1. Create an account at https://render.com and connect it to GitHub, for this
   repository only.
2. Choose **New > Blueprint** and select the repository. Render reads `render.yaml`
   and asks for the database host, user and password from step 1.
3. When it is live, note the address, for example `https://sql-detective-game.onrender.com`.
   Each start updates the tables by itself.
   The address is fixed when the service is created. For another one, change `name`
   in `render.yaml` first, then create the service again.

## 4. Google sign-in

1. At https://console.cloud.google.com create a project "SQL Detective".
2. Open **Google Auth Platform**. Audience: **External**. App name: SQL Detective.
   Home page: the Render address. Privacy page:
   `<address>/privacy`. No extra scopes.
3. Under **Clients**, create a **Web application** with this redirect address:
   `<address>/backend/api/auth/google-callback.php`
4. In Render, under **Environment**, add `SQLDG_GOOGLE_CLIENT_ID` and
   `SQLDG_GOOGLE_CLIENT_SECRET`.
5. Back at Google, under **Audience**, publish the app. Until then only the test
   users listed there can sign in.

## 5. Emails: a Gmail account for the game

1. Create a new Gmail account. Players see this address, and their replies go there.
2. Signed in to it, open https://script.google.com, create a project and paste
   `docs/mailer.gs`.
3. Under **Project Settings > Script properties** add `SITE_URL` (the Render
   address, without `/` at the end) and `SECRET`, a long random text. To make one:
   `openssl rand -hex 32`
4. **Deploy > New deployment > Web app**. Execute as: **Me**. Access: **Anyone**.
   Google asks for permission to send email.
5. In Render add `SQLDG_MAIL_URL` (the web app address, ending in `/exec`) and
   `SQLDG_MAIL_SECRET` (the same text as `SECRET`).

Google allows about 100 emails a day. The game stops at 90, and keeps 20 of them
for password resets.

## 6. The first administrator

Register on the site. Then, on your computer, with the file from step 1:

```bash
SQLDG_CONFIG=~/sql-detective-online.php php backend/bin/make-admin.php <username>
```

## Good to know

- After 15 quiet minutes Render puts the site to sleep. The next visitor waits
  about a minute.
- Measured on a server of the same size (0.1 CPU, 512 MB): 6 matches at once are
  comfortable, 12 are too many. Single player runs in the browser and costs almost
  nothing.
- Never run `seed.php --demo` online: those passwords are public.
- Backup: `mysqldump` with the TiDB values, or TiDB Cloud's own export page.
