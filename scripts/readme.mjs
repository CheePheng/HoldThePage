// Writes the results into README.md, from the same files that the page shows (desk/src/proof). Nobody types a number.
//   node scripts/readme.mjs [folder with the results]
import { readFileSync, writeFileSync } from "node:fs";

const folder = process.argv[2] ?? new URL("../desk/src/proof", import.meta.url).pathname.slice(process.platform === "win32" ? 1 : 0);
const read = (name) => JSON.parse(readFileSync(`${folder}/${name}.json`, "utf8"));
const [run, prompts, checks, kill, careless, table] = ["run", "prompts", "checks", "kill-tickets", "kill-careless", "big-table"].map(read);
const n = (number) => number.toLocaleString("en");
const day = new Date(run.at).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
const measured = prompts.filter((one) => one.drafts > 0);
const row = (question, { rowsRead, ms }) => `| ${question} | ${n(rowsRead)} | ${ms < 10 ? ms : Math.round(ms)} ms |`;

const text = `Measured on ${day} ${run.url === null ? `on ${run.where}` : `by [${run.where}](${run.url})`}. The tests on GitHub measure all of it again after every push and keep the
results on the [\`proof\` branch](https://github.com/CheePheng/HoldThePage/tree/proof). The live page is built with those.

**Better instructions.** The same AI wrote a first draft for all 48 shops, once with each version of its instructions.

| Instructions | Good at the first try | Wording shared with the most similar page (median) |
|---|---|---|
${measured.map((one) => `| ${one.version}. ${one.label} | ${one.passed} of ${one.drafts} | ${one.alike.median}% |`).join("\n")}
${checks.hidden === 0 ? "" : `
**The checks.** An AI was asked to hide three mistakes in each of ${checks.pages} finished pages. The checks found ${checks.found} of ${checks.hidden}.
${checks.noMistakes} more turned out to be no mistakes at all and don’t count.
${checks.earlier.map((one) => `
That was round ${checks.round}. In round ${one.round} they found ${one.found} of ${one.hidden} (commit ${one.commit}). Most of the misses were things that the shop
doesn’t have, slipped into a list: fabric repair, coffee, paying by app. There is a check for that now, and all of them together find ${one.foundNow}
of the same ${one.hidden}. But that only shows that they have learned them, so the AI had to hide new ones.
`).join("")}`}
**Workers killed at random.** ${n(kill.pages)} pages, ${kill.workers} workers, one of them killed every 400 ms. ${kill.database}, queue in ${kill.queue}.
Whoever takes a page gets a ticket with the next number, and only work with the newest ticket is accepted. Both runs also look for
pages that lost their job, so the tickets are the only difference.${careless.tries > 1 ? ` The run without them is number ${careless.tries}: before it, nothing had happened twice.` : ""}

| | With tickets | Without |
|---|---|---|
| Workers killed | ${kill.kills} | ${careless.kills} |
| Late workers turned away | ${kill.refused} | ${careless.refused} |
| Pages with two first drafts | ${kill.pagesWithTwoFirstDrafts} | ${careless.pagesWithTwoFirstDrafts} |
| Pages that went online twice | ${kill.website.changedTwice} | ${careless.website.changedTwice} |
| Pages lost | ${kill.pages - kill.live} | ${careless.pages - careless.live} |

**${n(table.pages)} pages in the database.** What ${table.database} reads for each question, and how long it takes. The dashboard asks the first four.
The others are about a list for clients with more pages than fit on a wall. The server has it, the dashboard doesn’t use it.

| | Rows read | Time |
|---|---|---|
${[
  row(`The wall opens: the first ${table.wall.shows} pages with their shops and pictures`, table.wall.pages),
  row("The wall opens: the newest lines of the history", table.wall.events),
  row("While it is open: what is new", table.poll),
  row("Every time: how many pages are in each state", table.wall.counts),
  row("A list of the pages online, newest first, 50 a screen", table.list.with),
  row("The same without its index", table.list.without),
  row(`Screen ${n(table.deep.screen)} of that list, with a cursor`, table.deep.cursor),
  row("The same with an offset", table.deep.offset),
].join("\n")}

MySQL can add an index while people save: the longest save took ${table.index.online.longestWaitMs} ms. If it has to copy the table, as some other
changes do, nobody can save for ${(table.index.copying.longestWaitMs / 1000).toFixed(1)} seconds.
`;

const readme = new URL("../README.md", import.meta.url);
const [before, after] = [/^[\s\S]*<!-- results.*-->\n/, /<!-- \/results -->[\s\S]*$/].map((part) => part.exec(readFileSync(readme, "utf8"))[0]);
writeFileSync(readme, `${before}\n${text}\n${after}`);
