// Plays everything outside the app: the AI service and the client's website. For working on the server version, and for the
// kill test. The AI's answers for the 48 shops are recordings; for any other shop it fills in a page from the fact sheet.
//
//   npm run world        on port 8790, where api/.env.example looks for both. The website is at http://127.0.0.1:8790/site/muar
import { existsSync, readFileSync } from "node:fs";
import { createServer } from "node:http";
import { pathToFileURL } from "node:url";

const recordings = JSON.parse(readFileSync(new URL("../recordings/drafts.json", import.meta.url), "utf8"));
/** The smallest JPEG there is: one grey pixel. */
const PIXEL = "/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=";
/** The coats in api/app/Pictures/Coat.php. "a black cat" is part of "a black cat with white paws", so the longest come first. */
const COATS = [...readFileSync(new URL("../api/app/Pictures/Coat.php", import.meta.url), "utf8").matchAll(/case \w+ = '(.+?)'/g)].map(([, coat]) => coat).sort((a, b) => b.length - a.length);
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** A page that is right for the fact sheet in the request. */
function pageFor(sheet) {
  const fact = Object.fromEntries([...sheet.matchAll(/^([\w -]+): (.+)$/gm)].map(([, name, value]) => [name, value]));
  const [street, town] = fact.Address.split(", ");
  const cat = fact["Shop cat"].split(", ")[0];
  return {
    title: `Self-service laundry in ${town} | Wet Cat`,
    description: `Wash and dry your laundry at ${street} in ${town}. Bring the big blankets as well.`,
    headline: `${cat} keeps an eye on the washers`,
    intro: `${fact["Anything else"] ?? ""} The shop is ${fact.Nearby}, at ${street} in ${town}.`,
    sections: [
      { heading: "Washing", body: `You put your clothes in, you pay, and you press start. A wash takes ${fact["Wash time"]}. Sort dark and light things before you come, then two washers can run side by side and you go home once.` },
      { heading: "Drying", body: "When the wash is done, carry everything over to a dryer. Shake the sheets out first. They dry sooner when they aren’t rolled up, and there is less to iron at home later." },
      { heading: "Getting here", body: `Look for the cat on the sign. We are ${fact.Nearby}. If you can’t find the door, call ${fact.Phone} and somebody will tell you the way.` },
    ],
    questions: [
      { question: "How long does a wash take?", answer: `${fact["Wash time"]}.` },
      { question: "Where exactly are you?", answer: `At ${street} in ${town}.` },
      { question: "Is there really a cat?", answer: `Yes. It is called ${cat}, and it doesn’t like being wet.` },
    ],
  };
}

/**
 * @param {{ port?: number, recorded?: boolean, delay?: (kind: "text" | "picture" | "look" | "press", key: string) => number }} options
 */
export async function startWorld({ port = 0, recorded = true, delay = () => 0 } = {}) {
  /** what the website shows, and how often it was changed and asked to change */
  const site = new Map();
  const files = new Map();
  const coats = new Map();
  const asked = { text: 0, picture: 0, look: 0, press: 0 };
  let lastRequest = Date.now();

  const find = (key) => {
    const as = (end) => key.replace(/\/\d+(\/new)?$/, end);
    return recorded ? (recordings[key] ?? recordings[as("/2$1")] ?? recordings[as("/1")]) : undefined;
  };

  const chat = (model, content) => ({ model, choices: [{ message: { role: "assistant", content: typeof content === "string" ? content : JSON.stringify(content) } }], usage: { prompt_tokens: 700, completion_tokens: 500 } });

  async function answer(request, body) {
    const path = decodeURIComponent(new URL(request.url, "http://world").pathname);
    const key = request.headers["x-request-key"] ?? "";
    if (request.method === "GET") {
      const page = site.get(path.replace("/site/", ""));
      if (page !== undefined) return [200, page.html, "text/html; charset=utf-8"];
      const file = files.get(path.replace("/site/photos/", ""));
      return file === undefined ? [404, "nothing here", "text/plain"] : [200, file, "image/jpeg"];
    }
    if (path === "/v1/images/generations") {
      asked.picture++;
      const { prompt } = JSON.parse(body);
      coats.set(key.split("/")[0], COATS.find((coat) => prompt.includes(coat)));
      const file = new URL(`../recordings/photos/${key.replace("/cat/", "-")}.webp`, import.meta.url);
      return [200, { data: [{ b64_json: recorded && existsSync(file) ? readFileSync(file).toString("base64") : PIXEL }] }];
    }
    if (path === "/v1/chat/completions") {
      const kept = find(key);
      const { messages } = JSON.parse(body);
      if (Array.isArray(messages[1].content)) {
        asked.look++;
        return [200, chat("stand-in", kept?.answer ?? { cats: 1, coat: coats.get(key.split("/")[0]), writing: false, people: false, body_is_right: true })];
      }
      asked.text++;
      return [200, chat(kept?.model ?? "stand-in", kept?.answer ?? pageFor(messages[1].content))];
    }
    if (path.startsWith("/press/photos/")) {
      files.set(path.slice(14), body);
      return [201, { url: `/site/photos/${path.slice(14)}` }];
    }
    if (path.startsWith("/press/")) {
      asked.press++;
      const slug = path.slice(7);
      const revision = Number(request.headers["x-revision"]);
      const page = site.get(slug) ?? { revision: 0, changes: 0, orders: 0, html: "" };
      page.orders++;
      site.set(slug, page);
      if (revision < page.revision) return [409, { error: "a newer revision is online" }];
      const already = revision === page.revision;
      if (!already) Object.assign(page, { revision, html: body.toString("utf8"), changes: page.changes + 1 });
      return [already ? 200 : 201, { url: `https://wetcat.test/${slug}`, already }];
    }
    return [404, { error: "not here" }];
  }

  const server = createServer(async (request, response) => {
    lastRequest = Date.now();
    const parts = [];
    for await (const part of request) parts.push(part);
    const kind = request.url.startsWith("/v1/images") ? "picture" : request.url.startsWith("/v1") ? (request.headers["x-request-key"]?.endsWith("/look") ? "look" : "text") : "press";
    await wait(delay(kind, request.headers["x-request-key"] ?? request.url));
    lastRequest = Date.now();
    const [status, content, type = "application/json"] = await answer(request, Buffer.concat(parts));
    response.writeHead(status, { "content-type": type });
    response.end(type === "application/json" ? JSON.stringify(content) : content);
  });
  await new Promise((resolve) => server.listen(port, "127.0.0.1", resolve));

  return {
    url: `http://127.0.0.1:${server.address().port}`,
    site,
    asked,
    quietFor: () => Date.now() - lastRequest,
    stop: () => {
      server.closeAllConnections();
      server.close();
    },
  };
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? "").href) {
  const world = await startWorld({ port: Number(process.env.PORT ?? 8790), delay: (kind) => ({ text: 1500, picture: 900, look: 600, press: 80 })[kind] });
  console.log(`The AI and the website are at ${world.url}. A page shows up at ${world.url}/site/<shop> once it is published.`);
}
