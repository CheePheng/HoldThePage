import { DecimalPipe } from '@angular/common';
import { afterNextRender, Component, computed, effect, type ElementRef, EnvironmentInjector, inject, input, linkedSignal, numberAttribute, resource, signal, viewChild } from '@angular/core';
import { Title } from '@angular/platform-browser';
import { RouterLink } from '@angular/router';
import { Desk } from '../core/desk';
import { Engine, SPEED } from '../core/engine';
import { Photos } from '../core/photos';
import { Session } from '../core/session';
import { short, tell, worker } from '../core/story';
import type { Copy, PageRow, Status, WholePage } from '../core/types';
import { Edit } from './edit';
import { type Mark, Marked } from './marked';

const STATUS: Record<Status, string> = {
  new: 'Not started', waiting: 'Waiting for the AI', writing: 'Being written', written: 'Waiting for the check', checking: 'Being checked',
  held: 'Held', approved: 'Waiting for its picture', drawing: 'Getting its picture', drawn: 'Waiting to go online', publishing: 'Going online', live: 'Online',
};
/** Which lines of the fact sheet a check looks at. */
const LINES: Record<string, string[]> = {
  prices: ['Washers', 'Dryers', 'Services'], hours: ['Open'], machines: ['Washers', 'Dryers', 'Wash time', 'Parking'], contact: ['Phone', 'Address'],
  names: ['Shop', 'Address', 'Shop cat', 'Nearby'], nearby: ['Nearby'], cat: ['Shop cat', 'Anything else'],
  offers: ['Services', 'Wi-Fi', 'Parking', 'Payment'], denied: ['Services', 'Wi-Fi', 'Parking', 'Payment'], extras: ['Services', 'Wi-Fi', 'Parking', 'Payment'],
};
/** The points a page needs to go online: pass_score in api/config/desk.php. */
const NEEDED = 75;
/** What the engine puts behind the AI's name when there was no other recording to play. */
const AGAIN = ' (played again)';

/** Why a page is held, in one sentence. Only the check counts mistakes. Without that number, something else stopped the page. */
export function whyHeld(page: WholePage): string {
  const { score, mistakes } = page.events.findLast((event) => event.what === 'held')?.detail ?? {};
  if (mistakes === undefined) return `Held: ${(page.why ?? '').replace(/^./, (first) => first.toLowerCase()).replace(/\.$/, '')}.`;
  // Praise costs points, and so does a title without the town or a page that is too short.
  if (mistakes === 0) return `Held: the marks below cost too many points. The page has ${score} of 100 and needs ${NEEDED}.`;
  return page.versions.at(-1)?.byAi ? 'Held: the AI still has a mistake in it.' : 'Held: there is still a mistake in it.';
}

/** One page: the draft with the marks in it, the fact sheet beside it, and what a person can do about it. */
@Component({
  selector: 'app-proof',
  imports: [DecimalPipe, Edit, Marked, RouterLink],
  template: `
    <p class="back"><a routerLink="/">Back to the wall</a></p>
    @if (page(); as page) {
      <div class="title">
        <h1 #heading tabindex="-1">{{ name() }}</h1>
        <p role="status" [class]="'chip ' + status()">{{ statusText() }}</p>
        @if (status() === 'live') {
          <a class="see" [routerLink]="['/website', page.slug]">See it on the website</a>
        }
      </div>

      @if (page.versions.length === 0 && status() !== 'held') {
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
            <form (submit)="$event.preventDefault(); decide(desk.fillIn(page, gap.fact, value.value))">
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
                <button type="button" [disabled]="editing() !== null" [attr.aria-pressed]="one.number === version.number" (click)="chosen.set(one.number)">
                  Draft {{ one.number }}
                  @if (one.score !== null) {
                    <span>{{ one.score }} of 100<span class="sr-only"> points</span></span>
                  }
                </button>
              }
              @if (!isReplay()) {
                <p class="soft">{{ version.byAi ? 'by ' + version.by + ', in ' + (version.tookMs / 1000 * speed | number: '1.0-0') + ' seconds' : 'by ' + version.by }}</p>
              }
            </div>

            @if (editing(); as editing) {
              <app-edit
                [copy]="editing.copy" [isBusy]="isBusy()" [problem]="problem()"
                (saved)="decide(desk.rewrite(editing.page, $event))" (closed)="stopEditing()"
              />
            } @else {
              <div class="draft typed">
                @if (isReplay()) {
                  <p class="replay">The same recording again: no other draft was recorded for this shop.</p>
                }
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
            @if (why(); as why) {
              <p class="why">{{ why }}</p>
            }
            <h2>{{ numbered().length === 0 ? 'No marks' : numbered().length === 1 ? '1 mark' : numbered().length + ' marks' }}</h2>
            @if (numbered().length === 0) {
              <p class="soft">{{ version.score === null ? 'The check comes next.' : 'The checks compared it with the fact sheet and found nothing.' }}</p>
            }
            <ol class="marks">
              @for (mark of numbered(); track mark.id) {
                <li [class]="mark.level">
                  <b>{{ mark.number }}</b>
                  <span>{{ mark.message }}</span>
                </li>
              }
            </ol>

            @if (canDecide() && !editing()) {
              <h2>Your decision</h2>
              @if (fixes() > 0) {
                <button type="button" class="button main" [disabled]="isBusy()" (click)="decide(desk.correct(page))">
                  {{ fixes() === 1 ? 'Put the right value in' : 'Put the right values in' }}
                </button>
              }
              <button #edit type="button" class="button" [disabled]="isBusy()" (click)="startEditing(page, version.copy)">Edit the text</button>
              <button type="button" class="button" [disabled]="isBusy()" (click)="decide(desk.writeAgain(page))">Ask the AI for another draft</button>
              @if (status() === 'held') {
                @if (session.person()?.role === 'editor') {
                  <form (submit)="$event.preventDefault(); decide(desk.approve(page, reason.value))">
                    <label for="reason">Or let it through as it is, because…</label>
                    <input #reason id="reason" required minlength="3" maxlength="200" autocomplete="off" />
                    <button type="submit" class="button" [disabled]="isBusy()">Let it through</button>
                  </form>
                } @else {
                  <p class="soft">Only an editor can let a page through as it is. Switch to Tan at the top.</p>
                }
              }
            }
            @if (problem() && !editing()) {
              <p class="problem" role="alert">{{ problem() }}</p>
            }
          </aside>
        } @else if (why(); as why) {
          <section class="ask">
            <h2>There is no draft yet</h2>
            <p>{{ why }}</p>
            <button type="button" class="button main" [disabled]="isBusy()" (click)="decide(desk.writeAgain(page))">Ask the AI for another draft</button>
            @if (problem()) {
              <p class="problem" role="alert">{{ problem() }}</p>
            }
          </section>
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
            The ticket number goes up by one whenever a worker takes the page, whenever it’s held, and whenever a person decides about it. Only the newest
            ticket counts, so a worker that wakes up late can’t overwrite anything.
          </p>
        </section>
      }
    } @else if (desk.isOpen() && row() === undefined) {
      <div class="title"><h1>There is no such page</h1></div>
      <p>The wall has 48 of them, one for each shop.</p>
    } @else if (engine.state() !== 'failed') {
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
    .ask > .button {
      justify-self: start;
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
    .replay {
      margin-bottom: 26px;
      padding: 10px 14px;
      border-left: 4px solid var(--blue);
      background: var(--blue-wash);
      font: 400 15px/1.4 var(--sans);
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
    .problem,
    .why {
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
        gap: 0 14px;
      }
      .history li .soft {
        grid-column: 2;
      }
    }
  `,
})
export class Proof {
  readonly id = input.required({ transform: numberAttribute });
  protected readonly desk = inject(Desk);
  protected readonly engine = inject(Engine);
  protected readonly session = inject(Session);
  private readonly photos = inject(Photos);
  /** Not the one of this screen: a refusal may come after the visitor has left. */
  private readonly injector = inject(EnvironmentInjector);
  private readonly heading = viewChild<ElementRef<HTMLElement>>('heading');
  private readonly editButton = viewChild<ElementRef<HTMLElement>>('edit');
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
  private readonly isNewest = computed(() => this.version()?.number === this.page()?.versions.at(-1)?.number);
  protected readonly isReplay = computed(() => this.version()?.by.endsWith(AGAIN) === true);
  /** Only the newest draft was held. The ones before it went back to the AI. */
  protected readonly why = computed(() => {
    const page = this.page();
    return this.status() === 'held' && page?.status === 'held' && this.isNewest() ? whyHeld(page) : null;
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
  protected readonly canDecide = computed(() => (this.status() === 'held' || this.status() === 'live') && this.isNewest());
  protected readonly history = computed(() =>
    (this.page()?.events ?? []).flatMap((event) => {
      const text = tell(event, this.row(), this.engine.planted())?.text ?? (event.what === 'taken' ? `${worker(event.who)} took it for ${event.detail.step}` : event.what === 'queued' ? 'It was put in the queue' : null);
      return text === null ? [] : [{ id: event.id, ticket: event.ticket, text, time: new Date(event.at).toLocaleTimeString('en-GB') }];
    }));

  /** What somebody is editing, as it was when they opened it. The page may change meanwhile, but not under their hands. */
  protected readonly editing = signal<{ page: WholePage; copy: Copy } | null>(null);
  protected readonly isBusy = signal(false);
  protected readonly problem = signal('');

  constructor() {
    const title = inject(Title);
    effect(() => title.setTitle(`${this.name()} | Hold the Page`));
    effect(() => {
      this.id();
      this.editing.set(null);
      this.problem.set('');
    });
  }

  protected marks(field: string): Mark[] {
    return this.numbered().filter((mark) => mark.field === field);
  }

  protected address(file: string): string | null {
    return this.photos.address(file)();
  }

  protected startEditing(page: WholePage, copy: Copy): void {
    this.problem.set('');
    this.editing.set({ page, copy });
  }

  protected stopEditing(): void {
    this.problem.set('');
    this.editing.set(null);
    afterNextRender(() => this.editButton()?.nativeElement.focus(), { injector: this.injector });
  }

  /** The buttons are switched off meanwhile and gone afterwards, so the focus has to be put somewhere: at the top, or back where it was. */
  protected async decide(decision: Promise<PageRow>): Promise<void> {
    const pressed = document.activeElement;
    this.isBusy.set(true);
    this.problem.set('');
    try {
      await decision;
      this.editing.set(null);
      this.heading()?.nativeElement.focus();
    } catch (error) {
      this.problem.set(error instanceof Error ? error.message : String(error));
      // It may be about an older page than the board's: then the newest one couldn't be loaded.
      this.loaded.reload();
      afterNextRender(() => (pressed instanceof HTMLElement && pressed.isConnected ? pressed : this.heading()?.nativeElement)?.focus(), { injector: this.injector });
    } finally {
      this.isBusy.set(false);
    }
  }
}
