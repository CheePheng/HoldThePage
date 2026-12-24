// Builds the demo, deploys it to Cloudflare (wrangler.jsonc) and plays it once more on the live address.
//
// It refuses unless everything is committed and pushed, and GitHub's results (the proof branch) were measured on this code.
import { execFileSync, execSync } from "node:child_process";
import { readdirSync, writeFileSync } from "node:fs";

const site = "https://hold-the-page.doctorwilddoctorwild.workers.dev/";
const env = { ...process.env, GCM_INTERACTIVE: "never", WRANGLER_SEND_METRICS: "false" };
const git = (...args) => execFileSync("git", args, { encoding: "utf8", env, maxBuffer: 1 << 26 });
const run = (command, more = {}) => execSync(command, { stdio: "inherit", env: { ...env, ...more } }); // through the shell, so npx resolves on Windows
const fail = (why) => {
  console.error(`deploy: ${why}`);
  process.exit(1);
};

if (git("status", "--porcelain").trim() !== "") fail("commit first: the tree has changes");
git("fetch", "--quiet", "origin", "main", "proof");
if (git("rev-parse", "HEAD") !== git("rev-parse", "origin/main")) fail("push first: HEAD is not origin/main");
const measured = JSON.parse(git("show", "origin/proof:run.json"));
try {
  execFileSync("git", ["diff", "--quiet", measured.commit, "HEAD", "--", "api", "engine", "recordings", "scripts/kill-test.mjs", "scripts/world.mjs", ".github/workflows/ci.yml"]);
} catch {
  fail(`the results are for ${measured.commit.slice(0, 7)} and the code has changed since: wait for the tests on GitHub`);
}
console.log(`results from ${measured.url} (commit ${measured.commit.slice(0, 7)})`);

const folder = "desk/src/proof";
const there = git("ls-tree", "--name-only", "origin/proof").split("\n");
try {
  for (const name of readdirSync(folder)) {
    // The watcher has a workflow of its own, which may not have run yet. The page shows the date of its result.
    if (name === "watch.json" && !there.includes(name)) console.log("watch.json is not on the proof branch yet, so the page keeps the one from this repo");
    else writeFileSync(`${folder}/${name}`, git("show", `origin/proof:${name}`));
  }
  run("npm run build");
  run("npx wrangler deploy");
} finally {
  git("checkout", "--", folder);
}

// The address of a new Worker can take a minute to answer.
let answer;
for (let i = 0; i < 12; i++) {
  answer = await fetch(site);
  if (answer.ok) break;
  await new Promise((resolve) => setTimeout(resolve, 10_000));
}
const policy = answer.headers.get("content-security-policy") ?? "";
if (!answer.ok || !policy.includes("'wasm-unsafe-eval'")) fail(`the live page answers ${answer.status} with the policy "${policy}"`);
run("node scripts/check.mjs", { SITE: site });
console.log(`live at ${site}`);
