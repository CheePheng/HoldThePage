import { HttpBackend, provideHttpClient } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import type { Calls } from '../../../../engine/src/messages';
import { EngineBackend } from './backend';
import { Desk } from './desk';
import { CutOff, Engine } from './engine';
import type { DeskAnswer, EventLine, PageRow, Status } from './types';

const row = (id: number, status: Status, ticket = 1) => ({ id, slug: `shop-${id}`, name: `Wet Cat ${id}`, status, ticket, drafts: 1 }) as PageRow;
const events = (...ids: number[]) => ids.map((id) => ({ id, page: 1, what: 'written', who: 'w1', ticket: 1, detail: {}, at: 0 }) as EventLine);

/** A desk whose server answers with what the test puts into `news`, the last of them again and again. */
async function setUp(...news: Partial<DeskAnswer>[]) {
  const asked: string[] = [];
  const engine = {
    start: () => Promise.resolve(true),
    stop: vi.fn(),
    pulse: () => 0,
    log: () => undefined,
    call: vi.fn((_: string, { method, url }: Parameters<Calls['request']>[0]) => {
      asked.push(`${method} ${url}`);
      const body = url === '/api/login' ? { token: 'abc', name: 'Tan', role: 'editor' } : !url.startsWith('/api/desk?') ? {} : { startsOver: false, pages: [], events: [], cursor: 0, aiPausedUntil: null, ...(news.length > 1 ? news.shift() : news[0]) };
      return Promise.resolve({ status: 200, headers: { 'content-type': 'application/json' }, body: JSON.stringify(body), ms: 1 });
    }),
  };
  TestBed.configureTestingModule({ providers: [{ provide: Engine, useValue: engine }, provideHttpClient(), { provide: HttpBackend, useClass: EngineBackend }] });
  const desk = TestBed.inject(Desk);
  const heard: number[] = [];
  desk.onEvent((event) => heard.push(event.id));
  await desk.open();
  return { desk, engine, asked, heard, ids: () => desk.events().map((event) => event.id) };
}

describe('Desk', () => {
  // The desk asks for news again and again: not in a test.
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  it('takes every event once, also when the server sends the last ones again', async () => {
    const { desk, heard, ids } = await setUp({ events: events(1, 2), cursor: 2 }, { events: events(1, 2, 3), cursor: 3 });
    await desk.refresh();
    expect(ids()).toEqual([3, 2, 1]);
    expect(heard).toEqual([1, 2, 3]);
  });

  it('takes an event that was saved late, with a lower number than the last one', async () => {
    const { desk, heard, ids, asked } = await setUp({ events: events(1, 2, 4), cursor: 4 }, { events: events(2, 3, 4), cursor: 4 });
    await desk.refresh();
    expect(heard).toEqual([1, 2, 4, 3]);
    expect(ids()).toEqual([4, 3, 2, 1]);
    await desk.refresh();
    expect(heard).toEqual([1, 2, 4, 3]);
    expect(asked.at(-1)).toBe('GET /api/desk?since=4');
  });

  it('takes the events of two refreshes at the same time once', async () => {
    const { desk, ids } = await setUp({ events: events(1), cursor: 1 }, { events: events(2, 3), cursor: 3 });
    await Promise.all([desk.refresh(), desk.refresh()]);
    expect(ids()).toEqual([3, 2, 1]);
  });

  it('adds the pages that changed, and shows only those of an answer that starts over', async () => {
    const { desk } = await setUp(
      { startsOver: true, pages: [row(1, 'waiting'), row(2, 'waiting')] },
      { pages: [row(2, 'writing'), row(501, 'writing')] },
      { startsOver: true, pages: [row(1, 'live'), row(2, 'held')] },
    );
    const board = () => desk.pages().map(({ id, status }) => `${id} ${status}`);
    await desk.refresh();
    expect(board()).toEqual(['1 waiting', '2 writing', '501 writing']);
    // So much changed that page 501 isn't in the answer, and nobody knows how it is by now.
    await desk.refresh();
    expect(board()).toEqual(['1 live', '2 held']);
  });

  it('counts like the server, which may have more pages than it sends', async () => {
    const { desk } = await setUp({ startsOver: true, pages: [row(1, 'live'), row(2, 'writing')], counts: { live: 300_000, held: 2, writing: 3, drawing: 1, waiting: 20, written: 5, new: 7 } });
    expect(desk.count()).toEqual({ fresh: 7, live: 300_000, held: 2, inWork: 4, waiting: 25 });
  });

  it('forgets the events it knows when the server goes back to an older copy of its database', async () => {
    const { desk, heard, ids } = await setUp({ events: events(1, 2, 3), cursor: 3 }, { startsOver: true, events: events(1), cursor: 1 }, { events: events(2), cursor: 2 });
    await desk.refresh();
    expect(ids()).toEqual([1]);
    await desk.refresh();
    expect(ids()).toEqual([2, 1]);
    expect(heard).toEqual([1, 2, 3, 1, 2]);
  });

  it('begins from the first event again after a restart', async () => {
    const { desk, ids, asked } = await setUp({ events: events(1, 2), cursor: 2 }, { events: events(1), cursor: 1 });
    await desk.restart();
    expect(ids()).toEqual([1]);
    expect(asked.at(-1)).toBe('GET /api/desk?since=0');
  });

  it('stops the clock for good when the run is over', async () => {
    const { desk } = await setUp({ pages: [row(1, 'new')] }, { pages: [row(1, 'writing')] }, { pages: [row(1, 'live')] }, { pages: [row(1, 'waiting')] }, { pages: [row(1, 'live')] });
    await desk.startAll();
    expect(desk.finishedAt()).toBeNull();
    vi.advanceTimersByTime(50_000);
    await desk.refresh();
    const over = desk.finishedAt();
    expect(over).toBe(desk.startedAt()! + 50_000);
    vi.advanceTimersByTime(300_000);
    await desk.writeAgain(desk.page(1)!);
    expect(desk.isWorking()).toBe(true);
    expect(desk.finishedAt()).toBe(over);
    await desk.refresh();
    expect(desk.finishedAt()).toBe(over);
  });

  it('still finishes a run in which somebody decided about a page', async () => {
    const { desk } = await setUp({ pages: [row(1, 'new'), row(2, 'new')] }, { pages: [row(1, 'live'), row(2, 'writing')] }, { pages: [row(1, 'waiting')] }, { pages: [row(1, 'live'), row(2, 'live')] });
    await desk.startAll();
    await desk.writeAgain(desk.page(1)!);
    expect(desk.finishedAt()).toBeNull();
    await desk.refresh();
    expect(desk.finishedAt()).not.toBeNull();
  });

  it('doesn’t leave anybody waiting who started the pages just before a restart', async () => {
    const { desk, engine, asked } = await setUp({ pages: [row(1, 'new')] });
    let stop: (error: Error) => void = () => undefined;
    engine.call.mockImplementationOnce(() => new Promise((_, reject) => (stop = reject)));
    engine.stop.mockImplementation(() => stop(new CutOff()));
    const starting = desk.startAll();
    await desk.restart();
    await starting;
    expect(desk.startedAt()).toBeNull();
    // Only what the new PHP was asked: nothing on behalf of the old one.
    expect(asked.slice(-2)).toEqual(['POST /api/login', 'GET /api/desk?since=0']);
    expect(asked).toHaveLength(4);
  });

  it('tells about a restart while the old PHP is still there', async () => {
    const { desk, engine } = await setUp({});
    const order: string[] = [];
    engine.stop.mockImplementation(() => order.push('stop'));
    desk.onRestart(() => order.push('told'));
    await desk.restart();
    expect(order).toEqual(['told', 'stop']);
  });
});
