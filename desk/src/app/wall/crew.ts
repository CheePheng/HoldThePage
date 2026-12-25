import { Component, computed, inject } from '@angular/core';
import { Desk } from '../core/desk';
import { Engine, ignoreCutOff, type WorkerView } from '../core/engine';
import { short } from '../core/story';

/** The PHP processes, four or on a phone two: what each is doing, and two ways to spoil its day. */
@Component({
  selector: 'app-crew',
  template: `
    <p class="about">{{ workers().length === 2 ? 'Two' : 'Four' }} copies of the program share the work. Stop one in the middle of a page, and another takes over.</p>
    <ul aria-label="The workers">
      @for (one of workers(); track one.number) {
        <li [class]="one.state">
          <p>
            <strong>Worker {{ one.number }}</strong>
            <span>{{ one.does }}</span>
          </p>
          <span class="buttons">
            <button type="button" [disabled]="one.state === 'dead' || one.state === 'starting'" (click)="kill(one.number)" title="Ends this PHP process at once, in the middle of its work">
              Kill<span class="sr-only"> worker {{ one.number }}</span>
            </button>
            <button type="button" [disabled]="one.state !== 'asking' && one.state !== 'busy'" (click)="freeze(one.number)" title="Makes this process hang for 11 seconds">
              Freeze<span class="sr-only"> worker {{ one.number }}</span>
            </button>
          </span>
        </li>
      }
    </ul>
  `,
  styles: `
    .about {
      margin-bottom: 10px;
      font-size: 15px;
      text-wrap: pretty;
    }
    ul {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 10px;
    }
    li {
      display: flex;
      flex-direction: column;
      gap: 8px;
      min-width: 0;
      padding: 10px 12px;
      border-radius: 3px;
      background: var(--mat-dark);
      color: #fff;
    }
    li p {
      display: flex;
      flex-direction: column;
      font-size: 14px;
      line-height: 1.35;
    }
    li p span {
      overflow: hidden;
      color: #d8e8e1;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    .dead,
    .frozen {
      background: #7c1c12;
    }
    .dead p span,
    .frozen p span {
      color: #fff;
    }
    .buttons {
      display: flex;
      gap: 8px;
    }
    button {
      min-height: 30px;
      padding: 2px 11px;
      border: 1px solid rgb(255 255 255 / 0.65);
      border-radius: 3px;
      background: transparent;
      font-size: 13px;
      font-weight: 600;
    }
    @media (max-width: 700px), (pointer: coarse) {
      button {
        min-height: 42px;
        padding-inline: 16px;
        font-size: 14px;
      }
    }
    button:hover:not(:disabled) {
      background: #fff;
      color: var(--ink);
    }
    button:disabled {
      border-color: rgb(255 255 255 / 0.25);
      color: rgb(255 255 255 / 0.55);
    }
    button:focus-visible {
      outline-color: #fff;
    }
    @media (max-width: 700px) {
      ul {
        grid-template-columns: 1fr 1fr;
      }
      button {
        flex: 1;
        min-height: 44px;
        padding-inline: 8px;
      }
    }
  `,
})
export class Crew {
  private readonly engine = inject(Engine);
  private readonly desk = inject(Desk);
  protected readonly workers = computed(() => this.engine.workers().map((one) => ({ ...one, does: this.does(one) })));

  protected kill(worker: number): void {
    void this.engine.call('kill', { worker }).catch(ignoreCutOff);
  }

  protected freeze(worker: number): void {
    void this.engine.call('freeze', { worker }).catch(ignoreCutOff);
  }

  private does({ state, asks, run }: WorkerView): string {
    if (state === 'dead') return 'Dead. A new one starts in 3 seconds';
    if (state === 'frozen') return 'Frozen';
    if (this.engine.state() === 'failed') return 'Not running';
    if (state === 'starting') return run > 1 ? 'Starting again' : 'Starting';
    if (asks === null) return state === 'idle' ? 'Waiting for work' : 'Checking a draft';
    const [slug = '', what, , look] = asks.key.split('/');
    if (asks.to === 'website') return slug === 'photos' ? 'Sending a picture to the website' : `Putting ${this.name(slug)} online`;
    if (what === 'cat') return look === 'look' ? `Looking at ${this.name(slug)}’s picture` : `Getting ${this.name(slug)}’s picture`;
    return `Writing ${this.name(slug)}`;
  }

  private name(slug: string): string {
    return short(this.desk.bySlug().get(slug));
  }
}
