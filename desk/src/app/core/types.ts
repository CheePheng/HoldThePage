/** What the API sends. The names are the same as in api/app/Http/Resources. */

export type Status =
  | 'new' | 'waiting' | 'writing' | 'written' | 'checking' | 'held'
  | 'approved' | 'drawing' | 'drawn' | 'publishing' | 'live';

export interface PageRow {
  id: number;
  slug: string;
  name: string;
  town: string;
  status: Status;
  since: number;
  ticket: number;
  worker: string | null;
  drafts: number;
  score: number | null;
  why: string | null;
  revision: number;
  photo: string | null;
}

export type What =
  | 'queued' | 'taken' | 'taken-over' | 'written' | 'unreadable' | 'passed' | 'sent-back' | 'held' | 'drawn' | 'draw-again'
  | 'no-picture' | 'published' | 'refused' | 'put-back' | 'rescued' | 'approved' | 'corrected' | 'edited' | 'filled-in';

export interface EventLine {
  id: number;
  page: number;
  what: What;
  who: string | null;
  ticket: number;
  detail: {
    step?: 'writing' | 'checking' | 'drawing' | 'publishing';
    from?: string;
    why?: string;
    draft?: number;
    took_ms?: number;
    score?: number;
    mistakes?: number;
    revision?: number;
    already_there?: boolean;
    ticket?: number;
    changes?: number;
    picture?: number;
  };
  at: number;
}

export interface DeskAnswer {
  counts: Partial<Record<Status, number>>;
  pages: PageRow[];
  events: EventLine[];
  cursor: number;
  aiPausedUntil: number | null;
}

export interface Copy {
  title: string;
  description: string;
  headline: string;
  intro: string;
  sections: { heading: string; body: string }[];
  questions: { question: string; answer: string }[];
}

export interface Finding {
  id: number;
  check: string;
  level: 'mistake' | 'remark';
  field: string;
  at: number;
  length: number;
  said: string | null;
  shouldBe: string | null;
  message: string;
}

export interface Version {
  number: number;
  by: string;
  byAi: boolean;
  copy: Copy;
  score: number | null;
  tookMs: number;
  tokens: number;
  findings: Finding[];
}

export interface PhotoTry {
  number: number;
  file: string | null;
  by: string;
  wish: string;
  seen: { cats: number; coat: string | null; writing: boolean; people: boolean; body_is_right: boolean } | null;
  problem: string | null;
  tookMs: number;
}

/** A fact that the client forgot. */
export interface Gap {
  /** "phone" or "price-15" */
  fact: string;
  /** the line of the fact sheet it belongs to */
  line: string;
  why: string;
  question: string;
}

export interface WholePage extends PageRow {
  prompt: { version: number; label: string };
  facts: Record<string, string>;
  gaps: Gap[];
  /** what the client answered when we asked about the gap */
  mail: string | null;
  versions: Version[];
  photos: PhotoTry[];
  publications: { revision: number; url: string; at: number }[];
  events: EventLine[];
}

/** One version of the AI's instructions. */
export interface Prompt {
  version: number;
  label: string;
  body: string;
}

export interface Person {
  token: string;
  name: string;
  role: 'writer' | 'editor';
}
