import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import WelcomeHero from 'flarum/forum/components/WelcomeHero';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import type Model from 'flarum/common/Model';
import type Discussion from 'flarum/common/models/Discussion';
import type Mithril from 'mithril';
import GroupFeedListItem from './home/GroupFeedListItem';

const t = (key: string) => app.translator.trans(`ernestdefoe-social-groups.forum.home.${key}`);

type FeedDocument = { data: unknown[]; meta?: { nextCursor?: string | null } };

/**
 * The opt-in Home feed (/home-feed): forum discussions and the group posts the
 * visitor can see, newest activity first, in the index page's layout. The
 * server merges both lists; this page only appends pages.
 */
export default class HomeFeedPage extends Page {
  items: Model[] = [];
  cursor: string | null = null;
  loading = false;
  failed = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    this.bodyClass = 'App--index';
    app.setTitle(String(t('title')));
    app.setTitleCount(0);
    this.load();
  }

  load() {
    this.loading = true;
    this.failed = false;

    app
      .request<FeedDocument>({
        method: 'GET',
        url: app.forum.attribute('apiUrl') + '/sg-home-feed',
        params: this.cursor ? { cursor: this.cursor } : {},
      })
      .then((document) => {
        this.items.push(...(app.store.pushPayload(document as any) as unknown as Model[]));
        this.cursor = document.meta?.nextCursor || null;
      })
      .catch(() => {
        this.failed = true;
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  view() {
    return m(PageStructure, { className: 'IndexPage SGHomePage', hero: () => m(WelcomeHero), sidebar: () => m(IndexSidebar) }, [this.list()]);
  }

  list(): Mithril.Children {
    if (!this.items.length && !this.loading) {
      return m('.DiscussionList', m('.Placeholder', m('p', this.failed ? t('error') : t('empty'))));
    }

    return m('.DiscussionList', [
      m(
        'ul.DiscussionList-discussions[role=feed]',
        { 'aria-busy': this.loading },
        this.items.map((item) =>
          m(
            'li',
            { key: item.data.type + item.id(), 'data-id': item.id() },
            item.data.type === 'discussions'
              ? m(DiscussionListItem, { discussion: item as Discussion, params: {} })
              : m(GroupFeedListItem, { thread: item })
          )
        )
      ),
      m(
        '.DiscussionList-loadMore',
        this.loading
          ? m(LoadingIndicator)
          : this.failed
            ? m(Button, { className: 'Button', onclick: () => this.load() }, t('retry'))
            : this.cursor
              ? m(Button, { className: 'Button', onclick: () => this.load() }, t('load_more'))
              : null
      ),
    ]);
  }
}
