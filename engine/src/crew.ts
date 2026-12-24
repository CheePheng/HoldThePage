import type { PHP } from "@php-wasm/universal";
import type { News, WorkerState } from "./messages";
import type { Php } from "./php";
import { type Request, wait, World } from "./world";

type Message = { type: "idle"; seconds: number } | ({ type: "http" } & Request);

/** Longer than the queue lets a job take (QUEUE_RETRY_AFTER in scripts/pack.mjs), so a frozen worker is always overtaken. */
const FROZEN = 11_000;

interface Member {
  readonly worker: number;
  /** goes up each time a new process takes this place */
  readonly run: number;
  readonly php: PHP;
  alive: boolean;
  /** its PHP is running now, so it is its turn */
  running: boolean;
  freezeNext: boolean;
  state: WorkerState;
  /** the request it waits for right now */
  asks: string | null;
  wake?: () => void;
}

/** Runs the queue workers: real `php artisan queue:work` processes, and a new one whenever one ends. */
export class Crew {
  private readonly members = new Map<number, Member>();
  private lastWork = 0;

  constructor(
    private readonly php: Php,
    private readonly world: World,
    private readonly tell: (news: News) => void,
  ) {}

  async hire(worker: number, run = 1): Promise<void> {
    this.tell({ type: "worker", worker, state: "starting", run });
    const php = await this.php.worker();
    const member: Member = { worker, run, php, alive: true, running: false, freezeNext: false, state: "starting", asks: null };
    this.members.set(worker, member);
    php.onMessage((message) => this.hear(member, JSON.parse(message)));
    void this.work(member);
  }

  private async work(member: Member): Promise<void> {
    const { php, worker, run } = member;
    await this.resume(member);
    try {
      const output = await php.cli(["php", "/app/artisan", "queue:work", "--queue=publishing,drawing,checking,rewriting,writing", "--sleep=1", "--rest=0.001", "--memory=110"], {
        env: { WORKER_NAME: `w${worker}`, NO_COLOR: "1", COLUMNS: "90" },
      });
      await Promise.all([this.listen(member, output.stdout), this.listen(member, output.stderr), output.exitCode]);
    } catch (error) {
      if (member.alive) this.tell({ type: "output", worker, text: String(error).slice(0, 300) });
    }
    this.pause(member);
    php.exit();
    // Ended by itself (Laravel ends a worker that uses much memory): the next one takes its place.
    if (member.alive) await this.hire(worker, run + 1);
  }

  private async resume(member: Member): Promise<void> {
    await this.php.turn.take("worker");
    member.running = true;
  }

  private pause(member: Member): void {
    if (!member.running) return;
    member.running = false;
    this.php.turn.give();
  }

  private async listen(member: Member, stream: ReadableStream<Uint8Array>): Promise<void> {
    for await (const text of stream.pipeThrough(new TextDecoderStream() as unknown as TransformStream<Uint8Array, string>) as unknown as AsyncIterable<string>) {
      if (member.alive) this.tell({ type: "output", worker: member.worker, text });
    }
  }

  /**
   * A worker says something and stands still until it gets an answer. "die" ends its process on the spot (PageAround.php).
   * Never answering would do that too, but a browser keeps a program that waits, with all of its 120 MB.
   */
  private async hear(member: Member, message: Message): Promise<string> {
    this.pause(member);
    const answer = member.alive ? await this.reply(member, message) : "";
    if (member.alive) await this.resume(member);
    if (member.alive) return answer;
    // It was killed while it was working, or while it waited for the answer or for its turn.
    if (!member.running) await this.resume(member);
    return "die";
  }

  private async reply(member: Member, message: Message): Promise<string> {
    if (message.type === "idle" && message.seconds < 0.01) {
      // Between two jobs (--rest): lets the browser do what else is waiting, or a row of quick jobs would block everything.
      await wait(0);
      return "go on";
    }
    if (message.type === "idle") {
      this.is(member, "idle");
      // Look for work often while there is some, and hardly ever when all is done.
      const seconds = Date.now() - this.lastWork < 12_000 ? message.seconds * 0.4 : 20;
      await Promise.race([wait(seconds * 1000), new Promise<void>((resolve) => (member.wake = resolve))]);
      this.is(member, "busy");
      return "awake";
    }

    this.lastWork = Date.now();
    const about = World.describe(message, member.worker, member.run);
    this.is(member, about.to === "ai" ? "asking" : "publishing");
    this.tell({ type: "outside", outside: { ...about } });
    const started = performance.now();
    member.asks = about.key;
    const reply = await this.world.answer(message, about);
    member.asks = null;
    if (member.alive && member.freezeNext) {
      member.freezeNext = false;
      this.is(member, "frozen");
      await wait(FROZEN);
    }
    if (!member.alive) {
      this.tell({ type: "outside", outside: { ...about, state: "never" } });
      return "";
    }
    this.lastWork = Date.now();
    this.is(member, "busy");
    this.tell({ type: "outside", outside: { ...about, state: reply.status < 400 ? "answered" : "failed", ms: Math.round(performance.now() - started) } });
    return JSON.stringify(reply);
  }

  private is(member: Member, state: WorkerState): void {
    if (member.state === state || !member.alive) return;
    member.state = state;
    // Between two questions a worker is busy for milliseconds: not worth a message.
    if (state !== "busy") this.tell({ type: "worker", worker: member.worker, state, run: member.run });
  }

  /** There is new work: nobody has to sleep on. */
  wakeAll(): void {
    this.lastWork = Date.now();
    for (const member of this.members.values()) member.wake?.();
  }

  get isWorking(): boolean {
    return Date.now() - this.lastWork < 12_000;
  }

  isAsking(key: string): boolean {
    return [...this.members.values()].some((member) => member.alive && member.asks === key);
  }

  /** The member in this place, unless it is dead or has moved on to something else than `during`. */
  private find(worker: number, during?: string): Member | null {
    const member = this.members.get(worker);
    return member?.alive && (during === undefined || member.asks === during) ? member : null;
  }

  kill(worker: number, during?: string): boolean {
    const member = this.find(worker, during);
    if (member === null) return false;
    member.alive = false;
    member.wake?.();
    this.tell({ type: "worker", worker, state: "dead", run: member.run });
    // On a server a supervisor notices and starts a new process. So does this one.
    setTimeout(() => void this.hire(worker, member.run + 1), 3000);
    return true;
  }

  freeze(worker: number, during?: string): boolean {
    const member = this.find(worker, during);
    if (member === null) return false;
    member.freezeNext = true;
    return true;
  }
}
