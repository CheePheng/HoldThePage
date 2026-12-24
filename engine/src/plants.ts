/** Mistakes we put into an AI answer on purpose, to show what the desk does with them. Wherever one appears it is labelled. */

interface Copy {
  sections?: { heading: string; body: string }[];
  [field: string]: unknown;
}

/** Raises the first price in the text by RM 2, as an AI does when it mixes two prices up. */
export function wrongPrice(copy: Copy): { copy: Copy; planted: string } | null {
  const changed = structuredClone(copy);
  for (const section of changed.sections ?? []) {
    const price = /RM\s?(\d+)((?:\.\d{1,2})?)(?=[^.]*(?:load|kg|wash))/i.exec(section.body);
    if (price === null) continue;
    const wrong = `RM ${Number(price[1]) + 2}${price[2]}`;
    section.body = section.body.slice(0, price.index) + wrong + section.body.slice(price.index + price[0].length);
    return { copy: changed, planted: `${price[0]} became ${wrong}` };
  }
  return null;
}
