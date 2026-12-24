// node --test (npm test). The toolbar's formatting, pressed one to three times.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import wrapSelection from '../src/forum/utils/wrapSelection.js';

const MD = {
  bold: { key: 'bold', before: '**', after: '**', ph: 'bold text' },
  italic: { key: 'italic', before: '_', after: '_', ph: 'italic text' },
  strike: { key: 'strike', before: '~~', after: '~~', ph: 'strikethrough' },
  code: { key: 'code', before: '`', after: '`', ph: 'code' },
};
const BB = {
  bold: { key: 'bold', before: '[b]', after: '[/b]', ph: 'bold text' },
  italic: { key: 'italic', before: '[i]', after: '[/i]', ph: 'italic text' },
};

/** [name, value, selected text (first match) or [start, end], action, press-1 result]. */
export const CASES = [
  ['plain word', 'say word here', 'word', 'bold', 'say **word** here'],
  ['trailing space (Windows double-click)', 'say word here', 'word ', 'bold', 'say **word** here'],
  ['leading space', 'say word here', ' word', 'bold', 'say **word** here'],
  ['spaces at both ends', 'say word here', ' word ', 'bold', 'say **word** here'],
  ['two paragraphs', 'first para\n\nsecond para', 'all', 'bold', '**first para**\n\n**second para**'],
  ['whole post with a trailing newline', 'first para\n\nsecond para\n', 'all', 'bold', '**first para**\n\n**second para**\n'],
  ['a line break inside a paragraph', 'line one\nline two', 'all', 'bold', '**line one\nline two**'],
  ['nothing selected', 'say ', [4, 4], 'bold', 'say **bold text**'],
  ['italic, trailing space', 'say word here', 'word ', 'italic', 'say _word_ here'],
  ['strikethrough, trailing space', 'say word here', 'word ', 'strike', 'say ~~word~~ here'],
  ['code, trailing space', 'say word here', 'word ', 'code', 'say `word` here'],
  ['italic keeps underscores in words', 'call my_var now', 'my_var', 'italic', 'call _my_var_ now'],
  // The Command Center's four.
  ['phrase that begins and ends bold', '**one** and **two**', 'all', 'bold', '**one and two**'],
  ['one of two paragraphs bold already', '**one**\n\ntwo', 'all', 'bold', '**one**\n\n**two**'],
  ['a list', '- one\n- two', 'all', 'bold', '- **one**\n- **two**'],
  ['a quote and a heading', '# Title\n> said', 'all', 'bold', '# **Title**\n> **said**'],
];

/** The same text in BBCode. */
function toBB(text) {
  return text.replace(/\*\*(.*?)\*\*/gs, '[b]$1[/b]').replace(/(^|[^\w])_(.+?)_(?!\w)/g, '$1[i]$2[/i]');
}

function select(value, what) {
  if (Array.isArray(what)) return what;
  if (what === 'all') return [0, value.length];
  const i = value.indexOf(what);
  return [i, i + what.length];
}

for (const [dialect, set] of [
  ['markdown', MD],
  ['bbcode', BB],
]) {
  for (const [name, value, what, key, md] of CASES) {
    const action = set[key];
    if (!action || (dialect === 'bbcode' && name.includes('underscores'))) continue;
    test(`${dialect}: ${name}`, () => {
      const start = dialect === 'markdown' ? value : toBB(value);
      const expected = dialect === 'markdown' ? md : toBB(md);
      const [s, e] = select(start, what);
      const one = wrapSelection(start, s, e, action);
      assert.equal(one.value, expected, 'press 1');

      const two = wrapSelection(one.value, one.start, one.end, action, one.last);
      assert.equal(two.value, start, 'press 2 gives back exactly what was there');

      const three = wrapSelection(two.value, two.start, two.end, action, two.last);
      assert.equal(three.value, one.value, 'press 3 is press 1 again');
    });
  }
}

// Without the "pressed again" memory (a fresh selection), the pieces decide.
test('markdown: pressing B on its own result takes every pair off', () => {
  for (const [value, expected] of [
    ['**first para**\n\n**second para**', 'first para\n\nsecond para'],
    ['**one and two**', 'one and two'],
    ['**one**\n\n**two**', 'one\n\ntwo'],
    ['- **one**\n- **two**', '- one\n- two'],
  ]) {
    assert.equal(wrapSelection(value, 0, value.length, MD.bold).value, expected, value);
  }
});

test('markdown: a selection inside the markers counts the markers as its own', () => {
  const value = '**first para**\n\n**second para**';
  const r = wrapSelection(value, 2, value.length - 2, MD.bold);
  assert.equal(r.value, 'first para\n\nsecond para');
});

test('bbcode: pressing B on its own result takes every pair off', () => {
  const value = '[b]first para[/b]\n\n[b]second para[/b]';
  assert.equal(wrapSelection(value, 3, value.length - 4, BB.bold).value, 'first para\n\nsecond para');
});
