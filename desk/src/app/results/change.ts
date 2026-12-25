/** The words of a sentence with the space before each. A full stop is a word of its own, but not the point in a price. */
const words = (text: string): string[] => text.match(/\s*(?:[^\s.,;:!?]|[.,:](?=\d))+|\s*[.,;:!?]/g) ?? [];

/** One changed sentence: how both begin, what is gone, what came instead, and how both end. */
export function change(before: string, after: string): { start: string; gone: string; came: string; end: string } {
  const old = words(before);
  const now = words(after);
  const most = Math.min(old.length, now.length);
  let start = 0;
  while (start < most && old[start] === now[start]) start++;
  let end = 0;
  while (end < most - start && old.at(-1 - end) === now.at(-1 - end)) end++;
  return {
    start: now.slice(0, start).join(''),
    gone: old.slice(start, old.length - end).join('').trim(),
    came: now.slice(start, now.length - end).join('').trim(),
    end: now.slice(now.length - end).join(''),
  };
}
