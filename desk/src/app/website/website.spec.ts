import { CutOff } from '../core/engine';
import { row, said, setUp, show } from '../testing';
import { Website } from './website';

describe('Website', () => {
  const files = new Set<string>();
  beforeEach(() => {
    let last = 0;
    files.clear();
    URL.createObjectURL = () => {
      const address = `blob:${++last}`;
      files.add(address);
      return address;
    };
    URL.revokeObjectURL = (address) => void files.delete(address);
  });

  it('sends a visitor to the wall as long as nothing has started', async () => {
    await setUp([row(1, 'new'), row(2, 'new')]);
    const { element } = await show(Website);
    expect([...(element.querySelector('.nothing')?.children ?? [])].map(said)).toEqual([
      'No page is online yet', 'Start the AI on the wall, and the first pages appear here after a few seconds.', 'Back to the wall',
    ]);
  });

  it('only asks for patience while the first pages are being written', async () => {
    await setUp([row(1, 'writing'), row(2, 'waiting')]);
    const { element } = await show(Website);
    expect(said(element.querySelector('.nothing p'))).toBe('The AI is at work. The first pages appear here after a few seconds.');
  });

  it('promises nothing when PHP didn’t start', async () => {
    const { desk, engine } = await setUp([]);
    desk.isOpen.set(false);
    engine.state.set('failed');
    const { element } = await show(Website);
    expect(said(element.querySelector('.nothing'))).toBe('No page is online yet');
  });

  it('puts the shop into the title of the tab', async () => {
    await setUp([row(1, 'live'), row(2, 'live')]);
    await show(Website, { slug: 'shop-2' });
    expect(document.title).toBe('Shop 2 | Hold the Page');
  });

  it('is quiet when “Start over” cuts its question off', async () => {
    const { engine } = await setUp([row(1, 'live')]);
    engine.call = () => Promise.reject(new CutOff());
    const { element } = await show(Website);
    expect(element.querySelector('iframe')).toBeNull();
  });

  it('gives its files back when it is left', async () => {
    await setUp([row(1, 'live')]);
    const { element, fixture } = await show(Website);
    expect(element.querySelector('iframe')).not.toBeNull();
    expect(files.size).toBe(2);
    fixture.destroy();
    expect(files.size).toBe(0);
  });
});
