import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { CutOff, Engine, ignoreCutOff } from './engine';
import { Session } from './session';
import type { Copy, DeskAnswer, EventLine, PageRow, Status, WholePage } from './types';

const IN_WORK: Status[] = ['writing', 'checking', 'drawing', 'publishing'];
const WAITING: Status[] = ['waiting', 'written', 'approved', 'drawn'];
const DONE: Status[] = ['new', 'live', 'held'];
/** The versions of the AI's instructions that a visitor can choose from. */
export const NEWEST = 4;
export const FIRST = 1;

/** The state of all pages. Asks the API what is new since the last time, as long as something is going on. */
@Injectable({ providedIn: 'root' })
export class Desk {
  private readonly http = inject(HttpClient);
  private readonly engine = inject(Engine);
  private readonly session = inject(Session);

  private readonly rows = signal<ReadonlyMap<number, PageRow>>(new Map());
  /** How many pages are in each state. The server counts them: it may have many more than it sends. */
  private readonly counts = signal<DeskAnswer['counts']>({});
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
    const counts = this.counts();
    const of = (...statuses: Status[]) => statuses.reduce((sum, status) => sum + (counts[status] ?? 0), 0);
    return { fresh: of('new'), live: of('live'), held: of('held'), inWork: of(...IN_WORK), waiting: of(...WAITING) };
  });
  readonly isWorking = computed(() => this.pages().some((page) => !DONE.includes(page.status)));

  private cursor = 0;
  /** The numbers of all events so far: the server sends the last ones again, or it could miss one that was saved late. */
  private readonly known = new Set<number>();
  private seen = -1;
  /** Goes up with every restart, so that the old loop knows it is over. */
  private round = 0;
  private readonly listeners = new Set<(event: EventLine) => void>();
  private readonly restartListeners = new Set<() => void>();

  /** Starts PHP, signs in and shows the board. After this it keeps itself up to date. */
  async open(): Promise<void> {
    const round = this.round;
    if (!(await this.engine.start())) return;
    await this.session.signIn('editor');
    if (round === this.round) await this.refresh();
    if (round !== this.round) return;
    this.isOpen.set(true);
    void this.follow(round);
  }

  /** A new PHP with a new database: all pages are empty again. */
  async restart(): Promise<void> {
    this.round++;
    for (const listener of this.restartListeners) listener();
    this.engine.stop();
    this.session.forget();
    this.cursor = 0;
    this.known.clear();
    this.isOpen.set(false);
    this.events.set([]);
    this.startedAt.set(null);
    this.finishedAt.set(null);
    this.usedPrompt.set(null);
    this.aiPausedUntil.set(null);
    this.counts.set({});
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

  /** Calls back before a restart throws everything away. */
  onRestart(listener: () => void): void {
    this.restartListeners.add(listener);
  }

  async startAll(): Promise<void> {
    const now = Date.now();
    const prompt = this.prompt();
    const round = this.round;
    await firstValueFrom(this.http.post('/api/desk/start', { prompt })).catch(ignoreCutOff);
    if (round !== this.round) return;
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
    const round = this.round;
    try {
      return await firstValueFrom(this.http.request<PageRow>(method, `/api/pages/${page.id}/${what}`, { body: { ...body, ticket: page.ticket } }));
    } catch (error) {
      if (error instanceof CutOff) throw error;
      const said = error instanceof HttpErrorResponse ? (error.error as { message?: string } | null)?.message : undefined;
      throw new Error(said ?? 'That didn’t work. Please try again.');
    } finally {
      if (round === this.round) await this.refresh();
    }
  }

  async refresh(): Promise<void> {
    const seen = this.engine.pulse();
    const since = this.cursor;
    const news = await firstValueFrom(this.http.get<DeskAnswer>('/api/desk', { params: { since } })).catch(ignoreCutOff);
    if (news === undefined) return;
    this.seen = seen;
    this.cursor = news.cursor;
    this.aiPausedUntil.set(news.aiPausedUntil);
    this.counts.set(news.counts);
    if (news.startsOver || news.pages.length > 0) {
      const rows = new Map<number, PageRow>(news.startsOver ? [] : this.rows());
      for (const page of news.pages) rows.set(page.id, page);
      this.rows.set(rows);
    }
    if (news.cursor < since) {
      // The server went back to an older copy of its database: from there on it gives the numbers that we know to other events.
      this.known.clear();
      this.events.set([]);
    }
    const fresh = news.events.filter((event) => !this.known.has(event.id));
    if (fresh.length > 0) {
      for (const event of fresh) this.known.add(event.id);
      this.events.update((events) => [...fresh, ...events].toSorted((a, b) => b.id - a.id).slice(0, 200));
      for (const event of fresh) for (const listener of this.listeners) listener(event);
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
