import { computed, Injectable, signal } from '@angular/core';
import type { Calls, EngineFacts, FromEngine, News, Outside, WorkerState } from '../../../../engine/src/messages';

export type Loading = Extract<News, { type: 'progress' }>['step'];

export interface WorkerView {
  number: number;
  state: WorkerState;
  /** how many processes have had this place */
  run: number;
  /** what it asked for last, while it waits for the answer */
  asks: Outside | null;
}

export interface RequestLine {
  id: number;
  method: string;
  url: string;
  status: number;
  ms: number;
  queries: number | null;
}

/** What a call gets when "Start over" threw its PHP away. Nobody has to hear about that. */
export class CutOff extends Error {}

/** For a catch: every other error still counts. */
export const ignoreCutOff = (error: unknown): undefined => {
  if (!(error instanceof CutOff)) throw error;
};

/** On a phone two workers are enough: every one of them is a whole PHP. */
const WORKERS = matchMedia('(max-width: 700px), (pointer: coarse)').matches ? 2 : 4;
/** Their places on the wall, from before PHP is up: nothing has to move when they arrive. */
const PLACES: WorkerView[] = Array.from({ length: WORKERS }, (_, index) => ({ number: index + 1, state: 'starting', run: 1, asks: null }));
/** How many times faster than recorded the AI's answers come back. */
export const SPEED = 6;

/** Starts PHP in a Web Worker beside the page, and passes messages between the two. */
@Injectable({ providedIn: 'root' })
export class Engine {
  readonly state = signal<'loading' | 'ready' | 'failed'>('loading');
  readonly step = signal<Loading>('php');
  readonly problem = signal('');
  readonly facts = signal<EngineFacts | null>(null);
  readonly workers = signal(PLACES);
  readonly output = signal<string[]>([]);
  readonly requests = signal<RequestLine[]>([]);
  /** The prices that we changed ourselves, by the request they came back with. Every screen that shows one says so. */
  readonly planted = signal<ReadonlyMap<string, string>>(new Map());
  /** Goes up with everything that happens in there, so the page knows when it is worth asking for news. */
  readonly pulse = signal(0);
  readonly isBusy = computed(() => this.workers().some((worker) => worker.state !== 'idle' && worker.state !== 'dead'));

  private worker?: Worker;
  private last = 0;
  private readonly open = new Map<number, { resolve: (value: never) => void; reject: (error: Error) => void }>();
  private readonly listeners = new Set<(news: News) => void>();
  /** Laravel prints a line in pieces: what each worker has said of its next one so far. */
  private readonly unfinished = new Map<number, string>();

  async start(): Promise<boolean> {
    try {
      this.worker = new Worker('/engine/engine.js', { type: 'module' });
      this.worker.onmessage = ({ data }: MessageEvent<FromEngine>) => this.hear(data);
      this.worker.onerror = (event) => this.fail(event.message || 'The engine could not be loaded.');
      this.facts.set(await this.call('start', { workers: WORKERS, speed: SPEED }));
      this.state.set('ready');
      return true;
    } catch (error) {
      if (!(error instanceof CutOff)) this.fail(error instanceof Error ? error.message : String(error));
      return false;
    }
  }

  /** Throws PHP, the workers and the database away. Whoever still waits for an answer gets a CutOff. */
  stop(): void {
    this.worker?.terminate();
    for (const call of this.open.values()) call.reject(new CutOff());
    this.open.clear();
    this.workers.set(PLACES);
    this.output.set([]);
    this.unfinished.clear();
    this.requests.set([]);
    this.planted.set(new Map());
    this.facts.set(null);
    this.step.set('php');
    this.state.set('loading');
  }

  call<Name extends keyof Calls>(call: Name, options: Parameters<Calls[Name]>[0]): Promise<ReturnType<Calls[Name]>> {
    return new Promise((resolve, reject) => {
      const id = ++this.last;
      this.open.set(id, { resolve, reject });
      this.worker?.postMessage({ id, call, options });
    });
  }

  /** Calls back for every piece of news, until the returned function is called. */
  listen(listener: (news: News) => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  log(line: Omit<RequestLine, 'id'>): void {
    this.requests.update((lines) => [{ id: ++this.last, ...line }, ...lines].slice(0, 40));
  }

  private hear(message: FromEngine): void {
    if ('news' in message) {
      this.take(message.news);
      for (const listener of this.listeners) listener(message.news);
      return;
    }
    const call = this.open.get(message.id);
    this.open.delete(message.id);
    if ('error' in message) call?.reject(new Error(message.error));
    else call?.resolve(message.value as never);
  }

  private take(news: News): void {
    if (news.type === 'outside' && news.outside.planted !== undefined) this.planted.set(new Map(this.planted()).set(news.outside.key, news.outside.planted));
    switch (news.type) {
      case 'progress':
        this.step.set(news.step);
        break;
      case 'worker':
        this.workers.update((all) => {
          const others = all.filter((one) => one.number !== news.worker);
          const asks = news.state === 'idle' || news.state === 'starting' ? null : (all.find((one) => one.number === news.worker)?.asks ?? null);
          return [...others, { number: news.worker, state: news.state, run: news.run, asks }].sort((a, b) => a.number - b.number);
        });
        break;
      case 'outside':
        this.workers.update((all) =>
          all.map((one) => (one.number === news.outside.worker && one.run === news.outside.run ? { ...one, asks: news.outside.state === 'sent' ? news.outside : null } : one)));
        break;
      case 'output':
        this.print(news.worker, news.text);
        break;
      default:
    }
    if (news.type !== 'output') this.pulse.update((count) => count + 1);
  }

  private print(worker: number, text: string): void {
    const lines = ((this.unfinished.get(worker) ?? '') + text).split('\n');
    this.unfinished.set(worker, lines.pop() ?? '');
    const whole = lines.filter((line) => line.trim() !== '').map((line) => `worker ${worker} ${line.trimEnd()}`);
    if (whole.length > 0) this.output.update((all) => [...all, ...whole].slice(-60));
  }

  private fail(why: string): void {
    this.problem.set(why);
    this.state.set('failed');
  }
}
