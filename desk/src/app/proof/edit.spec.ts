import { TestBed } from '@angular/core/testing';
import type { Copy } from '../core/types';
import { said } from '../testing';
import { Edit } from './edit';

const copy: Copy = {
  title: 'Wet Cat Muar', description: 'A laundry', headline: 'Bring the blankets', intro: 'Two washers.',
  sections: [{ heading: 'Prices', body: 'RM 9' }], questions: [{ question: 'Is there parking?', answer: 'Yes' }],
};

function open() {
  const fixture = TestBed.createComponent(Edit);
  fixture.componentRef.setInput('copy', copy);
  const saved: Copy[] = [];
  fixture.componentInstance.saved.subscribe((one) => saved.push(one));
  fixture.detectChanges();
  const element = fixture.nativeElement as HTMLElement;
  const type = (selector: string, text: string) => {
    const field = element.querySelector<HTMLInputElement>(selector)!;
    field.value = text;
    field.dispatchEvent(new Event('input'));
    fixture.detectChanges();
  };
  const field = (selector: string) => element.querySelector<HTMLInputElement>(selector)!;
  return { type, saved, field, label: (selector: string) => said(field(selector).closest('label')), button: element.querySelector<HTMLButtonElement>('button[type=submit]')! };
}

describe('Edit', () => {
  it('gives back the whole page with what was changed', () => {
    const { type, saved, button } = open();
    type('textarea[formcontrolname=body]', 'RM 10');
    button.click();
    expect(saved).toEqual([{ ...copy, sections: [{ heading: 'Prices', body: 'RM 10' }] }]);
  });

  it('doesn’t save a page with an empty headline, says why, and goes there', () => {
    const { type, saved, button, field, label } = open();
    const headline = 'input[formcontrolname=headline]';
    expect(label(headline)).toBe('Headline');
    type(headline, '   ');
    expect(label(headline)).toBe('Headline This can’t be empty');
    // A button that is switched off would leave everybody guessing.
    expect(button.disabled).toBe(false);
    button.click();
    expect(saved).toEqual([]);
    expect(document.activeElement).toBe(field(headline));
  });

  it('says how much too long a text is, also far down in the form', () => {
    const { type, saved, button, field, label } = open();
    const answer = 'textarea[formcontrolname=answer]';
    type(answer, 'y'.repeat(2016));
    expect(label(answer)).toBe('Answer 1 2016 characters, and at most 2000 fit');
    button.click();
    expect(saved).toEqual([]);
    expect(document.activeElement).toBe(field(answer));
    type(answer, 'Yes, two bays');
    expect(label(answer)).toBe('Answer 1');
    button.click();
    expect(saved).toHaveLength(1);
  });
});
