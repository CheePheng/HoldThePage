// Stands between Laravel and the AI while recording: passes each request on, keeps the answer in recordings/drafts.json, and
// gives the same answer again when the same request comes back. So a second run costs nothing, and a changed prompt or a
// changed finding is recorded anew. It also plays the client's website, which here just says yes.
//
//   npx wrangler dev -c scripts/recorder/wrangler.jsonc --port 8791     (the AI, through the developer's login)
//   node scripts/record.mjs                                             (this, on port 8790, where Laravel looks for the AI)
import { createHash } from "node:crypto";
import { existsSync, readFileSync, renameSync, writeFileSync } from "node:fs";
import { createServer } from "node:http";

const FILE = new URL("../recordings/drafts.json", import.meta.url);
const UPSTREAM = process.env.UPSTREAM ?? "http://127.0.0.1:8791/v1/chat/completions";
const PORT = Number(process.env.PORT ?? 8790);

const recordings = existsSync(FILE) ? JSON.parse(readFileSync(FILE, "utf8")) : {};
let fresh = 0;
let again = 0;

function save() {
  const sorted = Object.fromEntries(Object.keys(recordings).sort().map((key) => [key, recordings[key]]));
  writeFileSync(`${FILE.pathname.slice(process.platform === "win32" ? 1 : 0)}.new`, `${JSON.stringify(sorted, null, 1)}\n`);
  renameSync(new URL("../recordings/drafts.json.new", import.meta.url), FILE);
}

const read = async (request) => {
  const parts = [];
  for await (const part of request) parts.push(part);
  return Buffer.concat(parts).toString("utf8");
};
const send = (response, status, body, headers = {}) => {
  response.writeHead(status, { "content-type": "application/json", ...headers });
  response.end(JSON.stringify(body));
};
const chat = (kept) => ({
  model: kept.model,
  choices: [{ message: { role: "assistant", content: typeof kept.answer === "string" ? kept.answer : JSON.stringify(kept.answer) } }],
  usage: { prompt_tokens: kept.tokensIn, completion_tokens: kept.tokensOut },
});

createServer(async (request, response) => {
  const url = new URL(request.url, "http://localhost");
  if (url.pathname === "/stats") return send(response, 200, { kept: Object.keys(recordings).length, fresh, again });
  if (url.pathname.startsWith("/press/")) {
    await read(request);
    return send(response, 201, { url: `https://wetcat.test/${url.pathname.slice(7)}`, already: false });
  }
  if (url.pathname !== "/v1/chat/completions") return send(response, 404, { error: "not here" });

  const body = await read(request);
  const key = request.headers["x-request-key"];
  const hash = createHash("sha256").update(body).digest("hex").slice(0, 16);
  if (recordings[key]?.hash === hash) {
    again++;
    return send(response, 200, chat(recordings[key]));
  }
  const started = Date.now();
  const answer = await fetch(UPSTREAM, { method: "POST", body, headers: { "content-type": "application/json" } }).catch((error) => error);
  if (!(answer instanceof Response) || !answer.ok) {
    return send(response, 503, { error: answer instanceof Response ? await answer.text() : String(answer) });
  }
  const said = await answer.json();
  const content = said.choices[0].message.content;
  let parsed = content;
  try {
    parsed = typeof content === "string" ? JSON.parse(content) : content;
  } catch {
    // kept as the text it is: the app has to cope with it too
  }
  recordings[key] = {
    hash,
    model: said.model,
    at: new Date(started).toISOString().slice(0, 16) + "Z",
    ms: Date.now() - started,
    tokensIn: said.usage?.prompt_tokens ?? 0,
    tokensOut: said.usage?.completion_tokens ?? 0,
    answer: parsed,
  };
  fresh++;
  save();
  send(response, 200, chat(recordings[key]));
}).listen(PORT, "127.0.0.1", () => console.log(`recording on http://127.0.0.1:${PORT}, ${Object.keys(recordings).length} kept`));
