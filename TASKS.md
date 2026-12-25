# Tasks

What works, what was decided and why, and what is next. Newest decisions first.

## Works

- The pipeline in Laravel: write, check, correct, draw, publish; tickets; held pages; a missing fact that a person fills in.
- Four versions of the AI's instructions, each measured on 48 shops.
- Seventeen checks, measured with two rounds of mistakes that an AI hid in right pages. The second round was new to them: what
  the first one had taught them says nothing about how good they are.
- PHP and four queue workers (two on a phone) in the browser, with recorded answers, and four things that can go wrong on request.
- The dashboard: wall, page, website, test results, how it works.
- Kill test, storm test, database test with 200,000 pages, watcher for real websites.

## Next

- Nothing is open. The demo is online: https://hold-the-page.doctorwilddoctorwild.workers.dev/. Its test results change only with a
  deploy, and `node scripts/readme.mjs` belongs to it. What the watcher finds every morning, the page loads by itself.
- When a check changes: a round 3 with new mistakes, see the known limits.

## Known limits

- A page that was interrupted, and then finds no worker for more than twelve hours, is held with "The AI never answered", or "The
  website never answered". The same happens when the AI asks for a pause that is longer than that. One click sends it on.
- No check understands a story. Somebody should still read each page. Two of the five mistakes that round 2 got past the checks
  are of this kind: a cat that hides somewhere else, and a postman who comes every day.
- The other three changed a plain fact in words that the checks don't read yet: a primary school became a secondary school, a black
  ear a black spot, and a black and white cat a black one. Teaching them these words needs a round 3 with new mistakes.

## Decisions

- **The client's website has a circuit breaker, too.** Publishing goes before writing in the queue, so a website that hangs kept every
  worker waiting for it, and nothing else was done.
- **The first check of a draft deletes no findings.** There are none, but with several workers MySQL locked the gap where they would
  be, and 69 of 2,000 checks ended in a deadlock. Only a later check clears away what the one before it found.
- **After 1,000 requests another PHP answers in the browser** (`engine/src/php.ts`). PHP-WASM leaves two files open after each one
  and stops at 4,096. It isn't started earlier, because every PHP takes 77 MB, and a phone has little to spare.
- **The number of pages in each state comes from the server**, although the demo's wall has all 48 pages. With 200,000 of them the
  wall shows 500, and couldn't count the others.
- **One check knows what may be on a page, not what may not** (`Checks/Extras.php`). Nobody can list everything a shop doesn't have.
  So in a list of what the shop offers or takes, every word has to be on its fact sheet or among a few hundred ordinary ones. The
  price is a false alarm when a page uses a harmless word that isn't among them. Then the word goes into `Checking/Vocabulary.php`,
  with a sentence in `tests/Checks/sentences.jsonl`.
- **A storm beside the kill test** (`tests/Desk/StormTest.php`). The kill test runs real processes, but only sees what happens
  often. The storm stops everybody after every query, so it also finds what rarely happens, and the same seed plays it again. That
  is why the random waits of the jobs come from `mt_rand`: `random_int` can't be repeated.
- **A page has at least twelve hours from its first failed try**, not from the moment its job was sent. Behind a long line, or
  while no worker ran, a page was given up before anybody had asked the AI. Now a new job follows one that was too old, but only
  once if still nobody tries, so no page goes round for ever.
- **Texts and pictures have a circuit breaker each** (`app/Support/Breaker.php`). They come from different models, and one that is
  down doesn't have to stop the other. The API's `aiPausedUntil` is the later of the two.
- **An interrupted page gets one new job**, and another one only when no queue holds a job for its step. While no worker was free,
  a new one came every three minutes, and later they took the page from each other.
- **Nobody takes a page from a worker that still has time for it** (`Desk::take`). That time is the queue's `retry_after` less two
  seconds, because the queue counts in whole seconds and a page is taken a moment after its job. So a worker with an error has to
  put its page back at once, wherever the error is (`Desk::handIn`).
- **A check replaces the findings of the last one.** A text is checked again when the client's answer about a missing fact is in,
  and with the old findings still there, one click corrected the same words twice.
- **An error 408 means "try again later"**, like 429 and 5xx, for the AI and for the client's website.
- **A board that missed too much starts over** (`startsOver`). When more pages changed than fit on the wall, the answer is the same
  as for a new board: after a night all of them would be too many, and a part of them would leave old states on the wall. The same
  goes for a board that has seen an event which isn't there, because somebody put an older copy of the database back. The server
  notices that until its new events have reached the board's number. A tab that slept through all of it needs a reload.
- **The board waits for late events.** An event shows up when its transaction ends, so a lower number may come after a higher one. The
  board stops at a gap for up to ten seconds, however many events came since, and it knows where to stop before it reads the pages.
- **The ticket also goes up when a check holds a page.** It says what a person has seen. An editor who had opened the page a moment
  earlier could otherwise let it through without having seen one of the marks.
- **The start button is for new pages only.** Two people may press it at the same time, so each page is looked at again under its lock
  when its turn comes. `pages:start --again` writes held and finished pages once more.
- **The kill test and its control differ in one thing, the tickets.** Both look for pages that lost their job. Both use the
  database queue: with Redis nothing happened twice in the control either, because a job that ran out of time goes to the end of
  the list, and by the time somebody takes it again the late worker is long back.
- **The wall loads 500 pages at most** (`desk.wall`). For more there is the list, 50 at a time. With 200,000 pages in the database,
  asking for all of them ran out of memory. The database test had missed that, because it measured the list and not what the wall
  asks for when it opens. Now it measures both.
- **Tickets, and not only a page that is reserved.** A worker has its page to itself for a while, but that time has to run out, or a
  dead worker would keep the page for ever. Then a late one could still hand in. A number that only goes up stops that, and it shows
  in the history who had the page when.
- **A late worker keeps its job in the queue** (`KeepTheJob`). In a database queue it is the same row that its successor works
  on. Deleting it lost 2 of 1,000 pages in the first kill test.
- **An interrupted page goes to the front.** With Redis, a job that ran out of time goes to the end of the list, behind all new
  pages, and `pages:rescue` found it "lost" again and again.
- **Ordinary code checks the pages, not an AI.** It finds the same mistake every time, costs nothing, can point at the words and
  knows the right value. An AI is asked only for pictures, where code can't see.
- **One PHP at a time in the browser** (`engine/src/turn.ts`). PHP-WASM there grants every file lock, so SQLite can't keep two
  processes apart.
- **Recordings instead of a live AI.** The demo costs nothing and shows the same thing every time. The recordings were made by
  this program with real models, and the page says so.
- **The numbers on the live page come from GitHub** (`proof` branch), not from a developer's computer: `scripts/deploy.mjs`
  refuses to publish results that were measured on other code.
