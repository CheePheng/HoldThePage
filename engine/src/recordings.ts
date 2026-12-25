/** What the AI answered while it was recorded (scripts/record.mjs). */
export interface Recording {
  model: string;
  ms: number;
  tokensIn?: number;
  tokensOut?: number;
  /** A picture has none: it is a file in recordings/photos. */
  answer?: unknown;
  /** "RM 8 became RM 10": this is the AI's real correction of a wrong price that was put into the draft before it. */
  corrects?: string;
}
export type Recordings = Record<string, Recording>;

const isPicture = (key: string) => key.includes("/cat/");

/**
 * The answer to a request. When a draft wasn't recorded, it is an earlier one again, the second or the first, and its model's
 * name says so. A picture has been looked at and refused before anybody asks for the next one, so it never comes again.
 */
export function find(recordings: Recordings, key: string): Recording | undefined {
  const own = recordings[key];
  if (own !== undefined || isPicture(key)) return own;
  const as = (number: string) => key.replace(/\/\d+(\/new)?$/, number);
  const earlier = recordings[as("/2$1")] ?? recordings[as("/1")];
  return earlier && { ...earlier, model: `${earlier.model} (played again)` };
}

/** What visitors download: without the hidden mistakes that test the checks, and without what only the recorder needs. */
export const forTheBrowser = (recordings: Record<string, Recording & { hash?: string; at?: string }>): Recordings =>
  Object.fromEntries(Object.entries(recordings).filter(([key]) => !key.includes("/wrong")).map(([key, { hash, at, ...recording }]) => [key, recording]));

/** What the AI service says when there is nothing to play. The desk shows it to people. */
export const missing = (key: string) => ({ error: { message: `no ${isPicture(key) ? "picture" : "draft"} was recorded for this shop` } });
