import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Engine } from './engine';
import { Session } from './session';
import type { Copy, DeskAnswer, EventLine, PageRow, Status, WholePage } from './types';

const IN_WORK: Status[] = ['writing', 'checking', 'drawing', 'publishing'];
const DONE: Status[] = ['new', 'live', 'held'];
/** The versions of the AI's instructions that a visitor can choose from. */
export const NEWEST = 3;
export const FIRST = 1;

/** The state of all pages. Asks the API what is new since the last time, as long as something is going on. */
@Injectable({ providedIn: 'root' })
export class Desk {
  private readonly http = inject(HttpClient);
  private readonly engine = inject(Engine);
  private readonly session = inject(Session);

  private readonly rows = signal<ReadonlyMap<number, PageRow>>(new Map());
  readonly events = signal<EventLine[]>([]);
  readonly aiPausedUntil = signal<number | null>(null);
  readonly isOpen = signal(false);
  readonly startedAt = signal<number | null>(null);
  readonly finishedAt = signal<number | null>(null);
  /** The instructions for the next run, and the ones this run got. */
  readonly prompt = signal(NEWEST);
  readonly usedPrompt = signal<number | null>(null);

  readonly pages = computed(() => [...this.rows().values()].sort((a, b) => a.id - b.id));
  readonly bySlug = computed(() => new Map(this.pages().map((page) => [page.slug, page])));
  readonly held = computed(() => this.pages().filter((page) => page.status === 'held'));
  readonly count = computed(() => {
    const pages = this.pages();
    const of = (...statuses: Status[]) => pages.filter((page) => statuses.includes(page.status)).length;
    const [fresh, live, held, inWork] = [of('new'), of('live'), of('held'), of(...IN_WORK)];
    return { all: pages.length, fresh, live, held, inWork, waiting: pages.length - fresh - live - held - inWork };
  });
  readonly isWorking = computed(() => this.pages().some((page) => !DONE.includes(page.status)));

  private cursor = 0;
  private seen = -1;
  /** Goes up with every restart, so that the old loop knows it is over. */
  private round = 0;
  private readonly listeners = new Set<(event: EventLine) => void>();

  /** Starts PHP, signs in and shows the board. After this it keeps itself up to date. */
  async open(): Promise<void> {
    if (!(await this.engine.start())) return;
    await this.session.signIn('editor');
    await this.refresh();
    this.isOpen.set(true);
    void this.follow(++this.round);
  }

  /** A new PHP with a new database: all pages are empty again. */
  async restart(): Promise<void> {
    this.round++;
    this.engine.stop();
    this.session.forget();
    this.cursor = 0;
    this.isOpen.set(false);
    this.events.set([]);
    this.startedAt.set(null);
    this.finishedAt.set(null);
    this.usedPrompt.set(null);
    this.aiPausedUntil.set(null);
    this.rows.update((rows) => new Map([...rows].map(([id, row]) => [id, { ...row, status: 'new', worker: null, photo: null, drafts: 0, revision: 0, why: null } satisfies PageRow])));
    await this.open();
  }

  page(id: number): PageRow | undefined {
    return this.rows().get(id);
  }

  onEvent(listener: (event: EventLine) => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  async startAll(): Promise<void> {
    const now = Date.now();
    const prompt = this.prompt();
    await firstValueFrom(this.http.post('/api/desk/start', { prompt }));
    this.usedPrompt.set(prompt);
    // Not before the answer: until then all pages are still new, which looks the same as all being done.
    this.startedAt.set(now);
    this.finishedAt.set(null);
    await this.refresh();
  }

  whole(id: number): Promise<WholePage> {
    return firstValueFrom(this.http.get<WholePage>(`/api/pages/${id}`));
  }

  fillIn = (page: PageRow, fact: string, value: string) => this.decide(page, 'put', 'facts', { fact, value });
  correct = (page: PageRow) => this.decide(page, 'post', 'corrections', {});
  rewrite = (page: PageRow, copy: Copy) => this.decide(page, 'put', 'copy', { copy });
  writeAgain = (page: PageRow) => this.decide(page, 'post', 'another-draft', {});
  approve = (page: PageRow, reason: string) => this.decide(page, 'post', 'approval', { reason });

  /** Every decision names the ticket that was on the screen, so nobody undoes another person's work without noticing. */
  private async decide(page: PageRow, method: 'post' | 'put', what: string, body: object): Promise<PageRow> {
    try {
      const row = await firstValueFrom(this.http.request<PageRow>(method, `/api/pages/${page.id}/${what}`, { body: { ...body, ticket: page.ticket } }));
      this.finishedAt.set(null);
      return row;
    } catch (error) {
      const said = error instanceof HttpErrorResponse ? (error.error as { message?: string } | null)?.message : undefined;
      throw new Error(said ?? 'That didn’t work. Please try again.');
    } finally {
      await this.refresh();
    }
  }

  async refresh(): Promise<void> {
    const seen = this.engine.pulse();
    const news = await firstValueFrom(this.http.get<DeskAnswer>('/api/desk', { params: { since: this.cursor } }));
    this.seen = seen;
    this.cursor = news.cursor;
    this.aiPausedUntil.set(news.aiPausedUntil);
    if (news.pages.length > 0) {
      const rows = new Map(this.rows());
      for (const page of news.pages) rows.set(page.id, page);
      this.rows.set(rows);
    }
    if (news.events.length > 0) {
      this.events.update((events) => [...news.events.toReversed(), ...events].slice(0, 200));
      for (const event of news.events) for (const listener of this.listeners) listener(event);
    }
    if (this.startedAt() !== null && this.finishedAt() === null && !this.isWorking()) this.finishedAt.set(Date.now());
  }

  private async follow(round: number): Promise<void> {
    let quiet = 0;
    while (round === this.round) {
      await new Promise((resolve) => setTimeout(resolve, 280));
      if (round !== this.round) return;
      // Nothing happened in there since the last look: ask only now and then.
      if (this.engine.pulse() === this.seen && ++quiet < 8) continue;
      quiet = 0;
      try {
        await this.refresh();
      } catch (error) {
        console.warn('No answer from the desk, trying again.', error);
      }
    }
  }
}
