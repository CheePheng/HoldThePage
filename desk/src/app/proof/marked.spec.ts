import { TestBed } from '@angular/core/testing';
import { type Mark, Marked } from './marked';

const mark = (number: number, at: number, length: number, level: Mark['level'] = 'mistake'): Mark => ({ id: number, number, at, length, level, check: 'prices', field: 'intro', said: null, shouldBe: null, message: '' });

function show(text: string, marks: Mark[]): HTMLElement {
  const fixture = TestBed.createComponent(Marked);
  fixture.componentRef.setInput('text', text);
  fixture.componentRef.setInput('marks', marks);
  fixture.detectChanges();
  return fixture.nativeElement as HTMLElement;
}
const marked = (element: HTMLElement) => [...element.querySelectorAll('mark')].map((one) => `${one.className}: ${one.textContent}`);

describe('Marked', () => {
  it('marks the words that the check found, with their number', () => {
    const element = show('A wash costs RM 99 here.', [mark(1, 13, 5)]);
    expect(marked(element)).toEqual(['mistake: RM 991']);
    expect(element.textContent).toBe('A wash costs RM 991 here.');
  });

  it('counts letters like PHP does, also after an emoji', () => {
    expect(marked(show('🐈‍⬛ Kopi: RM 99', [mark(1, 10, 5)]))).toEqual(['mistake: RM 991']);
  });

  it('keeps the first of two marks on the same words', () => {
    expect(marked(show('the best price', [mark(2, 4, 4, 'remark'), mark(1, 0, 8)]))).toEqual(['mistake: the best1']);
  });

  it('never lets a page bring its own HTML in', () => {
    expect(show('<img src=x onerror=alert(1)>', []).querySelector('img')).toBeNull();
  });
});
