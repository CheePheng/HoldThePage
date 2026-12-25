# Hold the Page

An AI writes a web page for each of 48 shops. Before a page goes online, ordinary code compares its prices, opening times, names,
services and promises with what the client gave us. A page with a mistake goes back to the AI, and if that doesn't help, it is
held until a person decides.

**Try it: https://hold-the-page.doctorwilddoctorwild.workers.dev**

![The wall: 48 pages on their way from the AI to the website](docs/wall.webp)

Laravel, MySQL and Redis on the server, Angular for the marketing team. For the demo, the same Laravel runs inside your browser
tab, with its database and four real queue workers (two on a phone), so you can kill one and watch another take over.

The client, Wet Cat Laundry, is invented, and so are its shops, streets and phone numbers. The towns are real. The AI's answers
in the demo are recordings of real models.

## What to try

1. Press **Write all 48 pages**. It takes about a minute. Two pages are held: for one shop the client forgot a price, for another a
   digit of the phone number. Open one, read the client's answer, and fill it in.
2. Under **What happens if…**, kill a worker, freeze one, switch the AI off, or put a wrong price into a draft.
3. Switch **Which instructions does the AI get?** to our first try, start over, and see what the checks find.
4. On **How it works**, send requests to the Laravel in your tab and read the SQL behind each answer.

## Results

<!-- results: written by scripts/readme.mjs -->

Measured on 26 December 2026 by [a test run on GitHub](https://github.com/CheePheng/HoldThePage/actions/runs/51851425391). The tests on GitHub measure all of it again after every push and keep the
results on the [`proof` branch](https://github.com/CheePheng/HoldThePage/tree/proof). The live page is built with those.

**Better instructions.** The same AI wrote a first draft for all 48 shops, once with each version of its instructions.

| Instructions | Good at the first try | Wording shared with the most similar page (median) |
|---|---|---|
| 1. The first try | 1 of 48 | 16% |
| 2. After reading what went wrong | 46 of 48 | 37% |
| 3. Right, and nicer to read | 48 of 48 | 26% |
| 4. Every shop its own story | 48 of 48 | 27% |

**The checks.** An AI was asked to hide three mistakes in each of 36 finished pages. The checks found 83 of 88.
25 more turned out to be no mistakes at all and don’t count.

That was round 2. In round 1 they found 102 of 129 (commit f839a87). Most of the misses were things that the shop
doesn’t have, slipped into a list: fabric repair, coffee, paying by app. There is a check for that now, and all of them together find 126
of the same 129. But that only shows that they have learned them, so the AI had to hide new ones.

**Workers killed at random.** 1,000 pages, 8 workers, one of them killed every 400 ms. MySQL 8.4.13, queue in the same database.
Whoever takes a page gets a ticket with the next number, and only work with the newest ticket is accepted. Both runs also look for
pages that lost their job, so the tickets are the only difference.

| | With tickets | Without |
|---|---|---|
| Workers killed | 212 | 241 |
| Late workers turned away | 26 | 0 |
| Pages with two first drafts | 0 | 12 |
| Pages that went online twice | 0 | 12 |
| Pages lost | 0 | 0 |

**200,000 pages in the database.** What MySQL 8.4.13 reads for each question, and how long it takes. The dashboard asks the first four.
The others are about a list for clients with more pages than fit on a wall. The server has it, the dashboard doesn’t use it.

| | Rows read | Time |
|---|---|---|
| The wall opens: the first 500 pages with their shops and pictures | 1,971 | 1.99 ms |
| The wall opens: the newest lines of the history | 101 | 0.06 ms |
| While it is open: what is new | 138 | 0.18 ms |
| Every time: how many pages are in each state | 200,002 | 42 ms |
| A list of the pages online, newest first, 50 a screen | 204 | 0.4 ms |
| The same without its index | 200,156 | 134 ms |
| Screen 3,600 of that list, with a cursor | 205 | 0.5 ms |
| The same with an offset | 180,204 | 325 ms |

MySQL can add an index while people save: the longest save took 76.1 ms. If it has to copy the table, as some other
changes do, nobody can save for 2.1 seconds.

<!-- /results -->

## How a page gets online

```
new → waiting → writing → checking → drawing → publishing → live
                   ↑          │
                   └ mistakes ┴→ held (a person decides)
```

Each step is a queued job (`app/Jobs`), and any worker may take the next one. The paths in this list are in `api/`.

- **Tickets** (`app/Desk/Desk.php`). A queue promises that a job runs at least once, not exactly once: when a worker dies or hangs,
  its job goes to another one, and the first may still wake up. So every time a page is taken its ticket number goes up, and work
  is only accepted with the newest ticket, checked under a row lock in the transaction that saves the work. While a worker still
  has time for its page nobody else gets it, so a job that comes twice does no harm.
- **No page without a job** (`pages:rescue`). A worker can die after saving a page and before sending its next job, and a queue can
  lose a job. A scheduled command finds such pages and sends each of them one new job.
- **Checks** (`app/Checking`). Seventeen small classes read a draft and compare its numbers, names, services and promises with the
  fact sheet. Nobody can list everything that a shop doesn't have, so one of them (`Extras`) works the other way round: it knows the
  words that may stand in a list of what the shop offers, and every other one is a mistake. Each finding knows where in the text it
  is and, if the fact sheet says so, what would be right. The dashboard marks it and puts the right value in with one click. One
  mistake stops a page. Remarks about style cost points, and a page needs 75 of 100. The checks don't understand a story. The AI
  got the one that a shop's manager told wrong in four of the 48 first drafts with the newest instructions, and none of them noticed.
- **The AI is a service that fails** (`app/Ai`). Every answer is validated before it is saved. After three failures in a row a
  circuit breaker makes all workers wait, one of them tries again, and the pause doubles each time, up to a minute. Texts and
  pictures come from different models and have a breaker each, and so has the client's website. A page waits at least twelve hours
  after its first failed try, then a person decides, or it goes online without a picture.
- **Pictures** (`app/Pictures`). One model paints the shop's cat, another one looks at the result: one cat, the right coat, no writing,
  no people. Three tries, then the page goes online without a picture.
- **Publishing twice changes nothing** (`app/Publishing`). Every request carries the page's revision, and the website ignores one that
  it has.
- **People have roles** (`app/Policies`). A writer corrects pages, only an editor lets one through, and both name the ticket they saw.
  It also goes up with every decision and when a check holds the page. So nobody overwrites another person's work without noticing,
  or lets a page through that they opened before its marks were there.

### Laravel in a browser tab

`engine/` runs PHP 8.5, compiled to WebAssembly by [PHP-WASM](https://github.com/WordPress/wordpress-playground), in a Web Worker:
one instance answers the dashboard's requests, and four more (two on a phone) each run a real `php artisan queue:work`.
`scripts/pack.mjs` packs the same files that would run on a server, plus a filled SQLite database. Angular's `HttpClient` gets
another backend (`desk/src/app/core/backend.ts`), so the screens send the same requests that a server would get.

Three things had to be solved. PHP-WASM in a browser grants every file lock, so SQLite couldn't keep two processes apart: only one
PHP runs at a time, from one answer of the AI to its next question (`engine/src/turn.ts`). A browser has no `kill` for one PHP
among others. But a worker waits whenever it asks the AI or the website something, and the answer can be "die": then it ends on
the spot, in the middle of its job (`engine/src/crew.ts`). And PHP-WASM leaves two files open after every request, until it can't
open any more: in a tab that stayed open for an hour, nothing worked. So another PHP takes over after 1,000 requests
(`engine/src/php.ts`).

## Run it

Needs PHP 8.4 or newer, Composer and Node 26.

```sh
npm install && npm install --prefix desk && composer install -d api
npm run build                      # packs Laravel, builds the engine and the dashboard
node scripts/serve.mjs             # http://localhost:4300
npm run check                      # plays the whole demo in Edge, or with BROWSER=chrome in Chrome
npx playwright-core install webkit # once, before BROWSER=webkit npm run check (Safari's engine)
```

The PHP tests run on SQLite, or on MySQL and Redis with the usual Laravel variables (`DB_CONNECTION`, `QUEUE_CONNECTION`…):

```sh
cd api && vendor/bin/phpunit && vendor/bin/phpstan analyse --memory-limit=1G
```

One of them is a storm (`tests/Desk/StormTest.php`). Four workers, the scheduler and a person are busy with the same four pages,
and after every query and every request a dice decides who goes on, who is killed or freezes, and whether the AI or the website
fails. In the end every page has to be online, or held for a true reason. The tests play eight storms. This plays 300:

```sh
cd api && STORMS=300 vendor/bin/phpunit --filter StormTest
```

The pipeline as a server, in three terminals:

```sh
# 1. A stand-in for the AI and for the client's website. It plays the recordings. (Port 8790, as in .env.example.)
npm run world

# 2. The database, the pages and a worker
cd api
cp .env.example .env && php artisan key:generate
php artisan migrate --seed --force # makes the SQLite file, too
php artisan pages:start
php artisan queue:work --queue=publishing,drawing,checking,rewriting,writing

# 3. The search for pages that lost their job
cd api
php artisan schedule:work
```

One worker needs a few minutes. With `queue:work` in more terminals it is quicker. The finished pages are on the stand-in website,
such as http://127.0.0.1:8790/site/skudai. The dashboard isn't part of this: it talks to the Laravel in its own tab.

Two tests need MySQL (`DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`) and make their own databases there:

```sh
npm run kill                       # kills workers at random
npm run kill -- --careless         # the same without tickets
DB_CONNECTION=mysql php api/tests/BigTable/measure.php   # 200,000 pages
```

## Licences

The code of this project is under the MIT licence. The pictures were made with FLUX.2 klein 4B and the recorded texts by Gemma 4
26B, for this project, and both are published under the same MIT licence. The files that a browser loads from `/engine/` contain
PHP-WASM and are as a whole under the GPL, version 2 or later. All parts and their licences: `/licences.txt` on the live site,
made by `scripts/licences.mjs`.
