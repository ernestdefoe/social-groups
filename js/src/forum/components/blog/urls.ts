import app from 'flarum/forum/app';

export const blogUrl = (slug: string) => app.route('ernestdefoe-social-groups.blog', { slug });

export const articleUrl = (slug: string, article: string) => app.route('ernestdefoe-social-groups.article', { slug, article });

/** The editor: `article` is an article's slug, or "new". */
export const editorUrl = (slug: string, article = 'new') => app.route('ernestdefoe-social-groups.article.edit', { slug, article });

export const tb = (key: string, params: Record<string, unknown> = {}) => app.translator.trans(`ernestdefoe-social-groups.forum.blogs.${key}`, params);

/** "12 Dec 2026" in the reader's locale. */
export function shortDate(value: string | Date | null | undefined): string {
  if (!value) return '';
  const date = value instanceof Date ? value : new Date(value);

  return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}
