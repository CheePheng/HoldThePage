import { Component, computed, DestroyRef, effect, inject, input, signal, untracked } from '@angular/core';
import { DomSanitizer, type SafeResourceUrl, Title } from '@angular/platform-browser';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { Desk } from '../core/desk';
import { Engine, ignoreCutOff } from '../core/engine';
import { short } from '../core/story';

/** What the client's visitors see. It shows the pages that were sent to the website, not the ones in the database. */
@Component({
  selector: 'app-website',
  imports: [RouterLink, RouterLinkActive],
  template: `
    <div class="intro">
      <h1>The website</h1>
      <p>This is what a customer of Wet Cat Laundry sees. A page appears here only after the check, or when an editor let it through.</p>
    </div>
    <div class="frame">
      <nav aria-label="Shops">
        <ul>
          @for (page of desk.pages(); track page.id) {
            <li>
              <a [routerLink]="['/website', page.slug]" routerLinkActive="on" [class.online]="page.revision > 0">
                {{ name(page) }}
                @if (page.revision === 0) {
                  <span class="sr-only">, not online yet</span>
                }
              </a>
            </li>
          }
        </ul>
      </nav>
      <div class="browser">
        <p class="address typed">wetcat.test/{{ shop()?.slug ?? '' }}</p>
        @if (address(); as url) {
          <iframe [src]="url" sandbox="allow-same-origin" [title]="'The page of ' + shop()?.name"></iframe>
        } @else {
          <div class="nothing">
            @if (shop(); as shop) {
              <h2>{{ name(shop) }} isn’t online yet</h2>
              <p>{{ shop.status === 'held' ? 'The page is held until somebody decides about it.' : desk.startedAt() === null ? 'Nobody has started writing the pages.' : 'The page is still being made.' }}</p>
              <a class="button" [routerLink]="shop.status === 'held' ? ['/page', shop.id] : ['/']">{{ shop.status === 'held' ? 'Look at it' : 'Back to the wall' }}</a>
            } @else if (engine.state() !== 'failed' && !desk.isOpen()) {
              <h2>Starting PHP in your browser…</h2>
            } @else if (hasPages()) {
              <h2>Pick a shop</h2>
            } @else {
              <h2>No page is online yet</h2>
              @if (desk.isOpen()) {
                <p>{{ desk.startedAt() === null ? 'Start the AI on the wall, and the first pages appear here after a few seconds.' : 'The AI is at work. The first pages appear here after a few seconds.' }}</p>
                <a class="button" routerLink="/">Back to the wall</a>
              }
            }
          </div>
        }
      </div>
    </div>
  `,
  styles: `
    :host {
      display: block;
      max-width: 1440px;
      margin: 0 auto;
      padding: 18px 24px 0;
    }
    .intro {
      display: flex;
      flex-wrap: wrap;
      gap: 8px 40px;
      align-items: baseline;
      margin-bottom: 20px;
    }
    h1 {
      font-size: clamp(28px, 3vw, 40px);
      font-weight: 850;
    }
    .intro p {
      max-width: 72ch;
    }
    .frame {
      display: grid;
      grid-template-columns: 200px minmax(0, 1fr);
      gap: 24px;
      height: min(840px, 82vh);
    }
    nav {
      min-width: 0;
      overflow-y: auto;
    }
    nav a {
      position: relative; /* keeps the hidden words inside the list, or they make the page wider */
      display: block;
      padding: 5px 10px;
      color: var(--soft);
      font-size: 15px;
      text-decoration: none;
    }
    nav a::before {
      content: '';
      display: inline-block;
      width: 8px;
      height: 8px;
      margin-right: 9px;
      border: 1.5px solid #8a9298;
      border-radius: 50%;
    }
    nav a.online {
      color: var(--ink);
    }
    nav a.online::before {
      border-color: var(--good);
      background: var(--good);
    }
    nav a:hover {
      background: #e3e8e6;
    }
    nav a.on {
      background: var(--ink);
      color: #fff;
    }
    .browser {
      display: flex;
      flex-direction: column;
      min-width: 0;
      border: 1.5px solid var(--ink);
      border-radius: 6px;
      background: #fff;
      overflow: hidden;
    }
    .address {
      padding: 9px 16px 7px;
      border-bottom: 1.5px solid var(--ink);
      background: #e3e8e6;
      font-size: 15px;
    }
    iframe {
      flex: 1;
      width: 100%;
      border: 0;
    }
    .nothing {
      display: grid;
      gap: 12px;
      place-content: center;
      justify-items: center;
      flex: 1;
      padding: 40px 24px;
      text-align: center;
    }
    @media (max-width: 700px) {
      :host {
        padding: 12px 16px 0;
      }
      .frame {
        grid-template-columns: minmax(0, 1fr);
        height: auto;
        gap: 12px;
      }
      nav ul {
        display: flex;
        overflow-x: auto;
      }
      nav a {
        padding: 11px 12px;
        white-space: nowrap;
      }
      .browser {
        height: 78vh;
      }
    }
  `,
})
export class Website {
  readonly slug = input<string>();
  protected readonly desk = inject(Desk);
  protected readonly engine = inject(Engine);
  private readonly safe = inject(DomSanitizer);
  protected readonly name = short;

  protected readonly hasPages = computed(() => this.desk.pages().some((page) => page.revision > 0));
  /** The shop in the address, or the first one that is online. */
  protected readonly shop = computed(() => {
    const slug = this.slug();
    return slug === undefined ? this.desk.pages().find((page) => page.revision > 0) : this.desk.bySlug().get(slug);
  });
  private readonly showing = computed(() => `${this.shop()?.slug}@${this.shop()?.revision}`);
  protected readonly address = signal<SafeResourceUrl | null>(null);
  private open: string[] = [];

  constructor() {
    const title = inject(Title);
    effect(() => {
      const shop = this.shop();
      title.setTitle(`${shop === undefined ? 'The website' : short(shop)} | Hold the Page`);
    });
    inject(DestroyRef).onDestroy(() => this.show(null));
    effect((onCleanup) => {
      const [slug = '', revision] = this.showing().split('@');
      let isCurrent = true;
      onCleanup(() => (isCurrent = false));
      if (!Number(revision)) {
        untracked(() => this.show(null));
        return;
      }
      void this.engine.call('website', { slug }).then((page) => {
        if (isCurrent) this.show(page);
      }).catch(ignoreCutOff);
    });
  }

  /** The website isn't on the internet, so its page and pictures become files that only this tab can open. */
  private show(page: { html: string; files: Record<string, Uint8Array<ArrayBuffer>> } | null): void {
    for (const old of this.open) URL.revokeObjectURL(old);
    this.open = [];
    if (page === null) {
      this.address.set(null);
      return;
    }
    const keep = (blob: Blob) => {
      const url = URL.createObjectURL(blob);
      this.open.push(url);
      return url;
    };
    let html = page.html.replaceAll('url("/fonts/', `url("${location.origin}/fonts/`);
    for (const [address, bytes] of Object.entries(page.files)) html = html.replaceAll(address, keep(new Blob([bytes])));
    // Our own server's HTML, in a frame that may run no scripts.
    this.address.set(this.safe.bypassSecurityTrustResourceUrl(keep(new Blob([html], { type: 'text/html' }))));
  }
}
