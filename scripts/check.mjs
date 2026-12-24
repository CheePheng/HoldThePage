// Plays the whole demo in a real browser, against the built site with its real headers.
//   node scripts/check.mjs [names…]     without names: all of them, two at a time
// SITE=https://… checks a site that is online already. PATIENCE=3 waits three times as long, for a slow machine.
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "playwright-core";
import { serve } from "./serve.mjs";

const shots = new URL("../.cache/shots/", import.meta.url);
mkdirSync(shots, { recursive: true });
const picture = (name) => new URL(`${name}.png`, shots).pathname.slice(process.platform === "win32" ? 1 : 0);
const site = process.env.SITE === undefined ? await serve() : { url: process.env.SITE.replace(/\/$/, ""), stop() {} };
const ms = (time) => time * Number(process.env.PATIENCE ?? 1);
const channel = process.env.BROWSER ?? "msedge";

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

const checks = {
  /** All 48 pages, and the two that need a person, because the client forgot a fact. */
  async "all pages"({ page, expect, begin }) {
    await begin();
    await page.waitForFunction(() => document.querySelector(".rest")?.textContent.includes("All pages are done"), null, { timeout: ms(100_000) });
    const online = Number(await page.locator(".count b").innerText());
    const held = await page.locator("a.decision").allInnerTexts();
    expect(online === 46 && held.length === 2, `46 online and 2 held: ${online} and ${held.join(" / ")}`);
    const seconds = await page.locator(".clock").innerText();
    const tickets = await ticketProblems(page);
    expect(tickets.length === 0, `no ticket is used twice: ${tickets.slice(0, 5).join(", ")} (${tickets.length})`);
    await page.screenshot({ path: picture("wall"), fullPage: true });

    await page.locator("a.decision", { hasText: "15 kg" }).click();
    await page.getByRole("heading", { name: "What does a 15 kg load cost?" }).waitFor();
    expect(/RM 9/.test(await page.locator(".ask blockquote").innerText()), "the client's answer is there");
    await page.screenshot({ path: picture("missing"), fullPage: true });
    const price = page.getByLabel("Price in RM");
    await price.fill("cheap");
    await page.getByRole("button", { name: /^Save it/ }).click();
    await page.getByText("A price looks like 8 or 8.50.").waitFor();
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
    return `46 pages in ${seconds}, and 2 after a person asked the client`;
  },

  /** A dead worker and a frozen one: every step of the story has to happen. */
  async "worker trouble"({ page, expect, begin, trouble }) {
    await begin();
    await trouble("a worker dies in the middle of a page?", 30_000);
    await trouble("a worker freezes, and wakes up too late?", 40_000);
    const steps = await page.locator("app-what-if ol li").allInnerTexts();
    expect(steps.some((step) => step.includes("refused")), "the late worker is refused");
    expect(steps.at(-1).includes("once, not twice"), "the page went online once");
    const tickets = await ticketProblems(page);
    expect(tickets.length === 0, `no ticket is used twice: ${tickets.slice(0, 5).join(", ")} (${tickets.length})`);
    await page.screenshot({ path: picture("trouble"), fullPage: true });
  },

  /** The AI goes down, and it gets a price wrong. */
  async "ai trouble"({ page, expect, begin, trouble }) {
    await begin();
    await trouble("the AI gets a price wrong?", 45_000);
    const steps = await page.locator("app-what-if ol li").allInnerTexts();
    expect(/became RM/.test(steps[0]), "it says what was planted");
    expect(/^Found: .*RM/.test(steps[1]), "the check names the price");
    await trouble("the AI service goes down?", 60_000);
  },

  /** What a person can do: edit, let through with a reason, put the right price in, ask for another draft. */
  async "decisions"({ page, expect, begin }) {
    await begin();
    await page.waitForFunction(() => Number(document.querySelector(".count b")?.textContent) >= 2, null, { timeout: ms(40_000) });
    await page.goto(`${site.url}/#/page/1`);
    await page.getByRole("button", { name: "Edit the text" }).click();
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

  /** A phone: two workers, nothing wider than the screen, buttons big enough for a thumb. */
  async "phone"({ page, expect, begin }) {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    await begin();
    await page.waitForFunction(() => Number(document.querySelector(".count b")?.textContent) >= 3, null, { timeout: ms(40_000) });
    expect(await page.locator("app-crew li").count() === 2, "two workers");
    for (const [name, hash] of [["wall", ""], ["page", "page/1"], ["website", "website/johor-bahru"], ["results", "results"], ["how", "how"]]) {
      await page.goto(`${site.url}/#/${hash}`);
      await page.waitForTimeout(700);
      const wider = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      expect(wider <= 0, `${name} fits the screen (${wider}px too wide)`);
      const small = await page.evaluate(() => [...document.querySelectorAll("main button, main a.button, header button")].filter((one) => one.checkVisibility() && one.getBoundingClientRect().height < 40).map((one) => one.textContent.trim().slice(0, 30)));
      expect(small.length === 0, `${name} has no small buttons (${small.join(", ")})`);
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
      await page.locator("app-ask .numbers").waitFor();
      expect((await page.locator("app-ask .numbers b").innerText()) === String(status), `${question}: ${status}`);
      expect(answer.test(await page.locator("app-ask pre").innerText()), `${question}: the answer fits`);
    }
    await page.getByRole("button", { name: "One page with everything about it" }).click();
    await page.locator("app-ask summary").click();
    expect(/select \* from "drafts"/.test(await page.locator("app-ask ol").innerText()), "it shows the SQL");
    await page.waitForFunction(() => /worker \d .*WriteDraft .*DONE/.test(document.querySelector("app-how pre:not(app-ask pre)")?.textContent ?? ""), null, { timeout: ms(20_000) });
    await page.screenshot({ path: picture("how"), fullPage: true });
    expect((await page.request.get(`${site.url}/licences.txt`)).ok(), "the licences are there");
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
};

async function run(name) {
  const browser = await chromium.launch({ channel, headless: true });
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
  page.on("console", (message) => ["error", "warning"].includes(message.type()) && wrong.push(message.text().slice(0, 300)));
  page.on("pageerror", (error) => wrong.push(String(error).slice(0, 300)));
  const expect = (isTrue, what) => {
    if (!isTrue) throw new Error(`not true: ${what}`);
  };
  const begin = () => page.getByRole("button", { name: "Write all 48 pages" }).click();
  const trouble = async (question, timeout) => {
    const row = page.locator("app-what-if li", { hasText: question }).first();
    await row.getByRole("button").click();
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
    console.log(`WRONG ${name} (${((Date.now() - began) / 1000).toFixed(0)} s): ${String(error.message ?? error).split("\n").slice(0, 3).join(" ")}${wrong.length ? `\n      console: ${wrong.slice(0, 3).join(" | ")}` : ""}`);
    return false;
  } finally {
    await browser.close();
  }
}

const wanted = process.argv.slice(2);
const names = Object.keys(checks).filter((name) => wanted.length === 0 || wanted.some((one) => name.includes(one)));
const left = [...names];
const results = [];
await Promise.all([0, 1].map(async () => {
  while (left.length > 0) results.push(await run(left.shift()));
}));
site.stop();
process.exit(results.every(Boolean) && results.length > 0 ? 0 : 1);
