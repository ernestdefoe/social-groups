import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import GroupTextEditor from './GroupTextEditor';
import { isBlank } from '../../utils/editorText';
import { errorText } from '../../utils/errors';

const t = (key) => app.translator.trans(`ernestdefoe-social-groups.forum.discussions.${key}`);

/**
 * Editing a post in place, in Flarum's own editor. Escape cancels.
 *
 *   m(EditForm, { prefix: 'SGThread', post, onDone })
 */
export default class EditForm extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.text = this.attrs.post.attribute('content') || '';
    this.composer = { editor: null };
    this.busy = false;
    this.error = null;
  }

  view() {
    const { prefix, post } = this.attrs;
    const disabled = this.busy || this.composer.uploading?.() || this.composer.locked || isBlank(this.text);

    return m(
      `.${prefix}-postEdit`,
      {
        onkeydown: (e) => {
          // A dropdown (mentions, emoji) closes first; only then the form.
          if (e.key === 'Escape' && !e.defaultPrevented && !document.querySelector('.MentionsDropdown:not(.hidden), .EmojiDropdown:not(.hidden)')) {
            e.preventDefault();
            this.attrs.onDone();
          }
        },
      },
      [
        this.error ? m('.Alert.Alert--error', { style: 'margin-bottom:8px;font-size:.85em' }, this.error) : null,
        m(GroupTextEditor, {
          composer: this.composer,
          groupId: post.attribute('groupId'),
          value: this.text,
          disabled: this.busy,
          onchange: (value) => (this.text = value),
          onsubmit: () => {
            if (!disabled) this.save();
          },
          onTextEditorBuilt: () => this.composer.editor?.focus(),
        }),
        m(`.${prefix}-editActions`, [
          m(
            'button.Button.Button--primary.Button--sm',
            { type: 'button', disabled, onclick: () => this.save() },
            this.busy ? m('i.fa-solid.fa-spinner.fa-spin') : t('save_edit')
          ),
          m('button.Button.Button--sm', { type: 'button', disabled: this.busy, onclick: () => this.attrs.onDone() }, t('cancel_edit')),
        ]),
      ]
    );
  }

  save() {
    this.busy = true;
    this.error = null;

    this.attrs.post
      .save({ content: this.text.trim() })
      .then(() => this.attrs.onDone())
      .catch((err) => {
        this.busy = false;
        this.error = errorText(err, t('edit_failed'));
      })
      .finally(() => m.redraw());
  }
}
