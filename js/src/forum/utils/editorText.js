/**
 * Whether an editor's value has anything in it. Scribe's value is HTML, so an
 * empty one is "<p></p>"; a picture on its own still counts.
 */
export function isBlank(value) {
  const text = String(value || '');
  if (/<img\b|\[upl-/i.test(text)) return false;
  return !text
    .replace(/<[^>]*>/g, '')
    .replace(/&nbsp;/g, ' ')
    .trim();
}
