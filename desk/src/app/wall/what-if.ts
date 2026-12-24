import { Component, inject } from '@angular/core';
import { type Kind, Trouble } from './trouble';
import { Desk } from '../core/desk';

const QUESTIONS: { kind: Kind; question: string }[] = [
  { kind: 'kill', question: 'a worker dies in the middle of a page?' },
  { kind: 'freeze', question: 'a worker freezes, and wakes up too late?' },
  { kind: 'outage', question: 'the AI service goes down?' },
  { kind: 'price', question: 'the AI gets a price wrong?' },
];

@Component({
  selector: 'app-what-if',
  template: `
    <h2>What happens if…</h2>
    <ul>
      @for (one of questions; track one.kind) {
        <li [class.on]="trouble.kind() === one.kind">
          <button type="button" [disabled]="!desk.isOpen()" (click)="trouble.start(one.kind)" [attr.aria-expanded]="trouble.kind() === one.kind">
            <span>{{ one.question }}</span>
            <b>{{ trouble.kind() === one.kind ? (trouble.isOver() ? 'Try it again' : 'Running') : 'Try it' }}</b>
          </button>
          @if (trouble.kind() === one.kind) {
            <ol aria-live="polite">
              @for (step of trouble.steps(); track $index) {
                <li [class.done]="step.done">{{ step.text }}</li>
              }
            </ol>
          }
        </li>
      }
    </ul>
  `,
  styles: `
    h2 {
      margin-bottom: 14px;
      font-size: 22px;
    }
    ul > li {
      border-top: 1px solid var(--line);
    }
    ul > li:last-child {
      border-bottom: 1px solid var(--line);
    }
    button {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 16px;
      width: 100%;
      min-height: 48px;
      padding: 12px 0;
      border: 0;
      background: none;
      font-weight: 550;
      text-align: left;
    }
    button b {
      flex: none;
      font-size: 14px;
      font-weight: 650;
      text-decoration: underline;
      text-underline-offset: 3px;
    }
    button:hover:not(:disabled) span {
      text-decoration: underline;
      text-underline-offset: 3px;
    }
    button:disabled {
      color: var(--soft);
    }
    ol {
      padding: 0 0 16px;
    }
    ol li {
      position: relative;
      padding: 3px 0 3px 26px;
      color: var(--soft);
      font-size: 15px;
      line-height: 1.4;
    }
    ol li::before {
      content: '';
      position: absolute;
      left: 3px;
      top: 9px;
      width: 9px;
      height: 9px;
      border: 1.5px solid var(--soft);
      border-radius: 50%;
    }
    ol li.done {
      color: var(--ink);
    }
    ol li.done::before {
      left: 5px;
      top: 6px;
      width: 6px;
      height: 11px;
      border: solid var(--good);
      border-width: 0 2.5px 2.5px 0;
      border-radius: 0;
      transform: rotate(42deg);
    }
  `,
})
export class WhatIf {
  protected readonly questions = QUESTIONS;
  protected readonly trouble = inject(Trouble);
  protected readonly desk = inject(Desk);
}
