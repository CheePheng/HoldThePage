import { Component, computed, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Photos } from '../core/photos';
import { short } from '../core/story';
import type { PageRow, Status } from '../core/types';

const SAID: Record<Status, string> = {
  new: 'not started', waiting: 'waiting for a worker', writing: 'being written', written: 'waiting for the check', checking: 'being checked',
  held: 'held, needs a decision', approved: 'waiting for its picture', drawing: 'getting its picture', drawn: 'waiting to go online',
  publishing: 'going online', live: 'online',
};

/** One page on the wall, small enough to see all of them at once. */
@Component({
  selector: 'app-sheet',
  imports: [RouterLink],
  host: { '[class]': 'look()', '[style.--tilt]': 'tilt()' },
  template: `
    <a [routerLink]="['/page', page().id]" [attr.aria-label]="name() + ', ' + said()">
      <span class="paper">
        @if (page().status === 'new') {
          <span class="slot">{{ page().id }}</span>
        } @else {
          <span class="photo" [class.shown]="photo()">
            @if (photo(); as address) {
              <img [src]="address" alt="" />
            }
          </span>
          <span class="lines"><i></i><i></i><i></i><i></i><i></i><i></i></span>
          @if (page().status === 'held') {
            <svg viewBox="0 0 60 26" aria-hidden="true"><path d="M44 5C31 1 9 2 5 11c-4 9 17 13 32 12 13-1 21-7 17-13C50 4 33 2 20 5" /></svg>
          }
        }
        @if (number(); as worker) {
          <span class="worker" [class.gone]="gone()">{{ worker }}</span>
        }
      </span>
      <span class="town">{{ name() }}</span>
    </a>
  `,
  styles: `
    :host {
      display: block;
      min-width: 0;
    }
    a {
      display: block;
      color: #fff;
      text-decoration: none;
    }
    a:focus-visible {
      outline: 0;
    }
    a:focus-visible .paper {
      outline: 3px solid #fff;
      outline-offset: 3px;
    }
    .paper {
      position: relative;
      display: flex;
      flex-direction: column;
      aspect-ratio: 3 / 4;
      border-radius: 1px;
      background: #fff;
      box-shadow:
        0 1px 1px rgb(0 0 0 / 0.3),
        0 7px 12px -7px rgb(0 0 0 / 0.55);
      transform: rotate(var(--tilt));
      transition: transform 160ms;
    }
    a:hover .paper {
      transform: rotate(0) scale(1.07);
    }
    .town {
      display: block;
      overflow: hidden;
      margin-top: 7px;
      font-size: 11.5px;
      font-weight: 550;
      line-height: 1.3;
      text-align: center;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    /* empty places */
    :host(.new) .paper {
      align-items: center;
      justify-content: center;
      border: 1.5px dashed rgb(255 255 255 / 0.5);
      background: none;
      box-shadow: none;
      transform: none;
    }
    .slot {
      font: 400 17px var(--type);
      color: rgb(255 255 255 / 0.85);
    }
    :host(.waiting) .paper {
      background: #cfe0d9;
      box-shadow: none;
    }
    :host(.waiting) .lines {
      display: none;
    }

    /* the text */
    .lines {
      display: flex;
      flex: 1;
      flex-direction: column;
      gap: 6%;
      justify-content: center;
      padding: 9% 12%;
    }
    i {
      display: block;
      height: 3px;
      background: #2b3136;
      transform-origin: left;
    }
    i:first-child {
      width: 82%;
      height: 6px;
      margin-bottom: 4%;
    }
    i:nth-child(3) {
      width: 92%;
    }
    i:nth-child(5) {
      width: 96%;
    }
    i:last-child {
      width: 55%;
    }
    :host(.writing) i {
      background: var(--blue);
      animation: write 420ms ease-out backwards;
      animation-delay: calc(var(--n, 0) * 380ms);
    }
    i:nth-child(2) {
      --n: 1;
    }
    i:nth-child(3) {
      --n: 2;
    }
    i:nth-child(4) {
      --n: 3;
    }
    i:nth-child(5) {
      --n: 4;
    }
    i:nth-child(6) {
      --n: 5;
    }
    @keyframes write {
      from {
        transform: scaleX(0);
      }
    }
    :host(.checking) .lines::after,
    :host(.written) .lines::after {
      content: '';
      position: absolute;
      inset: 0 0 auto;
      height: 26%;
      background: rgb(134 203 236 / 0.5);
      animation: read 700ms ease-in-out infinite alternate;
    }
    @keyframes read {
      to {
        top: 74%;
      }
    }

    /* the cat */
    .photo {
      flex: none;
      height: 0;
      overflow: hidden;
      transition: height 260ms;
    }
    :host(.drawing) .photo {
      height: 58%;
      background: repeating-linear-gradient(-45deg, #fff 0 5px, var(--blue) 5px 6.500px);
    }
    .photo.shown {
      height: 58%;
    }
    img {
      display: block;
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: 50% 22%;
      animation: develop 700ms ease-out;
    }
    @keyframes develop {
      from {
        filter: grayscale(1) contrast(0.4) brightness(1.7);
      }
    }
    .photo.shown + .lines i:nth-child(n + 5) {
      display: none;
    }

    /* held */
    :host(.held) .paper {
      box-shadow:
        0 0 0 3px #ff5a45,
        0 7px 12px -5px rgb(0 0 0 / 0.55);
    }
    :host(.held) .town {
      font-weight: 750;
    }
    svg {
      position: absolute;
      left: 6%;
      top: 38%;
      width: 88%;
      fill: none;
      stroke: var(--red);
      stroke-width: 2.4;
      stroke-linecap: round;
      stroke-dasharray: 160;
      animation: circle 600ms ease-out;
    }
    @keyframes circle {
      from {
        stroke-dashoffset: 160;
      }
    }

    .worker {
      position: absolute;
      top: -8px;
      right: -8px;
      width: 20px;
      height: 20px;
      border: 1.5px solid #fff;
      border-radius: 50%;
      background: var(--ink);
      font-size: 11.5px;
      font-weight: 750;
      line-height: 17px;
      text-align: center;
    }
    .worker.gone {
      background: var(--red);
      text-decoration: line-through;
    }
    @media (max-width: 700px) {
      .town {
        display: none;
      }
      i {
        height: 2px;
      }
      i:first-child {
        height: 4px;
      }
    }
  `,
})
export class Sheet {
  readonly page = input.required<PageRow>();
  /** The process that had this page is dead or frozen. */
  readonly gone = input(false);

  private readonly photos = inject(Photos);
  protected readonly name = computed(() => short(this.page()));
  protected readonly said = computed(() => SAID[this.page().status]);
  protected readonly look = computed(() => this.page().status);
  protected readonly tilt = computed(() => `${[-0.9, 0.5, -0.3, 1, 0, -0.6, 0.8][this.page().id % 7]}deg`);
  protected readonly number = computed(() => /^w(\d+)$/.exec(this.page().worker ?? '')?.[1] ?? null);
  protected readonly photo = computed(() => {
    const file = this.page().photo;
    return file === null ? null : this.photos.address(file)();
  });
}
