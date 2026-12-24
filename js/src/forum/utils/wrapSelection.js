/**
 * What a toolbar button does to a textarea's value, with no DOM: the new
 * value, the range to select afterwards, and what it did (pass that back in
 * as `last` so pressing the same button again undoes it exactly).
 *
 * 🚨 Markdown only formats text whose markers touch it and stay inside one
 * paragraph: "**word **" (a double-click on Windows takes the trailing space),
 * "**one\n\ntwo**" and "**- item**" all stay as literal asterisks. So the
 * selection is cut into pieces and each is decided on its own:
 *  - a piece is a paragraph, or a line where a line starts with a list, quote
 *    or heading mark (the mark stays outside the markers);
 *  - spaces and line breaks at a piece's ends stay outside the markers;
 *  - a piece is formatted if it starts and ends with the markers and has none
 *    inside; markers just outside the selection belong to the first/last piece;
 *  - all pieces formatted: take the markers off them all. Otherwise format the
 *    rest, folding markers inside a piece into one pair ("**one** and **two**"
 *    becomes "**one and two**");
 *  - pressing it again right after gives back exactly what was there before.
 * BBCode gets the same treatment, so both dialects behave alike.
 */

// A line's block mark: list item, numbered item, quote, heading, BBCode item.
const BLOCK_MARK = /^[ \t]*(?:[-*+][ \t]+|\d+[.)][ \t]+|>[ \t]?|#{1,6}[ \t]+|\[\*\][ \t]*)/;
const PARAGRAPH_BREAK = /(\n[ \t]*\n\s*)/;

/**
 * @param {string} value
 * @param {number} start
 * @param {number} end
 * @param {{before: string, after: string, ph: string, line?: boolean, key?: string}} action
 * @param {{value: string, start: number, end: number, key?: string, previous: {value: string, start: number, end: number}}|null} [last]
 * @returns {{value: string, start: number, end: number, last: object}}
 */
export default function wrapSelection(value, start, end, action, last = null) {
  const done = (next) => ({ ...next, last: { ...next, key: action.key ?? action.before, previous: { value, start, end } } });

  // The same button again, straight after: undo exactly what it did.
  if (last && last.key === (action.key ?? action.before) && last.value === value && last.start === start && last.end === end) {
    return { ...last.previous, last: null };
  }

  if (action.line) return done(prefixLines(value, start, end, action));

  const { before, after } = action;
  const raw = value.slice(start, end);

  if (!raw.trim()) {
    const at = start;
    return done({
      value: value.slice(0, at) + before + action.ph + after + value.slice(end),
      start: at + before.length,
      end: at + before.length + action.ph.length,
    });
  }

  // The selection without its outer whitespace, plus markers just outside it.
  let from = start + (raw.length - raw.trimStart().length);
  let to = end - (raw.length - raw.trimEnd().length);
  if (value.slice(from - before.length, from) === before) from -= before.length;
  if (value.slice(to, to + after.length) === after) to += after.length;

  const pieces = cut(value.slice(from, to), before, after);
  const wrapped = (p) =>
    p.core.length >= before.length + after.length &&
    p.core.startsWith(before) &&
    p.core.endsWith(after) &&
    !inner(p.core, before, after).includes(before) &&
    !inner(p.core, before, after).includes(after);
  const filled = pieces.filter((p) => p.core);
  const unwrap = filled.length > 0 && filled.every(wrapped);
  // Only multi-character markers are folded: a lone "_" or "`" inside a
  // piece is part of the text (snake_case), and a link's "[" is not a pair.
  const fold = before.length > 1 && action.key !== 'link';

  let text = '';
  let selStart = null;
  let selEnd = null;
  for (const p of pieces) {
    let core = p.core;
    let open = 0;
    let close = 0;
    if (core) {
      if (unwrap) {
        core = inner(core, before, after);
      } else if (!wrapped(p)) {
        const body = fold ? core.split(before).join('').split(after).join('') : core;
        core = before + body + after;
        open = before.length;
        close = after.length;
      } else {
        open = before.length;
        close = after.length;
      }
      const at = from + text.length + p.lead.length;
      if (selStart === null) selStart = at + open;
      selEnd = at + core.length - close;
    }
    text += p.lead + core + p.trail;
  }

  return done({ value: value.slice(0, from) + text + value.slice(to), start: selStart ?? from, end: selEnd ?? from });
}

/** The markers taken off a formatted piece. */
function inner(core, before, after) {
  return core.slice(before.length, core.length - after.length);
}

/**
 * Paragraphs, split into lines where a line carries a block mark. Each piece
 * keeps what must stay outside the markers (separators, spaces, the mark) in
 * `lead`/`trail`, and the text to format in `core`.
 */
function cut(text, before, after) {
  const pieces = [];
  text.split(PARAGRAPH_BREAK).forEach((part, i) => {
    if (i % 2 === 1) return pieces.push({ lead: part, core: '', trail: '' });
    const lines = part.split('\n');
    const byLine = lines.length > 1 && lines.some((l) => BLOCK_MARK.test(stripOpen(l, before)));
    (byLine ? lines : [part]).forEach((chunk, j) => {
      if (byLine && j > 0) pieces.push({ lead: '\n', core: '', trail: '' });
      pieces.push(split(chunk, before));
    });
  });
  return pieces;
}

/** A line read as if a leading pair of markers wasn't there (for "**- one"). */
function stripOpen(line, before) {
  return line.startsWith(before) ? line.slice(before.length) : line;
}

function split(chunk, before) {
  const lead = chunk.match(/^\s*/)[0];
  let rest = chunk.slice(lead.length);
  let mark = rest.match(BLOCK_MARK)?.[0] ?? '';
  // "**- one**" from the old button: the mark sits inside the markers.
  if (!mark && rest.startsWith(before) && BLOCK_MARK.test(rest.slice(before.length))) {
    mark = rest.slice(before.length).match(BLOCK_MARK)[0];
    rest = before + rest.slice(before.length + mark.length);
  } else {
    rest = rest.slice(mark.length);
  }
  const core = rest.trimEnd();
  return { lead: lead + mark, core, trail: rest.slice(core.length) };
}

/** Quote and list in Markdown: every selected line gets the prefix. */
function prefixLines(value, start, end, action) {
  const selected = value.slice(start, end) || action.ph;
  const block = selected.replace(/^/gm, action.before);
  return { value: value.slice(0, start) + block + value.slice(end), start: start + action.before.length, end: start + block.length };
}
