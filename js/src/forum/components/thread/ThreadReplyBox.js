import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Avatar from '../common/Avatar';
import GroupTextEditor from '../common/GroupTextEditor';
import { isBlank } from '../../utils/editorText';
import { scheduleLinkPreview, clearLinkPreview, viewComposerLinkPreview } from '../../utils/linkPreview';
import { errorText } from '../../utils/errors';

const t = (key) => app.translator.trans(`ernestdefoe-social-groups.forum.discussions.${key}`);

/**
 * The reply box at the foot of a thread: Flarum's own editor (pictures and
 * files through FoF Upload) and a link card.
 *
 *   m(ThreadReplyBox, { groupId, send: (attributes) => Promise, onTyping })
 */
export default class ThreadReplyBox extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.busy = false;
    this.error = null;
    this.clear();
  }

  onremove() {
    clearTimeout(this._previewTimer);
  }

  /** Core's editor reads its value once: a fresh one after each reply. */
  clear() {
    this.text = '';
    this.composer = { editor: null };
    this.editorKey = (this.editorKey || 0) + 1;
    clearLinkPreview(this);
  }

  setText(value) {
    this.text = value;
    scheduleLinkPreview(this, value);
  }

  view() {
    const disabled = this.busy || this.composer.uploading?.() || this.composer.locked || isBlank(this.text);

    return m('.SGThread-replyBox', [
      m('.SGThread-replyBoxAvatar', Avatar(app.session.user, 'SGThread-replyBoxInitial')),
      m('.SGThread-replyBoxRight', [
        this.error ? m('.Alert.Alert--error', this.error) : null,
        // Keyed on its own: core's editor is rebuilt empty after each reply.
        [
          m(GroupTextEditor, {
            key: this.editorKey,
            composer: this.composer,
            groupId: this.attrs.groupId,
            value: this.text,
            placeholder: t('reply_placeholder'),
            disabled: this.busy,
            onchange: (value) => {
              this.setText(value);
              if (!isBlank(value)) this.attrs.onTyping(true);
            },
            onsubmit: () => {
              if (!disabled) this.submit();
            },
            onblur: () => this.attrs.onTyping(false),
          }),
        ],
        viewComposerLinkPreview(this),
        m('.SGThread-replyFooter', [
          m(
            'button.SGThread-postBtn',
            { type: 'button', disabled, onclick: () => this.submit() },
            this.busy ? m('i.fa-solid.fa-spinner.fa-spin') : t('reply_button')
          ),
        ]),
      ]),
    ]);
  }

  submit() {
    this.busy = true;
    this.error = null;

    this.attrs
      .send({ content: this.text.trim(), linkPreview: this.linkPreview || null })
      .then(() => this.clear())
      .catch((err) => (this.error = errorText(err, app.translator.trans('ernestdefoe-social-groups.forum.groups.generic_error'))))
      .finally(() => {
        this.busy = false;
        m.redraw();
      });
  }
}
