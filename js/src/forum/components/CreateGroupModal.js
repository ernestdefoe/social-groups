import { uploadGroupImage } from '../utils/membership';
import { errorText } from '../utils/errors';
import Modal from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import Switch from 'flarum/common/components/Switch';
import Stream from 'flarum/common/utils/Stream';
import ImageUploadButton from './ImageUploadButton';

const PRESET_COLORS = ['#4A90E2', '#7b5ea7', '#e2574a', '#e2a24a', '#4ae28a', '#e24a8a'];

const t = (key, params) => app.translator.trans(`ernestdefoe-social-groups.forum.blogs.${key}`, params);

export default class CreateGroupModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);
    this.name = Stream('');
    this.description = Stream('');
    this.color = Stream(PRESET_COLORS[0]);
    this.isPrivate = Stream(false);
    this.membershipType = Stream('open');
    this.kind = Stream(this.attrs.kind === 'blog' ? 'blog' : 'group');
    this.tagline = Stream('');
    this.submitting = false;
    this.errors = {};

    // Refs to image upload buttons for deferred upload
    this.avatarButtonRef = null;
    this.bannerButtonRef = null;

    // Pending file data
    this.pendingAvatarFile = null;
    this.pendingBannerFile = null;
    this.avatarPreviewUrl = null;
    this.bannerPreviewUrl = null;
  }

  className() {
    return 'CreateGroupModal Modal--medium';
  }

  title() {
    return app.translator.trans('ernestdefoe-social-groups.forum.create_modal.title');
  }

  /** Blogs are offered while the forum allows them (forum staff always). */
  blogsOffered() {
    return !!(app.forum.attribute('socialGroupsBlogs') || app.session.user?.isAdmin());
  }

  kindChoice() {
    const choice = (kind, icon) =>
      m('label.SGKindChoice', { className: this.kind() === kind ? 'is-selected' : '' }, [
        m('input', { type: 'radio', name: 'sg-kind', checked: this.kind() === kind, onchange: () => this.kind(kind) }),
        m('i', { className: icon, 'aria-hidden': 'true' }),
        m('strong', t(`kind_${kind}`)),
        m('span', t(`kind_${kind}_help`)),
      ]);

    return m('fieldset.Form-group.SGKindChoices', [
      m('legend', t('kind_label')),
      m('.SGKindChoices-row', [choice('group', 'fa-solid fa-users'), choice('blog', 'fa-solid fa-feather')]),
    ]);
  }

  content() {
    return m('div.Modal-body', [
      this.blogsOffered() ? this.kindChoice() : null,
      this.kind() === 'blog'
        ? m('div.Form-group', [
            m('label', { for: 'sg-tagline' }, t('tagline_label')),
            m('input.FormControl#sg-tagline', { type: 'text', maxlength: 150, value: this.tagline(), oninput: (e) => this.tagline(e.target.value) }),
          ])
        : null,
      // Name
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.name_label')),
        m('input.FormControl', {
          type: 'text',
          placeholder: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.name_placeholder'),
          value: this.name(),
          oninput: (e) => this.name(e.target.value),
          maxlength: 100,
          class: this.errors.name ? 'is-invalid' : '',
        }),
        this.errors.name ? m('div.help-block', this.errors.name) : null,
      ]),

      // Description
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.description_label')),
        m('textarea.FormControl', {
          placeholder: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.description_placeholder'),
          value: this.description(),
          oninput: (e) => this.description(e.target.value),
          rows: 4,
          maxlength: 2000,
        }),
      ]),

      // Color picker
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.color_label')),
        m(
          'div.GroupModal-colorPicker',
          PRESET_COLORS.map((c) =>
            m('div.GroupModal-colorSwatch', {
              style: `background: ${c}`,
              class: this.color() === c ? 'active' : '',
              onclick: () => this.color(c),
              title: c,
            })
          )
        ),
      ]),

      // Private toggle
      m('div.Form-group', [
        m(
          Switch,
          {
            state: this.isPrivate(),
            onchange: (val) => this.isPrivate(val),
          },
          app.translator.trans('ernestdefoe-social-groups.forum.create_modal.private_label')
        ),
        m('p.helpText', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.private_help')),
      ]),

      // Membership type
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_label')),
        m('div.GroupModal-membershipType', [
          m('label.GroupModal-membershipOption', [
            m('input', {
              type: 'radio',
              name: 'membership_type',
              value: 'open',
              checked: this.membershipType() === 'open',
              onchange: () => this.membershipType('open'),
            }),
            m('span', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_open')),
          ]),
          m('label.GroupModal-membershipOption', [
            m('input', {
              type: 'radio',
              name: 'membership_type',
              value: 'approval',
              checked: this.membershipType() === 'approval',
              onchange: () => this.membershipType('approval'),
            }),
            m('span', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_approval')),
          ]),
        ]),
      ]),

      // Image uploads
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.image_label')),
        m('div.GroupModal-uploadRow', [
          m(ImageUploadButton, {
            type: 'image',
            groupId: null,
            currentUrl: this.avatarPreviewUrl,
            label: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.image_label'),
            onFileSelected: (file, previewUrl) => {
              this.pendingAvatarFile = file;
              this.avatarPreviewUrl = previewUrl;
              m.redraw();
            },
            onUpload: (url) => {
              this.avatarPreviewUrl = url;
            },
          }),
        ]),
      ]),

      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.banner_label')),
        m(ImageUploadButton, {
          type: 'banner',
          groupId: null,
          currentUrl: this.bannerPreviewUrl,
          label: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.banner_label'),
          onFileSelected: (file, previewUrl) => {
            this.pendingBannerFile = file;
            this.bannerPreviewUrl = previewUrl;
            m.redraw();
          },
          onUpload: (url) => {
            this.bannerPreviewUrl = url;
          },
        }),
      ]),

      // Submit
      m('div.Form-group', [
        m(
          Button,
          {
            class: 'Button Button--primary Button--block',
            loading: this.submitting,
            onclick: () => this.submit(),
          },
          app.translator.trans('ernestdefoe-social-groups.forum.create_modal.submit')
        ),
      ]),
    ]);
  }

  submit() {
    this.errors = {};
    const name = this.name().trim();

    if (!name) {
      this.errors.name = app.translator.trans('ernestdefoe-social-groups.forum.create_modal.name_required');
      m.redraw();
      return;
    }

    this.submitting = true;

    app.store
      .createRecord('social-groups')
      .save({
        name,
        description: this.description().trim() || null,
        color: this.color(),
        isPrivate: this.isPrivate(),
        membershipType: this.membershipType(),
        ...(this.kind() === 'blog' ? { kind: 'blog', tagline: this.tagline().trim() || null } : {}),
      })
      .then((group) => {
        // Upload pending images after the group is created
        const uploads = [];

        if (this.pendingAvatarFile) {
          uploads.push(this.uploadFile(this.pendingAvatarFile, group.id(), 'image'));
        }
        if (this.pendingBannerFile) {
          uploads.push(this.uploadFile(this.pendingBannerFile, group.id(), 'banner'));
        }

        return Promise.all(uploads).then((results) => {
          // Update group with image URLs if uploads succeeded
          const updateData = {};
          results.forEach(({ type, url }) => {
            if (type === 'image') updateData.imageUrl = url;
            if (type === 'banner') updateData.bannerUrl = url;
          });

          if (Object.keys(updateData).length > 0) {
            group.pushData({ attributes: updateData });
          }

          return group;
        });
      })
      .then((group) => {
        this.submitting = false;
        this.hide();
        if (group.attribute('kind') === 'blog') {
          m.route.set(app.route('ernestdefoe-social-groups.blog', { slug: group.slug() }));
        } else if (this.attrs.onCreated) {
          this.attrs.onCreated(group);
        }
      })
      .catch((err) => {
        this.submitting = false;
        app.alerts.show({ type: 'error' }, errorText(err, app.translator.trans('ernestdefoe-social-groups.forum.groups.generic_error')));
        m.redraw();
      });
  }

  uploadFile(file, groupId, type) {
    return uploadGroupImage(groupId, type === 'banner' ? 'banner' : 'image', file).then((url) => ({ type, url }));
  }
}
