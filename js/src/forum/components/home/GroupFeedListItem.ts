import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import humanTime from 'flarum/common/helpers/humanTime';
import username from 'flarum/common/helpers/username';
import type Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Mithril from 'mithril';

/**
 * A group thread in the Home feed, built from core's discussion list markup
 * (DiscussionListItem-*) so themes style it like the forum discussions beside
 * it, plus a pill naming its group in the group's colour.
 *
 *   m(GroupFeedListItem, { thread })
 */
export default class GroupFeedListItem extends Component<{ thread: Model }> {
  view(): Mithril.Children {
    const thread = this.attrs.thread;
    const user = (thread as any).user?.() as User | false | undefined;
    const slug = thread.attribute<string>('groupSlug');
    const color = thread.attribute<string | null>('groupColor') || 'var(--primary-color)';
    const article = thread.attribute<string | null>('articleSlug');
    const href = article
      ? app.route('ernestdefoe-social-groups.article', { slug, article })
      : app.route('ernestdefoe-social-groups.discussion', { slug, discussionId: thread.id() });
    const at = thread.attribute<string>('lastPostedAt') || thread.attribute<string>('createdAt');
    const replies = Math.max(0, (thread.attribute<number>('commentCount') || 1) - 1);

    return m('.DiscussionListItem.SGHomeItem', { style: { '--sg-group-color': color } }, [
      m('.DiscussionListItem-content', [
        m(
          '.DiscussionListItem-author',
          user
            ? m(Link, { className: 'DiscussionListItem-author-avatar', href: app.route.user(user) }, m(Avatar, { user }))
            : m('span.DiscussionListItem-author-avatar', m(Avatar, { user: null }))
        ),
        m(Link, { href, className: 'DiscussionListItem-main' }, [
          m('h2.DiscussionListItem-title', thread.attribute<string>('title')),
          m('ul.DiscussionListItem-info', [
            m(
              'li.item-sgGroup',
              m('span.SGHomeItem-group', [m('i.fa-solid.fa-users', { 'aria-hidden': 'true' }), ' ', thread.attribute<string>('groupName')])
            ),
            m(
              'li.item-terminalPost',
              app.translator.trans('ernestdefoe-social-groups.forum.home.posted', {
                name: user ? username(user) : app.translator.trans('core.lib.username.deleted_text'),
                ago: at ? humanTime(new Date(at)) : '',
              })
            ),
          ]),
        ]),
        m(
          '.DiscussionListItem-stats',
          m(
            'span.DiscussionListItem-stats-item',
            { title: app.translator.trans('ernestdefoe-social-groups.forum.home.replies', { count: replies }, true) },
            [
              m('span.DiscussionListItem-stats-item-icon', m('i.fa-regular.fa-comment', { 'aria-hidden': 'true' })),
              m('span.DiscussionListItem-stats-item-label', replies),
            ]
          )
        ),
      ]),
    ]);
  }
}
