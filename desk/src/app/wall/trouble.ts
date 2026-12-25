import { inject, Injectable, signal } from '@angular/core';
import type { News } from '../../../../engine/src/messages';
import { Desk, FIRST } from '../core/desk';
import { Engine, ignoreCutOff } from '../core/engine';
import { short, worker as workerName } from '../core/story';
import type { EventLine, PageRow, Status } from '../core/types';

export type Kind = 'kill' | 'freeze' | 'outage' | 'price';
/** A page in one of these still needs a text from the AI. One that only waits for its picture may be done in a moment. */
const NEEDS_TEXT: Status[] = ['waiting', 'writing'];
export interface Step {
  text: string;
  done: boolean;
}
const WAITING = 'Waiting for a worker with a page in its hands';
const pause = () => new Promise((resolve) => setTimeout(resolve, 60));

/** Things that go wrong in real life, made to go wrong now. It only starts them: every step is ticked off by what the desk reports. */
@Injectable({ providedIn: 'root' })
export class Trouble {
  private readonly engine = inject(Engine);
  private readonly desk = inject(Desk);

  readonly kind = signal<Kind | null>(null);
  readonly steps = signal<Step[]>([]);
  readonly isOver = signal(false);
  /** Goes up with every story and every restart. A story with an older number is off the screen, and stops where it is. */
  private newest = 0;
  private began = 0;
  private stop: () => void = () => undefined;

  constructor() {
    this.desk.onRestart(() => this.reset());
  }

  async start(kind: Kind): Promise<void> {
    // The second click of a double click. After a minute the story is stuck, and a click starts it once more.
    if (this.kind() === kind && !this.isOver() && Date.now() - this.began < 60_000) return;
    this.reset();
    const story = this.newest;
    this.began = Date.now();
    this.kind.set(kind);
    this.show(WAITING);
    try {
      if (this.desk.count().fresh > 0) await this.desk.startAll();
      if (story !== this.newest) return;
      if (kind === 'price') return await this.price(story);
      await this.haveWork(story);
      if (story !== this.newest) return;
      return await (kind === 'outage' ? this.outage() : this.attack(kind, story));
    } catch (error) {
      ignoreCutOff(error);
    }
  }

  private reset(): void {
    this.newest++;
    this.stop();
    this.kind.set(null);
    this.steps.set([]);
    this.isOver.set(false);
  }

  /** Nearly everything done already? Then some pages are written once more. */
  private async haveWork(story: number): Promise<void> {
    const pages = this.desk.pages();
    if (pages.filter((page) => NEEDS_TEXT.includes(page.status)).length >= 4) return;
    for (const page of pages.filter((one) => one.status === 'live').slice(0, 8)) {
      // Refused when the page went back a moment ago. That is work, too.
      await this.desk.writeAgain(page).catch(() => undefined);
      if (story !== this.newest) return;
    }
  }

  private async attack(kind: 'kill' | 'freeze', story: number): Promise<void> {
    // A message to the workers takes a moment, and by then this one may be done with the page. Then it's another one's turn.
    let victim = this.victim();
    while (victim === undefined || !(await this.engine.call(kind, { worker: victim.worker, during: victim.key }))) {
      await pause();
      // The last pages may be done before a worker is caught with one.
      if (story === this.newest && !this.desk.isWorking()) await this.haveWork(story);
      if (story !== this.newest) return;
      victim = this.victim();
    }
    if (story !== this.newest) return;
    const { worker, page } = victim;
    const [who, name] = [`Worker ${worker}`, short(page)];
    this.show(
      kind === 'kill' ? `${who} died while it was working on ${name}` : `${who} froze while it was working on ${name}`,
      'The queue gives a worker 8 seconds. After that, the page is free again',
      `The next free worker takes ${name} over`,
      ...(kind === 'freeze' ? [`${who} wakes up and hands in its work, too late`] : []),
      `${name} is online`,
    );
    this.tick(0);

    this.watch((event) => {
      if (event.page !== page.id) return;
      if (event.what === 'taken-over') {
        this.tick(1);
        this.tick(2, `${workerName(event.who)}${event.who === `w${worker}` ? ' started again and' : ''} took ${name} over`);
      }
      if (event.what === 'refused') this.tick(3, `${who} woke up and handed in its work. It was refused: the page is no longer its page`);
      const last = this.steps().length - 1;
      // The queue gives the page away after 8 seconds, but the sleeper wakes up after 11. On a slow phone nobody may be free in between.
      if (kind === 'freeze' && !this.steps()[1]?.done && (event.what === 'published' || event.what === 'held')) {
        this.end(`No other worker was free in time. ${who} woke up and handed in its work. It counted: the page was still its page`, true);
        return;
      }
      if (event.what === 'published') this.tick(last, kind === 'kill' ? `${name} is online. Nothing was lost` : `${name} went online once, not twice`);
      if (event.what === 'held') this.tick(last, `${name} got as far as its check. It is held because of what it says, not because of the worker`);
    });
  }

  private async outage(): Promise<void> {
    this.show('The AI service is down', 'After three failures in a row, no worker asks that AI any more', 'Every few seconds one of them tries again', 'The AI is back, and the work goes on');
    this.tick(0);
    let pausedSince: number | null = null;
    let isBack = false;
    const timer = setInterval(() => {
      // The last outage may have left a pause behind that is long over.
      if (pausedSince === null && (this.desk.aiPausedUntil() ?? 0) * 1000 > Date.now()) {
        pausedSince = Date.now();
        this.tick(1);
      }
      const pausedFor = pausedSince === null ? 0 : Date.now() - pausedSince;
      if (pausedFor > 9000) this.tick(2);
      if (pausedFor > 11_000 && !isBack) {
        isBack = true;
        void this.engine.call('outage', { on: false }).catch(ignoreCutOff);
      }
    }, 300);
    this.watch(
      (event) => {
        if (isBack && (event.what === 'written' || event.what === 'drawn')) this.tick(3, 'The AI is back, and every page that waited goes on. None was lost');
      },
      () => {
        clearInterval(timer);
        void this.engine.call('outage', { on: false }).catch(ignoreCutOff);
      },
    );
    // Last, so that whoever ends this story also switches the AI on again.
    await this.engine.call('outage', { on: true });
  }

  /** Only some drafts can get a wrong price: those where the AI's real answer to it was recorded, too. */
  private async price(story: number): Promise<void> {
    const plantable = new Set(await this.engine.call('plantable', {}));
    const version = this.desk.usedPrompt();
    const has = (page: PageRow, draft: string) => plantable.has(`${page.slug}/v${version}/${draft}`);
    // What Laravel asks for next: "new" when nothing was found in the first draft (WriteDraft.php).
    const second = (page: PageRow) => (page.score === 100 ? '2/new' : '2');
    while (story === this.newest) {
      const pages = this.desk.pages().filter((page) => page.status !== 'held');
      // The first draft of a page, while a worker waits for it. When there are none left, the second one of a page that is online.
      const isFirst = pages.some((page) => page.drafts === 0 && has(page, '1'));
      const online = pages.find((page) => page.status === 'live' && page.drafts === 1 && has(page, second(page)));
      const next = isFirst
        ? this.victim((key) => key.endsWith('/1') && plantable.has(key))
        : online && { page: online, key: `${online.slug}/v${version}/${second(online)}` };
      const isOnItsWay = pages.some((page) => page.status !== 'live' && page.drafts < 2 && (has(page, '2') || has(page, '2/new')));
      if (next !== undefined) {
        if (await this.plant(story, next.page, next.key, !isFirst)) return;
        plantable.delete(next.key);
      } else if (!isFirst && !isOnItsWay) {
        this.end(version === FIRST
          ? 'Nearly every draft of our first try has a mistake already. Choose “The newest” above the wall, start over, and try this again.'
          : 'Every page for this has had its drafts. Press “Start over” at the top of the wall, and try this once more.');
        return;
      }
      await pause();
    }
  }

  /** Puts a wrong price into a draft and shows what becomes of it. False when that came too late, and another page has to do. */
  private async plant(story: number, page: PageRow, key: string, ahead = false): Promise<boolean> {
    const name = short(page);
    const quiet = this.engine.listen((news: News) => {
      const planted = news.type === 'outside' && news.outside.key === key ? news.outside.planted : undefined;
      if (planted !== undefined) this.tick(0, `We changed the AI’s draft for ${name}: ${planted}`);
    });
    // Before the price is there, so that whoever ends this story also takes it out again.
    this.watch((event) => {
      if (event.page !== page.id) return;
      if (event.what === 'sent-back') {
        this.tick(1, `Found: ${event.detail.why}`);
        this.tick(2);
      }
      if (event.what === 'published' && !this.steps()[1]?.done) this.end(`${name} is online, and the check found no wrong price in it`, true);
      else if (event.what === 'published') this.tick(3);
      if (event.what === 'held') this.tick(3, `${name} is held for you: the AI still has a mistake in it`);
    }, () => {
      quiet();
      void this.engine.call('unplant', { key }).catch(ignoreCutOff);
    });
    const isThere = await this.engine.call('plant', { key, ahead });
    if (story !== this.newest) return true;
    if (isThere) {
      this.show(`We put a wrong price into the AI’s draft for ${name}`, 'The check compares it with the fact sheet', 'The page goes back to the AI with a note', `${name} is online with the right price`);
      const isAsked = !ahead || (await this.desk.writeAgain(page).then(() => true, () => false));
      if (isAsked || story !== this.newest) return true;
    }
    this.stop();
    this.show(WAITING);
    return false;
  }

  private watch(listener: (event: EventLine) => void, alsoStop: () => void = () => undefined): void {
    this.stop();
    const quiet = this.desk.onEvent(listener);
    this.stop = () => {
      this.stop = () => undefined;
      quiet();
      alsoStop();
    };
  }

  /** A worker that waits for the AI: it is in the middle of a page. */
  private victim(fits: (key: string) => boolean = () => true): { worker: number; page: PageRow; key: string } | undefined {
    for (const one of this.engine.workers()) {
      const key = one.state === 'asking' ? one.asks?.key : undefined;
      const page = key === undefined ? undefined : this.desk.bySlug().get(key.split('/')[0] ?? '');
      if (key !== undefined && fits(key) && page !== undefined) return { worker: one.number, page, key };
    }
    return undefined;
  }

  private show(...texts: string[]): void {
    this.steps.set(texts.map((text) => ({ text, done: false })));
  }

  private tick(index: number, text?: string): void {
    this.steps.update((steps) => steps.map((step, at) => (at === index ? { text: text ?? step.text, done: true } : step)));
    if (this.steps().every((step) => step.done)) this.finish();
  }

  /** Nothing more will come: this is the last step, and those that didn't happen go. */
  private end(text: string, done = false): void {
    this.steps.update((steps) => [...steps.filter((step) => step.done), { text, done }]);
    this.finish();
  }

  private finish(): void {
    this.isOver.set(true);
    this.stop();
  }
}
