import app from 'flarum/forum/app';
import Link from 'flarum/common/components/Link';
import LinkButton from 'flarum/common/components/LinkButton';
import highlight from 'flarum/common/helpers/highlight';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import type Model from 'flarum/common/Model';
import type { GlobalSearchSource } from 'flarum/forum/components/GlobalSearch';
import type SocialGroup from '../models/SocialGroup';

type Results = { groups: SocialGroup[]; threads: Model[] };

const t = (key: string, params?: Record<string, unknown>) => app.translator.trans(`ernestdefoe-social-groups.forum.search.${key}`, params);

/**
 * The "Groups" tab of the forum search: matching groups, then matching group
 * threads (by title or any post). The server only returns what the visitor
 * may see; nothing here filters.
 */
export default class GroupsSearchSource implements GlobalSearchSource {
  resource = 'social-groups';

  protected results = new Map<string, Results>();

  title(): string {
    return extractText(t('tab'));
  }

  isCached(query: string): boolean {
    return this.results.has(query.toLowerCase());
  }

  search(query: string, limit: number): Promise<void> {
    query = query.toLowerCase();
    this.results.set(query, { groups: [], threads: [] });

    const groups = app.store.find<SocialGroup[]>('social-groups', { sgSearch: query, page: { limit: Math.min(limit, 5) } });
    const threads = app.store.find<Model[]>('social-group-discussions', { sgSearch: query, include: 'firstPost', page: { limit } });

    return Promise.all([groups, threads]).then(([g, d]) => {
      this.results.set(query, { groups: g as unknown as SocialGroup[], threads: d as unknown as Model[] });
      m.redraw();
    });
  }

  view(query: string): Array<Mithril.Vnode> {
    query = query.toLowerCase();
    const { groups, threads } = this.results.get(query) || { groups: [], threads: [] };
    const items: Array<Mithril.Vnode> = [];

    if (groups.length) {
      items.push(m('li.Dropdown-header', t('groups_heading')));
      groups.forEach((group) =>
        items.push(
          m('li.SGSearchResult', { 'data-index': 'social-groups' + group.id(), 'data-id': 'g' + group.id() }, [
            m(Link, { href: app.route('ernestdefoe-social-groups.show', { slug: group.slug() }) }, [
              m('span.SGSearchResult-icon', { 'aria-hidden': 'true' }, m('i.fa-solid.fa-users')),
              m('span.SGSearchResult-body', [
                m('span.SGSearchResult-title', highlight(group.name(), query)),
                group.description() ? m('span.SGSearchResult-excerpt', highlight(group.description(), query, 100)) : null,
              ]),
            ]),
          ])
        )
      );
    }

    if (threads.length) {
      items.push(m('li.Dropdown-header', t('threads_heading')));
      threads.forEach((thread) => {
        // Without a written title, the title already is the post's first words.
        const first = (thread as any).firstPost() as Model | false | undefined;
        // The post's source: with Scribe that is HTML, so its tags go before it's shown as text.
        const source = thread.attribute<boolean>('hasHeading') && first ? first.attribute<string>('content') : null;
        const excerpt = source
          ? source
              .replace(/<[^>]*>/g, ' ')
              .replace(/\s+/g, ' ')
              .trim()
          : null;

        items.push(
          m('li.SGSearchResult', { 'data-index': 'social-group-discussions' + thread.id(), 'data-id': 't' + thread.id() }, [
            m(Link, { href: this.threadUrl(thread) }, [
              m('span.SGSearchResult-icon', { 'aria-hidden': 'true' }, m('i.fa-regular.fa-comments')),
              m('span.SGSearchResult-body', [
                m('span.SGSearchResult-title', highlight(thread.attribute<string>('title'), query)),
                m('span.SGSearchResult-group', t('in_group', { group: thread.attribute('groupName') })),
                excerpt ? m('span.SGSearchResult-excerpt', highlight(excerpt, query, 100)) : null,
              ]),
            ]),
          ])
        );
      });
    }

    return items;
  }

  customGrouping(): boolean {
    return true;
  }

  fullPage(query: string): Mithril.Vnode {
    return m(
      'li',
      m(LinkButton, { icon: 'fas fa-search', href: app.route('ernestdefoe-social-groups.index', { q: query }) }, t('all_groups', { query }))
    );
  }

  gotoItem(id: string): string | null {
    if (id[0] === 'g') {
      const group = app.store.getById<SocialGroup>('social-groups', id.slice(1));

      return group ? app.route('ernestdefoe-social-groups.show', { slug: group.slug() }) : null;
    }

    const thread = app.store.getById<Model>('social-group-discussions', id.slice(1));

    return thread ? this.threadUrl(thread) : null;
  }

  threadUrl(thread: Model): string {
    const article = thread.attribute<string | null>('articleSlug');
    if (article) return app.route('ernestdefoe-social-groups.article', { slug: thread.attribute('groupSlug'), article });

    return app.route('ernestdefoe-social-groups.discussion', { slug: thread.attribute('groupSlug'), discussionId: thread.id() });
  }
}
