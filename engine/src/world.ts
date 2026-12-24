import recordings from "../../recordings/drafts.json";
import { fromBase64, toBase64 } from "./base64";
import type { Outside } from "./messages";
import { plantable, wrongPrice } from "./plants";
import { find, missing, type Recordings } from "./recordings";

type Draft = Parameters<typeof wrongPrice>[0];

export interface Request {
  method: string;
  url: string;
  headers: Record<string, string>;
  body: string;
  base64: boolean;
}
interface Reply {
  status: number;
  headers: Record<string, string>;
  body: string;
}

const photos = import.meta.glob<string>("../../recordings/photos/*.webp", { eager: true, query: "?url", import: "default" });
export const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));
const json = (status: number, body: unknown): Reply => ({ status, headers: { "content-type": "application/json" }, body: JSON.stringify(body) });
const lowerCase = (headers: Record<string, string>) => Object.fromEntries(Object.entries(headers).map(([name, value]) => [name.toLowerCase(), value]));

/** Everything outside the app: the AI service, which plays back recorded answers, and the client's website. */
export class World {
  private readonly answers = recordings as unknown as Recordings;
  readonly plantable = plantable(this.answers);
  /** the requests whose answer gets a wrong price */
  private readonly plants = new Set<string>();
  private readonly pages = new Map<string, { revision: number; html: string }>();
  private readonly files = new Map<string, Uint8Array<ArrayBuffer>>();
  /** While set, the AI service answers nobody. */
  aiIsDown = false;
  /** How many times faster than it was recorded an answer comes back. */
  speed = 5;

  constructor(private readonly published: (slug: string, revision: number, again: boolean) => void) {}

  plant(key: string): boolean {
    if (!this.plantable.includes(key)) return false;
    this.plants.add(key);
    return true;
  }

  unplant(key: string): void {
    this.plants.delete(key);
  }

  website(slug: string) {
    const page = this.pages.get(slug);
    if (page === undefined) return null;
    const used = [...this.files].filter(([address]) => page.html.includes(address));
    return { ...page, files: Object.fromEntries(used) };
  }

  /** What a request is about, before it is answered. */
  static describe(request: Request, worker: number, run: number): Outside {
    const key = lowerCase(request.headers)["x-request-key"];
    return key === undefined
      ? { worker, run, to: "website", key: new URL(request.url).pathname.replace(/^\/press\//, ""), state: "sent" }
      : { worker, run, to: "ai", key, state: "sent" };
  }

  async answer(request: Request, about: Outside): Promise<Reply> {
    if (about.to === "ai") return this.ask(about);
    return about.key.startsWith("photos/") ? this.store(request, about.key) : this.publish(request, about.key);
  }

  private async ask(about: Outside): Promise<Reply> {
    if (this.aiIsDown) {
      await wait(250);
      return json(503, { error: "service unavailable" });
    }
    let kept = find(this.answers, about.key);
    if (kept === undefined) return json(404, missing(about.key));
    await wait(kept.ms / this.speed);
    if (this.aiIsDown) return json(503, { error: "service unavailable" });
    // It stays planted: when the worker dies with this answer, the next one asks the same again.
    if (this.plants.has(about.key)) {
      const changed = wrongPrice(kept.answer as Draft);
      if (changed !== null) {
        about.planted = changed.planted;
        // The desk shows this name beside the draft.
        kept = { ...kept, answer: changed.copy, model: `${kept.model} (price changed by us)` };
      }
    }
    if (kept.answer === undefined) return this.picture(about.key);
    return json(200, {
      model: kept.model,
      choices: [{ message: { role: "assistant", content: typeof kept.answer === "string" ? kept.answer : JSON.stringify(kept.answer) } }],
      usage: { prompt_tokens: kept.tokensIn, completion_tokens: kept.tokensOut },
    });
  }

  private async picture(key: string): Promise<Reply> {
    const address = photos[`../../recordings/photos/${key.replace("/cat/", "-")}.webp`];
    if (address === undefined) return json(404, missing(key));
    const file = await fetch(address);
    if (!file.ok) return json(503, { error: "the picture didn't load" });
    return json(200, { data: [{ b64_json: toBase64(new Uint8Array(await file.arrayBuffer())) }] });
  }

  private async store(request: Request, name: string): Promise<Reply> {
    await wait(60);
    const address = `https://wetcat.test/${name}`;
    this.files.set(address, request.base64 ? fromBase64(request.body) : new TextEncoder().encode(request.body));
    return json(201, { url: address });
  }

  /** Takes a page once per revision: sending the same one again changes nothing, and an older one is refused. */
  private async publish(request: Request, slug: string): Promise<Reply> {
    await wait(120);
    const revision = Number(lowerCase(request.headers)["x-revision"]);
    const now = this.pages.get(slug)?.revision ?? 0;
    if (revision < now) return json(409, { error: "a newer revision is online" });
    const again = revision === now;
    if (!again) this.pages.set(slug, { revision, html: request.body });
    this.published(slug, revision, again);
    return json(again ? 200 : 201, { url: `https://wetcat.test/${slug}`, already: again });
  }
}
