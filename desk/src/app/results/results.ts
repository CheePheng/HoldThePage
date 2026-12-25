import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, signal } from '@angular/core';
import table from '../../proof/big-table.json';
import checks from '../../proof/checks.json';
import careless from '../../proof/kill-careless.json';
import kill from '../../proof/kill-tickets.json';
import prompts from '../../proof/prompts.json';
import run from '../../proof/run.json';
import watched from '../../proof/watch.json';
import { change } from './change';

/** What each version of the instructions was about, in one sentence. */
const WHATS_NEW = [
  'What most people would type: write a friendly page that ranks well on Google.',
  'Only facts from the fact sheet, nothing invented, and a list of praise it may not use.',
  'Written the way a neighbour would tell you about the place.',
  'Every shop’s manager answered one more question, and the page opens with that.',
];
const STATES: Record<string, string> = { fine: 'Fine', look: 'Look at it', broken: 'Broken' };
/** The watcher's newest result, once it has run on GitHub. The one that was built in may be older. */
const NEWEST = 'https://raw.githubusercontent.com/CheePheng/HoldThePage/proof/watch.json';

interface Checks {
  pages: number;
  hidden: number;
  found: number;
  noMistakes: number;
  missed: { before: string; after: string }[];
  /** Rounds from before: what was found at first, and what is found now that the checks have learned from them. */
  earlier: { round: number; found: number; hidden: number; foundNow: number }[];
}

/** Everything that was measured, for people who don't want to take somebody's word for it. */
@Component({
  selector: 'app-results',
  imports: [DatePipe, DecimalPipe],
  template: `
    <header>
      <h1>Test results</h1>
      <p>
        Everything here was measured, nothing is an estimate. These numbers are from {{ run.at | date: 'd MMMM y' }} and come from {{ run.where }}.
        @if (run.url) {
          <a [href]="run.url" target="_blank" rel="noopener">See that run</a>
        }
      </p>
    </header>

    <section id="instructions">
      <div>
        <h2>Better instructions took the AI from {{ first.passed }} good page to {{ best.passed }}</h2>
        <p>
          The same AI wrote the first draft for every shop, once with each version of the instructions. Each mark is one page. A green one could go
          online as it was. A red one had a mistake, or was full of praise that nobody can prove.
        </p>
        <p>
          Version 2 fixed the mistakes, but its pages sounded alike: half of them shared {{ second.alike.median }}% of their wording or more with another shop’s
          page. So the later versions are about that.
        </p>
      </div>
      <ol class="versions">
        @for (one of versions; track one.version) {
          <li>
            <h3>{{ one.version }}. {{ one.label }}</h3>
            <p class="soft">{{ whatsNew[one.version - 1] }}</p>
            <div class="strip" role="img" [attr.aria-label]="one.passed + ' of ' + one.drafts + ' first drafts were good'">
              @for (page of one.pages; track page.shop) {
                <i [class.good]="page.good" [title]="page.shop + ': ' + page.score + ' of 100 points'"></i>
              }
            </div>
            <p class="numbers">
              <span><b>{{ one.passed }}</b> of {{ one.drafts }} good at the first try</span>
              <span><b>{{ one.alike.median }}%</b> the same wording as the page most like it</span>
            </p>
            <details>
              <summary>Read these instructions</summary>
              <pre class="typed">{{ one.body }}</pre>
            </details>
          </li>
        }
      </ol>
    </section>

    @if (checks.hidden > 0) {
      <section>
        <div>
          <h2>The check found {{ checks.found }} of {{ checks.hidden }} hidden mistakes</h2>
          <p>
            Good pages say nothing about a check. So we asked an AI to hide three mistakes in each of {{ checks.pages }} finished pages, as small and
            believable as it could, and tried them one at a time. All of them were read first: {{ checks.noMistakes }} turned out to be no mistake at all
            and don’t count.
          </p>
          @for (one of checks.earlier; track one.round) {
            <h3>The first time, it was {{ one.found }} of {{ one.hidden }}</h3>
            <p>
              Most of what the check missed were things that the shop doesn’t have, slipped into a list: fabric repair, coffee, paying by app. So we wrote
              one more small check for that, and now all of them together find {{ one.foundNow }} of the same {{ one.hidden }}. But that only shows that they
              have learned them. So the AI had to hide new ones, and the number at the top is about those.
            </p>
          }
          <h3>It was wrong about right pages, too</h3>
          <p>
            Two pages said “9 machines, 11 dryers”. The check took the dryers for washers, and one time the AI then “corrected” the right number to a wrong
            one. Another page said “Washers from RM 5.50 and dryers from RM 1”. The check took RM 5.50 for the price of drying, the AI wrote the same right
            sentence three times, and the page was held. We noticed when we read the held pages beside their fact sheets. Now there are tests for both.
          </p>
        </div>
        <div>
          <h3>What it missed</h3>
          <ul class="missed typed">
            @for (one of missed; track $index) {
              <li>{{ one.start }}@if (one.gone) {&ngsp;<s>{{ one.gone }}</s>}@if (one.came) {@if (!one.came.startsWith(',')) {&ngsp;}<ins>{{ one.came }}</ins>}{{ one.end }}</li>
            }
          </ul>
          <h3>What no check can see</h3>
          <p>
            We also read all 48 first drafts beside their fact sheets. The facts about the shops were right. But in four of them the AI had misunderstood the
            story about the cat. One manager wrote that Santan lives in a box from the post office, and the page says “Santan lives in a post office box”.
            No rule notices that, so somebody should still read each page once.
          </p>
        </div>
      </section>
    }

    <section>
      <div>
        <h2>{{ kill.kills }} workers were killed, and all {{ kill.pages | number }} pages went online once</h2>
        <p>
          {{ kill.workers }} workers made {{ kill.pages | number }} pages on a real {{ database }} database. Meanwhile a script killed one of them every 0.4
          seconds, wherever it was in its work. Some answers came so late that another worker already had the page.
        </p>
        <p>
          Whoever takes a page gets a ticket with the next number, and only the newest ticket counts. The same test without tickets shows what they prevent.
          Both runs also look for pages that lost their place in the queue, so the tickets are the only difference.
        </p>
        <h3>The first run lost two pages</h3>
        <p>
          A worker that came back too late was turned away, as it should be. But the queue then deleted its job, which by that time belonged to the next
          worker. When that one was killed too, nobody was left who knew about the page. Reading the code hadn’t shown us that.
        </p>
      </div>
      <div class="scroll">
        <table>
          <thead>
            <tr><td></td><th scope="col">With tickets</th><th scope="col">Without</th></tr>
          </thead>
          <tbody>
            <tr><th scope="row">Workers killed</th><td>{{ kill.kills }}</td><td>{{ careless.kills }}</td></tr>
            <tr><th scope="row">Late workers turned away</th><td>{{ kill.refused }}</td><td>{{ careless.refused }}</td></tr>
            @for (row of mishaps; track row.what) {
              <tr>
                <th scope="row">{{ row.what }}</th>
                <td><b [class]="row.tickets === 0 ? 'good' : 'bad'">{{ row.tickets }}</b></td>
                <td><b [class]="row.without === 0 ? 'good' : 'bad'">{{ row.without }}</b></td>
              </tr>
            }
          </tbody>
        </table>
        <details>
          <summary>For engineers</summary>
          <p>
            {{ kill.database }}, queue in {{ kill.queue }}, {{ kill.machine }}. SIGKILL to a random worker every 400 ms, 3% of the AI’s answers later than the
            queue’s retry_after. pages:rescue runs every few seconds in both. The website was asked again for {{ kill.website.askedAgain }} pages it already had
            and changed nothing, because every request carries its revision.
            @if (careless.tries > 1) {
              The run without tickets is number {{ careless.tries }}: before it, nothing had happened twice.
            }
          </p>
        </details>
      </div>
    </section>

    <section>
      <div>
        <h2>With {{ table.pages | number }} pages, the database answers the wall in {{ wallMs / 1000 | number: '1.2-2' }} seconds</h2>
        <p>
          Forty-eight pages are quick whatever you do. So we filled the database with {{ table.pages | number }} pages and {{ table.events | number }} lines of
          history, and counted how many rows it has to read for each question.
        </p>
        <p>
          When the wall opens, it asks for the first {{ table.wall.shows }} pages, the newest lines of the history, and how many pages are in each state. For more
          pages than fit on a wall, the server also has a list with 50 pages a screen. This dashboard doesn’t use it.
        </p>
        <h3>Adding an index while people work</h3>
        <p>
          An index is like the one at the end of a book: with it, the database doesn’t have to read everything. MySQL can add an index while people save: the
          longest save took {{ table.index.online.longestWaitMs / 1000 | number: '1.1-2' }} seconds. If it has to copy the table, as some other changes do,
          nobody can save for {{ table.index.copying.longestWaitMs / 1000 | number: '1.1-1' }} seconds.
        </p>
      </div>
      <div class="scroll">
        <table>
          <thead>
            <tr><td></td><th scope="col">Rows read</th><th scope="col">Time</th></tr>
          </thead>
          <tbody>
            @for (row of questions; track row.what) {
              <tr>
                <th scope="row">{{ row.what }}</th>
                <td>{{ row.rowsRead | number }}</td>
                <td>{{ row.ms | number: (row.ms < 1 ? '1.2-2' : '1.0-0') }} ms</td>
              </tr>
            }
          </tbody>
        </table>
        <p class="soft note">Counting is the slowest thing the wall asks for. With many people looking, those counts belong in a table of their own.</p>
        <details>
          <summary>For engineers</summary>
          @for (row of questions; track row.what) {
            <h4>{{ row.what }}</h4>
            <pre class="typed">{{ row.sql }}

{{ row.plan }}</pre>
          }
        </details>
      </div>
    </section>

    <section>
      <div>
        <h2>A watcher looks at real websites</h2>
        <p>
          A page can break after it went online. So a watcher visits websites: these are my other demos. It asks two services whether the name leads anywhere,
          reads the certificate, asks the registry how long the domain is paid for, and opens the page in a real browser.
        </p>
        <p>It is set up to run on GitHub every morning, and a broken site makes that run fail. The table shows its newest result.</p>
      </div>
      <div class="scroll">
        <table class="sites">
          <caption>Looked at on {{ watch().at | date: 'd MMMM y, HH:mm' }}</caption>
          <thead>
            <tr><td></td><th scope="col">State</th><th scope="col">Shows up after</th><th scope="col">Certificate until</th></tr>
          </thead>
          <tbody>
            @for (site of watch().sites; track site.name) {
              <tr>
                <th scope="row"><a [href]="site.url" target="_blank" rel="noopener">{{ site.name }}</a></th>
                <td>
                  <b [class]="site.state">{{ states[site.state] }}</b>
                  @for (line of site.says; track line) {
                    <span class="soft">{{ line }}</span>
                  }
                </td>
                <td>{{ (site.browser.largestMs ?? 0) / 1000 | number: '1.1-1' }} s</td>
                <td>{{ site.certificate.until | date: 'd MMM y' }}</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
    </section>
  `,
  styles: `
    :host {
      display: block;
      max-width: 1440px;
      margin: 0 auto;
      padding: 18px 24px 0;
    }
    header p {
      max-width: 70ch;
      margin-top: 12px;
      font-size: 17px;
    }
    h1 {
      font-size: clamp(30px, 3.3vw, 46px);
      font-weight: 850;
    }
    section {
      display: grid;
      grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
      gap: 26px 72px;
      margin-top: 52px;
      padding-top: 26px;
      border-top: 3px solid var(--ink);
      scroll-margin-top: 12px;
    }
    h2 {
      margin-bottom: 14px;
      font-size: clamp(23px, 2.2vw, 30px);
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

    .versions {
      display: grid;
      gap: 26px;
    }
    .versions h3 {
      margin: 0;
    }
    .versions .soft {
      font-size: 15px;
    }
    .strip {
      display: grid;
      grid-template-columns: repeat(48, minmax(0, 1fr));
      gap: 3px;
      margin: 9px 0 7px;
    }
    .strip i {
      display: block;
      aspect-ratio: 3 / 4;
      border: 1.5px solid var(--red);
      border-radius: 1px;
      background: var(--paper);
    }
    .strip .good {
      border-color: var(--good);
      background: var(--good);
    }
    .numbers {
      display: flex;
      flex-wrap: wrap;
      gap: 2px 28px;
      max-width: none;
      font-size: 15px;
    }
    .numbers b {
      font-size: 19px;
      font-weight: 800;
      font-variant-numeric: tabular-nums;
    }
    details {
      margin-top: 10px;
      font-size: 15px;
    }
    summary {
      width: fit-content;
      min-height: 32px;
      padding: 4px 0;
      cursor: pointer;
      text-decoration: underline;
      text-underline-offset: 3px;
    }
    pre {
      overflow-x: auto;
      margin: 6px 0 14px;
      padding: 16px 18px;
      background: var(--paper);
      font-size: 14px;
      line-height: 1.45;
      white-space: pre-wrap;
    }
    h4 {
      margin: 12px 0 0;
      font-size: 14px;
    }

    .scroll {
      overflow-x: auto;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      font-variant-numeric: tabular-nums;
    }
    caption {
      padding-bottom: 6px;
      color: var(--soft);
      font-size: 14px;
      text-align: left;
    }
    th,
    td {
      padding: 10px 14px 10px 0;
      border-bottom: 1px solid var(--line);
      font-weight: 400;
      text-align: left;
      vertical-align: top;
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
    tbody td {
      white-space: nowrap;
    }
    td b.good,
    b.fine {
      color: var(--good);
    }
    td b.bad,
    b.broken {
      color: var(--red);
    }
    .sites td span {
      display: block;
      min-width: 24ch;
      font-size: 14px;
      white-space: normal;
    }
    .note {
      margin-top: 10px;
      font-size: 14px;
    }
    .missed {
      display: grid;
      gap: 12px;
      margin-top: 8px;
      font-size: 15px;
      line-height: 1.4;
    }
    .missed s {
      color: var(--soft);
    }
    .missed ins {
      padding: 1px 3px;
      background: var(--red-wash);
      color: var(--red);
      text-decoration: none;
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
      .strip {
        grid-template-columns: repeat(24, minmax(0, 1fr));
      }
      summary {
        min-height: 40px;
        padding: 8px 0;
      }
      th,
      td {
        padding-right: 10px;
        font-size: 15px;
      }
    }
  `,
})
export class Results {
  protected readonly run = run as { at: string; where: string; url: string | null };
  protected readonly whatsNew = WHATS_NEW;
  protected readonly versions = prompts.filter((one) => one.drafts > 0);
  protected readonly first = this.versions[0]!;
  protected readonly second = this.versions[1]!;
  protected readonly best = this.versions.at(-1)!;

  protected readonly checks: Checks = checks;
  protected readonly missed = this.checks.missed.map((one) => change(one.before, one.after));

  protected readonly kill = kill;
  protected readonly careless = careless;
  protected readonly database = kill.database.split(' ')[0];
  protected readonly mishaps = [
    { what: 'Pages with two first drafts', tickets: kill.pagesWithTwoFirstDrafts, without: careless.pagesWithTwoFirstDrafts },
    { what: 'Pages that went online twice', tickets: kill.website.changedTwice, without: careless.website.changedTwice },
    { what: 'Pages lost', tickets: kill.pages - kill.live, without: careless.pages - careless.live },
  ];

  protected readonly table = table;
  protected readonly wallMs = table.wall.pages.ms + table.wall.events.ms + table.wall.counts.ms;
  protected readonly questions = [
    { what: `The wall opens: the first ${table.wall.shows} pages with their shops and pictures`, ...table.wall.pages },
    { what: 'The wall opens: the newest lines of the history', ...table.wall.events },
    { what: 'While it is open: what is new', ...table.poll },
    { what: 'Every time: how many pages are in each state', ...table.wall.counts },
    { what: 'The list of the pages online, newest first', ...table.list.with },
    { what: 'The same without its index', ...table.list.without },
    { what: `Screen ${table.deep.screen.toLocaleString('en')} of that list, going on after the last row`, ...table.deep.cursor },
    { what: 'The same by skipping what comes before', ...table.deep.offset },
  ];

  protected readonly states = STATES;
  protected readonly watch = signal(watched);

  constructor() {
    void this.loadNewest();
  }

  private async loadNewest(): Promise<void> {
    try {
      const answer = await fetch(NEWEST);
      if (!answer.ok) return;
      const newest = (await answer.json()) as typeof watched;
      if (newest.at > this.watch().at) this.watch.set(newest);
    } catch {
      // Without a connection the built-in result stays.
    }
  }
}
