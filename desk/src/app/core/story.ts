import type { EventLine, PageRow } from './types';

export const short = (page: Pick<PageRow, 'name'> | undefined) => page?.name.replace('Wet Cat ', '') ?? 'A page';
export const worker = (name: string | null | undefined) => (name == null ? 'A worker' : /^w\d+$/.test(name) ? `Worker ${name.slice(1)}` : name);
const plain = (why: string | undefined) => (why === undefined ? '' : why.replace(/\.$/, ''));

export interface Line {
  id: number;
  page: number;
  text: string;
  tone: 'good' | 'bad' | 'odd' | 'plain';
}

/** "RM 8 became RM 10": whether a finding is about that RM 10. */
function isOurs(why: string, page: PageRow | undefined, planted: ReadonlyMap<string, string>): boolean {
  return [...planted].some(([key, change]) => {
    const wrong = change.split(' became ').at(-1) ?? '';
    return key.startsWith(`${page?.slug}/`) && new RegExp(`says ${wrong.replace('.', '\\.')}(?!\\.?\\d)`).test(why);
  });
}

/**
 * One event as a sentence for the marketing team. Null for the steps that would only be noise.
 *
 * `planted` holds the prices that we changed ourselves (Engine.planted).
 */
export function tell(event: EventLine, page: PageRow | undefined, planted: ReadonlyMap<string, string> = new Map()): Line | null {
  const name = short(page);
  const who = worker(event.who);
  const { detail } = event;
  const found = `${plain(detail.why)}${isOurs(detail.why ?? '', page, planted) ? ' (we changed that price)' : ''}`;
  const line = (text: string, tone: Line['tone'] = 'plain'): Line => ({ id: event.id, page: event.page, text, tone });

  switch (event.what) {
    case 'written':
      return line(`${who} brought in draft ${detail.draft} for ${name}`);
    case 'passed':
      return line(`${name}: no mistakes found`);
    case 'sent-back':
      return line(`${name} goes back to the AI: ${found}`, 'bad');
    case 'held':
      return line(`${name} is held: ${found}`, 'bad');
    case 'unreadable':
      return line(`The AI’s answer for ${name} was no page. It gets another try`, 'bad');
    case 'drawn':
      return line(`${name} has a picture of its cat`);
    case 'draw-again':
      return line(`${name} needs another picture: ${plain(detail.why)}`, 'bad');
    case 'no-picture':
      return line(`${name} goes online without a picture: ${plain(detail.why)}`, 'bad');
    case 'published':
      return line(detail.already_there ? `${name} was online already, so nothing was published twice` : `${name} is online${(detail.revision ?? 1) > 1 ? ` in its ${ordinal(detail.revision ?? 1)} version` : ''}`, 'good');
    case 'taken-over':
      // A new process gets the name of the dead one, and may be the first to find its page.
      return line(event.who === detail.from ? `${who} started again and took ${name} over` : `${who} took ${name} over from ${worker(detail.from).toLowerCase()}`, 'odd');
    case 'refused':
      return line(`${who} came back too late with ${name}. Its work was refused`, 'odd');
    case 'put-back':
      return line(`${name} waits: ${plain(detail.why)}`, 'odd');
    case 'rescued':
      return line(`${name} had lost its place in the queue, or waited too long, and got a new one`, 'odd');
    case 'approved':
      return line(`${event.who} let ${name} through: “${plain(detail.why)}”`, 'good');
    case 'corrected':
      return line(`${event.who} put the right value into ${name}`, 'good');
    case 'filled-in':
      return line(`${event.who} asked the client about ${name}: ${plain(detail.why)}`, 'good');
    case 'edited':
      return line(`${event.who} edited ${name}`);
    default:
      return null;
  }
}

function ordinal(n: number): string {
  return ['', 'first', 'second', 'third', 'fourth', 'fifth', 'sixth'][n] ?? `${n}th`;
}
