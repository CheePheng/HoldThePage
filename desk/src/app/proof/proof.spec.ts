import { TestBed } from '@angular/core/testing';
import { Session } from '../core/session';
import type { EventLine, Finding, Version, WholePage } from '../core/types';
import { row, said, setUp, show } from '../testing';
import { Proof, whyHeld } from './proof';

const draft = (number: number, more: Partial<Version> = {}): Version => ({
  number, by: 'Gemma 4 26B', byAi: true, score: 100, tookMs: 2000, tokens: 900, findings: [],
  copy: { title: 'Wet Cat Muar', description: 'A laundry', headline: 'Bring the blankets', intro: 'Two washers.', sections: [], questions: [] }, ...more,
});
const praise: Finding = { id: 1, check: 'promises', level: 'remark', field: 'intro', at: 0, length: 3, said: 'Two', shouldBe: null, message: '“Two” is praise, not a fact.' };
const event = (what: EventLine['what'], detail: EventLine['detail'] = {}): EventLine => ({ id: 1, page: 1, what, who: 'w3', ticket: 2, detail, at: 0 });
const whole = (more: Partial<WholePage>): WholePage => ({
  ...row(1, 'held'), prompt: { version: 3, label: '' }, facts: {}, gaps: [], mail: null, versions: [draft(1)], photos: [], publications: [], events: [], ...more,
});

describe('whyHeld', () => {
  it('tells how many points a page has and needs', () => {
    const events = [event('held', { score: 39, mistakes: 0, why: 'Reads poorly (39 of 100)' })];
    expect(whyHeld(whole({ events }))).toBe('Held: the marks below cost too many points. The page has 39 of 100 and needs 75.');
  });

  it('tells a mistake of the AI from one that a person left in', () => {
    const events = [event('held', { score: 10, mistakes: 3, why: 'The page says RM 99. And 2 more.' })];
    expect(whyHeld(whole({ events }))).toBe('Held: the AI still has a mistake in it.');
    expect(whyHeld(whole({ events, versions: [draft(1), draft(2, { by: 'Tan', byAi: false })] }))).toBe('Held: there is still a mistake in it.');
  });

  it('repeats every other reason, also when the last draft had a mistake', () => {
    const events = [event('sent-back', { score: 70, mistakes: 1, why: 'The page says RM 99.' }), event('held', { why: '4 workers stopped' })];
    expect(whyHeld(whole({ events, why: '4 workers stopped in the middle of this page' }))).toBe('Held: 4 workers stopped in the middle of this page.');
    expect(whyHeld(whole({ events, why: 'The AI refused the request (error 404)' }))).toBe('Held: the AI refused the request (error 404).');
  });
});

/** The screen of page 1, with these answers of the server. */
async function open(page: WholePage, id = 1) {
  const { engine, desk } = await setUp([page]);
  engine.whole.set(1, page);
  const call = vi.spyOn(engine, 'call');
  const { element, fixture } = await show(Proof, { id });
  const button = (text: string) => [...element.querySelectorAll('button')].find((one) => said(one) === text)!;
  const press = async (text: string) => {
    button(text).focus();
    button(text).click();
    await fixture.whenStable();
  };
  /** The board hears that the page has moved on. */
  const moveOn = async (ticket: number) => {
    engine.pages = [row(1, 'held', { ticket })];
    await desk.refresh();
    await fixture.whenStable();
  };
  const type = (selector: string, words: string) => {
    const field = element.querySelector<HTMLInputElement>(selector)!;
    field.value = words;
    field.dispatchEvent(new Event('input'));
  };
  /** The ticket that the last decision named. */
  const sent = () => call.mock.calls.flatMap(([, options]) => ('body' in options && typeof options.body === 'string' ? [(JSON.parse(options.body) as { ticket: number }).ticket] : [])).at(-1);
  return { engine, element, fixture, button, press, moveOn, type, sent, text: () => said(element) };
}

describe('Proof', () => {
  it('offers a way out of a page that is held without a draft', async () => {
    const { text, button } = await open(whole({ versions: [], why: 'The AI never answered', events: [event('held', { why: 'The AI never answered' })] }));
    expect(text()).toContain('Held: the AI never answered.');
    expect(text()).not.toContain('The AI is writing the first draft');
    expect(button('Ask the AI for another draft').disabled).toBe(false);
  });

  it('says why a page is held beside its newest draft only', async () => {
    const versions = [draft(1, { score: 20, findings: [praise] }), draft(2, { score: 39, findings: [praise] })];
    const { text, press } = await open(whole({ versions, events: [event('held', { score: 39, mistakes: 0 })] }));
    expect(text()).toContain('The page has 39 of 100 and needs 75.');
    await press('Draft 1 20 of 100 points');
    expect(text()).not.toContain('needs 75');
  });

  it.each([
    ['nearby', ['Nearby']],
    ['cat', ['Shop cat', 'Anything else']],
    ['denied', ['Services', 'Parking', 'Wi-Fi', 'Payment']],
    ['extras', ['Services', 'Parking', 'Wi-Fi', 'Payment']],
  ])('lights up what the check “%s” looks at', async (check, lines) => {
    const facts = { Shop: '', Nearby: '', Services: '', Parking: '', 'Wi-Fi': '', Payment: '', 'Shop cat': '', 'Anything else': '' };
    const { element } = await open(whole({ facts, versions: [draft(1, { findings: [{ ...praise, check, level: 'mistake' }] })] }));
    expect([...element.querySelectorAll('.facts .on dt')].map(said)).toEqual(lines);
  });

  it('admits that it plays a recording again, and claims no time for it', async () => {
    const { text, press } = await open(whole({ versions: [draft(1), draft(2, { by: 'Gemma 4 26B (played again)' })] }));
    expect(text()).toContain('The same recording again: no other draft was recorded for this shop.');
    expect(text()).not.toContain('seconds');
    expect(text()).not.toContain('(played again)');
    await press('Draft 1 100 of 100 points');
    expect(text()).toContain('by Gemma 4 26B, in 12 seconds');
    expect(text()).not.toContain('The same recording again');
  });

  it('says in the history which wrong price is ours', async () => {
    const back = { id: 1, page: 1, what: 'sent-back', who: 'w1', ticket: 2, detail: { why: 'The page says RM 10 for 12 kg.' }, at: 0 } as const;
    const { engine, element, fixture } = await open(whole({ events: [back] }));
    const history = () => said(element.querySelector('.history'));
    expect(history()).not.toContain('we changed that price');
    engine.planted.set(new Map([['shop-1/v3/1', 'RM 8 became RM 10']]));
    await fixture.whenStable();
    expect(history()).toContain('The page says RM 10 for 12 kg (we changed that price)');
  });

  it('says so when there is no such page', async () => {
    const { element, text } = await open(whole({}), 999);
    expect(said(element.querySelector('h1'))).toBe('There is no such page');
    expect(text()).toContain('Back to the wall');
  });

  it('puts the shop into the title of the tab', async () => {
    await open(whole({}));
    expect(document.title).toBe('Shop 1 | Hold the Page');
  });

  it('moves the focus into the editor, and back to the button', async () => {
    const { element, button, press } = await open(whole({}));
    await press('Edit the text');
    expect(document.activeElement).toBe(element.querySelector('app-edit input'));
    await press('Cancel');
    expect(document.activeElement).toBe(button('Edit the text'));
  });

  it('goes on from the name of the shop after a decision', async () => {
    const { engine, element, press } = await open(whole({}));
    engine.pages = [row(1, 'waiting')];
    await press('Ask the AI for another draft');
    expect(document.activeElement).toBe(element.querySelector('h1'));
    expect(said(element.querySelector('[role=status]'))).toBe('Waiting for the AI');
  });

  it('goes on from there, too, when somebody else was faster and the button is gone', async () => {
    const { engine, element, press, text } = await open(whole({}));
    engine.pages = [row(1, 'waiting')];
    engine.refuses = 'another-draft';
    await press('Ask the AI for another draft');
    expect(text()).not.toContain('Ask the AI for another draft');
    expect(document.activeElement).toBe(element.querySelector('h1'));
  });

  const wrong: Finding = { ...praise, check: 'prices', level: 'mistake', shouldBe: 'RM 8' };
  it.each([
    ['Put the right value in', whole({ versions: [draft(1, { findings: [wrong] })] })],
    ['Ask the AI for another draft', whole({})],
    ['Let it through', whole({})],
    ['Ask the AI for another draft', whole({ versions: [], why: 'The AI never answered', events: [event('held', { why: 'The AI never answered' })] })],
    ['Save it, and let the AI write', whole({ versions: [], gaps: [{ fact: 'phone', line: 'Phone', question: 'What is the number?', why: 'It is missing.' }] })],
  ])('“%s” is about the page on the screen, not about a newer one that is still on its way', async (what, page) => {
    const { fixture, press, moveOn, type, sent, element } = await open(page);
    TestBed.inject(Session).person.set({ token: '', name: 'Tan', role: 'editor' });
    await fixture.whenStable();
    await moveOn(3);
    if (element.querySelector('#reason, #fact') !== null) type('#reason, #fact', '07-555 0101');
    await press(what);
    expect(sent()).toBe(1);
  });

  it('shows the newest state after a refusal, also when it couldn’t be loaded before', async () => {
    const { engine, press, moveOn, text } = await open(whole({}));
    engine.whole.set(1, whole({ ticket: 3, versions: [draft(1), draft(2)] }));
    engine.refuses = '/api/pages/1';
    await moveOn(3);
    expect(text()).not.toContain('Draft 2');
    engine.refuses = 'another-draft';
    await press('Ask the AI for another draft');
    expect(text()).toContain('Draft 2');
  });

  describe('while somebody edits', () => {
    const title = 'app-edit input';

    it('leaves the typed text alone when the page changes, and saves it for the page that was opened', async () => {
      const { engine, element, press, moveOn, type, sent, button } = await open(whole({}));
      await press('Edit the text');
      type(title, 'Wet Cat Muar, by the river');
      engine.whole.set(1, whole({ ticket: 3, versions: [draft(1), draft(2)] }));
      await moveOn(3);
      expect(element.querySelector<HTMLInputElement>(title)?.value).toBe('Wet Cat Muar, by the river');
      expect(button('Draft 1 100 of 100 points').disabled).toBe(true);
      await press('Save and check it again');
      expect(sent()).toBe(1);
    });

    it('doesn’t throw the typed text away when the server turns it down', async () => {
      const { engine, element, press, type, button } = await open(whole({}));
      await press('Edit the text');
      type(title, 'Wet Cat Muar, by the river');
      engine.refuses = '/copy';
      await press('Save and check it again');
      expect(element.querySelector<HTMLInputElement>(title)?.value).toBe('Wet Cat Muar, by the river');
      expect([...element.querySelectorAll('[role=alert]')].map(said)).toEqual(['A price looks like 8 or 8.50.']);
      expect(element.querySelector('app-edit [role=alert]')).not.toBeNull();
      expect(document.activeElement).toBe(button('Save and check it again'));
      engine.refuses = 'nothing';
      engine.pages = [row(1, 'written', { ticket: 2 })];
      await press('Save and check it again');
      expect(element.querySelector('app-edit')).toBeNull();
      expect(document.activeElement).toBe(element.querySelector('h1'));
    });
  });

  it('stays quiet when a refusal comes after the visitor has left', async () => {
    const { fixture } = await open(whole({}));
    fixture.destroy();
    await expect(fixture.componentInstance['decide'](Promise.reject(new Error('Too late')))).resolves.toBeUndefined();
  });
});
