// Plays the whole demo in a real browser, against the built site with its real headers.
//   node scripts/check.mjs [names…]     without names: all of them, two at a time (AT_ONCE=4: four)
// SITE=https://… checks a site that is online already. PATIENCE=3 waits three times as long, for a slow machine.
// BROWSER=webkit takes Safari's engine (npx playwright-core install webkit), or the one at BROWSER_PATH.
import { mkdirSync, readFileSync } from "node:fs";
import { chromium, webkit } from "playwright-core";
import { serve } from "./serve.mjs";

const shots = new URL("../.cache/shots/", import.meta.url);
mkdirSync(shots, { recursive: true });
const picture = (name) => new URL(`${name}.png`, shots).pathname.slice(process.platform === "win32" ? 1 : 0);
const site = process.env.SITE === undefined ? await serve() : { url: process.env.SITE.replace(/\/$/, ""), stop() {} };
const ms = (time) => time * Number(process.env.PATIENCE ?? 1);
const { BROWSER = "msedge", BROWSER_PATH: executablePath } = process.env;
const launch = () => (BROWSER === "webkit" ? webkit.launch({ executablePath }) : chromium.launch({ channel: BROWSER }));

/** Runs in the page before anything else: keeps hold of the engine, so that a check can ask the API what the screen doesn't show. */
function eavesdrop() {
  const Original = window.Worker;
  window.Worker = class extends Original {
    constructor(...options) {
      super(...options);
      window.engine = this;
    }
    postMessage(message, ...rest) {
      if (message.call === "request") window.engineHeaders = message.options.headers;
      super.postMessage(message, ...rest);
    }
  };
  window.ask = (url) => new Promise((resolve) => {
    const id = `check ${Math.random()}`;
    const hear = ({ data }) => {
      if (data.id !== id) return;
      window.engine.removeEventListener("message", hear);
      resolve(JSON.parse(data.value.body));
    };
    window.engine.addEventListener("message", hear);
    window.engine.postMessage({ id, call: "request", options: { method: "GET", url, headers: window.engineHeaders } });
  });
}

/** The promise behind everything: each time a page is taken it gets a new ticket, and each ticket hands in work once at most. */
const ticketProblems = (page) => page.evaluate(async () => {
  const wrong = [];
  for (let id = 1; id <= 48; id++) {
    let newest = 0;
    const handedIn = new Set();
    for (const event of (await window.ask(`/api/pages/${id}`)).events) {
      if (event.what.startsWith("taken")) {
        if (event.ticket <= newest) wrong.push(`page ${id}: ticket ${event.ticket} was given out again`);
        newest = event.ticket;
      }
      if (event.what === "written") {
        if (handedIn.has(event.ticket)) wrong.push(`page ${id}: two drafts with ticket ${event.ticket}`);
        handedIn.add(event.ticket);
      }
    }
  }
  return wrong;
});

const hasFocus = (locator) => locator.evaluate((one) => one === document.activeElement);

const checks = {
  /** All 48 pages, and the two that need a person, because the client forgot a fact. */
  async "all pages"({ page, expect, begin }) {
    await begin();
    await page.waitForFunction(() => document.querySelector(".rest")?.textContent.includes("The AI is finished"), null, { timeout: ms(100_000) });
    const online = Number(await page.locator(".count b").innerText());
    const held = await page.locator("a.decision").allInnerTexts();
    expect(online === 46 && held.length === 2, `46 online and 2 held: ${online} and ${held.join(" / ")}`);
    const seconds = await page.locator(".clock").innerText();
    const tickets = await ticketProblems(page);
    expect(tickets.length === 0, `no ticket is used twice: ${tickets.slice(0, 5).join(", ")} (${tickets.length})`);
    await page.screenshot({ path: picture("wall"), fullPage: true });

    await page.getByRole("button", { name: "Finished: 46 online, 2 held" }).waitFor();
    const address = page.url();
    await page.getByRole("button", { name: "2 pages wait for you" }).press("Enter");
    const decisions = page.getByRole("region", { name: "Needs your decision" });
    const top = await decisions.evaluate((one) => one.getBoundingClientRect().top / innerHeight);
    expect(await hasFocus(decisions) && top >= 0 && top < 0.8, `the button leads to the decisions (${top} of the screen)`);
    expect(page.url() === address, `the address stays the same: ${page.url()}`);

    await page.locator("a.decision", { hasText: "15 kg" }).click();
    await page.getByRole("heading", { name: "What does a 15 kg load cost?" }).waitFor();
    expect(/RM 9/.test(await page.locator(".ask blockquote").innerText()), "the client's answer is there");
    await page.screenshot({ path: picture("missing"), fullPage: true });
    const price = page.getByLabel("Price in RM");
    await price.fill("cheap");
    // With the keyboard: Safari doesn't move it to a button that is clicked with a mouse.
    await page.getByRole("button", { name: /^Save it/ }).press("Enter");
    await page.getByText("A price looks like 8 or 8.50.").waitFor();
    expect(await hasFocus(page.getByRole("button", { name: /^Save it/ })), "a refusal leaves the keyboard where it was");
    await price.fill("9");
    await page.getByRole("button", { name: /^Save it/ }).click();
    await page.locator(".chip.live").waitFor({ timeout: ms(25_000) });
    expect(/15 kg \(RM 9 a load\)/.test(await page.locator(".facts").innerText()), "the price is on the fact sheet");
    expect(/asked the client about Muar/.test(await page.locator(".history").innerText()), "the history says who asked");
    await page.getByRole("link", { name: "See it on the website" }).click();
    const site48 = page.frameLocator("iframe");
    await site48.getByRole("heading", { name: "Prices" }).waitFor();
    expect(/RM 9/.test(await site48.locator("body").innerText()), "the price is on the website");

    await page.goto(`${site.url}/#/`);
    await page.locator("a.decision", { hasText: "phone number" }).click();
    await page.getByLabel("Phone number").fill("07-555 0125");
    await page.getByRole("button", { name: /^Save it/ }).click();
    await page.locator(".chip.live").waitFor({ timeout: ms(25_000) });
    await page.goto(`${site.url}/#/`);
    await page.getByText("48 of 48 online").waitFor();
    await page.getByText("All pages are done").waitFor();
    return `46 pages in ${seconds}, and 2 after a person asked the client`;
  },

  /** A dead worker and a frozen one: every step of the story has to happen, and a double click is one story. */
  async "worker trouble"({ page, expect, begin, trouble }) {
    await begin();
    await page.evaluate(() => {
      window.hurt = [];
      window.engine.addEventListener("message", ({ data }) => ["dead", "frozen"].includes(data.news?.state) && window.hurt.push(data.news.state));
    });
    const steps = () => page.locator("app-what-if ol li").allInnerTexts();
    const hurt = [];
    for (const [question, time] of [["a worker dies in the middle of a page?", 30_000], ["a worker freezes, and wakes up too late?", 40_000]]) {
      await page.locator("app-what-if button", { hasText: question }).dblclick();
      await trouble(question, time);
      hurt.push(await page.evaluate(() => window.hurt.splice(0).join(", ")));
      // On a slow machine nobody may be free before the frozen worker wakes up. The story says so. Then it is played once more.
      for (let i = 0; i < 3 && (await steps()).at(-1).includes("No other worker was free"); i++) await trouble(question, time);
    }
    expect(hurt.join(", ") === "dead, frozen", `one worker died and one froze: ${hurt.join(", ")}`);
    const story = await steps();
    expect(story.some((step) => step.includes("refused")), `the late worker is refused: ${story.join(" / ")}`);
    expect(story.at(-1).includes("once, not twice"), `the page went online once: ${story.at(-1)}`);
    const tickets = await ticketProblems(page);
    expect(tickets.length === 0, `no ticket is used twice: ${tickets.slice(0, 5).join(", ")} (${tickets.length})`);
    await page.screenshot({ path: picture("trouble"), fullPage: true });
  },

  /** The AI goes down, and it gets a price wrong: while the pages are written, and once more when all are done. */
  async "ai trouble"({ page, expect, begin, trouble }) {
    const [price, outage] = ["the AI gets a price wrong?", "the AI service goes down?"];
    // A price is only changed where the AI's real correction was recorded, too.
    const canPlay = Object.values(JSON.parse(readFileSync(new URL("../recordings/drafts.json", import.meta.url), "utf8"))).some((one) => one.corrects);
    await begin();
    await page.locator("app-what-if button", { hasText: price }).dblclick();
    await trouble(price, 45_000);
    const steps = await page.locator("app-what-if ol li").allInnerTexts();
    if (canPlay) {
      expect(/became RM/.test(steps[0]), `it says what was planted: ${steps[0]}`);
      expect(/^Found: .*RM/.test(steps[1]), `the check names the price: ${steps[1]}`);
    }
    await page.locator("app-what-if button", { hasText: outage }).dblclick();
    await trouble(outage, 60_000);
    await page.waitForFunction(() => /The AI is finished|All pages are done/.test(document.querySelector(".rest")?.textContent), null, { timeout: ms(100_000) });
    await trouble(price, 40_000);
    const end = await page.locator("app-what-if ol li").last().innerText();
    expect(/with the right price$|has had its drafts/.test(end), `it also ends when all pages are done: ${end}`);
    return canPlay ? end : "no price was changed, because no correction is recorded yet";
  },

  /** What a person can do: edit, let through with a reason, put the right price in, ask for another draft. */
  async "decisions"({ page, expect, begin }) {
    await begin();
    await page.waitForFunction(() => Number(document.querySelector(".count b")?.textContent) >= 2, null, { timeout: ms(40_000) });
    await page.goto(`${site.url}/#/page/1`);
    await page.getByRole("button", { name: "Edit the text" }).click();
    expect(await hasFocus(page.getByLabel("Title in Google")), "the editor starts in its first field");
    await page.getByLabel("Headline").fill("The best laundry in the world, with free coffee");
    await page.getByRole("button", { name: "Save and check it again" }).click();
    await page.locator(".chip.held").waitFor({ timeout: ms(25_000) });
    await page.locator(".marks li").first().waitFor();
    const marks = await page.locator(".marks").innerText();
    expect(/best/i.test(marks) && /coffee/i.test(marks), "a person's draft is checked, too");
    await page.screenshot({ path: picture("held"), fullPage: true });
    await page.getByRole("button", { name: "Mira, writer" }).click();
    await page.getByText("Only an editor can let a page through").waitFor();
    await page.getByRole("button", { name: "Tan, editor" }).click();
    await page.getByLabel(/Or let it through/).fill("The client asked for it");
    await page.getByRole("button", { name: "Let it through" }).click();
    await page.locator(".chip.live").waitFor({ timeout: ms(25_000) });
    expect(/client asked for it/.test(await page.locator(".history").innerText()), "the reason is in the history");

    const [, kilos, right] = /(\d+) kg \(RM ([\d.]+) a load\)/.exec(await page.locator(".facts").innerText());
    await page.getByRole("button", { name: "Edit the text" }).click();
    await page.getByLabel("Headline").fill("Bring the big blankets");
    await page.getByLabel("Text 1", { exact: true }).fill(`A ${kilos} kg load costs RM 99 here. Bring your blankets, sheets and towels, and press start.`);
    await page.getByRole("button", { name: "Save and check it again" }).click();
    await page.locator(".chip.held").waitFor({ timeout: ms(25_000) });
    await page.getByRole("button", { name: /^Put the right value/ }).click();
    await page.locator(".chip.live").waitFor({ timeout: ms(25_000) });
    expect((await page.locator("article").innerText()).includes(`A ${kilos} kg load costs RM ${right} here`), "one click puts the right price in");

    await page.getByRole("button", { name: "Ask the AI for another draft" }).click();
    await page.locator(".chip.live").waitFor({ state: "detached" });
    await page.locator(".chip.live").waitFor({ timeout: ms(40_000) });
  },

  /** Nothing on the first screen moves while PHP starts, however wide the window is. */
  async "nothing moves"({ page, expect }) {
    const top = () => page.locator(".mat").evaluate((one) => Math.round(one.getBoundingClientRect().top + scrollY));
    for (const width of [390, 820, 1000, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      await page.reload();
      await page.getByText("in your browser…").waitFor();
      const before = await top();
      await page.getByText("Takes about a minute").waitFor();
      const after = await top();
      expect(before === after, `at ${width} pixels the wall stays where it is (${before}, then ${after})`);
    }
  },

  /** A phone: two workers, nothing wider than the screen, buttons big enough for a thumb. */
  async "phone"({ page, expect, begin }) {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    await begin();
    await page.waitForFunction(() => Number(document.querySelector(".count b")?.textContent) >= 3, null, { timeout: ms(40_000) });
    expect(await page.locator("app-crew li").count() === 2, "two workers");
    await page.setViewportSize({ width: 320, height: 640 });
    const out = await page.evaluate(() => [...document.querySelectorAll("app-crew button")].filter((one) => one.getBoundingClientRect().right > one.closest("li").getBoundingClientRect().right - 8).length);
    expect(out === 0, `the smallest phone has every button inside its card (${out} stick out)`);
    await page.setViewportSize({ width: 390, height: 844 });
    for (const [name, hash] of [["wall", ""], ["page", "page/1"], ["website", "website/johor-bahru"], ["results", "results"], ["how", "how"]]) {
      // The wall is open already. Safari's engine would load it again, with a new and empty database.
      if (hash !== "") await page.goto(`${site.url}/#/${hash}`);
      await page.waitForTimeout(700);
      const wider = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      expect(wider <= 0, `${name} fits the screen (${wider}px too wide)`);
      const small = await page.evaluate(() => [...document.querySelectorAll("main button, main a.button, header button")].filter((one) => one.checkVisibility() && one.getBoundingClientRect().height < 40).map((one) => one.textContent.trim().slice(0, 30)));
      expect(small.length === 0, `${name} has no small buttons (${small.join(", ")})`);
      // The history explains the ticket numbers, so it has to show them.
      if (name === "page") await page.getByText(/^ticket \d+$/).first().waitFor();
      await page.screenshot({ path: picture(`phone-${name}`), fullPage: true });
    }
  },

  /** The two screens about the demo itself: the measured numbers, and questions to the server in the tab. */
  async "results and how"({ page, expect, begin }) {
    await page.goto(`${site.url}/#/results`);
    const strips = page.locator(".strip");
    await strips.first().waitFor();
    const marks = await strips.evaluateAll((all) => all.map((one) => [one.children.length, one.querySelectorAll(".good").length]));
    expect(marks.length >= 3 && marks.every(([all]) => all === 48), `48 marks for every version: ${JSON.stringify(marks)}`);
    expect(marks[0][1] < 5 && marks.at(-1)[1] > 45, `the last instructions are better than the first: ${JSON.stringify(marks)}`);
    await page.getByText("The newest result says so").waitFor();
    await page.screenshot({ path: picture("results"), fullPage: true });

    await page.goto(`${site.url}/#/`);
    await begin();
    await page.goto(`${site.url}/#/how`);
    for (const [question, status, answer] of [
      ["All 48 pages", 200, /"counts"/], ["One page with everything about it", 200, /"facts"/], ["Let a page through as a writer", 403, /unauthorized/],
      ["The same without signing in", 401, /Unauthenticated/], ["Work on an old copy", 409, /This page/],
    ]) {
      await page.getByRole("button", { name: question }).click();
      const fits = await page.locator("app-ask pre", { hasText: answer }).waitFor({ timeout: ms(10_000) }).then(() => true, () => false);
      expect(fits, `${question}: the answer fits`);
      expect((await page.locator("app-ask .numbers b").innerText()) === String(status), `${question}: ${status}`);
    }
    await page.getByRole("button", { name: "One page with everything about it" }).click();
    await page.locator("app-ask summary").click();
    expect(/select \* from "drafts"/.test(await page.locator("app-ask ol").innerText()), "it shows the SQL");
    await page.waitForFunction(() => /worker \d .*WriteDraft .*DONE/.test(document.querySelector("app-how pre:not(app-ask pre)")?.textContent ?? ""), null, { timeout: ms(20_000) });
    await page.screenshot({ path: picture("how"), fullPage: true });
    expect((await page.request.get(`${site.url}/licences.txt`)).ok(), "the licences are there");
  },

  /** A tab that stays open: one PHP answers only about 2,000 requests, so another has to take its place in time (engine/src/php.ts). */
  async "a long visit"({ page, expect }) {
    await page.context().route("**/engine/engine.js", async (route) => {
      const answer = await route.fetch();
      const count = "self.started = 0; const start = WebAssembly.instantiate; WebAssembly.instantiate = (...all) => { self.started++; return start.apply(WebAssembly, all); };";
      await route.fulfill({ response: answer, body: `{ ${count} }\n${await answer.text()}` });
    });
    await page.reload();
    await page.waitForFunction(() => window.engineHeaders?.authorization !== undefined, null, { timeout: ms(20_000) });
    await page.getByText("Takes about a minute").waitFor();
    const started = () => page.workers()[0].evaluate(() => self.started);
    const before = await started();
    const wrong = await page.evaluate(async () => {
      const wrong = [];
      for (let i = 0; i < 1010; i++) {
        const answer = await window.ask("/api/desk?since=1").catch((error) => ({ error: String(error) }));
        if (answer.counts?.new !== 48) wrong.push(JSON.stringify(answer).slice(0, 100));
      }
      return wrong;
    });
    expect(wrong.length === 0, `1,010 requests are answered: ${wrong.length} are not, ${wrong[0]}`);
    expect(await started() === before + 1, `another PHP answers by now (${before} started at first, ${await started()} now)`);
  },

  /** An older browser, without the feature that lets WebAssembly wait by itself. */
  async "older browser"({ page, expect, begin }) {
    const loaded = [];
    page.on("request", (request) => loaded.push(request.url()));
    await page.context().route("**/engine/engine.js", async (route) => {
      const answer = await route.fetch();
      await route.fulfill({ response: answer, body: `delete WebAssembly.Suspending; delete WebAssembly.promising;\n${await answer.text()}` });
    });
    await page.reload();
    await begin();
    await page.waitForFunction(() => Number(document.querySelector(".count b")?.textContent) >= 2, null, { timeout: ms(50_000) });
    const file = loaded.find((url) => url.endsWith(".wasm"))?.split("/").at(-1);
    const php = readFileSync(new URL(`../desk/dist/desk/browser/engine/assets/${file}`, import.meta.url));
    expect(php.includes("asyncify_start_unwind"), `it loads the PHP for older browsers (${file})`);
    const tickets = await ticketProblems(page);
    expect(tickets.length === 0, `no ticket is used twice: ${tickets.slice(0, 5).join(", ")} (${tickets.length})`);
    return file;
  },

  /** Where most visitors meet it: in my portfolio's viewer, which is a sandboxed frame on another address. */
  async "in the portfolio"({ page }) {
    const portfolio = "https://portfolio.doctorwilddoctorwild.workers.dev/";
    // Under its own address, too: a browser doesn't let a public page frame one from this computer.
    const home = "https://hold-the-page.doctorwilddoctorwild.workers.dev";
    await page.route(`${home}/**`, async (route) => route.fulfill({ response: await route.fetch({ url: route.request().url().replace(home, site.url) }) }));
    await page.route(portfolio, (route) => route.fulfill({
      contentType: "text/html",
      body: `<title>Viewer</title><iframe src="${home}/" title="The demo" allow="fullscreen; autoplay; clipboard-write; microphone"
        sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox allow-downloads"
        style="position: fixed; inset: 0; width: 100%; height: 100%; border: 0"></iframe>`,
    }));
    await page.goto(portfolio);
    const demo = page.frameLocator("iframe");
    await demo.getByRole("button", { name: "Write all 48 pages" }).click();
    await demo.locator(".count b", { hasNotText: /^0$/ }).waitFor({ timeout: ms(40_000) });
    await demo.getByRole("link", { name: "Website", exact: true }).click();
    await demo.frameLocator("iframe").getByRole("heading", { name: "Prices" }).waitFor();
    await page.screenshot({ path: picture("portfolio") });
  },

  /** What other sites show of the demo: my portfolio takes a picture of ?thumb, which starts by itself, and a chat shows the one in the page's tags. */
  async "card"({ page, expect }) {
    await page.goto(`${site.url}/?thumb`);
    await page.getByRole("button", { name: "The pages are being written" }).waitFor({ timeout: ms(20_000) });
    const top = await page.locator(".mat").evaluate((one) => one.getBoundingClientRect().top);
    expect(top < 200, `the wall is in the picture (${Math.round(top)}px from the top)`);

    const shared = await page.evaluate(async () => {
      const tag = (name) => document.querySelector(`meta[property="og:${name}"]`)?.content ?? "";
      const file = await fetch(new URL(tag("image"), "https://not-there.example").pathname);
      const image = await createImageBitmap(await file.blob()).catch(() => ({}));
      return { address: tag("image"), promised: `${tag("image:width")} x ${tag("image:height")}`, real: `${image.width} x ${image.height}` };
    });
    expect(shared.real === shared.promised && shared.address.startsWith("https://"), `a shared link has its picture: ${JSON.stringify(shared)}`);
  },

  /** A download that doesn't arrive: every screen says so, and one click tries it again. */
  async "no connection"({ page, expect }) {
    await page.route("**/app.json*.gz", (route) => route.abort());
    await page.reload();
    const message = page.getByRole("alert");
    for (const hash of ["", "page/1", "website", "how"]) {
      await page.goto(`${site.url}/#/${hash}`);
      await message.getByText("The demo didn’t load completely").waitFor();
      const isHonest = await page.waitForFunction(() => !/Starting PHP|still starting|in your browser…/.test(document.querySelector("main").innerText), null, { timeout: ms(2000) }).then(() => true, () => false);
      expect(isHonest, `/${hash} doesn't claim to be starting`);
    }
    await page.goto(`${site.url}/#/page/1`);
    await message.getByText("The demo didn’t load completely").waitFor();
    await page.unroute("**/app.json*.gz");
    await page.getByRole("button", { name: "Try again" }).click();
    await page.getByRole("heading", { name: "Johor Bahru" }).waitFor();
    expect(await message.count() === 0, "the message is gone");

    // The other half of PHP, and a phone that has no memory left for it.
    await page.route("**/php_8_5-*.js", (route) => route.abort());
    await page.goto(site.url);
    await page.reload();
    await message.getByText("The demo didn’t load completely").waitFor();
    expect(/PHP didn’t load/.test(await message.innerText()), `it says what is missing: ${await message.innerText()}`);
    await page.unroute("**/php_8_5-*.js");
    await page.route("**/engine/engine.js", async (route) => {
      const answer = await route.fetch();
      await route.fulfill({ response: answer, body: `WebAssembly.instantiate = () => Promise.reject(new RangeError("Out of memory"));\n${await answer.text()}` });
    });
    await page.reload();
    await message.getByText("PHP didn’t start in this browser").waitFor();
    expect(/Out of memory/.test(await message.innerText()), "it says why");
  },
};

async function run(name) {
  const browser = await launch();
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: "reduce" });
  await page.addInitScript(eavesdrop);
  // What the watcher found this morning comes from GitHub. Here it is a made-up answer, newer than the built-in one.
  await page.route("https://raw.githubusercontent.com/**", (route) => {
    const watched = JSON.parse(readFileSync(new URL("../desk/src/proof/watch.json", import.meta.url), "utf8"));
    const [first, ...others] = watched.sites;
    return route.fulfill({ json: { ...watched, at: "2099-01-01T00:00:00Z", sites: [{ ...first, state: "broken", says: ["The newest result says so"] }, ...others] }, headers: { "access-control-allow-origin": "*" } });
  });
  page.setDefaultTimeout(ms(30_000));
  const wrong = [];
  // When a page is left while something is still loading, Safari's engine writes a line about it, before the next page begins.
  let isLeaving = false;
  for (const way of ["goto", "reload"]) {
    const leave = page[way].bind(page);
    page[way] = (...options) => ((isLeaving = true), leave(...options));
  }
  page.on("framenavigated", (frame) => (isLeaving &&= frame !== page.mainFrame()));
  const hear = (line) => (isLeaving && /due to access control checks|Importing a module script failed/.test(line)) || wrong.push(line.slice(0, 300));
  page.on("console", (message) => ["error", "warning"].includes(message.type()) && hear(message.text()));
  page.on("pageerror", (error) => hear(String(error)));
  const expect = (isTrue, what) => {
    if (!isTrue) throw new Error(`not true: ${what}`);
  };
  const begin = () => page.getByRole("button", { name: "Write all 48 pages" }).click();
  const trouble = async (question, timeout) => {
    const row = page.locator("app-what-if li", { hasText: question }).first();
    await row.getByRole("button").click();
    // Until the next frame, the story before this one is still there, and it has an end.
    await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve))));
    await row.getByText("Try it again").waitFor({ timeout: ms(timeout) }).catch(async () => {
      throw new Error(`"${question}" stopped at: ${JSON.stringify(await row.locator("ol li").evaluateAll((all) => all.map((one) => `${one.className} ${one.textContent}`)))}`);
    });
  };
  const began = Date.now();
  try {
    await page.goto(site.url);
    const note = await checks[name]({ page, expect, begin, trouble });
    // While the AI is "down", its error answers are part of the story.
    const real = wrong.filter((line) => !/503|AI/.test(line));
    expect(real.length === 0, `the console is quiet: ${real.join(" | ")}`);
    console.log(`ok    ${name} (${((Date.now() - began) / 1000).toFixed(0)} s)${note ? `: ${note}` : ""}`);
    return true;
  } catch (error) {
    await page.screenshot({ path: picture(`failed-${name.replaceAll(" ", "-")}`) }).catch(() => undefined);
    const why = String(error.message ?? error).split("\n").slice(0, 3).join(" ");
    const lines = wrong.length ? `console: ${wrong.slice(0, 3).join(" | ")}` : "";
    console.log(`WRONG ${name} (${((Date.now() - began) / 1000).toFixed(0)} s): ${why}${lines && `\n      ${lines}`}`);
    // GitHub shows a log only to people who are signed in, but a note like this one to everybody.
    if (process.env.GITHUB_ACTIONS) console.log(`::error title=${name} in ${BROWSER}::${`${why} ${lines}`.replaceAll("%", "%25").replaceAll("\n", " ")}`);
    return false;
  } finally {
    await browser.close();
  }
}

const wanted = process.argv.slice(2);
const names = Object.keys(checks).filter((name) => wanted.length === 0 || wanted.some((one) => name.includes(one)));
const left = [...names];
const results = [];
await Promise.all(Array.from({ length: Number(process.env.AT_ONCE ?? 2) }, async () => {
  while (left.length > 0) results.push(await run(left.shift()));
}));
site.stop();
process.exit(results.every(Boolean) && results.length > 0 ? 0 : 1);
