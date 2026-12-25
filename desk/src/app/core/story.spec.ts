import { tell } from './story';
import type { EventLine, PageRow } from './types';

const page = { id: 9, slug: 'muar', name: 'Wet Cat Muar' } as PageRow;
const event = (what: EventLine['what'], detail: EventLine['detail'] = {}, who: string | null = 'w3'): EventLine => ({ id: 1, page: 9, what, who, ticket: 2, detail, at: 0 });

describe('tell', () => {
  it('says in plain words what happened to a page', () => {
    expect(tell(event('written', { draft: 2 }), page)?.text).toBe('Worker 3 brought in draft 2 for Muar');
    expect(tell(event('refused'), page)).toMatchObject({ text: 'Worker 3 came back too late with Muar. Its work was refused', tone: 'odd' });
    expect(tell(event('taken-over', { from: 'w1' }), page)?.text).toBe('Worker 3 took Muar over from worker 1');
  });

  it('doesn’t let a worker take a page over from itself: a new process has the name of the dead one', () => {
    expect(tell(event('taken-over', { from: 'w3' }), page)?.text).toBe('Worker 3 started again and took Muar over');
  });

  it('tells a first version from a later one, and from one that was there already', () => {
    expect(tell(event('published', { revision: 1 }), page)?.text).toBe('Muar is online');
    expect(tell(event('published', { revision: 3 }), page)?.text).toBe('Muar is online in its third version');
    expect(tell(event('published', { revision: 1, already_there: true }), page)?.text).toBe('Muar was online already, so nothing was published twice');
  });

  it('says so when the wrong price is one that we put in', () => {
    const planted = new Map([['muar/v3/1', 'RM 8 became RM 10'], ['muar-baru/v3/1', 'RM 7 became RM 9']]);
    const back = (why: string) => tell(event('sent-back', { why }), page, planted)?.text;
    expect(back('The page says RM 10 for 12 kg. The fact sheet says RM 8.')).toBe('Muar goes back to the AI: The page says RM 10 for 12 kg. The fact sheet says RM 8 (we changed that price)');
    expect(tell(event('held', { why: 'The page says RM 10 for 12 kg.' }), page, planted)?.text).toBe('Muar is held: The page says RM 10 for 12 kg (we changed that price)');
    for (const why of ['The page says RM 10.50 for 12 kg.', 'The page says RM 9 for 12 kg.', 'This shop has no parking.']) expect(back(why)).not.toContain('we changed');
  });

  it('leaves out what is only noise', () => {
    expect(tell(event('queued'), page)).toBeNull();
    expect(tell(event('taken', { step: 'writing' }), page)).toBeNull();
  });
});
