import app from 'flarum/forum/app';
import Link from 'flarum/common/components/Link';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type Mithril from 'mithril';
import GroupPage from '../GroupPage';
import ArticleCard from './ArticleCard';
import type SocialGroupArticle from '../../models/SocialGroupArticle';
import { blogUrl, editorUrl, tb } from './urls';

const PAGE = 12;

type View = 'live' | 'drafts' | 'scheduled' | 'pending' | 'unpublished';

/**
 * A blog's page (/blogs/:slug): the group page's hero and sidebar (follow,
 * followers, requests, analytics), with the articles in the main column.
 * Editors also get tabs for drafts, scheduled, pending and unpublished
 * articles; a follower who may write sees their own drafts and submissions.
 */
export default class BlogPage extends (GroupPage as any) {
  articleView: View = 'live';
  articles: SocialGroupArticle[] | null = null;
  hasMore = false;
  loadingMore = false;

  load() {
    this.articleView = 'live';
    this.articles = null;
    super.load();
  }

  /** On a phone the articles come before the sidebar (a group shows its sidebar first). */
  rootClass() {
    return 'GroupPage--blog';
  }

  groupLoaded() {
    this.loadArticles(false);
  }

  loadArticles(more: boolean) {
    const group = this.group;
    this.loadingMore = more;
    if (!more) this.articles = null;

    app.store
      .find<SocialGroupArticle[]>('social-group-articles', {
        groupId: group.id(),
        ...(this.articleView === 'live' ? {} : { articleView: this.articleView }),
        page: { offset: more ? (this.articles || []).length : 0, limit: PAGE },
      })
      .then((results: any) => {
        this.articles = [...(more ? this.articles || [] : []), ...results];
        this.hasMore = !!results.payload?.links?.next;
      })
      .catch(() => (this.articles = this.articles || []))
      .finally(() => {
        this.loadingMore = false;
        m.redraw();
      });
  }

  views(group: any): View[] {
    if (group.attribute('canManage')) return ['live', 'drafts', 'scheduled', 'pending', 'unpublished'];
    if (group.attribute('canWriteArticle')) return ['live', 'drafts', 'pending'];

    return ['live'];
  }

  main(group: any): Mithril.Children {
    const views = this.views(group);
    const articles = this.articles;

    return [
      m('.SGBlogBar', [
        views.length > 1
          ? m(
              '.SGBlogTabs[role=tablist]',
              views.map((view) =>
                m(
                  'button.SGBlogTab[role=tab]',
                  {
                    type: 'button',
                    'aria-selected': this.articleView === view ? 'true' : 'false',
                    className: this.articleView === view ? 'is-active' : '',
                    onclick: () => {
                      this.articleView = view;
                      this.loadArticles(false);
                    },
                  },
                  tb(`view_${view}`)
                )
              )
            )
          : m('h2.SGBlogBar-title', tb('articles')),
        group.attribute('canWriteArticle')
          ? m(Link, { className: 'Button Button--primary SGBlogBar-write', href: editorUrl(group.slug()) }, [
              m('i.fa-solid.fa-pen-nib', { 'aria-hidden': 'true' }),
              ' ',
              tb('write'),
            ])
          : null,
      ]),
      articles === null
        ? m(LoadingIndicator, { display: 'block' })
        : articles.length === 0
          ? m('p.SGBlogEmpty', tb(this.articleView === 'live' ? 'empty' : 'empty_view'))
          : m('.SGArticleGrid', [
              articles.map((article, i) =>
                m(ArticleCard, { key: article.id(), article, lead: i === 0 && this.articleView === 'live' && !!article.attribute('isPinned') })
              ),
            ]),
      this.hasMore
        ? m('.SGBlogMore', m(Button, { className: 'Button', loading: this.loadingMore, onclick: () => this.loadArticles(true) }, tb('load_more')))
        : null,
      m('p.SGBlogFooter', [
        m('a', { href: `${blogUrl(group.slug())}/feed.rss` }, [m('i.fa-solid.fa-rss', { 'aria-hidden': 'true' }), ' ', tb('rss')]),
        ' · ',
        m(Link, { href: app.route('ernestdefoe-social-groups.show', { slug: group.slug() }) }, tb('earlier_posts')),
      ]),
    ];
  }
}
