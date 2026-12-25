# CLAUDE.md

Hold the Page is a content pipeline in Laravel with an Angular dashboard. An AI writes a web page for each of the 48 shops
of an invented laundry chain (Wet Cat Laundry). Queue workers check every draft against the shop's fact sheet, and a page
with a mistake is held back. It is an independent, open-source showcase project. Status, decisions and what is next:
`TASKS.md`. Keep it up to date as you work.

## Hard rules

- No real companies in code, copy or data. Wet Cat Laundry, its shops, streets and phone numbers are invented, and the page
  says so. The towns are real.
- Every number the page or the README publishes comes from a real run, with its date and where it ran. Never invent, round
  up or hand-edit a result, and don't claim what hasn't run yet.
- The AI's answers in the demo are recordings of a real model. Say so wherever they appear. A planted mistake is labelled
  as planted.
- Plain words on the page: the readers are not engineers. Technical detail goes behind "For engineers".
- Keep personal context out of tracked files.
- Ask the owner before every push, deploy, new repo, secret or spend. Commits use the noreply address in this repo's git
  config.

## Layout

- `api/`: Laravel 13 (PHP 8.4 or newer). Runs on MySQL and Redis as a server, and on SQLite inside the browser.
- `desk/`: the Angular dashboard.
- `engine/`: starts PHP in the visitor's browser (a web server and four `queue:work` processes, two on a phone) and plays the
  outside world.
- `scripts/`: packing, browser checks, the kill test, recording, the README's results, deploy. The database test is in
  `api/tests/BigTable`.
- `recordings/`: the AI's answers and pictures. `desk/src/proof/`: the measured results that the page shows.

## Environment (Windows dev machine)

- PHP 8.5 and Composer are in `.tools/` (not on PATH, never committed). From Git Bash in the repo root:
  `export PATH="$PWD/.tools/php:$PATH" COMPOSER_HOME="$PWD/.tools/composer-home"`, then `php .tools/composer.phar …`.
- No Docker or WSL here, but MySQL 8.4 runs from `.tools/`: `.tools/mysql/bin/mysqld.exe --defaults-file=.tools/mysql.ini` in the
  repo root, then `DB_PORT=33084` (user root, no password). The kill test and the database test work with it. In Redis's place there
  is Garnet (`.tools/dl/garnet`, `REDIS_PORT=33085`); the real Redis runs in CI.
- Before finishing: `vendor/bin/pint`, `vendor/bin/phpstan`, `php artisan test`. LF line endings.
