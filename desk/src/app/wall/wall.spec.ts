import { TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import type { PageRow, Status } from '../core/types';
import { row, said, setUp, show } from '../testing';
import { Wall } from './wall';

/** 48 pages: so many of each, and the rest online. */
function pages(...some: [Status, number][]): PageRow[] {
  const statuses = some.flatMap(([status, count]) => Array.from({ length: count }, () => status));
  return Array.from({ length: 48 }, (_, index) => row(index + 1, statuses[index] ?? 'live'));
}

async function open(rows: PageRow[]) {
  const { engine, desk } = await setUp(rows);
  const { element, fixture } = await show(Wall);
  const button = (text: RegExp) => [...element.querySelectorAll('button')].find((one) => text.test(said(one) ?? ''));
  const cards = () => [...element.querySelectorAll<HTMLElement>('a.decision')];
  return { engine, desk, element, fixture, button, cards, state: () => said(element.querySelector('.rest')), main: () => element.querySelector<HTMLButtonElement>('button.main')! };
}

describe('Wall', () => {
  beforeEach(() => (Element.prototype.scrollIntoView = () => undefined));

  it('starts by itself for the picture on the portfolio’s card (?thumb), and only then', async () => {
    const { engine } = await setUp(pages(['new', 48]));
    const call = vi.spyOn(engine, 'call');
    const started = () => call.mock.calls.filter(([, options]) => (options as { url?: string }).url === '/api/desk/start').length;
    await show(Wall);
    expect(started()).toBe(0);
    await show(Wall, { thumb: '' });
    expect(started()).toBe(1);
  });

  it('promises a phone, which has only two workers, a longer wait', async () => {
    const { engine, element, fixture } = await open(pages(['new', 48]));
    const promise = () => said(element.querySelector('.go > .soft span:last-child'));
    expect(promise()).toMatch(/^Takes about a minute\. /);
    engine.workers.update((all) => all.slice(0, 2));
    await fixture.whenStable();
    expect(promise()).toMatch(/^Takes about a minute and a half\. /);
  });

  it('tells a screen reader when the run is over, and not before', async () => {
    const { engine, desk, element, fixture } = await open(pages(['held', 2], ['writing', 1]));
    const status = () => said(element.querySelector('[role=status]'));
    expect(status()).toBe('');
    engine.pages = pages(['held', 2]);
    await desk.refresh();
    await fixture.whenStable();
    expect(status()).toBe('The AI is finished: 46 pages are online, 2 are held.');
  });

  it('says what is left to do when the AI is finished', async () => {
    const { state, main } = await open(pages(['held', 2]));
    expect(state()).toBe('The AI is finished. 2 pages wait for you');
    expect(said(main())).toBe('Finished: 46 online, 2 held');
    expect(main().disabled).toBe(true);
  });

  it('counts a single page like a person would', async () => {
    const { state } = await open(pages(['held', 1]));
    expect(state()).toBe('The AI is finished. 1 page waits for you');
  });

  it('only says that all is done when all 48 are online', async () => {
    const { state, main } = await open(pages());
    expect(state()).toBe('All pages are done');
    expect(said(main())).toBe('All 48 pages are online');
  });

  it('names the held pages while others are still being written', async () => {
    const { state, main } = await open(pages(['held', 2], ['writing', 3], ['waiting', 10]));
    expect(state()).toBe('3 being worked on, 10 waiting 2 held for you');
    expect(said(main())).toBe('The pages are being written');
  });

  it('leads to the decisions, and leaves the address alone', async () => {
    const { button, element } = await open(pages(['held', 2]));
    const address = TestBed.inject(Router).url;
    button(/wait for you/)!.click();
    expect(said(document.activeElement)).toMatch(/^Needs your decision/);
    expect(element.contains(document.activeElement)).toBe(true);
    expect(TestBed.inject(Router).url).toBe(address);
  });

  it('shows four cards first, and goes on with the fifth', async () => {
    const { button, cards, fixture } = await open(pages(['held', 30]));
    expect(cards()).toHaveLength(4);
    button(/^Show all 30$/)!.click();
    await fixture.whenStable();
    expect(cards()).toHaveLength(30);
    expect(document.activeElement).toBe(cards()[4]);
    expect(button(/^Show all/)).toBeUndefined();
  });

  it('goes on showing all cards while more pages are held', async () => {
    const { engine, desk, button, cards, fixture } = await open(pages(['held', 5], ['writing', 3]));
    button(/^Show all 5$/)!.click();
    await fixture.whenStable();
    const fifth = cards()[4];
    engine.pages = pages(['held', 6], ['writing', 2]);
    await desk.refresh();
    await fixture.whenStable();
    expect(cards()).toHaveLength(6);
    expect(document.activeElement).toBe(fifth);
  });

  it('needs no button for four cards', async () => {
    const { button, cards } = await open(pages(['held', 4]));
    expect(cards()).toHaveLength(4);
    expect(button(/^Show all/)).toBeUndefined();
  });

  it('keeps the focus on the wall when the main button is switched off', async () => {
    const { main } = await open(pages(['new', 48]));
    main().focus();
    main().click();
    expect(document.activeElement?.getAttribute('aria-label')).toBe('The wall with all pages');
  });

  it('keeps it there when “Start over” goes away', async () => {
    const { button } = await open(pages(['held', 2]));
    button(/^Start over$/)!.focus();
    button(/^Start over$/)!.click();
    expect(document.activeElement?.getAttribute('aria-label')).toBe('The wall with all pages');
  });

  it('can be started again when the start didn’t arrive', async () => {
    const { engine, main, fixture } = await open(pages(['new', 48]));
    engine.refuses = '/start';
    main().click();
    await fixture.whenStable();
    expect(said(main())).toBe('Write all 48 pages');
    expect(main().disabled).toBe(false);
  });
});
