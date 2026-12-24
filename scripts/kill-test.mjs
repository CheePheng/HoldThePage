// Runs many pages through real queue workers and kills the workers at random, thousands of times if you let it. Then it
// counts what got lost and what happened twice.
//
//   node scripts/kill-test.mjs [--pages 1000] [--workers 8] [--every 400] [--careless] [--json file]
//
// Every `every` milliseconds one worker is killed (SIGKILL: no goodbye, wherever it is) and a new one takes its place. Three
// answers in a hundred come later than the queue gives a job, so the page has a second worker by then, and the first one
// hands its work in late. --careless is the control: everything is the same, only without tickets. Something has to happen
// twice then. If nothing does, that can be luck, so it tries other dice, three times at most.
// Needs MySQL: DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD. Uses Redis with QUEUE_CONNECTION=redis.
import { execFileSync, spawn, spawnSync } from "node:child_process";
import { existsSync, mkdirSync, rmSync, writeFileSync } from "node:fs";
import { cpus } from "node:os";
import { fileURLToPath } from "node:url";
import { parseArgs } from "node:util";
import { startWorld } from "./world.mjs";

const { values: options } = parseArgs({
  options: {
    pages: { type: "string", default: "1000" }, workers: { type: "string", default: "8" }, every: { type: "string", default: "400" },
    careless: { type: "boolean", default: false }, json: { type: "string" }, seed: { type: "string", default: "48" }, tries: { type: "string", default: "1" },
  },
});
const pages = Number(options.pages);
const places = Number(options.workers);
const every = Number(options.every);
const seed = Number(options.seed);
const tries = Number(options.tries);

const api = fileURLToPath(new URL("../api/", import.meta.url));
const own = fileURLToPath(new URL("../.tools/php/php.exe", import.meta.url));
const php = existsSync(own) ? own : "php";
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** The same dice for every run with the same seed (mulberry32). */
let state = seed;
const dice = () => {
  state = (state + 0x6d2b79f5) | 0;
  let t = Math.imul(state ^ (state >>> 15), 1 | state);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};

const RETRY_AFTER = 3;
const TOO_LATE = 4500;
let late = 0;
const world = await startWorld({
  recorded: false,
  delay: (kind) => {
    if (kind === "press") return 5 + dice() * 20;
    if (dice() < 0.03) {
      late++;
      return TOO_LATE;
    }
    return 20 + dice() * 80;
  },
});

const name = options.careless ? "careless" : "tickets";
const storage = fileURLToPath(new URL(`../.cache/kill-${name}/`, import.meta.url));
rmSync(storage, { recursive: true, force: true });
for (const folder of ["app/private", "framework/cache/data", "framework/views", "framework/sessions", "logs"]) mkdirSync(`${storage}${folder}`, { recursive: true });

const env = {
  ...process.env,
  APP_ENV: "production", APP_KEY: `base64:${Buffer.alloc(32, 7).toString("base64")}`, LOG_CHANNEL: "stderr", LARAVEL_STORAGE_PATH: storage,
  DB_CONNECTION: process.env.DB_CONNECTION ?? "mysql", DB_DATABASE: `kill_${name}`, REDIS_PREFIX: `kill-${name}:`,
  QUEUE_CONNECTION: process.env.QUEUE_CONNECTION ?? "database", CACHE_STORE: process.env.CACHE_STORE ?? "database", QUEUE_RETRY_AFTER: String(RETRY_AFTER),
  AI_URL: `${world.url}/v1`, PRESS_URL: `${world.url}/press`, AI_TIMEOUT: "20", DESK_RESCUE_AFTER: "3",
  // All stand-in pages read alike, and nobody is here to decide about a page that is held.
  DESK_ALIKE_LIMIT: "2", DESK_DEATHS: "100", NO_COLOR: "1",
};
const run = (...args) => execFileSync(php, args, { cwd: api, env, stdio: ["ignore", "pipe", "inherit"], maxBuffer: 1 << 26 }).toString();

console.log(`${name}: filling the database with ${pages} pages`);
run("tests/Kill/prepare.php", String(pages));
run("artisan", "pages:start");

const began = Date.now();
const crew = new Map();
let runs = 0;
let kills = 0;
let isOver = false;
const complaints = new Map();
/** Milliseconds without a request. Filling the database can take longer than the wait at the end, so that doesn't count. */
const quietFor = () => Math.min(world.quietFor(), Date.now() - began);

/** Starts a worker, and the next one whenever it ends. */
function hire(place) {
  if (isOver) return;
  const child = spawn(php, [options.careless ? "tests/Kill/careless.php" : "artisan", "queue:work", "--queue=publishing,drawing,checking,rewriting,writing", "--sleep=0.2", "--timeout=60", "-q"], {
    cwd: api, env: { ...env, WORKER_NAME: `w${place}-${++runs}` }, stdio: ["ignore", "ignore", "pipe"],
  });
  crew.set(place, child);
  child.stderr.on("data", (text) => {
    const line = String(text).split("\n")[0].slice(0, 200);
    complaints.set(line, (complaints.get(line) ?? 0) + 1);
  });
  child.on("exit", () => hire(place));
}
for (let place = 1; place <= places; place++) hire(place);

const killer = setInterval(() => {
  const victim = crew.get(1 + Math.floor(dice() * places));
  // Before the first page and after the last one they have nothing to do, and killing such a worker shows nothing.
  if (victim?.exitCode === null && victim.kill("SIGKILL") && world.quietFor() < 1000) kills++;
}, every);

// On a server the scheduler does this. One at a time, and never two of them.
const rescue = (async () => {
  while (!isOver) {
    await wait(3000);
    await new Promise((resolve) => spawn(php, ["artisan", "pages:rescue", "-q"], { cwd: api, env, stdio: "ignore" }).on("exit", resolve));
  }
})();

const online = () => [...world.site.values()].filter((page) => page.revision > 0).length;
let said = 0;
// At the end, enough time for the last late worker and for one more search for lost jobs.
while (quietFor() < 4 * TOO_LATE && Date.now() - began < 15 * 60_000) {
  await wait(500);
  if (Date.now() - said > 10_000) {
    said = Date.now();
    console.log(`${name}: ${online()} of ${pages} online after ${Math.round((Date.now() - began) / 1000)} s, ${kills} workers killed`);
  }
}
const seconds = Math.round((Date.now() - began - world.quietFor()) / 1000);
clearInterval(killer);
isOver = true;
for (const child of crew.values()) child.kill("SIGKILL");
await rescue;

const site = [...world.site.values()];
const result = {
  tickets: !options.careless, seed, tries, pages, workers: places, seconds, kills, lateAnswers: late,
  machine: `${cpus().length} CPUs (${cpus()[0].model.trim()})`,
  ...JSON.parse(run("tests/Kill/report.php")),
  website: {
    online: online(),
    changedTwice: site.filter((page) => page.changes > 1).length,
    askedAgain: site.filter((page) => page.orders > page.changes).length,
  },
  asked: world.asked,
};
world.stop();
console.log(JSON.stringify(result, null, 2));
if (complaints.size > 0) console.log("the workers said:", [...complaints].sort((a, b) => b[1] - a[1]).slice(0, 6));
if (options.json) writeFileSync(options.json, `${JSON.stringify(result, null, 2)}\n`);

// With tickets, nothing may be lost and nothing may happen twice. Without them something has to, or the test proves nothing.
const twice = result.website.changedTwice + result.pagesWithTwoFirstDrafts + result.ticketsUsedTwice;
if (options.careless && twice === 0 && tries < 3) {
  console.log("Nothing happened twice. Once more, with other dice.");
  process.exit(spawnSync(process.execPath, [...process.argv.slice(1), "--seed", String(seed + 1), "--tries", String(tries + 1)], { stdio: "inherit" }).status ?? 1);
}
if (options.careless ? twice === 0 : twice > 0 || result.website.online < pages || result.live < pages) {
  console.error(options.careless ? "Without tickets nothing happened twice either, so this test is too gentle." : "Something got lost or happened twice.");
  process.exit(1);
}
process.exit(0);
