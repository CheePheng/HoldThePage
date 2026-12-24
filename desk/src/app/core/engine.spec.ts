import { TestBed } from '@angular/core/testing';
import type { FromEngine, News } from '../../../../engine/src/messages';
import { CutOff, Engine } from './engine';

/** Stands in for the Web Worker with PHP in it. */
class FakeWorker {
  static newest: FakeWorker;
  onmessage?: (event: { data: FromEngine }) => void;
  onerror?: (event: { message: string }) => void;
  postMessage = vi.fn();
  terminate = vi.fn();
  constructor() {
    FakeWorker.newest = this;
  }
}
const say = (news: News) => FakeWorker.newest.onmessage?.({ data: { news } });

describe('Engine', () => {
  beforeEach(() => vi.stubGlobal('Worker', FakeWorker));
  afterEach(() => vi.unstubAllGlobals());

  it('lets go of everybody who still waits when PHP is thrown away', async () => {
    const engine = TestBed.inject(Engine);
    const asked = engine.call('website', { slug: 'muar' });
    engine.stop();
    await expect(asked).rejects.toBeInstanceOf(CutOff);
  });

  it('doesn’t take a restart for a PHP that can’t start', async () => {
    const engine = TestBed.inject(Engine);
    const first = engine.start();
    engine.stop();
    void engine.start();
    expect(await first).toBe(false);
    expect(engine.state()).toBe('loading');
  });

  it('has a place for every worker before PHP is up, and after a restart', () => {
    const engine = TestBed.inject(Engine);
    const places = () => engine.workers().map((one) => `${one.number} ${one.state}`);
    expect(places()).toEqual(['1 starting', '2 starting', '3 starting', '4 starting']);
    void engine.start();
    say({ type: 'worker', worker: 2, state: 'idle', run: 1 });
    expect(places()).toEqual(['1 starting', '2 idle', '3 starting', '4 starting']);
    engine.stop();
    expect(places()).toEqual(['1 starting', '2 starting', '3 starting', '4 starting']);
  });

  it('knows which prices we changed ourselves, until a restart', () => {
    const engine = TestBed.inject(Engine);
    void engine.start();
    say({ type: 'outside', outside: { worker: 1, run: 1, to: 'ai', key: 'labis/v3/1', state: 'answered' } });
    say({ type: 'outside', outside: { worker: 2, run: 1, to: 'ai', key: 'muar/v3/1', state: 'answered', planted: 'RM 8 became RM 10' } });
    expect([...engine.planted()]).toEqual([['muar/v3/1', 'RM 8 became RM 10']]);
    engine.stop();
    expect([...engine.planted()]).toEqual([]);
  });

  it('doesn’t mix a killed worker up with its successor when its answer arrives late', () => {
    const engine = TestBed.inject(Engine);
    void engine.start();
    say({ type: 'worker', worker: 1, state: 'dead', run: 1 });
    say({ type: 'worker', worker: 1, state: 'starting', run: 2 });
    say({ type: 'worker', worker: 1, state: 'asking', run: 2 });
    say({ type: 'outside', outside: { worker: 1, run: 2, to: 'ai', key: 'skudai/v3/1', state: 'sent' } });
    say({ type: 'outside', outside: { worker: 1, run: 1, to: 'ai', key: 'muar/v3/1', state: 'never' } });
    expect(engine.workers()[0]?.asks?.key).toBe('skudai/v3/1');
  });
});
