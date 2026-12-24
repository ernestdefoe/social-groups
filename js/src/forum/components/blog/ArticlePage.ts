import app from 'flarum/forum/app';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import GroupDiscussionThread from '../GroupDiscussionThread';
import ThreadPost from '../thread/ThreadPost';
import ThreadReplyBox from '../thread/ThreadReplyBox';
import TypingBar from '../thread/TypingBar';
import { ReactionButton, reactionSummary } from '../common/ReactionControls';
import { byPinThenDate } from '../../utils/data';
import type SocialGroupArticle from '../../models/SocialGroupArticle';
import { blogUrl, editorUrl, shortDate, tb } from './urls';

/**
 * An article (/blogs/:slug/:article): cover, title, byline and body, then
 * its comments, which are the replies of its thread (loaded, posted, and
 * live, exactly as on a thread page). An article that is not live is shown
 * only to those who may read it (its author and the blog's editors), as a
 * preview without comments.
 */
export default class ArticlePage extends (GroupDiscussionThread as any) {
  article: SocialGroupArticle | null = null;
  articleKey = '';

  onupdate() {
    if (this.articleKey !== `${this.attrs.slug}/${this.attrs.article}`) this.load();
  }

  load() {
    this.articleKey = `${this.attrs.slug}/${this.attrs.article}`;
    this.article = null;
    this.thread = null;
    this.posts = [];
    this.error = null;

    app.store
      .find<any>('social-groups', this.attrs.slug, {}, { errorHandler: () => {} })
      .then((group: any) =>
        app.store.find<SocialGroupArticle[]>(
          'social-group-articles',
          { groupId: group.id(), articleSlug: this.attrs.article },
          { errorHandler: () => {} }
        )
      )
      .then((list: any) => {
        if (!list[0]) throw new Error('missing');
        return app.store.find<SocialGroupArticle>('social-group-articles', list[0].id());
      })
      .then((article: SocialGroupArticle) => {
        this.article = article;
        app.setTitle(article.title());
        if (this.live(article)) {
          this.attrs.discussionId = String(article.attribute('discussionId'));
          super.load();
        }
      })
      .catch(() => (this.error = tb('not_found')))
      .finally(() => m.redraw());
  }

  live(article: SocialGroupArticle): boolean {
    return article.status() === 'published' || (article.status() === 'scheduled' && new Date(article.attribute<string>('publishAt')) <= new Date());
  }

  view(): Mithril.Children {
    if (this.error) return m('.SGArticlePage', m('.container', m('p.SGBlogEmpty', this.error)));
    if (!this.article) return m('.SGArticlePage', m(LoadingIndicator, { display: 'block' }));

    const a = this.article;
    const cover = a.attribute<string | null>('coverUrl');
    const focus = (a.attribute<string | null>('coverFocus') || '50,50').split(',');
    const author = a.author();
    const slug = a.attribute<string>('groupSlug');
    const first = this.firstPost();

    return m('.SGArticlePage', [
      cover
        ? m('.SGArticlePage-cover', m('img', { src: cover, alt: '', style: { objectPosition: `${focus[0]}% ${focus[1]}%` } }))
        : m('.SGArticlePage-cover.SGArticlePage-cover--none', { style: { '--sg-group-color': a.attribute('groupColor') || 'var(--primary-color)' } }),
      m('article.SGArticlePage-wrap', [
        this.live(a)
          ? null
          : m('.SGArticlePage-preview', [m('i.fa-solid.fa-eye-slash', { 'aria-hidden': 'true' }), ' ', tb(`preview_${a.status()}`)]),
        m('nav.SGArticlePage-crumbs', { 'aria-label': tb('breadcrumb') }, [m(Link, { href: blogUrl(slug) }, a.attribute<string>('groupName'))]),
        m('h1.SGArticlePage-title', a.title()),
        a.attribute('summary') ? m('p.SGArticlePage-summary', a.attribute<string>('summary')) : null,
        m('.SGArticlePage-byline', [
          author ? m(Avatar, { user: author }) : null,
          m('.SGArticlePage-bylineText', [
            author ? m('strong', username(author)) : null,
            m('span', [
              shortDate(a.attribute<string>('publishedAt') || a.attribute<string>('publishAt') || a.attribute<string>('createdAt')),
              ' · ',
              tb('reading_minutes', { count: a.attribute<number>('readingMinutes') || 1 }),
            ]),
          ]),
          a.attribute('canEdit')
            ? m(Link, { className: 'Button SGArticlePage-edit', href: editorUrl(slug, a.slug()) }, [
                m('i.fa-solid.fa-pen', { 'aria-hidden': 'true' }),
                ' ',
                tb('edit'),
              ])
            : null,
        ]),
        m('.SGArticlePage-body.Post-body', m.trust(a.attribute<string>('contentHtml') || '')),
        first
          ? m('.SGArticlePage-reactions', [
              reactionSummary(first)
                ? m('span.SGArticlePage-reactionCount', [
                    reactionSummary(first).emojis.map((e: string) => m('span', e)),
                    ' ',
                    reactionSummary(first).total,
                  ])
                : null,
              app.session.user ? ReactionButton({ prefix: 'SGFeed', post: first }) : null,
            ])
          : null,
        this.live(a) ? this.comments() : null,
      ]),
    ]);
  }

  /** The thread's first post is the article's body: its reactions are the article's. */
  firstPost(): any {
    const top = (this.posts || []).filter((p: any) => !p.attribute('parentPostId'));

    return top.reduce((first: any, p: any) => (!first || new Date(p.createdAt()) < new Date(first.createdAt()) ? p : first), null);
  }

  comments(): Mithril.Children {
    const thread = this.thread;
    if (!thread) return m(LoadingIndicator, { display: 'block' });

    const first = this.firstPost();
    const repliesTo: Record<string, any[]> = {};
    this.posts.filter((p: any) => p.attribute('parentPostId')).forEach((p: any) => (repliesTo[p.attribute('parentPostId')] ||= []).push(p));
    const comments = this.posts.filter((p: any) => !p.attribute('parentPostId') && p !== first);
    const enabled = this.article?.attribute('commentsEnabled') !== false;

    return m('section.SGArticlePage-comments', { 'aria-label': tb('comments') }, [
      m('h2.SGArticlePage-commentsTitle', tb('comment_count', { count: comments.length + Object.values(repliesTo).flat().length })),
      enabled ? null : m('p.SGBlogEmpty', tb('comments_off')),
      m(
        '.SGThread-posts',
        comments.map((post: any) =>
          m(ThreadPost, {
            key: post.id(),
            post,
            replies: repliesTo[post.id()] || [],
            thread,
            replyingTo: this.replyingTo,
            onReplyTo: (id: string) => (this.replyingTo = id),
            onReply: (content: string, parentPostId: string) => this.reply({ content }, parentPostId),
            onDelete: (target: any) => this.remove(target),
            onPinned: () => this.posts.sort(byPinThenDate),
            onTyping: (isTyping: boolean) => this.sendTyping(isTyping),
          })
        )
      ),
      TypingBar([...this.typers.values()]),
      enabled && app.session.user && thread.attribute('canReply')
        ? m(ThreadReplyBox, {
            groupId: this.article?.attribute('groupId'),
            send: (attributes: any) => this.reply(attributes),
            onTyping: (isTyping: boolean) => this.sendTyping(isTyping),
          })
        : null,
    ]);
  }
}
