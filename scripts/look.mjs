// Opens one page in a real browser without a window and says what a visitor would see. Used by `php artisan sites:watch`.
//   node scripts/look.mjs <address> <words that must be visible>      prints JSON
import { chromium } from "playwright-core";

const [url, words] = process.argv.slice(2);
const browser = await chromium.launch({ channel: process.env.BROWSER ?? "chrome", headless: true });
try {
  const page = await browser.newPage({ viewport: { width: 1366, height: 800 } });
  const errors = [];
  const missing = [];
  let bytes = 0;
  page.on("pageerror", (error) => errors.push(String(error).slice(0, 200)));
  page.on("response", async (response) => {
    if (response.status() >= 400) missing.push(`${new URL(response.url()).pathname} (${response.status()})`);
    bytes += (await response.request().sizes().catch(() => null))?.responseBodySize ?? 0;
  });
  page.on("requestfailed", (request) => {
    // A page may stop its own requests, for example when it doesn't need a preloaded file after all.
    if (request.failure()?.errorText !== "net::ERR_ABORTED") missing.push(`${new URL(request.url()).pathname} (${request.failure()?.errorText})`);
  });
  await page.addInitScript(() => {
    new PerformanceObserver((list) => (window.largest = Math.round(list.getEntries().at(-1).startTime))).observe({ type: "largest-contentful-paint", buffered: true });
  });
  const response = await page.goto(url, { waitUntil: "load", timeout: 40_000 });
  // Pages that build themselves in the browser need a moment more. A site that forwards has moved on by then, too.
  const shows = await page.getByText(words).first().waitFor({ state: "visible", timeout: 12_000 }).then(() => true, () => false);
  await page.waitForTimeout(800);
  console.log(JSON.stringify({
    status: response?.status() ?? 0, shows, title: await page.title(), largestMs: await page.evaluate(() => window.largest ?? null),
    kilobytes: Math.round(bytes / 1024), errors, missing: [...new Set(missing)],
  }));
} finally {
  await browser.close();
}
