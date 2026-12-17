import extractText from 'flarum/common/utils/extractText';
import Modal from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import Switch from 'flarum/common/components/Switch';
import Stream from 'flarum/common/utils/Stream';
import ImageUploadButton from './ImageUploadButton';
import TransferOwnershipModal from './TransferOwnershipModal';

const PRESET_COLORS = ['#4A90E2', '#7b5ea7', '#e2574a', '#e2a24a', '#4ae28a', '#e24a8a'];

const tb = (key, params) => app.translator.trans(`ernestdefoe-social-groups.forum.blogs.${key}`, params);

export default class EditGroupModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);
    const { group } = this.attrs;

    this.name = Stream(group.name() || '');
    this.description = Stream(group.description() || '');
    this.color = Stream(group.color() || PRESET_COLORS[0]);
    this.isPrivate = Stream(group.isPrivate() || false);
    this.membershipType = Stream(group.membershipType() || 'open');
    this.exclusiveSet = Stream(group.exclusiveSet() || '');
    this.kind = Stream(group.attribute('kind') || 'group');
    this.tagline = Stream(group.attribute('tagline') || '');
    this.publishMode = Stream(group.attribute('publishMode') || 'editors');
    this.commentsDefault = Stream(group.attribute('commentsDefault') !== false);
    this.submitting = false;
    this.errors = {};
    this.deleting = false;

    this.avatarUrl = group.imageUrl() || null;
    this.bannerUrl = group.bannerUrl() || null;
  }

  className() {
    return 'EditGroupModal Modal--medium';
  }

  title() {
    return app.translator.trans('ernestdefoe-social-groups.forum.edit_modal.title');
  }

  content() {
    const { group } = this.attrs;

    return m('div.Modal-body', [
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
              name: 'edit_membership_type',
              value: 'open',
              checked: this.membershipType() === 'open',
              onchange: () => this.membershipType('open'),
            }),
            m('span', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_open')),
          ]),
          m('label.GroupModal-membershipOption', [
            m('input', {
              type: 'radio',
              name: 'edit_membership_type',
              value: 'approval',
              checked: this.membershipType() === 'approval',
              onchange: () => this.membershipType('approval'),
            }),
            m('span', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_approval')),
          ]),
          app.forum.attribute('socialGroupsKiosk') || this.membershipType() === 'paid'
            ? m('label.GroupModal-membershipOption', [
                m('input', {
                  type: 'radio',
                  name: 'edit_membership_type',
                  value: 'paid',
                  checked: this.membershipType() === 'paid',
                  onchange: () => this.membershipType('paid'),
                }),
                m('span', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.membership_type_paid')),
              ])
            : null,
        ]),
      ]),

      // Exclusive set: forum admins only, the same people who feature groups.
      group.canFeature()
        ? m('div.Form-group', [
            m('label', app.translator.trans('ernestdefoe-social-groups.forum.edit_modal.exclusive_set_label')),
            m('input.FormControl', {
              type: 'text',
              placeholder: app.translator.trans('ernestdefoe-social-groups.forum.edit_modal.exclusive_set_placeholder'),
              value: this.exclusiveSet(),
              oninput: (e) => this.exclusiveSet(e.target.value),
              maxlength: 50,
            }),
            m('p.helpText', app.translator.trans('ernestdefoe-social-groups.forum.edit_modal.exclusive_set_help')),
          ])
        : null,

      this.blogSection(group),

      // Image uploads
      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.image_label')),
        m('div.GroupModal-uploadRow', [
          m(ImageUploadButton, {
            type: 'image',
            groupId: group.id(),
            currentUrl: this.avatarUrl,
            label: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.image_label'),
            onUpload: (url) => {
              this.avatarUrl = url;
              group.pushData({ attributes: { imageUrl: url } });
              m.redraw();
            },
          }),
        ]),
      ]),

      m('div.Form-group', [
        m('label', app.translator.trans('ernestdefoe-social-groups.forum.create_modal.banner_label')),
        m(ImageUploadButton, {
          type: 'banner',
          groupId: group.id(),
          currentUrl: this.bannerUrl,
          label: app.translator.trans('ernestdefoe-social-groups.forum.create_modal.banner_label'),
          onUpload: (url) => {
            this.bannerUrl = url;
            group.pushData({ attributes: { bannerUrl: url } });
            m.redraw();
          },
        }),
      ]),

      // Submit / Delete
      m('div.Form-group.EditGroupModal-actions', [
        m(
          Button,
          {
            class: 'Button Button--primary',
            loading: this.submitting,
            onclick: () => this.submit(),
          },
          app.translator.trans('ernestdefoe-social-groups.forum.edit_modal.submit')
        ),
        m(
          Button,
          {
            class: 'Button Button--danger',
            loading: this.deleting,
            onclick: () => this.deleteGroup(),
          },
          app.translator.trans('ernestdefoe-social-groups.forum.group.delete')
        ),
      ]),

      // Handing the group to another member: its owner and forum admins only.
      group.attribute('isCreator') || app.session.user?.isAdmin()
        ? m(
            'div.EditGroupModal-owner',
            m(
              Button,
              {
                class: 'Button Button--link EditGroupModal-transfer',
                icon: 'fa-solid fa-crown',
                onclick: () => app.modal.show(TransferOwnershipModal, { group }),
              },
              app.translator.trans('ernestdefoe-social-groups.forum.transfer.open')
            )
          )
        : null,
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

    const { group } = this.attrs;
    const switched = this.kind() !== (group.attribute('kind') || 'group');
    if (switched && !confirm(extractText(tb('switch_confirm')))) return;

    this.submitting = true;

    group
      .save({
        name,
        description: this.description().trim() || null,
        color: this.color(),
        isPrivate: this.isPrivate(),
        membershipType: this.membershipType(),
        ...(group.canFeature() ? { exclusiveSet: this.exclusiveSet().trim() || null } : {}),
        kind: this.kind(),
        ...(this.kind() === 'blog'
          ? { tagline: this.tagline().trim() || null, publishMode: this.publishMode(), commentsDefault: this.commentsDefault() }
          : {}),
      })
      .then(() => {
        this.hide();
        if (switched) {
          m.route.set(
            app.route(this.kind() === 'blog' ? 'ernestdefoe-social-groups.blog' : 'ernestdefoe-social-groups.show', { slug: group.slug() })
          );
        }
      })
      .catch((err) => {
        this.submitting = false;
        app.alerts.show({ type: 'error' }, errorText(err, app.translator.trans('ernestdefoe-social-groups.forum.groups.generic_error')));
        m.redraw();
      });
  }

  /**
   * Group or blog, and a blog's own settings. Switching never deletes or
   * converts anything: the kind only decides what new content is.
   */
  blogSection(group) {
    const wasBlog = group.attribute('kind') === 'blog';
    if (!wasBlog && !(app.forum.attribute('socialGroupsBlogs') || app.session.user?.isAdmin())) return null;

    const radio = (stream, value, label, help) =>
      m('label.SGRadio', [
        m('input', { type: 'radio', checked: stream() === value, onchange: () => stream(value) }),
        m('span', [m('strong', label), help ? m('span.SGRadio-help', help) : null]),
      ]);

    return m('fieldset.Form-group.SGBlogSettings', [
      m('legend', tb('kind_label')),
      m('.SGBlogSettings-kinds', [radio(this.kind, 'group', tb('kind_group')), radio(this.kind, 'blog', tb('kind_blog'))]),
      this.kind() !== (group.attribute('kind') || 'group') ? m('p.helpText.SGBlogSettings-switch', tb('switch_note')) : null,
      this.kind() === 'blog'
        ? [
            m('label', { for: 'sg-edit-tagline' }, tb('tagline_label')),
            m('input.FormControl#sg-edit-tagline', {
              type: 'text',
              maxlength: 150,
              value: this.tagline(),
              oninput: (e) => this.tagline(e.target.value),
            }),
            m('p.SGBlogSettings-label', tb('publish_label')),
            radio(this.publishMode, 'editors', tb('publish_editors'), tb('publish_editors_help')),
            radio(this.publishMode, 'members', tb('publish_members'), tb('publish_members_help')),
            radio(this.publishMode, 'members_review', tb('publish_review'), tb('publish_review_help')),
            m('label.SGRadio', [
              m('input', { type: 'checkbox', checked: this.commentsDefault(), onchange: (e) => this.commentsDefault(e.target.checked) }),
              m('span', [m('strong', tb('comments_default')), m('span.SGRadio-help', tb('comments_default_help'))]),
            ]),
          ]
        : null,
    ]);
  }

  deleteGroup() {
    if (!confirm(app.translator.trans('ernestdefoe-social-groups.forum.group.delete_confirm'))) {
      return;
    }

    this.deleting = true;
    const { group } = this.attrs;

    group
      .delete()
      .then(() => {
        this.deleting = false;
        this.hide();
        if (this.attrs.onDeleted) {
          this.attrs.onDeleted();
        }
        m.route.set(app.route('ernestdefoe-social-groups.index'));
      })
      .catch(() => {
        this.deleting = false;
        m.redraw();
      });
  }
}
