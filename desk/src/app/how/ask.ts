import { HttpClient, HttpErrorResponse, type HttpResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Desk } from '../core/desk';
import { Engine, ignoreCutOff } from '../core/engine';
import { Session } from '../core/session';
import type { Person } from '../core/types';

interface Question {
  text: string;
  method: 'GET' | 'POST' | 'PUT';
  url: string;
  body?: object;
  as: Person['role'] | 'nobody';
  /** what to look at in the answer */
  note: string;
}
interface Reply {
  status: number;
  ms: number;
  json: string;
  sql: string[];
}

/** Sends real requests to the Laravel in this tab, and shows what came back and what it asked its database. */
@Component({
  selector: 'app-ask',
  template: `
    <div class="questions" role="group" aria-label="Requests to try">
      @for (one of questions(); track one.text) {
        <button type="button" [disabled]="!desk.isOpen() || isBusy()" [attr.aria-pressed]="asked()?.text === one.text" (click)="send(one)">{{ one.text }}</button>
      }
    </div>
    @if (asked(); as asked) {
      <p class="line typed"><b>{{ asked.method }}</b> {{ asked.url }}</p>
      @if (reply(); as reply) {
        <p class="numbers" aria-live="polite">
          <b [class.no]="reply.status >= 400">{{ reply.status }}</b> in {{ reply.ms }} ms,
          {{ reply.sql.length === 1 ? 'one query' : reply.sql.length + ' queries' }}. {{ asked.note }}
        </p>
        <pre class="typed" tabindex="0" aria-label="The answer">{{ reply.json }}</pre>
        @if (reply.sql.length > 0) {
          <details>
            <summary>{{ reply.sql.length === 1 ? 'The query' : 'The ' + reply.sql.length + ' queries' }}</summary>
            <ol class="typed">
              @for (query of reply.sql; track $index) {
                <li>{{ query }}</li>
              }
            </ol>
          </details>
        }
      }
    }
  `,
  styles: `
    .questions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    button {
      min-height: 40px;
      padding: 6px 14px;
      border: 1.5px solid var(--ink);
      border-radius: 4px;
      background: var(--paper);
      font-size: 15px;
      font-weight: 600;
      text-align: left;
    }
    button:hover:not(:disabled) {
      background: #e7ebe9;
    }
    button[aria-pressed='true'],
    button[aria-pressed='true']:hover {
      background: var(--ink);
      color: var(--paper);
    }
    button:disabled:not([aria-pressed='true']) {
      border-color: var(--line);
      color: var(--soft);
    }
    .line {
      margin-top: 18px;
      overflow-wrap: anywhere;
    }
    .numbers {
      margin-top: 2px;
      max-width: 66ch;
      font-size: 15px;
      font-variant-numeric: tabular-nums;
    }
    .numbers b {
      color: var(--good);
    }
    .numbers .no {
      color: var(--red);
    }
    pre,
    ol {
      overflow: auto;
      max-height: 320px;
      margin: 10px 0 0;
      padding: 14px 18px;
      background: var(--paper);
      font-size: 14px;
      line-height: 1.45;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }
    ol {
      display: grid;
      gap: 10px;
      padding-left: 40px;
      list-style: decimal;
    }
    details {
      margin-top: 8px;
      font-size: 15px;
    }
    summary {
      width: fit-content;
      padding: 6px 0;
      cursor: pointer;
      text-decoration: underline;
      text-underline-offset: 3px;
    }
  `,
})
export class Ask {
  protected readonly desk = inject(Desk);
  private readonly http = inject(HttpClient);
  private readonly engine = inject(Engine);
  private readonly session = inject(Session);

  protected readonly asked = signal<Question | null>(null);
  protected readonly reply = signal<Reply | null>(null);
  protected readonly isBusy = signal(false);

  protected readonly questions = computed((): Question[] => {
    const page = this.desk.bySlug().get('muar') ?? this.desk.pages()[0];
    const id = page?.id ?? 1;
    const decision = { method: 'POST' as const, url: `/api/pages/${id}/approval`, body: { ticket: page?.ticket ?? 0, reason: 'I like it' } };
    return [
      { text: 'All 48 pages', method: 'GET', url: '/api/desk?since=0', as: 'editor', note: 'One page or 48, the number of queries stays the same.' },
      { text: 'One page with everything about it', method: 'GET', url: `/api/pages/${id}`, as: 'editor', note: 'Its shop, drafts, findings, pictures and history, each loaded in one go.' },
      { text: 'Let a page through as a writer', ...decision, as: 'writer', note: 'Only editors may do that. The server decides, not the button.' },
      { text: 'The same without signing in', ...decision, as: 'nobody', note: 'Nobody gets further than the door.' },
      { text: 'Work on an old copy', ...decision, body: { ...decision.body, ticket: 9999 }, as: 'editor', note: 'Somebody else was faster, or a worker has the page. Nobody’s work is overwritten.' },
    ];
  });

  protected async send(question: Question): Promise<void> {
    this.isBusy.set(true);
    this.asked.set(question);
    this.reply.set(null);
    try {
      const answer = await this.answer(question);
      const json = JSON.stringify(answer instanceof HttpErrorResponse ? answer.error : answer.body, null, 2);
      const sql = answer.headers.get('x-sql');
      this.reply.set({
        status: answer.status,
        ms: this.engine.requests().find((line) => line.url === question.url)?.ms ?? 0,
        json: json.length > 6000 ? `${json.slice(0, 6000)}\n… and ${(json.length - 6000).toLocaleString('en')} more characters` : json,
        sql: sql === null ? [] : (JSON.parse(atob(sql)) as string[]),
      });
    } catch (error) {
      ignoreCutOff(error);
    } finally {
      this.isBusy.set(false);
    }
  }

  /** "No" is an answer, too. */
  private async answer({ as, method, url, body }: Question): Promise<HttpResponse<unknown> | HttpErrorResponse> {
    const headers = { 'x-explain': '1', authorization: as === 'nobody' ? '' : `Bearer ${(await this.session.meet(as)).token}` };
    return firstValueFrom(this.http.request(method, url, { body, headers, observe: 'response' })).catch((error: unknown) => {
      if (error instanceof HttpErrorResponse) return error;
      throw error;
    });
  }
}
