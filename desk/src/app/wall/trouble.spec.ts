import { computed, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import type { News } from '../../../../engine/src/messages';
import { Desk } from '../core/desk';
import { CutOff, Engine, type WorkerView } from '../core/engine';
import type { EventLine, PageRow } from '../core/types';
import { Trouble } from './trouble';

const page = (slug: string, status: PageRow['status'], drafts = 0, score: number | null = null) => ({ id: slug.length, slug, name: `Wet Cat ${slug}`, status, drafts, score }) as PageRow;
const asking = (number: number, key: string): WorkerView => ({ number, state: 'asking', run: 1, asks: { worker: number, run: 1, to: 'ai', key, state: 'sent' } });

/** A desk and an engine that do what the test says. `log` holds what the stories asked of them. */
function setUp(rows: PageRow[], { plantable = [] as string[], prompt = 3 } = {}) {
  const log: string[] = [];
  const replies: Record<string, unknown> = { plantable, plant: true, kill: true, freeze: true };
  const pages = signal(rows);
  const workers = signal<WorkerView[]>([]);
  const aiPausedUntil = signal<number | null>(null);
  const [onEvent, onNews] = [new Set<(event: EventLine) => void>(), new Set<(news: News) => void>()];
  let restart: () => void = () => undefined;
  const add = <T>(all: Set<T>, one: T) => {
    all.add(one);
    return () => all.delete(one);
  };
  const engine = {
    workers,
    listen: (listener: (news: News) => void) => add(onNews, listener),
    call: vi.fn((name: string, options: { key?: string; ahead?: boolean; during?: string; on?: boolean }) => {
      log.push([name, options.key ?? options.during ?? options.on, options.ahead ? 'ahead' : undefined].filter((one) => one !== undefined).join(' '));
      return Promise.resolve(replies[name]);
    }),
  };
  const desk = {
    pages,
    aiPausedUntil,
    bySlug: computed(() => new Map(pages().map((one) => [one.slug, one]))),
    count: () => ({ fresh: pages().filter((one) => one.status === 'new').length }),
    isWorking: () => pages().some((one) => !['new', 'live', 'held'].includes(one.status)),
    usedPrompt: () => prompt,
    startAll: vi.fn(() => Promise.resolve()),
    writeAgain: vi.fn((one: PageRow) => {
      log.push(`again ${one.slug}`);
      pages.update((all) => all.map((other) => (other.slug === one.slug ? { ...other, status: 'waiting' } : other)));
      return Promise.resolve(one);
    }),
    onEvent: (listener: (event: EventLine) => void) => add(onEvent, listener),
    onRestart: (listener: () => void) => (restart = listener),
  };
  TestBed.configureTestingModule({ providers: [{ provide: Desk, useValue: desk }, { provide: Engine, useValue: engine }] });
  const trouble = TestBed.inject(Trouble);
  return {
    trouble, desk, engine, log, replies, pages, workers, aiPausedUntil, onEvent, onNews,
    restart: () => restart(),
    happens: (slug: string, what: EventLine['what'], why = '') => [...onEvent].forEach((tell) => tell({ page: slug.length, what, who: 'w2', detail: { why } } as EventLine)),
    texts: () => trouble.steps().map((step) => `${step.done ? 'x' : 'o'} ${step.text}`),
  };
}
const wait = (ms = 100) => vi.advanceTimersByTimeAsync(ms);

describe('Trouble', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  describe('a wrong price', () => {
    it('goes into a first draft that a worker is asking for', async () => {
      const { trouble, workers, log, happens, texts, onNews, onEvent } = setUp([page('muar', 'writing'), page('labis', 'writing'), page('kluang', 'live', 1, 100)], { plantable: ['labis/v3/1', 'kluang/v3/2/new'] });
      void trouble.start('price');
      workers.set([asking(1, 'muar/v3/1')]);
      await wait();
      expect(log).toEqual(['plantable']);
      workers.set([asking(1, 'muar/v3/1'), asking(2, 'labis/v3/1')]);
      await wait();
      expect(log).toEqual(['plantable', 'plant labis/v3/1']);
      [...onNews].forEach((tell) => tell({ type: 'outside', outside: { worker: 2, run: 1, to: 'ai', key: 'labis/v3/1', state: 'answered', planted: 'RM 8 became RM 10' } }));
      happens('labis', 'sent-back', 'The page says RM 10.');
      expect(trouble.isOver()).toBe(false);
      happens('labis', 'published');
      expect(texts()).toEqual(['x We changed the AI’s draft for labis: RM 8 became RM 10', 'x Found: The page says RM 10.', 'x The page goes back to the AI with a note', 'x labis is online with the right price']);
      expect(trouble.isOver()).toBe(true);
      expect([onNews.size, onEvent.size]).toEqual([0, 0]);
    });

    it('goes into the second version of an online page when no first draft is left, and is there before anybody asks', async () => {
      const rows = [page('muar', 'live', 1, 100), page('labis', 'live', 2, 100), page('segamat', 'held'), page('kluang', 'live', 1, 90)];
      const { trouble, log } = setUp(rows, { plantable: ['muar/v3/1', 'muar/v3/2', 'labis/v3/2/new', 'segamat/v3/1', 'kluang/v3/2'] });
      void trouble.start('price');
      await wait();
      // Muar would be asked for as "/2/new", because nothing was found in its first draft.
      expect(log).toEqual(['plantable', 'plant kluang/v3/2 ahead', 'again kluang']);
    });

    it('looks again while it waits: a page may be held, or get its draft without us', async () => {
      const { trouble, pages, log, replies, workers } = setUp([page('muar', 'writing'), page('labis', 'checking', 1)], { plantable: ['muar/v3/1', 'labis/v3/2/new'] });
      replies['plant'] = false;
      workers.set([asking(1, 'muar/v3/1')]);
      void trouble.start('price');
      await wait();
      expect(log).toContain('plant muar/v3/1');
      workers.set([]);
      pages.set([page('muar', 'held'), page('labis', 'live', 1, 100)]);
      replies['plant'] = true;
      await wait();
      expect(log.slice(-2)).toEqual(['plant labis/v3/2/new ahead', 'again labis']);
    });

    it('waits for a page that will be online soon', async () => {
      const { trouble, pages, log } = setUp([page('muar', 'drawing', 1, 100)], { plantable: ['muar/v3/2/new'] });
      void trouble.start('price');
      await wait();
      expect(trouble.isOver()).toBe(false);
      pages.set([page('muar', 'live', 1, 100)]);
      await wait();
      expect(log.slice(-1)).toEqual(['again muar']);
    });

    it('ends at once when no draft can have one', async () => {
      const { trouble, texts } = setUp([page('muar', 'live', 1, 100), page('labis', 'waiting')], { plantable: ['muar/v3/1', 'kluang/v3/1'] });
      await trouble.start('price');
      expect(texts()).toEqual(['o Every page for this has had its drafts. Press “Start over” at the top of the wall, and try this once more.']);
      expect(trouble.isOver()).toBe(true);
    });

    it('says why the first instructions are no good for this', async () => {
      const { trouble, texts } = setUp([page('muar', 'waiting')], { plantable: ['muar/v3/1'], prompt: 1 });
      await trouble.start('price');
      expect(texts()).toEqual(['o Nearly every draft of our first try has a mistake already. Choose “The newest” above the wall, start over, and try this again.']);
      expect(trouble.isOver()).toBe(true);
    });

    it('is taken out again when the page can’t be written, and goes to the next one', async () => {
      const { trouble, desk, log } = setUp([page('muar', 'live', 1, 100), page('kluang', 'live', 1, 100)], { plantable: ['muar/v3/2/new', 'kluang/v3/2/new'] });
      desk.writeAgain.mockRejectedValueOnce(new Error('This page changed since you opened it.'));
      void trouble.start('price');
      await wait();
      expect(log).toEqual(['plantable', 'plant muar/v3/2/new ahead', 'unplant muar/v3/2/new', 'plant kluang/v3/2/new ahead', 'again kluang']);
    });

    it('doesn’t claim a right price when the check never found a wrong one', async () => {
      const { trouble, happens, texts } = setUp([page('muar', 'live', 1, 100)], { plantable: ['muar/v3/2/new'] });
      void trouble.start('price');
      await wait();
      happens('muar', 'published');
      expect(texts()).toEqual(['x muar is online, and the check found no wrong price in it']);
      expect(trouble.isOver()).toBe(true);
    });
  });

  it('starts one story for a double click, and another one after it is over', async () => {
    const { trouble, workers, log, happens } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'writing')));
    workers.set([asking(1, 'muar/v3/1')]);
    void trouble.start('kill');
    void trouble.start('kill');
    await wait();
    void trouble.start('kill');
    await wait();
    expect(log).toEqual(['kill muar/v3/1']);
    happens('muar', 'taken-over');
    happens('muar', 'published');
    expect(trouble.isOver()).toBe(true);
    void trouble.start('kill');
    await wait();
    expect(log).toEqual(['kill muar/v3/1', 'kill muar/v3/1']);
  });

  it('says so when the dead worker’s own successor takes the page over', async () => {
    const { trouble, workers, happens, texts } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'writing')));
    // The test's events all come from worker 2.
    workers.set([asking(2, 'muar/v3/1')]);
    void trouble.start('kill');
    await wait();
    expect(texts()[2]).toBe('o The next free worker takes muar over');
    happens('muar', 'taken-over');
    expect(texts()[2]).toBe('x Worker 2 started again and took muar over');
  });

  it.each(['published', 'held'] as const)('says so when nobody was free before the frozen worker woke up, and the page is %s', async (end) => {
    const { trouble, workers, happens, texts, onEvent } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'writing')));
    workers.set([asking(1, 'muar/v3/1')]);
    void trouble.start('freeze');
    await wait();
    happens('muar', end);
    expect(texts()).toEqual(['x Worker 1 froze while it was working on muar', 'x No other worker was free in time. Worker 1 woke up and handed in its work. It counted: the page was still its page']);
    expect([trouble.isOver(), onEvent.size]).toEqual([true, 0]);
  });

  it('has pages written once more when the others only wait for their picture, or got done without it', async () => {
    const { trouble, pages, log } = setUp([...['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'approved', 1)), page('pontian', 'live', 1)]);
    void trouble.start('kill');
    await wait();
    expect(log).toEqual(['again pontian']);
    pages.update((all) => all.map((one) => ({ ...one, status: 'live' })));
    await wait();
    expect(log.slice(1)).toEqual(['again muar', 'again labis', 'again kluang', 'again segamat', 'again pontian']);
  });

  it('starts a story once more that has been stuck for a minute', async () => {
    const { trouble, workers, log } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'writing')));
    workers.set([asking(1, 'muar/v3/1')]);
    void trouble.start('freeze');
    await wait(61_000);
    void trouble.start('freeze');
    await wait();
    expect(log).toEqual(['freeze muar/v3/1', 'freeze muar/v3/1']);
  });

  it('drops a story that still waits when another one is chosen', async () => {
    const { trouble, workers, log, texts, onEvent } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'waiting')), { plantable: ['muar/v3/1'] });
    void trouble.start('kill');
    await wait();
    void trouble.start('price');
    await wait();
    workers.set([asking(1, 'muar/v3/1')]);
    await wait();
    expect(log).toEqual(['plantable', 'plant muar/v3/1']);
    expect(texts()[0]).toBe('o We put a wrong price into the AI’s draft for muar');
    expect(onEvent.size).toBe(1);
    void trouble.start('kill');
    await wait();
    expect(log.slice(2)).toEqual(['unplant muar/v3/1', 'kill muar/v3/1']);
    expect(onEvent.size).toBe(1);
  });

  it('waits for the failures of this outage, and not for a pause that the last one left behind', async () => {
    const { trouble, texts, aiPausedUntil, happens, log } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'waiting')));
    aiPausedUntil.set(Date.now() / 1000 - 60);
    void trouble.start('outage');
    await wait(15_000);
    expect(texts().map((step) => step[0]).join('')).toBe('xooo');
    aiPausedUntil.set(Date.now() / 1000 + 10);
    await wait(12_000);
    expect(texts().map((step) => step[0]).join('')).toBe('xxxo');
    expect(log).toEqual(['outage true', 'outage false']);
    happens('muar', 'written');
    expect(texts().at(-1)).toBe('x The AI is back, and every page that waited goes on. None was lost');
    expect(trouble.isOver()).toBe(true);
  });

  it('switches the AI on again, even when the next story is chosen while it goes off', async () => {
    const { trouble, log, engine, texts } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'waiting')));
    void trouble.start('outage');
    await wait();
    void trouble.start('kill');
    expect(log).toEqual(['outage true', 'outage false']);

    engine.call.mockImplementationOnce(() => {
      log.push('outage true, slowly');
      return new Promise((resolve) => setTimeout(resolve, 500));
    });
    void trouble.start('outage');
    await wait();
    void trouble.start('kill');
    await wait(20_000);
    expect(log.slice(2)).toEqual(['outage true, slowly', 'outage false']);
    expect(texts()).toEqual(['o Waiting for a worker with a page in its hands']);
  });

  it('forgets everything at a restart, and nothing of the next run counts for it', async () => {
    const { trouble, workers, log, happens, engine, restart, onEvent } = setUp(['muar', 'labis', 'kluang', 'segamat'].map((slug) => page(slug, 'writing')));
    workers.set([asking(1, 'muar/v3/1')]);
    void trouble.start('kill');
    await wait();
    restart();
    expect([trouble.kind(), trouble.steps(), trouble.isOver(), onEvent.size]).toEqual([null, [], false, 0]);
    happens('muar', 'published');
    expect(trouble.steps()).toEqual([]);

    // The outage's timer is gone, too, and nobody hears about its last call.
    void trouble.start('outage');
    await wait();
    engine.call.mockImplementation(() => Promise.reject(new CutOff()));
    restart();
    const calls = engine.call.mock.calls.length;
    await wait(30_000);
    expect(engine.call.mock.calls.length).toBe(calls);
    expect(log.at(-1)).toBe('outage true');
    expect(trouble.kind()).toBeNull();
  });

  it('says nothing when a restart cuts it off', async () => {
    const { trouble, desk, restart } = setUp([page('muar', 'live', 1, 100)]);
    let cutOff: (error: Error) => void = () => undefined;
    desk.writeAgain.mockImplementationOnce(() => new Promise((_, reject) => (cutOff = reject)));
    const story = trouble.start('kill');
    await wait();
    restart();
    cutOff(new CutOff());
    await story;
    expect(trouble.kind()).toBeNull();
  });
});
