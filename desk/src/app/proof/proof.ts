import { DecimalPipe } from '@angular/common';
import { Component, computed, effect, inject, input, linkedSignal, numberAttribute, resource, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Desk } from '../core/desk';
import { SPEED } from '../core/engine';
import { Photos } from '../core/photos';
import { Session } from '../core/session';
import { short, tell, worker } from '../core/story';
import type { Copy, PageRow, Status } from '../core/types';
import { Edit } from './edit';
import { type Mark, Marked } from './marked';

const STATUS: Record<Status, string> = {
  new: 'Not started', waiting: 'Waiting for the AI', writing: 'Being written', written: 'Waiting for the check', checking: 'Being checked',
  held: 'Held', approved: 'Waiting for its picture', drawing: 'Getting its picture', drawn: 'Waiting to go online', publishing: 'Going online', live: 'Online',
};
/** Which lines of the fact sheet a check looks at. */
const LINES: Record<string, string[]> = {
  prices: ['Washers', 'Dryers', 'Services'], hours: ['Open'], machines: ['Washers', 'Dryers', 'Wash time', 'Parking'], contact: ['Phone', 'Address'],
  names: ['Shop', 'Address', 'Shop cat', 'Nearby'], offers: ['Services', 'Wi-Fi', 'Parking', 'Payment'],
};

/** One page: the draft with the marks in it, the fact sheet beside it, and what a person can do about it. */
@Component({
  selector: 'app-proof',
  imports: [DecimalPipe, Edit, Marked, RouterLink],
  template: `
    <p class="back"><a routerLink="/">Back to the wall</a></p>
    @if (page(); as page) {
      <div class="title">
        <h1>{{ name() }}</h1>
        <p [class]="'chip ' + status()">{{ statusText() }}</p>
        @if (status() === 'live') {
          <a class="see" [routerLink]="['/website', page.slug]">See it on the website</a>
        }
      </div>

      @if (page.versions.length === 0 && gap() === undefined) {
        <p class="empty soft">{{ status() === 'new' ? 'Nobody has started this page yet. Go back to the wall and press “Write all 48 pages”.' : 'The AI is writing the first draft…' }}</p>
      }

      <div class="desk">
        <aside class="facts">
          <h2>Fact sheet</h2>
          <dl class="typed">
            @for (fact of facts(); track fact.label) {
              <div [class.on]="fact.on" [class.missing]="fact.label === gap()?.line">
                <dt>{{ fact.label }}</dt>
                <dd>{{ fact.value }}</dd>
              </div>
            }
          </dl>
          @for (photo of page.photos; track photo.number) {
            <div class="cat">
              @if (photo.file) {
                <img [src]="address(photo.file)" alt="" width="96" height="96" />
              }
              <p>
                <strong>Picture {{ photo.number }}</strong>
                {{ photo.problem ? 'Not used. ' + photo.problem + '.' : 'A second AI looked at it and saw ' + photo.seen?.coat + ', which is right.' }}
              </p>
            </div>
          }
        </aside>

        @if (gap(); as gap) {
          <section class="ask">
            <h2>{{ gap.question }}</h2>
            <p>{{ gap.why }} An AI that isn’t told makes something up, so it hasn’t been asked to write this page yet.</p>
            @if (page.mail) {
              <figure>
                <blockquote class="typed">{{ page.mail }}</blockquote>
                <figcaption>What Wet Cat Laundry answered when we asked</figcaption>
              </figure>
            }
            <form (submit)="$event.preventDefault(); decide(desk.fillIn(row()!, gap.fact, value.value))">
              <label for="fact">{{ gap.fact === 'phone' ? 'Phone number' : 'Price in RM' }}</label>
              <input #value id="fact" required maxlength="20" autocomplete="off" [placeholder]="gap.fact === 'phone' ? '07-555 …' : ''" />
              <button type="submit" class="button main" [disabled]="isBusy()">Save it, and let the AI write</button>
            </form>
            @if (problem()) {
              <p class="problem" role="alert">{{ problem() }}</p>
            }
          </section>
        } @else if (version(); as version) {
          <article>
            <div class="tabs" role="group" aria-label="Drafts">
              @for (one of page.versions; track one.number) {
                <button type="button" [attr.aria-pressed]="one.number === version.number" (click)="chosen.set(one.number)">
                  Draft {{ one.number }}
                  @if (one.score !== null) {
                    <span>{{ one.score }} points</span>
                  }
                </button>
              }
              <p class="soft">{{ version.byAi ? 'by ' + version.by + ', in ' + (version.tookMs / 1000 * speed | number: '1.0-0') + ' seconds' : 'by ' + version.by }}</p>
            </div>

            @if (isEditing()) {
              <app-edit [copy]="version.copy" (saved)="rewrite($event)" (closed)="isEditing.set(false)" />
            } @else {
              <div class="draft typed">
                <div class="google">
                  <p class="label">In Google</p>
                  <p class="big"><app-marked [text]="version.copy.title" [marks]="marks('title')" /></p>
                  <p><app-marked [text]="version.copy.description" [marks]="marks('description')" /></p>
                </div>
                <h3 class="headline"><app-marked [text]="version.copy.headline" [marks]="marks('headline')" /></h3>
                <p><app-marked [text]="version.copy.intro" [marks]="marks('intro')" /></p>
                @for (section of version.copy.sections; track $index; let index = $index) {
                  <h3><app-marked [text]="section.heading" [marks]="marks('sections.' + index + '.heading')" /></h3>
                  <p><app-marked [text]="section.body" [marks]="marks('sections.' + index + '.body')" /></p>
                }
                @for (question of version.copy.questions; track $index; let index = $index) {
                  <h3 class="question"><app-marked [text]="question.question" [marks]="marks('questions.' + index + '.question')" /></h3>
                  <p><app-marked [text]="question.answer" [marks]="marks('questions.' + index + '.answer')" /></p>
                }
              </div>
            }
          </article>

          <aside class="verdict">
            <h2>{{ numbered().length === 0 ? 'No marks' : numbered().length === 1 ? '1 mark' : numbered().length + ' marks' }}</h2>
            @if (numbered().length === 0) {
              <p class="soft">{{ version.score === null ? 'The check comes next.' : 'Every price, time, number and name agrees with the fact sheet.' }}</p>
            }
            <ol class="marks">
              @for (mark of numbered(); track mark.id) {
                <li [class]="mark.level">
                  <b>{{ mark.number }}</b>
                  <span>{{ mark.message }}</span>
                </li>
              }
            </ol>

            @if (canDecide() && !isEditing()) {
              <h2>Your decision</h2>
              @if (fixes() > 0) {
                <button type="button" class="button main" [disabled]="isBusy()" (click)="decide(desk.correct(row()!))">
                  {{ fixes() === 1 ? 'Put the right value in' : 'Put the right values in' }}
                </button>
              }
              <button type="button" class="button" [disabled]="isBusy()" (click)="isEditing.set(true)">Edit the text</button>
              <button type="button" class="button" [disabled]="isBusy()" (click)="decide(desk.writeAgain(row()!))">Ask the AI for another draft</button>
              @if (status() === 'held') {
                @if (session.person()?.role === 'editor') {
                  <form (submit)="$event.preventDefault(); decide(desk.approve(row()!, reason.value))">
                    <label for="reason">Or let it through as it is, because…</label>
                    <input #reason id="reason" required minlength="3" maxlength="200" autocomplete="off" />
                    <button type="submit" class="button" [disabled]="isBusy()">Let it through</button>
                  </form>
                } @else {
                  <p class="soft">Only an editor can let a page through as it is. Switch to Tan at the top.</p>
                }
              }
            }
            @if (problem()) {
              <p class="problem" role="alert">{{ problem() }}</p>
            }
          </aside>
        }
      </div>

      @if (history().length > 0) {
        <section class="history">
          <h2>What happened to this page</h2>
          <ol class="typed">
            @for (line of history(); track line.id) {
              <li>
                <time>{{ line.time }}</time>
                <span>{{ line.text }}</span>
                <span class="soft">ticket {{ line.ticket }}</span>
              </li>
            }
          </ol>
          <p class="soft">
            Every time a worker takes the page, its ticket number goes up by one. Work is only accepted with the newest ticket, so a worker that wakes up late
            can’t overwrite anything.
          </p>
        </section>
      }
    } @else {
      <p class="empty soft">{{ desk.isOpen() ? 'Opening the page…' : 'Starting PHP in your browser…' }}</p>
    }
  `,
  styles: `
    :host {
      display: block;
      max-width: 1440px;
      margin: 0 auto;
      padding: 10px 24px 0;
    }
    .back {
      font-size: 15px;
    }
    .title {
      display: flex;
      flex-wrap: wrap;
      gap: 8px 18px;
      align-items: center;
      margin: 8px 0 22px;
    }
    h1 {
      font-size: clamp(28px, 3vw, 40px);
      font-weight: 850;
    }
    h2 {
      margin-bottom: 12px;
      font-size: 19px;
    }
    .chip {
      padding: 4px 11px;
      border: 1.5px solid var(--ink);
      font-size: 14px;
      font-weight: 650;
    }
    .chip.held {
      border-color: var(--red);
      background: var(--red);
      color: #fff;
    }
    .chip.live {
      border-color: var(--good);
      background: var(--good);
      color: #fff;
    }
    .empty {
      padding: 24px 0;
    }
    .desk {
      display: grid;
      grid-template-columns: minmax(230px, 300px) minmax(0, 1fr) minmax(250px, 320px);
      gap: 24px 40px;
      align-items: start;
    }

    .facts dl {
      font-size: 15px;
      line-height: 1.35;
    }
    .facts dl > div {
      padding: 6px 8px;
      border-top: 1px solid var(--line);
    }
    .facts dl > .on {
      background: var(--blue-wash);
      box-shadow: inset 3px 0 var(--blue);
    }
    .facts dl > .missing {
      background: var(--red-wash);
      box-shadow: inset 3px 0 var(--red);
    }
    dt {
      color: var(--soft);
      font-size: 13.500px;
    }
    .cat {
      display: flex;
      gap: 12px;
      align-items: flex-start;
      margin-top: 16px;
      font-size: 14px;
      line-height: 1.4;
    }
    .cat strong {
      display: block;
    }
    .cat img {
      flex: none;
      object-fit: cover;
    }

    .ask {
      display: grid;
      grid-column: 2 / -1;
      gap: 14px;
      max-width: 620px;
      padding: 26px 30px 30px;
      background: var(--paper);
      box-shadow: 0 1px 2px rgb(20 23 26 / 0.2);
    }
    .ask h2 {
      margin: 0;
      font-size: 26px;
    }
    .ask figure {
      padding: 14px 18px;
      border-left: 4px solid var(--blue);
      background: var(--blue-wash);
    }
    blockquote {
      margin: 0;
    }
    figcaption {
      margin-top: 8px;
      color: var(--soft);
      font-size: 14px;
    }
    .ask form {
      max-width: 320px;
    }

    .tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
      align-items: flex-end;
    }
    .tabs button {
      min-height: 44px;
      padding: 6px 15px;
      border: 0;
      background: #dfe4e2;
      font-weight: 650;
    }
    .tabs button span {
      margin-left: 5px;
      font-size: 13px;
      font-weight: 450;
    }
    .tabs button[aria-pressed='true'] {
      background: var(--paper);
    }
    .tabs p {
      margin: 0 0 8px auto;
      font-size: 14px;
    }
    .draft,
    app-edit {
      display: block;
      padding: 30px clamp(18px, 4vw, 52px) 40px;
      background: var(--paper);
      box-shadow: 0 1px 2px rgb(20 23 26 / 0.2);
      overflow-wrap: anywhere;
    }
    .draft {
      font-size: 17px;
      line-height: 1.55;
    }
    .draft h3 {
      margin: 24px 0 4px;
      font-size: 18px;
      letter-spacing: 0;
      line-height: 1.35;
    }
    .draft h3.headline {
      font-size: 27px;
      line-height: 1.2;
    }
    .google {
      margin-bottom: 26px;
      padding-bottom: 18px;
      border-bottom: 1px dashed #9aa3a8;
      font-size: 16px;
    }
    .label {
      color: var(--soft);
      font: 500 13.500px/1.4 var(--sans);
    }
    .big {
      font-weight: 700;
    }

    .verdict {
      display: grid;
      gap: 10px;
    }
    .verdict h2 {
      margin: 0;
    }
    .verdict h2:not(:first-child) {
      margin-top: 16px;
    }
    .marks {
      display: grid;
      gap: 8px;
    }
    .marks li {
      display: flex;
      gap: 10px;
      padding: 10px 12px;
      border-left: 4px solid var(--red);
      background: var(--paper);
      font-size: 15px;
      line-height: 1.4;
      overflow-wrap: anywhere;
    }
    .marks li.remark {
      border-color: var(--blue);
    }
    form {
      display: grid;
      gap: 8px;
      margin-top: 8px;
      padding-top: 14px;
      border-top: 1px solid var(--line);
    }
    label {
      font-weight: 600;
    }
    input {
      min-height: 44px;
      padding: 8px 11px;
      border: 1.5px solid #8a9298;
      border-radius: 3px;
      background: #fff;
    }
    .problem {
      padding: 10px 12px;
      background: var(--red-wash);
    }

    .history {
      max-width: 900px;
      margin-top: 48px;
    }
    .history ol {
      margin-bottom: 14px;
      font-size: 15px;
    }
    .history li {
      display: grid;
      grid-template-columns: 78px 1fr auto;
      gap: 14px;
      padding: 5px 0;
      border-top: 1px solid var(--line);
    }
    @media (max-width: 1080px) {
      .desk {
        grid-template-columns: minmax(0, 1fr) minmax(240px, 300px);
      }
      .facts {
        grid-column: 1 / -1;
        order: 3;
      }
      .ask {
        grid-column: 1 / -1;
      }
    }
    @media (max-width: 700px) {
      :host {
        padding: 6px 16px 0;
      }
      .desk {
        grid-template-columns: minmax(0, 1fr);
      }
      .verdict {
        order: -1;
      }
      .history li {
        grid-template-columns: 68px 1fr;
      }
      .history li .soft {
        display: none;
      }
    }
  `,
})
export class Proof {
  readonly id = input.required({ transform: numberAttribute });
  protected readonly desk = inject(Desk);
  protected readonly session = inject(Session);
  private readonly photos = inject(Photos);
  protected readonly speed = SPEED;

  protected readonly row = computed<PageRow | undefined>(() => this.desk.page(this.id()));
  /** Asked again whenever the page changed. */
  private readonly loaded = resource({
    params: () => (this.desk.isOpen() && this.row() !== undefined ? { id: this.id(), state: `${this.row()?.ticket} ${this.row()?.status}` } : undefined),
    loader: ({ params }) => this.desk.whole(params.id),
  });
  /** The last answer stays on the screen while the next one is on its way. */
  protected readonly page = linkedSignal<Awaited<ReturnType<Desk['whole']>> | undefined, Awaited<ReturnType<Desk['whole']>> | undefined>({
    source: () => (this.loaded.hasValue() ? this.loaded.value() : undefined),
    computation: (now, before) => now ?? (before?.value?.id === this.id() ? before.value : undefined),
  });

  protected readonly name = computed(() => short(this.page()));
  protected readonly status = computed(() => this.row()?.status ?? 'new');
  protected readonly statusText = computed(() => {
    const row = this.row();
    return STATUS[this.status()] + (row?.worker ? ` by ${worker(row.worker).toLowerCase()}` : '');
  });
  protected readonly chosen = linkedSignal({ source: () => this.page()?.versions.length ?? 0, computation: () => null as number | null });
  protected readonly version = computed(() => {
    const versions = this.page()?.versions ?? [];
    return versions.find((one) => one.number === this.chosen()) ?? versions.at(-1);
  });
  protected readonly numbered = computed<Mark[]>(() => {
    const places = ['title', 'description', 'headline', 'intro'];
    const place = (field: string) => (places.includes(field) ? places.indexOf(field) : field.startsWith('sections') ? 10 : 20) * 100 + Number(/\d+/.exec(field)?.[0] ?? 0) * 2 + (/body|answer/.test(field) ? 1 : 0);
    return (this.version()?.findings ?? []).toSorted((a, b) => place(a.field) - place(b.field) || a.at - b.at).map((finding, index) => ({ ...finding, number: index + 1 }));
  });
  /** What a person has to find out before the AI may write. */
  protected readonly gap = computed(() => (this.status() === 'held' ? this.page()?.gaps[0] : undefined));
  protected readonly fixes = computed(() => this.numbered().filter((mark) => mark.shouldBe !== null).length);
  protected readonly facts = computed(() => {
    const on = new Set(this.numbered().filter((mark) => mark.level === 'mistake').flatMap((mark) => LINES[mark.check] ?? []));
    return Object.entries(this.page()?.facts ?? {}).map(([label, value]) => ({ label, value, on: on.has(label) }));
  });
  /** Only the newest draft can be decided about, and only when no worker has the page. */
  protected readonly canDecide = computed(() => (this.status() === 'held' || this.status() === 'live') && this.version()?.number === this.page()?.versions.at(-1)?.number);
  protected readonly history = computed(() =>
    (this.page()?.events ?? []).flatMap((event) => {
      const text = tell(event, this.row())?.text ?? (event.what === 'taken' ? `${worker(event.who)} took it for ${event.detail.step}` : event.what === 'queued' ? 'It was put in the queue' : null);
      return text === null ? [] : [{ id: event.id, ticket: event.ticket, text, time: new Date(event.at).toLocaleTimeString('en-GB') }];
    }));

  protected readonly isEditing = signal(false);
  protected readonly isBusy = signal(false);
  protected readonly problem = signal('');

  constructor() {
    effect(() => {
      this.id();
      this.isEditing.set(false);
      this.problem.set('');
    });
  }

  protected marks(field: string): Mark[] {
    return this.numbered().filter((mark) => mark.field === field);
  }

  protected address(file: string): string | null {
    return this.photos.address(file)();
  }

  protected rewrite(copy: Copy): void {
    this.isEditing.set(false);
    const row = this.row();
    if (row !== undefined) void this.decide(this.desk.rewrite(row, copy));
  }

  protected async decide(decision: Promise<PageRow>): Promise<void> {
    this.isBusy.set(true);
    this.problem.set('');
    try {
      await decision;
    } catch (error) {
      this.problem.set(error instanceof Error ? error.message : String(error));
    } finally {
      this.isBusy.set(false);
    }
  }
}
