import { DecimalPipe } from '@angular/common';
import { Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Engine } from '../core/engine';
import { Ask } from './ask';

const STEPS = [
  {
    title: 'An AI writes it',
    text: 'It gets the shop’s fact sheet and our instructions, nothing else.',
    but: 'No answer?',
    then: 'It asks again. After three failures in a row no worker asks that AI for a while, so nobody hammers a service that is down.',
  },
  {
    title: 'The page is checked',
    text: 'Not by an AI. Seventeen checks in ordinary code compare every price, time, name and number with the fact sheet.',
    but: 'A mistake?',
    then: 'The AI gets the sentence back with the right value beside it. After three drafts, a person decides.',
  },
  {
    title: 'Another AI paints the cat',
    text: 'And a third one looks at the picture: one cat, the right colour, no writing, no people.',
    but: 'The wrong cat?',
    then: 'It paints again, three times at most. After that the page goes online without a picture.',
  },
  {
    title: 'It goes online',
    text: 'The page is sent to the client’s website, together with its version number.',
    but: 'Sent twice?',
    then: 'The website already has that version, so it changes nothing.',
  },
];

const REAL = [
  { what: 'The program', here: 'Laravel, all of it', server: 'The same files' },
  { what: 'The workers', here: 'Processes of “queue:work”, each with a PHP of its own', server: 'The same, as many as you like' },
  { what: 'The database', here: 'SQLite, gone when you close the tab', server: 'MySQL' },
  { what: 'The queue', here: 'A table in that database', server: 'Redis' },
  { what: 'The AIs', here: 'Recorded answers of real models, played six times as fast', server: 'Asked live' },
  { what: 'The client’s website', here: 'Kept in this tab', server: 'Another server with an API' },
];

const REPO = 'https://github.com/CheePheng/HoldThePage/blob/main/';
const CODE = [
  { file: 'api/app/Desk/Desk.php', why: 'The tickets: a row lock, a counter, and who may take and hand in what.' },
  { file: 'api/app/Jobs/Middleware/KeepTheJob.php', why: 'Ten lines that keep a page alive when a late worker and its successor both fail.' },
  { file: 'api/app/Checking/Checker.php', why: 'How a draft becomes a list of findings and a score. Each check beside it is one small class.' },
  { file: 'api/app/Repositories/PageRepository.php', why: 'Every question the dashboard asks, without one query per row.' },
  { file: 'api/tests/Desk/TicketTest.php', why: 'Workers that die, freeze, come back late or do everything twice.' },
  { file: 'api/tests/Desk/StormTest.php', why: 'Four workers, the scheduler and a person at once. A dice decides who goes on, who dies and what breaks.' },
  { file: 'scripts/kill-test.mjs', why: 'Kills a worker every 0.4 seconds while 1,000 pages are made, and counts what is left.' },
  { file: 'engine/src/crew.ts', why: 'Starts, freezes and kills PHP processes in the browser.' },
];

@Component({
  selector: 'app-how',
  imports: [Ask, DecimalPipe, RouterLink],
  template: `
    <header>
      <h1>How it works</h1>
      <p>
        This is no mock-up. A real web server, its {{ workers() }} workers and its database are running inside this browser tab, so you can break them as often as
        you like without breaking anything for anybody else. Only the AIs’ answers are recordings.
      </p>
    </header>

    <section>
      <div>
        <h2>Four steps, and a way out of each</h2>
        <p>Every page takes the same way. Each step is a job of its own in a queue, and whichever worker is free takes the next one.</p>
        <p>Pages that are nearly done go first. That way the website fills up from the start, and not all at once at the end.</p>
      </div>
      <ol class="slip">
        @for (step of steps; track step.title) {
          <li>
            <div>
              <h3>{{ $index + 1 }}. {{ step.title }}</h3>
              <p>{{ step.text }}</p>
            </div>
            <p><b>{{ step.but }}</b> {{ step.then }}</p>
          </li>
        }
      </ol>
    </section>

    <section>
      <div>
        <h2>Tickets keep two workers off the same page</h2>
        <p>
          A worker that takes a page also gets a ticket. If nothing comes back for 8 seconds, the page goes to somebody else with the next number. Only the
          newest ticket counts.
        </p>
        <p>So a worker may die, freeze or be slow. No page waits for it, and nothing goes online twice.</p>
        <p><a routerLink="/">Try it on the wall</a>, under “What happens if…”.</p>
      </div>
      <figure aria-label="Worker 1 takes ticket 1 and freezes. After 8 seconds worker 2 gets ticket 2. Worker 1 wakes up after 11 seconds and is refused. Worker 2 hands in its work.">
        <div class="lane" aria-hidden="true">
          <b>Worker 1</b>
          <span class="bar" style="grid-column: 1 / 7">Ticket 1</span>
          <span class="bar ice" style="grid-column: 7 / 24">freezes</span>
          <span class="end no" style="grid-column: 24 / -1">Too late</span>
        </div>
        <div class="lane" aria-hidden="true">
          <b>Worker 2</b>
          <span class="bar" style="grid-column: 17 / 26">Ticket 2</span>
          <span class="end" style="grid-column: 26 / -1">Handed in</span>
        </div>
        <div class="lane times" aria-hidden="true">
          <span style="grid-column: 1 / 9">0 s</span>
          <span style="grid-column: 17 / 23">8 s</span>
          <span style="grid-column: 24 / -1">11 s</span>
        </div>
      </figure>
    </section>

    <section>
      <div>
        <h2>What is real here, and what isn’t</h2>
        <p>
          The program is the one that would run for a client, file by file. Around it, a few things are smaller, and the AIs’ answers are recordings: a live AI
          would cost money for every visitor.
        </p>
        <p>
          The recordings were made by this same program: the first drafts, the AI’s corrections, and the second versions that a person asked for. When you
          ask for more than that, an old one is played again, and the page says so.
        </p>
      </div>
      <div class="scroll">
        <table>
          <thead>
            <tr><td></td><th scope="col">In this tab</th><th scope="col">On a server</th></tr>
          </thead>
          <tbody>
            @for (row of real; track row.what) {
              <tr><th scope="row">{{ row.what }}</th><td>{{ row.here }}</td><td>{{ row.server }}</td></tr>
            }
          </tbody>
        </table>
      </div>
    </section>

    <section>
      <div>
        <h2>For engineers: ask the server yourself</h2>
        @if (engine.facts(); as facts) {
          <p>
            PHP {{ facts.php }}, compiled to WebAssembly, runs Laravel {{ facts.laravel }} in a Web Worker: {{ facts.files | number }} files, unpacked into memory.
            From loading PHP to the first answer it took {{ (facts.took.php + facts.took.files + facts.took.first) / 1000 | number: '1.1-1' }} seconds in your browser.
          </p>
        } @else if (engine.state() !== 'failed') {
          <p>PHP is still starting in your browser.</p>
        }
        <p>These requests go through its routes, middleware, policies and Eloquent like on any server. The panel shows the SQL too.</p>
        <h3>One thing a browser can’t do</h3>
        <p>
          On a server, row locks keep two workers apart. PHP in a browser gets every file lock it asks for, and three workers once took the same page with the
          same ticket. So here only one PHP runs at a time, from one answer of the AI to its next question.
        </p>
      </div>
      <div>
        <app-ask />
        <h3>What the workers print</h3>
        <pre class="typed" tabindex="0" aria-label="Output of the workers">{{ output() }}</pre>
      </div>
    </section>

    <section>
      <div>
        <h2>Code worth reading</h2>
        <p>If you only have five minutes, start at the top.</p>
      </div>
      <ul class="code">
        @for (one of code; track one.file) {
          <li>
            <a class="typed" [href]="repo + one.file" target="_blank" rel="noopener">{{ one.file }}</a>
            <p class="soft">{{ one.why }}</p>
          </li>
        }
      </ul>
    </section>
    <p class="soft licences">
      PHP runs in the browser thanks to <a href="https://github.com/WordPress/wordpress-playground" target="_blank" rel="noopener">PHP-WASM</a> (GPL).
      <a href="licences.txt" target="_blank">All open-source parts and their licences</a>
    </p>
  `,
  styles: `
    :host {
      display: block;
      max-width: 1440px;
      margin: 0 auto;
      padding: 18px 24px 0;
    }
    h1 {
      font-size: clamp(30px, 3.300vw, 46px);
      font-weight: 850;
    }
    header p {
      max-width: 70ch;
      margin-top: 12px;
      font-size: 17px;
    }
    section {
      display: grid;
      grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
      gap: 26px 72px;
      margin-top: 52px;
      padding-top: 26px;
      border-top: 3px solid var(--ink);
    }
    h2 {
      margin-bottom: 14px;
      font-size: clamp(23px, 2.200vw, 30px);
    }
    h3 {
      margin-top: 22px;
      font-size: 17px;
      letter-spacing: -0.01em;
    }
    h3 + p {
      margin-top: 4px;
    }
    p {
      max-width: 62ch;
    }
    p + p {
      margin-top: 10px;
    }

    .slip li {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px 40px;
      padding: 18px 0;
      border-bottom: 1px solid var(--line);
    }
    .slip li:first-child {
      padding-top: 0;
    }
    .slip h3 {
      margin: 0;
      line-height: 1.45;
    }

    figure {
      display: grid;
      gap: 10px;
      align-content: start;
      font-size: 15px;
      font-weight: 600;
    }
    .lane {
      display: grid;
      grid-template-columns: repeat(32, minmax(0, 1fr));
      align-items: center;
      row-gap: 5px;
    }
    .lane b {
      grid-column: 1 / -1;
      font-weight: 700;
    }
    .lane span {
      white-space: nowrap;
    }
    .bar {
      overflow: hidden;
      height: 40px;
      padding: 8px 10px;
      background: var(--ink);
      color: var(--paper);
      line-height: 24px;
    }
    .ice {
      border: 1.5px dashed var(--soft);
      border-left: 0;
      background: none;
      color: var(--soft);
      line-height: 21px;
    }
    .end {
      padding-left: 10px;
      color: var(--good);
      font-weight: 700;
    }
    .end.no {
      color: var(--red);
    }
    .times {
      padding-top: 6px;
      border-top: 1.5px solid var(--ink);
      color: var(--soft);
      font-weight: 400;
      font-variant-numeric: tabular-nums;
    }

    .scroll {
      overflow-x: auto;
    }
    table {
      width: 100%;
      border-collapse: collapse;
    }
    th,
    td {
      padding: 10px 24px 10px 0;
      border-bottom: 1px solid var(--line);
      font-weight: 400;
      text-align: left;
      vertical-align: top;
    }
    tbody th {
      font-weight: 650;
    }
    thead th {
      padding-top: 0;
      border-color: var(--ink);
      font-weight: 700;
    }
    thead td {
      padding: 0;
      border-color: var(--ink);
    }

    pre {
      overflow: auto;
      height: 220px;
      margin: 10px 0 0;
      padding: 14px 18px;
      background: var(--paper);
      font-size: 14px;
      line-height: 1.45;
      white-space: pre-wrap;
    }

    .code {
      display: grid;
      gap: 14px;
    }
    .code a {
      overflow-wrap: anywhere;
    }
    .code p {
      font-size: 15px;
    }
    .licences {
      max-width: none;
      margin-top: 52px;
      font-size: 14px;
    }

    @media (max-width: 1000px) {
      section {
        grid-template-columns: minmax(0, 1fr);
        margin-top: 40px;
      }
    }
    @media (max-width: 700px) {
      :host {
        padding: 10px 16px 0;
      }
      .slip li {
        grid-template-columns: minmax(0, 1fr);
      }
      figure {
        font-size: 13px;
      }
      .bar {
        padding-inline: 5px;
      }
      .end {
        padding-left: 6px;
      }
      th,
      td {
        padding-right: 12px;
        font-size: 15px;
      }
    }
  `,
})
export class How {
  protected readonly engine = inject(Engine);
  protected readonly steps = STEPS;
  protected readonly real = REAL;
  protected readonly code = CODE;
  protected readonly repo = REPO;
  protected readonly workers = computed(() => ['no', 'one', 'two', 'three', 'four'][this.engine.facts()?.workers ?? 4]);
  protected readonly output = computed(() => this.engine.output().toReversed().join('\n') || 'Nothing yet. They print a line for every job.');
}
