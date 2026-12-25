import { HttpBackend, provideHttpClient, withInterceptors } from '@angular/common/http';
import { Injectable, type Type } from '@angular/core';
import { type ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter, type Routes } from '@angular/router';
import { EngineBackend, signRequests } from './core/backend';
import { Desk } from './core/desk';
import { Engine } from './core/engine';
import type { PageRow, Status, WholePage } from './core/types';

/** The engine without PHP: a test writes the answers itself. */
@Injectable()
export class QuietEngine extends Engine {
  pages: PageRow[] = [];
  readonly whole = new Map<number, WholePage>();
  /** Requests that the server turns down, by what is in their address. */
  refuses = 'nothing';
  private told: PageRow[] = [];
  private cursor = 0;

  override start(): Promise<boolean> {
    return Promise.resolve(false);
  }

  override call(name: string, options: object): Promise<never> {
    return Promise.resolve(name === 'request' ? this.answer((options as { url: string }).url) : { revision: 1, html: '<h1>Muar</h1><img src="cat.webp">', files: { 'cat.webp': new Uint8Array(3) } }) as Promise<never>;
  }

  private answer(url: string) {
    const json = (status: number, body: unknown) => ({ status, headers: { 'content-type': 'application/json' }, body: JSON.stringify(body), ms: 1 });
    if (url.includes(this.refuses)) return json(422, { message: 'A price looks like 8 or 8.50.' });
    if (url.startsWith('/api/desk?')) {
      // Like the server: all pages at first, and then only those that changed.
      const startsOver = url.endsWith('since=0');
      const pages = this.pages.filter((page) => startsOver || !this.told.includes(page));
      this.told = this.pages;
      const counts: Partial<Record<Status, number>> = {};
      for (const { status } of this.pages) counts[status] = (counts[status] ?? 0) + 1;
      return json(200, { counts, startsOver, pages, events: [], cursor: ++this.cursor, aiPausedUntil: null });
    }
    return json(200, this.whole.get(Number(/\d+/.exec(url)?.[0])) ?? {});
  }
}

export const row = (id: number, status: Status, more: Partial<PageRow> = {}): PageRow => ({
  id, slug: `shop-${id}`, name: `Wet Cat Shop ${id}`, town: 'Muar', status, since: 0, ticket: 1, worker: null, drafts: 1, score: 100, why: null,
  revision: status === 'live' ? 1 : 0, photo: null, ...more,
});

/** The desk with these pages on it, open and up to date. */
export async function setUp(pages: PageRow[], routes: Routes = []): Promise<{ engine: QuietEngine; desk: Desk }> {
  TestBed.configureTestingModule({
    providers: [
      { provide: Engine, useClass: QuietEngine }, provideRouter(routes),
      provideHttpClient(withInterceptors([signRequests])), { provide: HttpBackend, useClass: EngineBackend },
    ],
  });
  const engine = TestBed.inject(Engine) as QuietEngine;
  const desk = TestBed.inject(Desk);
  engine.pages = pages;
  engine.state.set('ready');
  desk.isOpen.set(true);
  if (pages.some((page) => page.status !== 'new')) {
    desk.startedAt.set(Date.now());
    desk.usedPrompt.set(desk.prompt());
  }
  await desk.refresh();
  return { engine, desk };
}

export async function show<Screen>(screen: Type<Screen>, inputs: Record<string, unknown> = {}): Promise<{ element: HTMLElement; fixture: ComponentFixture<Screen> }> {
  const fixture = TestBed.createComponent(screen);
  for (const [name, value] of Object.entries(inputs)) fixture.componentRef.setInput(name, value);
  await fixture.whenStable();
  return { element: fixture.nativeElement as HTMLElement, fixture };
}

/** What a reader sees, without the line breaks of the template. */
export const said = (element: Element | null) => element?.textContent.replace(/\s+/g, ' ').trim();
