import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';

/**
 * "New article in {blog}". The subject is the article's thread; its address
 * on a blog comes with it, and the thread page forwards there otherwise.
 */
export default class SocialGroupNewArticleNotification extends Notification {
  icon() {
    return 'fa-solid fa-feather';
  }

  href() {
    const thread: any = this.attrs.notification.subject();
    if (!thread) return app.route('ernestdefoe-social-groups.blogs');
    const slug = thread.attribute('groupSlug');
    const article = thread.attribute('articleSlug');

    return article
      ? app.route('ernestdefoe-social-groups.article', { slug, article })
      : app.route('ernestdefoe-social-groups.discussion', { slug, discussionId: thread.id() });
  }

  content() {
    const thread: any = this.attrs.notification.subject();

    return app.translator.trans('ernestdefoe-social-groups.forum.blogs.notification_new', { title: thread?.attribute('title') || '' });
  }

  excerpt() {
    return null;
  }
}
