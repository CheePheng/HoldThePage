import { inject, Injectable, signal } from '@angular/core';
import type { News, Outside } from '../../../../engine/src/messages';
import { Desk } from '../core/desk';
import { Engine } from '../core/engine';
import { short, worker as workerName } from '../core/story';
import type { EventLine, PageRow, Status } from '../core/types';

export type Kind = 'kill' | 'freeze' | 'outage' | 'price';
/** A page in one of these still needs the AI. */
const BEFORE_THE_PRESS: Status[] = ['waiting', 'writing', 'written', 'checking', 'approved', 'drawing'];
export interface Step {
  text: string;
  done: boolean;
}

/** Things that go wrong in real life, made to go wrong now. It only starts them: every step is ticked off by what the desk reports. */
@Injectable({ providedIn: 'root' })
export class Trouble {
  private readonly engine = inject(Engine);
  private readonly desk = inject(Desk);

  readonly kind = signal<Kind | null>(null);
  readonly steps = signal<Step[]>([]);
  readonly isOver = signal(false);
  private stop: () => void = () => undefined;

  async start(kind: Kind): Promise<void> {
    this.stop();
    this.kind.set(kind);
    this.isOver.set(false);
    this.show('Waiting for a worker with a page in its hands');
    if (this.desk.count().fresh > 0) await this.desk.startAll();
    if (this.kind() !== kind) return;
    if (kind === 'price') return this.price();
    await this.haveWork();
    if (this.kind() !== kind) return;
    return kind === 'outage' ? this.outage() : this.attack(kind);
  }

  /** Nearly everything done already? Then some pages are written once more. */
  private async haveWork(): Promise<void> {
    const pages = this.desk.pages();
    if (pages.filter((page) => BEFORE_THE_PRESS.includes(page.status)).length >= 4) return;
    for (const page of pages.filter((one) => one.status === 'live').slice(0, 8)) await this.desk.writeAgain(page);
  }

  private async attack(kind: 'kill' | 'freeze'): Promise<void> {
    // A message to the workers takes a moment, and by then this one may be done with the page. Then it's another one's turn.
    let { worker, page, key } = await this.victim();
    while (!(await this.engine.call(kind, { worker, during: key }))) ({ worker, page, key } = await this.victim());
    const [who, name] = [`Worker ${worker}`, short(page)];
    this.show(
      kind === 'kill' ? `${who} died while it was working on ${name}` : `${who} froze while it was working on ${name}`,
      'The queue gives a worker 8 seconds. After that, the page is free again',
      `Another worker takes ${name} over`,
      ...(kind === 'freeze' ? [`${who} wakes up and hands in its work, too late`] : []),
      `${name} is online`,
    );
    this.tick(0);

    this.watch((event) => {
      if (event.page !== page.id) return;
      if (event.what === 'taken-over') {
        this.tick(1);
        this.tick(2, `${workerName(event.who)} took ${name} over`);
      }
      if (event.what === 'refused') this.tick(3, `${who} woke up and handed in its work. It was refused: the page is no longer its page`);
      const last = this.steps().length - 1;
      if (event.what === 'published') this.tick(last, kind === 'kill' ? `${name} is online. Nothing was lost` : `${name} went online once, not twice`);
      if (event.what === 'held') this.tick(last, `${name} got as far as its check. It is held because of what it says, not because of the worker`);
    });
  }

  private async outage(): Promise<void> {
    this.show('The AI service is down', 'After three failed requests, all workers stop asking', 'Every few seconds one of them tries again', 'The AI is back, and the work goes on');
    this.tick(0);
    await this.engine.call('outage', { on: true });
    let pausedSince: number | null = null;
    let isBack = false;
    const timer = setInterval(() => {
      if (pausedSince === null && this.desk.aiPausedUntil() !== null) {
        pausedSince = Date.now();
        this.tick(1);
      }
      const pausedFor = pausedSince === null ? 0 : Date.now() - pausedSince;
      if (pausedFor > 9000) this.tick(2);
      if (pausedFor > 11_000 && !isBack) {
        isBack = true;
        void this.engine.call('outage', { on: false });
      }
    }, 300);
    this.watch(
      (event) => {
        if (isBack && (event.what === 'written' || event.what === 'drawn')) this.tick(3, 'The AI is back, and every page that waited goes on. None was lost');
      },
      () => {
        clearInterval(timer);
        void this.engine.call('outage', { on: false });
      },
    );
  }

  private async price(): Promise<void> {
    const pages = this.desk.pages();
    if (!pages.some((one) => one.drafts === 0 && one.status !== 'held')) {
      const again = pages.find((one) => one.status === 'live' && one.drafts === 1);
      if (again === undefined) {
        this.show('Every page has had its drafts. Press “Start over” at the top of the wall, and try this once more');
        return;
      }
      await this.desk.writeAgain(again);
    }
    // A page whose first draft, or another version of it, is on its way.
    const tried = new Set<string>();
    const isNew = (key: string) => /\/v\d+\/(1|2\/new)$/.test(key) && !tried.has(key);
    let { page, key } = await this.victim(isNew);
    while (!(await this.engine.call('plant', { key }))) {
      tried.add(key);
      ({ page, key } = await this.victim(isNew));
    }
    const name = short(page);
    this.show(`We put a wrong price into the AI’s draft for ${name}`, 'The check compares it with the fact sheet', 'The page goes back to the AI with a note', `${name} is online with the right price`);
    const quiet = this.engine.listen((news: News) => {
      const planted = news.type === 'outside' && news.outside.key === key ? (news.outside as Outside).planted : undefined;
      if (planted !== undefined) this.tick(0, `We changed the AI’s draft for ${name}: ${planted}`);
    });
    this.watch((event) => {
      if (event.page !== page.id) return;
      if (event.what === 'sent-back') {
        this.tick(1, `Found: ${event.detail.why}`);
        this.tick(2);
      }
      if (event.what === 'published') this.tick(3);
      if (event.what === 'held') this.tick(3, `${name} is held for you: the AI still has a mistake in it`);
    }, quiet);
  }

  private watch(listener: (event: EventLine) => void, alsoStop: () => void = () => undefined): void {
    const quiet = this.desk.onEvent(listener);
    this.stop = () => {
      quiet();
      alsoStop();
    };
  }

  /** A worker that waits for the AI: it is in the middle of a page. */
  private victim(fits: (key: string) => boolean = () => true): Promise<{ worker: number; page: PageRow; key: string }> {
    return new Promise((resolve) => {
      const look = () => {
        for (const one of this.engine.workers()) {
          const key = one.state === 'asking' ? one.asks?.key : undefined;
          const page = key === undefined ? undefined : this.desk.bySlug().get(key.split('/')[0] ?? '');
          if (key !== undefined && fits(key) && page !== undefined) return resolve({ worker: one.number, page, key });
        }
        setTimeout(look, 60);
      };
      look();
    });
  }

  private show(...texts: string[]): void {
    this.steps.set(texts.map((text) => ({ text, done: false })));
  }

  private tick(index: number, text?: string): void {
    this.steps.update((steps) => steps.map((step, at) => (at === index ? { text: text ?? step.text, done: true } : step)));
    if (this.steps().every((step) => step.done)) {
      this.isOver.set(true);
      this.stop();
      this.stop = () => undefined;
    }
  }
}
