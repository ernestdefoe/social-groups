import app from 'flarum/forum/app';
import { extend as flarumExtend } from 'flarum/common/extend';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import UserCard from 'flarum/forum/components/UserCard';
import CommentPost from 'flarum/forum/components/CommentPost';
import UserPage from 'flarum/forum/components/UserPage';
import Link from 'flarum/common/components/Link';
import LinkButton from 'flarum/common/components/LinkButton';
import textContrastClass from 'flarum/common/helpers/textContrastClass';
import UserGroupBadges from './forum/components/UserGroupBadges';
import GroupsSearchSource from './forum/search/GroupsSearchSource';
import extend from './forum/extend';
import { installMentionScope } from './forum/utils/mentionScope';

app.initializers.add(
  'ernestdefoe-social-groups',
  (app) => {
    // A private group's editors offer its members only in the @-list.
    installMentionScope();

    // flarum/realtime integration is per-discussion now: GroupDiscussionThread
    // subscribes to its group's `private-sg-group.{groupId}` channel on mount
    // so the WebSocket layer enforces the same membership gate the HTTP layer
    // does.  No global public-channel handlers — events delivered there would
    // be visible to every connected client, including non-members.
    // Settings-page notification grid rows (per-user toggles). String-path
    // extend: NotificationGrid ships in an async chunk, so a prototype extend
    // at init time would be a silent no-op.
    flarumExtend('flarum/forum/components/NotificationGrid', 'notificationTypes', function (items) {
      items.add('socialGroupNewPost', {
        name: 'socialGroupNewPost',
        icon: 'fa-solid fa-comment',
        label: app.translator.trans('ernestdefoe-social-groups.forum.settings.notify_social_group_new_post_label'),
      });
      items.add('socialGroupNewReply', {
        name: 'socialGroupNewReply',
        icon: 'fa-solid fa-reply',
        label: app.translator.trans('ernestdefoe-social-groups.forum.settings.notify_social_group_new_reply_label'),
      });
      items.add('socialGroupNewArticle', {
        name: 'socialGroupNewArticle',
        icon: 'fa-solid fa-feather',
        label: app.translator.trans('ernestdefoe-social-groups.forum.settings.notify_social_group_new_article_label'),
      });
      items.add('socialGroupOwner', {
        name: 'socialGroupOwner',
        icon: 'fa-solid fa-crown',
        label: app.translator.trans('ernestdefoe-social-groups.forum.settings.notify_social_group_owner_label'),
      });
      items.add('socialGroupJoinRequest', {
        name: 'socialGroupJoinRequest',
        icon: 'fa-solid fa-user-plus',
        label: app.translator.trans('ernestdefoe-social-groups.forum.settings.notify_social_group_join_request_label'),
      });
    });

    // The primary-group picker shows in Settings (and, if an admin enables it,
    // on the member's own card), so it is fetched the first time one renders.
    let Picker = null;
    const PrimaryGroupSelector = {
      oninit() {
        if (!Picker) {
          import('./forum/components/PrimaryGroupSelector').then((mod) => {
            Picker = mod.default;
            m.redraw();
          });
        }
      },
      view: () => (Picker ? m(Picker) : null),
    };

    // Groups item in the profile sidebar (below Posts/Discussions).
    flarumExtend(UserPage.prototype, 'navItems', function (items) {
      if (!this.user) return;
      items.add(
        'socialGroups',
        m(
          LinkButton,
          {
            href: app.route('user.socialGroups', { username: this.user.slug() }),
            icon: 'fa-solid fa-users',
          },
          app.translator.trans('ernestdefoe-social-groups.forum.profile_groups.nav')
        ),
        70
      );
    });

    // ── User card group badges + primary group selector ───────────────────────
    flarumExtend(UserCard.prototype, 'profileItems', function (items) {
      const user = this.attrs.user;
      if (!user || !user.id() || !items || typeof items.add !== 'function') return;

      // A row that is off is never added: no space, component or request.
      // Badges: 'profile' (default), 'everywhere' (also the card that opens
      // from a post) or 'hidden'. The picker lives in Settings; admins can also
      // put it on the member's own profile page.
      const popover = String(this.attrs.className || '').includes('UserCard--popover');
      const badges = app.forum.attribute('socialGroupsCardBadges') || 'profile';

      if (badges === 'everywhere' || (badges === 'profile' && !popover)) {
        items.add(
          'social-group-badges',
          m(UserGroupBadges, { user, userId: user.id(), waitForUser: String(this.attrs.className || '').includes('UserHero') }),
          -10
        );
      }

      const own = app.session.user && String(app.session.user.id()) === String(user.id());
      if (!popover && own && app.forum.attribute('socialGroupsCardPicker') === true) {
        items.add('sg-primary-group-selector', m(PrimaryGroupSelector), -20);
      }
    });

    // ── Primary group selector in account settings ────────────────────────────
    // 🚨 Extended BY PATH. SettingsPage is code-split in Flarum 2, so requiring
    // it at boot returned undefined, the guard skipped the extend, and the
    // selector silently never appeared. Core applies a path extend when the
    // chunk loads.
    flarumExtend('flarum/forum/components/SettingsPage', 'settingsItems', function (items) {
      if (app.session.user) {
        items.add('sg-primary-group', m(PrimaryGroupSelector), 10);
      }
    });

    // ── Primary group chip on posts (fof/badges forums) ──────────────────────
    // Forums running fof/badges show badge art beside post authors; the
    // author's primary social group joins that row as a small image chip.
    // Data rides on the serialized user (sgPrimaryGroup), so no extra
    // requests — and forums without fof/badges are untouched.
    if ('fof-badges' in flarum.extensions) {
      flarumExtend(CommentPost.prototype, 'headerItems', function (items) {
        const user = this.attrs.post?.user?.();
        const g = user?.attribute?.('sgPrimaryGroup');
        if (!g || !g.slug) return;

        items.add(
          'sgPrimaryGroup',
          m(
            Link,
            {
              href: app.route('ernestdefoe-social-groups.show', { slug: g.slug }),
              className: 'SG-PostGroupChip',
              title: g.name,
            },
            [
              g.imageUrl
                ? m('img.SG-PostGroupChip-img', { src: g.imageUrl, alt: '' })
                : m(
                    'span.SG-PostGroupChip-disc',
                    { class: textContrastClass(g.color || '#4A90E2'), style: `background:${g.color || '#4A90E2'}` },
                    (g.name || '?')[0].toUpperCase()
                  ),
              m('span.SG-PostGroupChip-name', g.name),
            ]
          ),
          -5
        );
      });
    }

    // A Groups tab in the forum search, when the admin turns it on. By path:
    // the search modal is its own chunk.
    flarumExtend('flarum/forum/components/GlobalSearch', 'sourceItems', function (items) {
      if (app.forum.attribute('socialGroupsGlobalSearch')) {
        items.add('social-groups', new GroupsSearchSource(), -10);
      }
    });

    // ── Sidebar navigation link ────────────────────────────────────────────────
    flarumExtend(IndexSidebar.prototype, 'navItems', function (items) {
      if (app.forum.attribute('socialGroupsBlogs')) {
        items.add(
          'sg-blogs',
          m(
            LinkButton,
            { href: app.route('ernestdefoe-social-groups.blogs'), icon: 'fa-solid fa-feather' },
            app.translator.trans('ernestdefoe-social-groups.forum.blogs.title')
          ),
          85
        );
      }
      if (app.forum.attribute('socialGroupsHomeFeed')) {
        items.add(
          'sg-home',
          m(
            LinkButton,
            { href: app.route('ernestdefoe-social-groups.home'), icon: 'fa-solid fa-house' },
            app.translator.trans('ernestdefoe-social-groups.forum.home.nav')
          ),
          110
        );
      }

      items.add(
        'social-groups',
        m(
          LinkButton,
          {
            href: app.route('ernestdefoe-social-groups.index'),
            icon: 'fa-solid fa-users',
          },
          app.translator.trans('ernestdefoe-social-groups.forum.groups.title')
        ),
        90
      );
    });
  },
  -10
);

export { extend };
