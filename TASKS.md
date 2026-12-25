# Team plan

Every member owns features from the page to the database, and reviews another
member's work. The team designs and directs the work together, with Claude Code
writing much of the code.

## Ownership

| Member | Frontend | Backend | Reviewed by |
|---|---|---|---|
| Achraf Ounis (@achraf-ounis) | `pages/home`, `login`, `register`, `verify`, `reset`, `privacy`, `shared/session.js` | `api/auth/*`, `core/accounts.php`, `google.php`, `mail.php`, `session.php`, `guest_merge.php`, `rate_limit.php`, `docs/mailer.gs` | Mohamed |
| Mohamed Redha Cherifi (@cherifi-Mohamed8) | `pages/cases`, `case-detail`, `match`, `shared/sql-view.js`, `sql-colors.js`, `sql-suggest.js`, `sql-help.js`, `lesson.js`, `workers/*` | `api/cases/*`, `api/versus/state, query, answer, leave`, `core/sandbox.php`, `sandbox/run.php`, `answers.php`, `scoring.php`, `cases.php` | Zakaria |
| Zakaria Mazouzi (@zakaria-mazouzi0) | `pages/versus`, `leaderboard`, `me`, `shared/api.js`, `versus.js` | `api/versus/lobby, queue, challenge, join`, `leaderboard.php`, `profile.php`, `core/versus.php`, `ranking.php`, `http.php` | Abdelkhalek |
| Abdelkhalek Chetouane (@chetouaneabdelkhalek-source) | `pages/admin`, `shared/theme.js`, `docs/DESIGN.md`, drawings | `api/admin/*`, `bin/*`, `database/*`, `core/db.php`, `case_upload.php`, `case_definition.php`, `Dockerfile`, `deploy/*`, `render.yaml` | Achraf |

## Rules

- HTML, CSS, JavaScript, PHP and MySQL only. No framework, no build step, no TypeScript.
- Each page has its own HTML, CSS and JS file. Pages share no stylesheet; the
  common theme block is copied from `docs/DESIGN.md` and checked by a test.
- Shared JavaScript is limited to `api.js`, `session.js`, `theme.js`,
  `sql-view.js`, `sql-help.js`, `lesson.js`, `versus.js` and the SQL engine.
- Answers, hints and solutions never appear in `frontend/`.
- SQL values are always passed as parameters, never joined into the query.
- The owner edits their own files. Changes to someone else's go through them.
- Work is done when the tests pass and the reviewer has signed it off below.

## Status

| Feature | Owner | Built | Reviewed |
|---|---|---|---|
| Accounts, home | Achraf | yes | |
| Google sign-in, emails, password reset | Achraf | yes, real Google and Gmail not tried yet | |
| Case list, case workspace, tutorial steps | Mohamed | yes | |
| Multiplayer match and sandbox | Mohamed | yes | |
| Leaderboard, profile | Zakaria | yes | |
| Multiplayer lobby, matchmaking, rating | Zakaria | yes | |
| Admin, database, tools that build and load the cases | Abdelkhalek | yes | |
| 576 cases: 347 single player, 229 multiplayer | everyone | yes, to be played by the team | |
| Online: TiDB Cloud and Render | Abdelkhalek | prepared, see `docs/DEPLOY.md` | |

## Next: play the cases

The checks prove that every case can be solved and has one answer. They cannot say if a case
is fun, or if a hard one is fair in the 20 minutes of a match. Play the cases of different
fields, and a real match with two people, and write down what is unclear or boring.
