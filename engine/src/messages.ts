/** What the page and the engine say to each other. The dashboard has a copy of these types only, none of the code. */

export type WorkerState = "starting" | "idle" | "busy" | "asking" | "publishing" | "frozen" | "dead";

export interface Outside {
  worker: number;
  /** which process in this worker's place: a killed one's answer may arrive when its successor is at work */
  run: number;
  to: "ai" | "website";
  /** "muar/v3/2": the shop, the version of the instructions and which draft. "muar/cat/1" is a picture */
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
  body: string | Uint8Array<ArrayBuffer>;
  ms: number;
}

/** Things the page can ask for. Each is answered once. */
export interface Calls {
  start(options: { workers: number; speed: number }): EngineFacts;
  request(options: { method: string; url: string; headers: Record<string, string>; body?: string }): Answer;
  /**
   * Ends a worker's process in the middle of what it is doing. With `during` (the key of a request) it only happens while
   * the worker waits for that answer. False when it didn't happen.
   */
  kill(options: { worker: number; during?: string }): boolean;
  /** Holds a worker's next answer back for longer than its job may take. `during` works as above. */
  freeze(options: { worker: number; during?: string }): boolean;
  /** The AI service stops answering, or starts again. */
  outage(options: { on: boolean }): void;
  /** The keys of all drafts that can get a wrong price: the AI's real correction was recorded, too. */
  plantable(options: Record<string, never>): string[];
  /**
   * Puts a wrong price into the draft that a worker is waiting for, or with `ahead` into one that nobody has asked for yet.
   * False when it came already, or isn't one of the plantable ones.
   */
  plant(options: { key: string; ahead?: boolean }): boolean;
  /** Takes the wrong price out again, for whoever asks from now on. */
  unplant(options: { key: string }): void;
  /** What the client's website shows right now, with the files it uses by their address. */
  website(options: { slug: string }): { revision: number; html: string; files: Record<string, Uint8Array<ArrayBuffer>> } | null;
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
