import { Component, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Desk } from './core/desk';
import { Session } from './core/session';

@Component({
  selector: 'app-root',
  imports: [RouterLink, RouterLinkActive, RouterOutlet],
  template: `
    <a class="skip" href="#main" (click)="$event.preventDefault(); main.focus()">Skip to the content</a>
    <header>
      <a class="name" routerLink="/"><img src="icon.svg" alt="" width="26" height="26" />Hold the Page</a>
      <nav aria-label="Main">
        <a routerLink="/" routerLinkActive="on" [routerLinkActiveOptions]="{ exact: true }">Wall</a>
        <a routerLink="/website" routerLinkActive="on">Website</a>
        <a routerLink="/results" routerLinkActive="on">Test results</a>
        <a routerLink="/how" routerLinkActive="on">How it works</a>
      </nav>
      <fieldset [disabled]="!desk.isOpen()">
        <legend class="sr-only">Who are you?</legend>
        <span class="soft" aria-hidden="true">You are</span>
        <button type="button" [attr.aria-pressed]="session.person()?.role === 'writer'" (click)="session.signIn('writer')" title="A writer may correct pages">Mira, writer</button>
        <button type="button" [attr.aria-pressed]="session.person()?.role === 'editor'" (click)="session.signIn('editor')" title="An editor may also let a page through">Tan, editor</button>
      </fieldset>
    </header>
    <main #main id="main" tabindex="-1">
      <router-outlet />
    </main>
    <footer>
      <p>
        Wet Cat Laundry, its shops, streets and phone numbers are invented. The towns are real. The AI’s answers and pictures are recordings of real
        models, so this demo costs nothing to use.
      </p>
      <p>
        Built by <a href="https://portfolio.doctorwilddoctorwild.workers.dev" target="_blank" rel="noopener">Ng Chee Pheng</a>.
        <a href="https://github.com/CheePHeng/HoldThePage" target="_blank" rel="noopener">Read the code on GitHub</a>.
      </p>
    </footer>
  `,
  styles: `
    :host {
      display: block;
    }
    .skip {
      position: absolute;
      left: -999px;
    }
    .skip:focus {
      left: 12px;
      top: 8px;
      z-index: 5;
      padding: 8px 14px;
      background: var(--paper);
    }
    header {
      display: flex;
      align-items: center;
      gap: 12px 34px;
      max-width: 1440px;
      min-height: 60px;
      margin: 0 auto;
      padding: 8px 24px;
    }
    .name {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 18px;
      font-weight: 850;
      letter-spacing: -0.02em;
      text-decoration: none;
      white-space: nowrap;
    }
    nav {
      display: flex;
      gap: 4px 22px;
      margin-right: auto;
    }
    nav a {
      padding: 10px 0 8px;
      border-bottom: 2px solid transparent;
      font-weight: 550;
      text-decoration: none;
      white-space: nowrap;
    }
    nav a:hover,
    nav a.on {
      border-color: var(--ink);
    }
    fieldset {
      display: flex;
      align-items: center;
      margin: 0;
      padding: 0;
      border: 0;
      font-size: 14px;
      white-space: nowrap;
    }
    fieldset span {
      margin-right: 10px;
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
    main {
      outline: none;
    }
    footer {
      display: flex;
      flex-wrap: wrap;
      gap: 8px 48px;
      justify-content: space-between;
      max-width: 1440px;
      margin: 72px auto 0;
      padding: 24px 24px 40px;
      color: var(--soft);
      font-size: 14px;
    }
    footer p {
      max-width: 72ch;
    }
    @media (max-width: 1000px) {
      header {
        flex-wrap: wrap;
      }
      nav {
        order: 3;
        width: 100%;
        overflow-x: auto;
      }
      .name {
        margin-right: auto;
      }
    }
    @media (max-width: 700px) {
      header {
        justify-content: space-between;
        gap: 4px 8px;
        padding: 8px 16px;
      }
      .name {
        gap: 8px;
        font-size: 17px;
      }
      nav {
        gap: 18px;
        font-size: 15px;
      }
      fieldset span {
        display: none;
      }
      fieldset button {
        min-height: 44px;
        padding: 4px 9px;
        font-size: 13px;
      }
      footer {
        padding: 24px 16px 32px;
      }
    }
  `,
})
export class App {
  protected readonly desk = inject(Desk);
  protected readonly session = inject(Session);

  constructor() {
    void this.desk.open();
  }
}
