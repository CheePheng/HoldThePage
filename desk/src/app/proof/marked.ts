import { Component, computed, input } from '@angular/core';
import type { Finding } from '../core/types';

export interface Mark extends Finding {
  /** its number in the margin */
  number: number;
}

/** A piece of the draft with the editor's marks in it. */
@Component({
  selector: 'app-marked',
  template: `@for (piece of pieces(); track $index) {@if (piece.mark; as mark) {<mark [class]="mark.level" [title]="mark.message">{{ piece.text }}<sup>{{ mark.number }}</sup></mark>} @else {{{ piece.text }}}}`,
  styles: `
    mark {
      color: inherit;
      background: var(--red-wash);
      box-shadow: inset 0 -2px var(--red);
    }
    mark.remark {
      background: var(--blue-wash);
      box-shadow: inset 0 -2px var(--blue);
    }
    sup {
      margin-left: 1px;
      font: 700 0.72em/1 var(--sans);
      color: var(--red);
    }
    .remark sup {
      color: var(--blue-ink);
    }
  `,
})
export class Marked {
  readonly text = input.required<string>();
  readonly marks = input<Mark[]>([]);

  protected readonly pieces = computed(() => {
    // PHP counts characters, JavaScript counts halves of some of them.
    const letters = Array.from(this.text());
    const pieces: { text: string; mark?: Mark }[] = [];
    let at = 0;
    for (const mark of this.marks().toSorted((a, b) => a.at - b.at)) {
      if (mark.at < at || mark.length === 0) continue;
      if (mark.at > at) pieces.push({ text: letters.slice(at, mark.at).join('') });
      pieces.push({ text: letters.slice(mark.at, mark.at + mark.length).join(''), mark });
      at = mark.at + mark.length;
    }
    if (at < letters.length) pieces.push({ text: letters.slice(at).join('') });
    return pieces;
  });
}
