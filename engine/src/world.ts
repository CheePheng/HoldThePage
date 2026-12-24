import recordings from "../../recordings/drafts.json";
import type { Outside } from "./messages";
import { wrongPrice } from "./plants";

interface Recording {
  model: string;
  ms: number;
  tokensIn: number;
  tokensOut: number;
  answer: unknown;
}
interface Request {
  method: string;
  url: string;
  headers: Record<string, string>;
  body: string;
}
interface Reply {
  status: number;
  headers: Record<string, string>;
  body: string;
}

export const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));
const json = (status: number, body: unknown, headers: Record<string, string> = {}): Reply => ({
  status,
  headers: { "content-type": "application/json", ...headers },
  body: JSON.stringify(body),
});

/** Everything outside the app: the AI service, which plays back recorded answers, and the client's website. */
export class World {
  private readonly answers = recordings as unknown as Record<string, Recording>;
  private readonly plants = new Set<string>();
  private readonly pages = new Map<string, { revision: number; html: string }>();
  /** While set, the AI service answers nobody. */
  aiIsDown = false;
  /** How many times faster than it was recorded an answer comes back. */
  speed = 4;

  constructor(private readonly published: (slug: string, revision: number, again: boolean) => void) {}

  plant(slug: string): void {
    this.plants.add(slug);
  }

  website(slug: string) {
    return this.pages.get(slug) ?? null;
  }

  /** What a request is about, before it is answered. */
  static describe(request: Request, worker: number): Outside {
    const headers = lowerCase(request.headers);
    const key = headers["x-request-key"];
    return key === undefined
      ? { worker, to: "website", key: new URL(request.url).pathname.split("/").at(-1) ?? "", state: "sent" }
      : { worker, to: "ai", key, state: "sent" };
  }

  async answer(request: Request, about: Outside): Promise<Reply> {
    return about.to === "ai" ? this.ask(about) : this.publish(request, about.key);
  }

  private async ask(about: Outside): Promise<Reply> {
    if (this.aiIsDown) {
      await wait(250);
      return json(503, { error: "service unavailable" });
    }
    const [slug = "", version = "", draft = ""] = about.key.split("/");
    let kept = this.answers[about.key];
    if (kept !== undefined && draft === "1" && this.plants.delete(slug)) {
      const changed = wrongPrice(kept.answer as Parameters<typeof wrongPrice>[0]);
      if (changed !== null) {
        about.planted = changed.planted;
        kept = { ...kept, answer: changed.copy };
      }
    }
    // More drafts than were recorded: the first one again, which is the AI's answer to the same facts.
    kept ??= this.answers[`${slug}/${version}/again`] ?? this.answers[`${slug}/${version}/1`];
    if (kept === undefined) return json(404, { error: `nothing recorded for ${about.key}` });
    await wait(kept.ms / this.speed);
    if (this.aiIsDown) return json(503, { error: "service unavailable" });
    return json(200, {
      model: kept.model,
      choices: [{ message: { role: "assistant", content: typeof kept.answer === "string" ? kept.answer : JSON.stringify(kept.answer) } }],
      usage: { prompt_tokens: kept.tokensIn, completion_tokens: kept.tokensOut },
    });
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

const lowerCase = (headers: Record<string, string>) => Object.fromEntries(Object.entries(headers).map(([name, value]) => [name.toLowerCase(), value]));
