// Stands between Laravel and the AI while recording: passes each request on, keeps the answer in recordings/drafts.json, and
// gives the same answer again when the same request comes back. So a second run costs nothing, and a changed prompt or a
// changed finding is recorded anew. Pictures are kept twice: the original in .cache/photos, and a small copy for the demo in
// recordings/photos. It also plays the client's website, which here just says yes.
//
//   npx wrangler dev -c scripts/recorder/wrangler.jsonc --port 8791     (the AI, through the developer's login)
//   node scripts/record.mjs [neurons]                                   (this, on port 8790, where Laravel looks for the AI)
//
// It asks for nothing new once it has used that many neurons (3,000 unless given), counted over this run. KEEP='v1/1$' gives
// out the kept answers for such keys even if the request has changed, to record what comes after them. A request with the
// header X-Corrects ("RM 8 became RM 10") is about a draft with a mistake that we put there, and the recording keeps that.
import { createHash } from "node:crypto";
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from "node:fs";
import { createServer } from "node:http";
import { chromium } from "playwright-core";

const FILE = new URL("../recordings/drafts.json", import.meta.url);
const UPSTREAM = process.env.UPSTREAM ?? "http://127.0.0.1:8791/v1";
const PORT = Number(process.env.PORT ?? 8790);

const LIMIT = Number(process.argv[2] ?? 3000);
const KEEP = process.env.KEEP === undefined ? null : new RegExp(process.env.KEEP);
// What a request costs, from Cloudflare's price list: per million tokens in and out, and per picture.
const NEURONS = { in: 9091, out: 27273, picture: 104.2 };

const recordings = existsSync(FILE) ? JSON.parse(readFileSync(FILE, "utf8")) : {};
const originals = new URL("../.cache/photos/", import.meta.url);
const copies = new URL("../recordings/photos/", import.meta.url);
for (const folder of [originals, copies]) mkdirSync(folder, { recursive: true });
let spent = 0;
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
/** 1024 pixels as JPEG become 480 pixels as WebP: about 20 KB instead of 500. */
let browser;
async function shrink(jpeg) {
  browser ??= await chromium.launch({ channel: process.env.BROWSER ?? "msedge", headless: true });
  const page = await browser.newPage();
  try {
    const small = await page.evaluate(async (source) => {
      const image = await createImageBitmap(await (await fetch(source)).blob(), { resizeWidth: 480, resizeHeight: 480, resizeQuality: "high" });
      const canvas = new OffscreenCanvas(480, 480);
      canvas.getContext("2d").drawImage(image, 0, 0);
      const bytes = new Uint8Array(await (await canvas.convertToBlob({ type: "image/webp", quality: 0.82 })).arrayBuffer());
      return btoa(String.fromCharCode(...bytes));
    }, `data:image/jpeg;base64,${jpeg.toString("base64")}`);
    return Buffer.from(small, "base64");
  } finally {
    await page.close();
  }
}
const photoName = (key) => `${key.replace("/cat/", "-")}`;
const picture = (key) => ({ created: 0, data: [{ b64_json: readFileSync(new URL(`${photoName(key)}.jpg`, originals)).toString("base64") }] });
const chat = (kept) => ({
  model: kept.model,
  choices: [{ message: { role: "assistant", content: typeof kept.answer === "string" ? kept.answer : JSON.stringify(kept.answer) } }],
  usage: { prompt_tokens: kept.tokensIn, completion_tokens: kept.tokensOut },
});

createServer(async (request, response) => {
  const url = new URL(request.url, "http://localhost");
  if (url.pathname === "/stats") return send(response, 200, { kept: Object.keys(recordings).length, fresh, again, spent: Math.round(spent), limit: LIMIT });
  if (url.pathname.startsWith("/press/")) {
    await read(request);
    return send(response, 201, { url: `https://wetcat.test/${url.pathname.slice(7)}`, already: false });
  }
  const isPicture = url.pathname === "/v1/images/generations";
  if (!isPicture && url.pathname !== "/v1/chat/completions") return send(response, 404, { error: "not here" });

  const body = await read(request);
  const key = request.headers["x-request-key"];
  const hash = createHash("sha256").update(body).digest("hex").slice(0, 16);
  if (recordings[key] !== undefined && (recordings[key].hash === hash || KEEP?.test(key))) {
    again++;
    return send(response, 200, isPicture ? picture(key) : chat(recordings[key]));
  }
  if (spent >= LIMIT) return send(response, 503, { error: "the recorder's own limit is reached" });
  const started = Date.now();
  const answer = await fetch(`${UPSTREAM}${isPicture ? "/images/generations" : "/chat/completions"}`, { method: "POST", body, headers: { "content-type": "application/json" } }).catch((error) => error);
  if (!(answer instanceof Response) || !answer.ok) {
    return send(response, 503, { error: answer instanceof Response ? await answer.text() : String(answer) });
  }
  const said = await answer.json();
  if (isPicture) {
    const jpeg = Buffer.from(said.data[0].b64_json, "base64");
    writeFileSync(new URL(`${photoName(key)}.jpg`, originals), jpeg);
    writeFileSync(new URL(`${photoName(key)}.webp`, copies), await shrink(jpeg));
    recordings[key] = { hash, model: JSON.parse(body).model, at: new Date(started).toISOString().slice(0, 16) + "Z", ms: Date.now() - started };
    spent += NEURONS.picture;
    fresh++;
    save();
    return send(response, 200, picture(key));
  }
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
    ...(request.headers["x-corrects"] === undefined ? {} : { corrects: request.headers["x-corrects"] }),
    answer: parsed,
  };
  spent += (recordings[key].tokensIn * NEURONS.in + recordings[key].tokensOut * NEURONS.out) / 1e6;
  fresh++;
  save();
  send(response, 200, chat(recordings[key]));
}).listen(PORT, "127.0.0.1", () => console.log(`recording on http://127.0.0.1:${PORT}, ${Object.keys(recordings).length} kept`));
