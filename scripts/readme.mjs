// Writes the results into README.md, from the same files that the page shows (desk/src/proof). Nobody types a number.
//   node scripts/readme.mjs [folder with the results]
import { readFileSync, writeFileSync } from "node:fs";

const folder = process.argv[2] ?? new URL("../desk/src/proof", import.meta.url).pathname.slice(process.platform === "win32" ? 1 : 0);
const read = (name) => JSON.parse(readFileSync(`${folder}/${name}.json`, "utf8"));
const [run, prompts, checks, kill, careless, table] = ["run", "prompts", "checks", "kill-tickets", "kill-careless", "big-table"].map(read);
const n = (number) => number.toLocaleString("en");
const day = new Date(run.at).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
const measured = prompts.filter((one) => one.drafts > 0);

const text = `Measured on ${day}, by ${run.url === null ? run.where : `[${run.where}](${run.url})`}. The tests on GitHub measure everything again on every push, and publish
it on the [\`proof\` branch](https://github.com/CheePHeng/HoldThePage/tree/proof), where the live page gets it from.

**Better instructions.** The same AI wrote a first draft for all 48 shops, once with each version of its instructions.

| Instructions | Good at the first try | Same wording as the page most like it (median) |
|---|---|---|
${measured.map((one) => `| ${one.version}. ${one.label} | ${one.passed} of ${one.drafts} | ${one.alike.median}% |`).join("\n")}
${checks.hidden === 0 ? "" : `
**The checks.** An AI was asked to hide three mistakes in every finished page. The checks found ${checks.found} of ${checks.hidden}.
${checks.noMistakes} more turned out to be no mistakes when a person read them all.
`}
**Workers killed at random.** ${n(kill.pages)} pages, ${kill.workers} workers, one of them killed every 400 ms. ${kill.database}, queue in ${kill.queue}.

| | With tickets | Without |
|---|---|---|
| Workers killed | ${kill.kills} | ${careless.kills} |
| Pages lost | ${kill.pages - kill.live} | ${careless.pages - careless.live} |
| Pages that went online twice | ${kill.website.changedTwice} | ${careless.website.changedTwice} |
| Late workers turned away | ${kill.refused} | ${careless.refused} |

**${n(table.pages)} pages in the database.** Rows that ${table.database} reads for the app's own queries:

| | Rows read | Time |
|---|---|---|
| The newest pages online, without an index | ${n(table.list.without.rowsRead)} | ${table.list.without.ms} ms |
| The same with an index | ${n(table.list.with.rowsRead)} | ${table.list.with.ms} ms |
| Screen ${n(table.deep.screen)} of that list with an offset | ${n(table.deep.offset.rowsRead)} | ${table.deep.offset.ms} ms |
| The same with a cursor | ${n(table.deep.cursor.rowsRead)} | ${table.deep.cursor.ms} ms |
| What is new since a moment ago | ${n(table.poll.rowsRead)} | ${table.poll.ms} ms |
| How many pages are in each state | ${n(table.counts.rowsRead)} | ${table.counts.ms} ms |

While the index was added in place, the longest save had to wait ${Math.round(table.index.online.longestWaitMs)} ms. Copying the table instead stopped
everybody for ${n(Math.round(table.index.copying.longestWaitMs))} ms.
`;

const readme = new URL("../README.md", import.meta.url);
const [before, after] = [/^[\s\S]*<!-- results.*-->\n/, /<!-- \/results -->[\s\S]*$/].map((part) => part.exec(readFileSync(readme, "utf8"))[0]);
writeFileSync(readme, `${before}\n${text}\n${after}`);
