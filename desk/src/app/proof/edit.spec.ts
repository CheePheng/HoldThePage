import { TestBed } from '@angular/core/testing';
import type { Copy } from '../core/types';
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
  return { type, saved, button: element.querySelector<HTMLButtonElement>('button[type=submit]')! };
}

describe('Edit', () => {
  it('gives back the whole page with what was changed', () => {
    const { type, saved, button } = open();
    type('textarea[formcontrolname=body]', 'RM 10');
    button.click();
    expect(saved).toEqual([{ ...copy, sections: [{ heading: 'Prices', body: 'RM 10' }] }]);
  });

  it('doesn’t save a page with an empty headline', () => {
    const { type, saved, button } = open();
    type('input[formcontrolname=headline]', '   ');
    expect(button.disabled).toBe(true);
    button.click();
    expect(saved).toEqual([]);
  });
});
