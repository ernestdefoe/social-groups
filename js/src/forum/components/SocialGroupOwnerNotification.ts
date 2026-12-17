import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';

/** "You're now the owner of {groupName}": its subject is the group or blog. */
export default class SocialGroupOwnerNotification extends Notification {
  excerpt() {
    return null;
  }

  icon() {
    return 'fa-solid fa-crown';
  }

  href() {
    const group: any = this.attrs.notification.subject();
    const slug = group?.slug?.();
    if (!slug) return '#';

    return app.route(group.attribute?.('kind') === 'blog' ? 'ernestdefoe-social-groups.blog' : 'ernestdefoe-social-groups.show', { slug });
  }

  content() {
    const group: any = this.attrs.notification.subject();

    return app.translator.trans('ernestdefoe-social-groups.forum.notifications.owner', { groupName: m('strong', group?.name?.() || '') });
  }
}
