import Extend from 'flarum/common/extenders';
import SocialGroup from './models/SocialGroup';
import SocialGroupDiscussion from './models/SocialGroupDiscussion';
import SocialGroupPost from './models/SocialGroupPost';
import SocialGroupMember from './models/SocialGroupMember';
import SocialGroupJoinRequest from './models/SocialGroupJoinRequest';
import SocialGroupArticle from './models/SocialGroupArticle';
import SocialGroupNewPostNotification from './components/SocialGroupNewPostNotification';
import SocialGroupNewReplyNotification from './components/SocialGroupNewReplyNotification';
import SocialGroupJoinRequestNotification from './components/SocialGroupJoinRequestNotification';
import SocialGroupNewArticleNotification from './components/SocialGroupNewArticleNotification';
import SocialGroupOwnerNotification from './components/SocialGroupOwnerNotification';

// Each page is its own chunk, fetched when the route is visited, together with
// the shared page-styles chunk, so a visitor who never opens a group pays
// nothing for the group UI. The styles are injected before the page resolves,
// so it never renders unstyled.
const page = (load) => () =>
  Promise.all([load(), import('./pageStyles')]).then(([mod, styles]) => {
    styles.default();
    return mod;
  });

export default [
  new Extend.Store()
    .add('social-groups', SocialGroup)
    .add('social-group-discussions', SocialGroupDiscussion)
    .add('social-group-posts', SocialGroupPost)
    .add('social-group-members', SocialGroupMember)
    .add('social-group-join-requests', SocialGroupJoinRequest)
    .add('social-group-articles', SocialGroupArticle),

  new Extend.Notification()
    .add('socialGroupNewPost', SocialGroupNewPostNotification)
    .add('socialGroupNewReply', SocialGroupNewReplyNotification)
    .add('socialGroupJoinRequest', SocialGroupJoinRequestNotification)
    .add('socialGroupNewArticle', SocialGroupNewArticleNotification)
    .add('socialGroupOwner', SocialGroupOwnerNotification),

  new Extend.Routes()
    .add(
      'ernestdefoe-social-groups.index',
      '/groups',
      page(() => import('./components/GroupsPage'))
    )
    .add(
      'ernestdefoe-social-groups.show',
      '/groups/:slug',
      page(() => import('./components/GroupPage'))
    )
    .add(
      'ernestdefoe-social-groups.discussion',
      '/groups/:slug/d/:discussionId',
      page(() => import('./components/GroupDiscussionThread'))
    )
    .add(
      'ernestdefoe-social-groups.home',
      '/home-feed',
      page(() => import('./components/HomeFeedPage'))
    )
    .add(
      'ernestdefoe-social-groups.blogs',
      '/blogs',
      page(() => import('./components/blog/BlogsPage'))
    )
    .add(
      'ernestdefoe-social-groups.blog',
      '/blogs/:slug',
      page(() => import('./components/blog/BlogPage'))
    )
    .add(
      'ernestdefoe-social-groups.article',
      '/blogs/:slug/:article',
      page(() => import('./components/blog/ArticlePage'))
    )
    .add(
      'ernestdefoe-social-groups.article.edit',
      '/blogs/:slug/:article/edit',
      page(() => import('./components/blog/ArticleEditorPage'))
    )
    .add(
      'user.socialGroups',
      '/u/:username/groups',
      page(() => import('./components/GroupsUserPage'))
    ),
];
