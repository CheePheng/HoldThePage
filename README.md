# Hold the Page

An AI writes a web page for each of 48 shops. Before a page goes online, ordinary code compares every price, opening time, name
and number with what the client gave us. A page with a mistake goes back to the AI, and if that doesn't help, it is held until a
person decides.

**Try it: https://hold-the-page.doctorwilddoctorwild.workers.dev**

![The wall: 48 pages on their way from the AI to the website](docs/wall.webp)

Laravel, MySQL and Redis on the server, Angular for the marketing team. For the demo, the same Laravel runs inside your browser
tab, with its database and four real queue workers, so you can kill one and watch another take over.

The client, Wet Cat Laundry, is invented, and so are its shops, streets and phone numbers. The towns are real. The AI's answers
in the demo are recordings of real models.

## What to try

1. Press **Write all 48 pages**. It takes about a minute. Two pages are held: the client forgot a price and gave a phone number
   with a digit missing. Open one, read the client's answer, and fill it in.
2. Under **What happens if…**, kill a worker, freeze one, switch the AI off, or put a wrong price into a draft.
3. Switch **Which instructions does the AI get?** to our first try, start over, and see what the checks find.
4. On **How it works**, send requests to the Laravel in your tab and read the SQL behind each answer.

## Results

RESULTS

## How a page gets online

```
new → waiting → writing → checking → drawing → publishing → live
                   ↑          │
                   └ mistakes ┴→ held (a person decides)
```

Each step is a queued job (`api/app/Jobs`), and any worker may take the next one.

- **Tickets** (`app/Desk/Desk.php`). A queue promises that a job runs at least once, not exactly once: when a worker dies or hangs,
  its job goes to another one, and the first may still wake up. So every time a page is taken its ticket number goes up, and work
  is only accepted with the newest ticket, checked under a row lock in the transaction that saves the work.
- **No page without a job** (`pages:rescue`). A worker can die after saving a page and before sending the next job. The page then
  has no `job_sent_at`, and a scheduled command sends it again.
- **Checks** (`app/Checking`). Thirteen small classes read a draft against the fact sheet. Each finding knows where in the text it is
  and what would be right, so the dashboard can mark it and put the right value in with one click. Any mistake holds the page;
  remarks about style cost points.
- **The AI is a service that fails** (`app/Ai`). Every answer is validated before it is saved. After three failures in a row a circuit
  breaker makes all workers wait, one of them tries again, and the pause doubles each time.
- **Pictures** (`app/Pictures`). One model paints the shop's cat, another one looks at the result: one cat, the right coat, no writing,
  no people. Three tries, then the page goes online without a picture.
- **Publishing twice changes nothing** (`app/Publishing`). Every request carries the page's revision, and the website ignores one that
  it has.
- **People have roles** (`app/Policies`). A writer corrects pages, only an editor lets one through, and both name the ticket they saw,
  so nobody overwrites another person's work without noticing.

### Laravel in a browser tab

`engine/` runs PHP 8.5, compiled to WebAssembly by [PHP-WASM](https://github.com/WordPress/wordpress-playground), in a Web Worker: one
instance answers the dashboard's requests, and four more each run a real `php artisan queue:work`. `scripts/pack.mjs` packs the
same files that would run on a server, plus a filled SQLite database. Angular's `HttpClient` gets another backend
(`desk/src/app/core/backend.ts`), and the rest of the dashboard doesn't know the difference.

Two things had to be solved. PHP-WASM in a browser grants every file lock, so SQLite couldn't keep two processes apart: only one
PHP runs at a time, from one answer of the AI to its next question (`engine/src/turn.ts`). And killing a process means that nobody
ever answers it again (`engine/src/crew.ts`).

## Run it

Needs PHP 8.4 or newer, Composer and Node 26.

```sh
npm install && npm install --prefix desk && composer install -d api
npm run build                      # packs Laravel, builds the engine and the dashboard
node scripts/serve.mjs             # http://localhost:4300
npm run check                      # plays the whole demo in Edge, or in Chrome with BROWSER=chrome
```

The PHP tests run on SQLite, or on MySQL and Redis with the usual Laravel variables (`DB_CONNECTION`, `QUEUE_CONNECTION`…):

```sh
cd api && vendor/bin/phpunit && vendor/bin/phpstan analyse --memory-limit=1G
```

As a server, with a stand-in for the AI and for the client's website that plays the recordings:

```sh
npm run world                      # port 8790, where AI_URL and PRESS_URL point by default
cd api && php artisan migrate --seed && php artisan pages:start
php artisan queue:work --queue=publishing,drawing,checking,rewriting,writing
```

Kill workers at random, with MySQL (`DB_HOST`, `DB_USERNAME`…): `npm run kill`, and the same without tickets:
`npm run kill -- --careless`.

## Licences

The code of this project is under the MIT licence. The files that a browser loads from `/engine/` contain PHP-WASM and are as a
whole under the GPL, version 2 or later. All parts and their licences: `/licences.txt` on the live site, made by
`scripts/licences.mjs`.
