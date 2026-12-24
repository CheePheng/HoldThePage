import { DecimalPipe } from '@angular/common';
import { Component, computed, DestroyRef, type ElementRef, inject, signal, viewChild } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Desk, FIRST, NEWEST } from '../core/desk';
import { Engine, SPEED } from '../core/engine';
import { short, tell } from '../core/story';
import type { PageRow } from '../core/types';
import { Crew } from './crew';
import { Sheet } from './sheet';
import { WhatIf } from './what-if';

const STEPS = { php: 'Loading PHP', files: 'Unpacking Laravel', app: 'Starting the app', workers: 'Starting the workers' };
/** The empty wall, before the desk has told what is on it. */
const EMPTY: PageRow[] = Array.from({ length: 48 }, (_, index) => ({
  id: index + 1, slug: '', name: '', town: '', status: 'new', since: 0, ticket: 0, worker: null, drafts: 0, score: null, why: null, revision: 0, photo: null,
}));

@Component({
  selector: 'app-wall',
  imports: [Crew, DecimalPipe, RouterLink, Sheet, WhatIf],
  template: `
    <section class="top">
      <div>
        <h1><span>An AI writes 48 web pages.</span> This desk decides which ones go online.</h1>
        <p class="lead">
          Every draft is compared with the shop’s fact sheet. A page with a wrong price, a wrong phone number or a made-up promise is held until a person
          decides.
        </p>
        <p class="go">
          <button type="button" class="button main" [disabled]="!canStart()" (click)="start()">{{ buttonText() }}</button>
          <span class="soft">
            @if (engine.state() === 'loading') {
              {{ steps[engine.step()] }} in your browser…
            } @else {
              Takes about a minute. The AI’s answers are recordings, played {{ speed }} times faster.
            }
          </span>
        </p>
        <fieldset [disabled]="desk.isWorking() || wantsToStart()">
          <legend>Which instructions does the AI get?</legend>
          <button type="button" [attr.aria-pressed]="desk.prompt() === newest" (click)="desk.prompt.set(newest)">The newest</button>
          <button type="button" [attr.aria-pressed]="desk.prompt() === first" (click)="desk.prompt.set(first)">Our first try</button>
          <a routerLink="/results" fragment="instructions">What changed?</a>
        </fieldset>
      </div>
      <figure>
        <blockquote class="typed">
          We have 48 laundries and one web page. We need a page for every shop, with its own prices, hours and phone number. The last AI we tried offered
          free coffee. We don’t have coffee. We have cats.
        </blockquote>
        <figcaption>The brief from Wet Cat Laundry, an invented client in Johor, Malaysia</figcaption>
      </figure>
    </section>

    @if (engine.state() === 'failed') {
      <section class="failed" role="alert">
        <h2>PHP didn’t start in this browser</h2>
        <p>The demo runs a whole server inside the browser tab, and this one can’t do that. It works in a recent Chrome, Edge, Firefox or Safari.</p>
        <p class="typed">{{ engine.problem() }}</p>
        <button type="button" class="button" (click)="desk.restart()">Try again</button>
      </section>
    }

    <section class="mat" #mat aria-label="The wall with all pages">
      <div class="state">
        <p class="count">
          <b>{{ desk.count().live }}</b> of 48 online
          @if (seconds() > 0) {
            <span class="clock">{{ minutes() }}:{{ seconds() % 60 | number: '2.0-0' }}</span>
          }
        </p>
        <p class="rest">
          @if (desk.count().inWork + desk.count().waiting > 0) {
            {{ desk.count().inWork }} being worked on, {{ desk.count().waiting }} waiting
          } @else if (desk.finishedAt() !== null) {
            All pages are done
          } @else {
            48 empty places, one for each shop
          }
          @if (desk.held().length > 0) {
            <a routerLink="/" fragment="held" (click)="$event.preventDefault(); decisions.scrollIntoView({ block: 'center' })">{{ desk.held().length }} held for you</a>
          }
        </p>
        @if (desk.startedAt() !== null) {
          <button type="button" class="link" (click)="desk.restart()">Start over</button>
        }
      </div>
      <app-crew />
      <ol class="wall">
        @for (page of pages(); track page.id) {
          <li><app-sheet [page]="page" [gone]="gone(page)" /></li>
        }
      </ol>
    </section>

    <div class="below">
      <section #decisions aria-live="polite">
        <h2>Needs your decision</h2>
        @for (page of desk.held(); track page.id) {
          <a class="decision" [routerLink]="['/page', page.id]">
            <strong>{{ name(page) }}</strong>
            <span>{{ page.why }}</span>
            <b>Look at it</b>
          </a>
        } @empty {
          <p class="soft">{{ desk.startedAt() === null ? 'Nothing yet. A page lands here when the client forgot a fact, or when the AI still has a mistake in it after three drafts.' : 'Nothing right now.' }}</p>
        }
      </section>

      <app-what-if />

      <section>
        <h2>What just happened</h2>
        <ol class="log typed">
          @for (line of lines(); track line.id) {
            <li [class]="line.tone"><a [routerLink]="['/page', line.page]">{{ line.text }}</a></li>
          } @empty {
            <li class="soft">Nothing yet.</li>
          }
        </ol>
      </section>
    </div>
  `,
  styles: `
    :host {
      display: block;
    }
    .top {
      display: grid;
      grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
      gap: 24px 72px;
      align-items: end;
      max-width: 1440px;
      margin: 0 auto;
      padding: 26px 24px 30px;
    }
    h1 span {
      display: block;
    }
    h1 {
      max-width: 25ch;
      font-size: clamp(30px, 3.300vw, 46px);
      font-weight: 850;
      letter-spacing: -0.03em;
      line-height: 1.04;
    }
    .lead {
      max-width: 62ch;
      margin-top: 14px;
      font-size: 17px;
    }
    .go {
      display: flex;
      flex-wrap: wrap;
      gap: 10px 18px;
      align-items: center;
      margin-top: 20px;
    }
    .go .soft {
      font-size: 14px;
    }
    .main {
      min-height: 50px;
      padding-inline: 1.5em;
      font-size: 17px;
    }
    fieldset {
      display: flex;
      flex-wrap: wrap;
      gap: 6px 0;
      align-items: center;
      margin: 18px 0 0;
      padding: 0;
      border: 0;
      font-size: 14px;
    }
    legend {
      float: left;
      margin-right: 12px;
      padding: 0;
    }
    fieldset button {
      min-height: 36px;
      padding: 4px 12px;
      border: 1.5px solid var(--ink);
      background: transparent;
      font-weight: 600;
    }
    fieldset button:first-of-type {
      border-right: 0;
      border-radius: 4px 0 0 4px;
    }
    fieldset button:last-of-type {
      border-radius: 0 4px 4px 0;
    }
    fieldset button[aria-pressed='true'] {
      background: var(--ink);
      color: var(--paper);
    }
    fieldset:disabled button {
      border-color: var(--line);
      color: var(--soft);
    }
    fieldset:disabled button[aria-pressed='true'] {
      background: var(--line);
      color: var(--ink);
    }
    fieldset a {
      margin-left: 14px;
    }
    figure {
      padding: 18px 22px 16px;
      background: var(--paper);
      box-shadow: 0 1px 2px rgb(20 23 26 / 0.18);
    }
    blockquote {
      margin: 0;
      font-size: 16px;
      line-height: 1.45;
    }
    figcaption {
      margin-top: 10px;
      color: var(--soft);
      font-size: 13.500px;
    }
    .failed {
      max-width: 1392px;
      margin: 0 auto 24px;
      padding: 20px 24px;
      background: var(--red-wash);
    }
    .failed p {
      margin: 8px 0;
    }

    /* A cutting mat: the green board that pages are laid out on */
    .mat {
      position: relative;
      max-width: 1392px;
      margin: 0 auto;
      padding: 26px 34px 30px;
      border-radius: 10px;
      background:
        linear-gradient(rgb(255 255 255 / 0.13) 1px, transparent 1px) 0 13px / 100% 120px,
        linear-gradient(90deg, rgb(255 255 255 / 0.13) 1px, transparent 1px) 13px 0 / 120px 100%,
        linear-gradient(rgb(255 255 255 / 0.05) 1px, transparent 1px) 0 13px / 100% 24px,
        linear-gradient(90deg, rgb(255 255 255 / 0.05) 1px, transparent 1px) 13px 0 / 24px 100%,
        var(--mat);
      color: #fff;
      scroll-margin-top: 10px;
    }
    .mat::before {
      content: '';
      position: absolute;
      inset: 12px;
      border: 1px solid rgb(255 255 255 / 0.38);
      pointer-events: none;
    }
    .state {
      display: flex;
      flex-wrap: wrap;
      gap: 2px 20px;
      align-items: baseline;
      margin-bottom: 12px;
    }
    .count {
      font-size: 18px;
      font-weight: 650;
    }
    .count b {
      margin-right: 3px;
      font-size: 32px;
      font-weight: 850;
      letter-spacing: -0.03em;
      font-variant-numeric: tabular-nums;
    }
    .clock {
      margin-left: 14px;
      font-variant-numeric: tabular-nums;
      font-weight: 500;
    }
    .rest {
      margin-right: auto;
    }
    .rest a {
      margin-left: 10px;
      padding: 3px 9px;
      background: var(--red);
      font-weight: 650;
      text-decoration: none;
    }
    .state .link {
      min-height: 40px;
    }
    .wall {
      display: grid;
      grid-template-columns: repeat(12, minmax(0, 1fr));
      gap: 18px 24px;
      margin-top: 24px;
    }

    .below {
      display: grid;
      grid-template-columns: 1fr 1.15fr 1.15fr;
      gap: 40px 56px;
      max-width: 1440px;
      margin: 0 auto;
      padding: 40px 24px 0;
    }
    .below h2 {
      margin-bottom: 14px;
      font-size: 22px;
    }
    .decision {
      display: grid;
      gap: 3px;
      margin-bottom: 10px;
      padding: 13px 16px 14px;
      border-left: 5px solid var(--red);
      background: var(--paper);
      box-shadow: 0 1px 2px rgb(20 23 26 / 0.18);
      text-decoration: none;
    }
    .decision b {
      margin-top: 4px;
      font-weight: 650;
      text-decoration: underline;
      text-underline-offset: 3px;
    }
    .log {
      font-size: 15px;
      line-height: 1.35;
    }
    .log li {
      padding: 4px 0 4px 13px;
      border-left: 3px solid var(--line);
    }
    .log a {
      text-decoration: none;
    }
    .log a:hover {
      text-decoration: underline;
    }
    .log .good {
      border-color: var(--good);
    }
    .log .bad {
      border-color: var(--red);
    }
    .log .odd {
      border-color: var(--blue);
    }

    @media (max-width: 1100px) {
      .top {
        grid-template-columns: 1fr;
      }
      .wall {
        grid-template-columns: repeat(8, minmax(0, 1fr));
      }
      .below {
        grid-template-columns: 1fr 1fr;
      }
    }
    @media (max-width: 700px) {
      .top {
        padding: 14px 16px 22px;
      }
      legend {
        float: none;
        width: 100%;
        margin-bottom: 6px;
      }
      fieldset button {
        min-height: 44px;
      }
      .mat {
        padding: 24px 20px;
        border-radius: 0;
      }
      .mat::before {
        inset: 9px;
      }
      .wall {
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 13px 12px;
      }
      .below {
        grid-template-columns: 1fr;
        padding: 32px 16px 0;
      }
    }
  `,
})
export class Wall {
  protected readonly desk = inject(Desk);
  protected readonly engine = inject(Engine);
  protected readonly steps = STEPS;
  protected readonly speed = SPEED;
  protected readonly name = short;

  private readonly mat = viewChild.required<ElementRef<HTMLElement>>('mat');
  protected readonly newest = NEWEST;
  protected readonly first = FIRST;
  protected readonly wantsToStart = signal(false);
  private readonly now = signal(Date.now());

  protected readonly pages = computed(() => (this.desk.pages().length > 0 ? this.desk.pages() : EMPTY));
  /** All done, and now the visitor wants to see what the other instructions do. */
  private readonly wantsOther = computed(() => this.desk.finishedAt() !== null && this.desk.prompt() !== this.desk.usedPrompt());
  protected readonly canStart = computed(() =>
    this.engine.state() !== 'failed' && !this.wantsToStart() && (!this.desk.isOpen() || this.desk.count().fresh > 0 || this.wantsOther()));
  protected readonly buttonText = computed(() => {
    if (this.wantsToStart()) return 'Starting…';
    if (this.wantsOther()) return this.desk.prompt() === FIRST ? 'Start over with our first try' : 'Start over with the newest';
    if (this.desk.isOpen() && this.desk.count().fresh === 0) return this.desk.isWorking() ? 'The pages are being written' : 'All 48 pages are written';
    return 'Write all 48 pages';
  });
  protected readonly seconds = computed(() => {
    const began = this.desk.startedAt();
    return began === null ? 0 : Math.max(0, Math.round(((this.desk.finishedAt() ?? this.now()) - began) / 1000));
  });
  protected readonly minutes = computed(() => Math.floor(this.seconds() / 60));
  protected readonly lines = computed(() =>
    this.desk.events().map((event) => tell(event, this.desk.page(event.page))).filter((line) => line !== null).slice(0, 11));
  private readonly gonePages = computed(() => new Set(this.engine.workers().filter((one) => one.state === 'dead' || one.state === 'frozen').map((one) => `w${one.number}`)));

  constructor() {
    const clock = setInterval(() => this.now.set(Date.now()), 500);
    inject(DestroyRef).onDestroy(() => clearInterval(clock));
  }

  protected gone(page: PageRow): boolean {
    return page.worker !== null && this.gonePages().has(page.worker);
  }

  /** Also works before PHP is up: it starts as soon as it can. */
  protected async start(): Promise<void> {
    const again = this.wantsOther();
    this.wantsToStart.set(true);
    if (again) void this.desk.restart();
    this.mat().nativeElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
    while (!this.desk.isOpen() && this.engine.state() !== 'failed') await new Promise((resolve) => setTimeout(resolve, 80));
    if (this.desk.isOpen()) await this.desk.startAll();
    this.wantsToStart.set(false);
  }
}
