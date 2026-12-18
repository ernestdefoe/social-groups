import app from 'flarum/admin/app';
import { Admin } from 'flarum/common/extenders';

export default [
  new Admin()
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.global_search',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.global_search_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.global_search_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.allow_blogs',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.allow_blogs_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.allow_blogs_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.blogs_per_member',
      type: 'number',
      min: 0,
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.blogs_per_member_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.blogs_per_member_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.members_edit_articles',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.members_edit_articles_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.members_edit_articles_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.home_feed',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.home_feed_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.home_feed_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.card_badges',
      type: 'select',
      default: 'profile',
      options: {
        profile: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_badges_profile'),
        everywhere: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_badges_everywhere'),
        hidden: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_badges_hidden'),
      },
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_badges_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_badges_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.card_primary_picker',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_primary_picker_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.card_primary_picker_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-social-groups.max_image_bytes',
      type: 'number',
      min: 0,
      placeholder: 5242880,
      label: app.translator.trans('ernestdefoe-social-groups.admin.settings.max_image_bytes_label'),
      help: app.translator.trans('ernestdefoe-social-groups.admin.settings.max_image_bytes_help'),
    }))
    .permission(
      () => ({
        icon: 'fa-solid fa-users',
        label: app.translator.trans('ernestdefoe-social-groups.admin.permissions.create_groups'),
        permission: 'ernestdefoe-social-groups.create',
      }),
      'start',
      90
    )
    .permission(
      () => ({
        icon: 'fa-solid fa-shield',
        label: app.translator.trans('ernestdefoe-social-groups.admin.permissions.moderate_groups'),
        permission: 'ernestdefoe-social-groups.moderate',
      }),
      'moderate',
      90
    ),
];
