/**
 * What a toolbar button does to a textarea's value, with no DOM: the new
 * value and the range to select afterwards.
 *
 * 🚨 Markdown only bolds text whose markers touch it. A selection with a space
 * at either end ("**word **", what a double-click selects on Windows) or one
 * that spans paragraphs stays as literal asterisks, so:
 *  - spaces and line breaks at the ends of the selection stay outside the markers;
 *  - an inline action wraps each paragraph of the selection on its own;
 *  - pressing it again on text it already wrapped takes the markers off,
 *    instead of nesting them ("****word****").
 * BBCode tolerates all three, and gets the same treatment so both behave alike.
 *
 * @param {string} value
 * @param {number} start
 * @param {number} end
 * @param {{before: string, after: string, ph: string, line?: boolean}} action
 * @returns {{value: string, start: number, end: number}}
 */
export default function wrapSelection(value, start, end, action) {
  const { before, after } = action;

  if (action.line) {
    // Prefix every selected line, so multi-line quotes and lists work.
    const selected = value.slice(start, end) || action.ph;
    const block = selected.replace(/^/gm, before);
    return { value: value.slice(0, start) + block + value.slice(end), start: start + before.length, end: start + block.length };
  }

  // Keep the selection's outer whitespace outside the markers.
  const raw = value.slice(start, end);
  const lead = raw.length - raw.trimStart().length;
  const trail = raw.length - raw.trimEnd().length;
  const from = raw.trim() ? start + lead : start;
  const to = raw.trim() ? end - trail : start;
  const text = value.slice(from, to);

  // Pressed again: the markers sit just outside the selection, or the
  // selection includes them. Take them off.
  if (text && value.slice(from - before.length, from) === before && value.slice(to, to + after.length) === after) {
    return {
      value: value.slice(0, from - before.length) + text + value.slice(to + after.length),
      start: from - before.length,
      end: to - before.length,
    };
  }
  if (text.length > before.length + after.length && text.startsWith(before) && text.endsWith(after)) {
    const inner = text.slice(before.length, text.length - after.length);
    return { value: value.slice(0, from) + inner + value.slice(to), start: from, end: from + inner.length };
  }

  if (!text) {
    const insert = before + action.ph + after;
    return { value: value.slice(0, from) + insert + value.slice(to), start: from + before.length, end: from + before.length + action.ph.length };
  }

  // One pair of markers per paragraph: blank lines stay between them.
  const wrapped = text
    .split(/(\n[ \t]*\n\s*)/)
    .map((part, i) => {
      if (i % 2 === 1 || !part.trim()) return part;
      const l = part.length - part.trimStart().length;
      const r = part.length - part.trimEnd().length;
      return part.slice(0, l) + before + part.trim() + after + part.slice(part.length - r);
    })
    .join('');

  return { value: value.slice(0, from) + wrapped + value.slice(to), start: from + before.length, end: from + wrapped.length - after.length };
}
