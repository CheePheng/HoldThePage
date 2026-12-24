/** What the page and the engine say to each other. The dashboard has a copy of these types only, none of the code. */

export type WorkerState = "starting" | "idle" | "busy" | "asking" | "publishing" | "frozen" | "dead";

export interface Outside {
  worker: number;
  to: "ai" | "website";
  /** "muar/v3/1": the shop, the version of the instructions and which draft */
  key: string;
  state: "sent" | "answered" | "failed" | "never";
  ms?: number;
  planted?: string;
}

export interface EngineFacts {
  php: string;
  laravel: string;
  files: number;
  /** milliseconds */
  took: { php: number; files: number; first: number };
  workers: number;
}

export interface Answer {
  status: number;
  headers: Record<string, string>;
  body: string;
  ms: number;
}

/** Things the page can ask for. Each is answered once. */
export interface Calls {
  start(options: { workers: number; speed: number }): EngineFacts;
  request(options: { method: string; url: string; headers: Record<string, string>; body?: string }): Answer;
  /** Ends a worker's process in the middle of what it is doing. False when it is dead already. */
  kill(options: { worker: number }): boolean;
  /** Holds a worker's next answer back for longer than its job may take. */
  freeze(options: { worker: number }): boolean;
  /** The AI service stops answering, or starts again. */
  outage(options: { on: boolean }): void;
  /** Puts a wrong price into the next draft of a shop that isn't written yet. */
  plant(options: { slug: string }): void;
  /** What the client's website shows right now. */
  website(options: { slug: string }): { revision: number; html: string } | null;
}

/** Things the engine tells without being asked. */
export type News =
  | { type: "progress"; step: "php" | "files" | "app" | "workers" }
  | { type: "worker"; worker: number; state: WorkerState; run: number }
  | { type: "outside"; outside: Outside }
  | { type: "output"; worker: number; text: string }
  | { type: "online"; slug: string; revision: number; again: boolean };

export type FromPage = { [Name in keyof Calls]: { id: number; call: Name; options: Parameters<Calls[Name]>[0] } }[keyof Calls];
export type FromEngine = { id: number; value: unknown } | { id: number; error: string } | { news: News };
