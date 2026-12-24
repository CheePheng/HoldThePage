import { tell } from './story';
import type { EventLine, PageRow } from './types';

const page = { id: 9, name: 'Wet Cat Muar' } as PageRow;
const event = (what: EventLine['what'], detail: EventLine['detail'] = {}, who: string | null = 'w3'): EventLine => ({ id: 1, page: 9, what, who, ticket: 2, detail, at: 0 });

describe('tell', () => {
  it('says in plain words what happened to a page', () => {
    expect(tell(event('written', { draft: 2 }), page)?.text).toBe('Worker 3 brought in draft 2 for Muar');
    expect(tell(event('refused'), page)).toMatchObject({ text: 'Worker 3 came back too late with Muar. Its work was refused', tone: 'odd' });
    expect(tell(event('taken-over', { from: 'w1' }), page)?.text).toBe('Worker 3 took Muar over from worker 1');
  });

  it('tells a first version from a later one, and from one that was there already', () => {
    expect(tell(event('published', { revision: 1 }), page)?.text).toBe('Muar is online');
    expect(tell(event('published', { revision: 3 }), page)?.text).toBe('Muar is online in its third version');
    expect(tell(event('published', { revision: 1, already_there: true }), page)?.text).toBe('Muar was online already, so nothing was published twice');
  });

  it('leaves out what is only noise', () => {
    expect(tell(event('queued'), page)).toBeNull();
    expect(tell(event('taken', { step: 'writing' }), page)).toBeNull();
  });
});
