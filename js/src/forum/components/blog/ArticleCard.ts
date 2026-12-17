import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import username from 'flarum/common/helpers/username';
import type Mithril from 'mithril';
import type SocialGroupArticle from '../../models/SocialGroupArticle';
import { articleUrl, editorUrl, shortDate, tb } from './urls';

/**
 * One article on a blog's page: cover, title, summary and byline. `lead`
 * draws it large, beside its cover. An article that is not live carries its
 * status and opens in the editor.
 *
 *   m(ArticleCard, { article, lead })
 */
export default class ArticleCard extends Component<{ article: SocialGroupArticle; lead?: boolean }> {
  view(): Mithril.Children {
    const a = this.attrs.article;
    const live = a.status() === 'published' || (a.status() === 'scheduled' && new Date(a.attribute<string>('publishAt')) <= new Date());
    const href = live ? articleUrl(a.attribute<string>('groupSlug'), a.slug()) : editorUrl(a.attribute<string>('groupSlug'), a.slug());
    const cover = a.attribute<string | null>('coverUrl');
    const focus = (a.attribute<string | null>('coverFocus') || '50,50').split(',');
    const author = a.author();
    const date = a.attribute<string>('publishedAt') || a.attribute<string>('publishAt') || a.attribute<string>('updatedAt');

    const classes = [this.attrs.lead ? 'SGArticleCard--lead' : '', cover ? '' : 'SGArticleCard--noCover'].join(' ');

    return m('article.SGArticleCard', { className: classes }, [
      m(
        Link,
        {
          href,
          className: 'SGArticleCard-cover',
          tabindex: -1,
          'aria-hidden': 'true',
          style: { '--sg-group-color': a.attribute('groupColor') || 'var(--primary-color)' },
        },
        [
          cover ? m('img', { src: cover, alt: '', loading: 'lazy', style: { objectPosition: `${focus[0]}% ${focus[1]}%` } }) : null,
          a.attribute('isPinned') ? m('span.SGArticleCard-pin', [m('i.fa-solid.fa-thumbtack', { 'aria-hidden': 'true' }), ' ', tb('pinned')]) : null,
        ]
      ),
      m('.SGArticleCard-body', [
        live ? null : m('span.SGArticleCard-status', { className: `is-${a.status()}` }, this.statusLabel(a)),
        m('h3.SGArticleCard-title', m(Link, { href }, a.title())),
        a.attribute('summary') ? m('p.SGArticleCard-summary', a.attribute<string>('summary')) : null,
        m('.SGArticleCard-byline', [
          author ? m(Avatar, { user: author }) : null,
          m('span', [
            author ? m('strong', username(author)) : null,
            date ? [' · ', shortDate(date)] : null,
            ' · ',
            tb('reading_minutes', { count: a.attribute<number>('readingMinutes') || 1 }),
            a.attribute<number>('commentCount') ? [' · ', tb('comment_count', { count: a.attribute<number>('commentCount') })] : null,
          ]),
        ]),
      ]),
    ]);
  }

  statusLabel(a: SocialGroupArticle) {
    if (a.status() === 'scheduled') return tb('status_scheduled_for', { date: shortDate(a.attribute<string>('publishAt')) });

    return tb(`status_${a.status()}`);
  }
}
