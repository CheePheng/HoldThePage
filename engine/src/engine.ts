/** Runs in a Web Worker: a PHP web server and its queue workers, all inside the visitor's browser tab. */
import facts from "../../.cache/pack/facts.json";
import { Crew } from "./crew";
import type { Calls, FromEngine, FromPage, News } from "./messages";
import { Php } from "./php";
import { World } from "./world";

const send = (message: FromEngine) => postMessage(message);
const tell = (news: News) => send({ news });

let php: Php;
let crew: Crew;
const world = new World((slug, revision, again) => tell({ type: "online", slug, revision, again }));

const calls: { [Name in keyof Calls]: (options: Parameters<Calls[Name]>[0]) => ReturnType<Calls[Name]> | Promise<ReturnType<Calls[Name]>> } = {
  async start({ workers, speed }) {
    world.speed = speed;
    const began = performance.now();
    tell({ type: "progress", step: "php" });
    // Both downloads at the same time.
    const files = Php.unpack();
    files.catch(() => undefined);
    php = await Php.load();
    const loaded = performance.now();
    tell({ type: "progress", step: "files" });
    php.write(await files);
    const written = performance.now();
    tell({ type: "progress", step: "app" });
    const up = await php.request("GET", "/up", {});
    if (up.httpStatusCode !== 200) throw new Error(`The app didn't start: ${(up.errors || up.text).slice(0, 500)}`);
    const first = performance.now();
    tell({ type: "progress", step: "workers" });
    crew = new Crew(php, world, tell);
    await Promise.all(Array.from({ length: workers }, (_, index) => crew.hire(index + 1)));
    // On a server the scheduler does this every ten seconds.
    setInterval(() => {
      if (crew.isWorking) void php.artisan("pages:rescue");
    }, 6000);
    return {
      php: up.headers["x-powered-by"]?.[0]?.replace("PHP/", "") ?? "",
      laravel: facts.laravel,
      files: facts.files,
      took: { php: Math.round(loaded - began), files: Math.round(written - loaded), first: Math.round(first - written) },
      workers,
    };
  },
  async request({ method, url, headers, body }) {
    const began = performance.now();
    const answer = await php.request(method, url, headers, body);
    if (method !== "GET") crew.wakeAll();
    if (answer.httpStatusCode >= 500) console.error(answer.errors || answer.text);
    return {
      status: answer.httpStatusCode,
      headers: Object.fromEntries(Object.entries(answer.headers).map(([name, values]) => [name, values.join(", ")])),
      body: answer.headers["content-type"]?.[0]?.startsWith("image/") ? new Uint8Array(answer.bytes) : answer.text,
      ms: Math.round(performance.now() - began),
    };
  },
  kill: ({ worker, during }) => crew.kill(worker, during),
  freeze: ({ worker, during }) => crew.freeze(worker, during),
  outage({ on }) {
    world.aiIsDown = on;
  },
  plantable: () => world.plantable,
  plant: ({ key, ahead = false }) => (ahead || crew.isAsking(key)) && world.plant(key),
  unplant: ({ key }) => world.unplant(key),
  website: ({ slug }) => world.website(slug),
};

addEventListener("message", async ({ data }: MessageEvent<FromPage>) => {
  try {
    // The type of the options follows from the name of the call.
    const call = calls[data.call] as (options: unknown) => unknown;
    send({ id: data.id, value: await call(data.options) });
  } catch (error) {
    send({ id: data.id, error: error instanceof Error ? error.message : String(error) });
  }
});
