// Packs the Laravel app for the browser: the same code as on a server, without the development tools, plus a database that
// is already filled. Everything goes into one compressed file, .cache/pack/app.json.gz: { "path": "contents" }, where
// contents that aren't text are base64.
import { execFileSync } from "node:child_process";
import { createHash } from "node:crypto";
import { cpSync, existsSync, mkdirSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from "node:fs";
import { dirname, join, relative } from "node:path";
import { fileURLToPath } from "node:url";
import { gzipSync } from "node:zlib";

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const api = join(root, "api");
const pack = join(root, ".cache/pack");
const app = join(pack, "app");
const own = join(root, ".tools");
const php = existsSync(join(own, "php/php.exe")) ? join(own, "php/php.exe") : "php";
// On Windows the installed Composer is a .bat file, and only cmd can start one.
const installed = process.platform === "win32" ? ["cmd", "/c", "composer"] : ["composer"];
const composer = existsSync(join(own, "composer.phar")) ? [php, join(own, "composer.phar")] : installed;
const run = (command, args, env = {}) =>
  execFileSync(command, args, {
    cwd: app,
    stdio: ["ignore", "pipe", "inherit"],
    env: { ...process.env, NO_COLOR: "1", COMPOSER_NO_INTERACTION: "1", ...(existsSync(own) ? { COMPOSER_HOME: join(own, "composer-home") } : {}), ...env },
  }).toString();

mkdirSync(app, { recursive: true });

// The libraries, only when they changed.
const lock = createHash("sha256").update(readFileSync(join(api, "composer.lock"))).digest("hex");
const known = join(pack, "vendor.lock");
for (const file of ["composer.json", "composer.lock"]) cpSync(join(api, file), join(app, file));
for (const folder of ["app", "bootstrap", "config", "database", "public", "resources", "routes"]) {
  rmSync(join(app, folder), { recursive: true, force: true });
  cpSync(join(api, folder), join(app, folder), { recursive: true, filter: (path) => !/\.sqlite|bootstrap[\\/]cache[\\/].+\.php$/.test(path) });
}
cpSync(join(api, "artisan"), join(app, "artisan"));
if (!existsSync(known) || readFileSync(known, "utf8") !== lock) {
  rmSync(join(app, "vendor"), { recursive: true, force: true });
  run(composer[0], [...composer.slice(1), "install", "--no-dev", "--no-scripts", "--no-progress", "--quiet", "--classmap-authoritative"]);
  writeFileSync(known, lock);
} else {
  run(composer[0], [...composer.slice(1), "dump-autoload", "--no-dev", "--no-scripts", "--quiet", "--classmap-authoritative"]);
}

// How it runs in there: one SQLite file in memory, the page answers all requests, and short waits, so that a visitor sees a
// dead worker's page being taken over within seconds.
writeFileSync(join(app, ".env"), `APP_NAME="Hold the Page"
APP_ENV=browser
APP_KEY=base64:${Buffer.from("a demo inside one browser tab :-)").subarray(0, 32).toString("base64")}
APP_DEBUG=false
APP_URL=http://desk.test
LOG_CHANNEL=stderr
LOG_LEVEL=warning
DB_CONNECTION=sqlite
DB_DATABASE=/app/database/desk.sqlite
DB_JOURNAL=MEMORY
DB_SYNCHRONOUS=OFF
QUEUE_CONNECTION=database
CACHE_STORE=database
BCRYPT_ROUNDS=4
DESK_TRANSPORT=browser
QUEUE_RETRY_AFTER=8
AI_URL=http://ai.test/v1
AI_TIMEOUT=20
AI_PAUSE=3
AI_LONGEST_PAUSE=4
PRESS_URL=http://wetcat.test/press
DESK_RESCUE_AFTER=6
`);

for (const folder of ["storage/framework/cache/data", "storage/framework/views", "storage/framework/sessions", "storage/logs", "bootstrap/cache"]) {
  mkdirSync(join(app, folder), { recursive: true });
}
const database = join(app, "database/desk.sqlite");
for (const old of readdirSync(join(app, "database")).filter((name) => name.includes(".sqlite"))) rmSync(join(app, "database", old));
writeFileSync(database, "");
run(php, ["artisan", "migrate", "--seed", "--force", "--quiet"], { DB_DATABASE: database, CACHE_STORE: "array" });

// Left out: what only a developer needs, and the 200 languages of the date library.
const LEAVE_OUT = [
  /(^|\/)(tests?|Tests|docs?|\.github|\.git|examples?|bin|benchmarks?)(\/|$)/,
  /\.(md|markdown|rst|txt|dist|neon|yml|yaml|xml|lock|stub|sh|bat|sqlite-\w+|gitignore|gitattributes|editorconfig|phar|map)$/i,
  /(^|\/)(LICENSE|COPYING|CHANGELOG|README|UPGRADE|Makefile)[^/]*$/i,
  /nesbot\/carbon\/src\/Carbon\/Lang\/(?!en(_US)?\.php)/,
  /symfony\/translation\/Resources\/schemas/,
  /laravel\/framework\/src\/Illuminate\/Foundation\/(resources|Testing)\//,
  /laravel\/framework\/config-stubs/,
  /laravel\/framework\/src\/.+\/stubs\//,
  /symfony\/error-handler\/Resources\/(assets|views)/,
  /voku\/portable-ascii\/src\/voku\/helper\/data\/(?!ascii_by_languages|ascii_extras_by_languages|ascii_language_max_key|ascii_ord|x00)/,
  /^storage\/logs\//,
  /^vendor\/composer\/installed\.json$/,
];
const files = {};
let bytes = 0;
const walk = (folder) => {
  for (const entry of readdirSync(folder, { withFileTypes: true })) {
    const path = join(folder, entry.name);
    const name = relative(app, path).replaceAll("\\", "/");
    if (LEAVE_OUT.some((pattern) => pattern.test(name)) && name !== "database/desk.sqlite") continue;
    if (entry.isDirectory()) {
      walk(path);
      continue;
    }
    const content = readFileSync(path);
    bytes += statSync(path).size;
    const text = content.toString("utf8");
    files[name] = Buffer.from(text, "utf8").equals(content) ? text : { base64: content.toString("base64") };
  }
};
walk(app);
for (const [, name] of readFileSync(join(app, "vendor/composer/autoload_files.php"), "utf8").matchAll(/\$vendorDir \. '(.+?)'/g)) {
  if (files[`vendor${name}`] === undefined) throw new Error(`vendor${name} is loaded at every start, so it can't be left out`);
}
const packed = gzipSync(JSON.stringify(files), { level: 9 });
writeFileSync(join(pack, "app.json.gz"), packed);

const version = (name) => JSON.parse(readFileSync(join(api, "composer.lock"), "utf8")).packages.find((one) => one.name === name).version;
writeFileSync(join(pack, "facts.json"), `${JSON.stringify({ laravel: version("laravel/framework").replace("v", ""), files: Object.keys(files).length, bytes, packed: packed.length })}\n`);
console.log(`${Object.keys(files).length} files, ${(bytes / 1e6).toFixed(1)} MB, packed ${(packed.length / 1e6).toFixed(2)} MB`);
