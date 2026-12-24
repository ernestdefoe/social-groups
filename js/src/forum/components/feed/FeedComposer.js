import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Avatar from '../common/Avatar';
import { PollComposer } from './PollComposer';
import GroupTextEditor from '../common/GroupTextEditor';
import { isBlank } from '../../utils/editorText';
import { scheduleLinkPreview, clearLinkPreview, viewComposerLinkPreview } from '../../utils/linkPreview';
import { errorText } from '../../utils/errors';

const t = (key) => app.translator.trans(`ernestdefoe-social-groups.forum.discussions.${key}`);

/**
 * Starting a thread at the top of the feed: Flarum's own editor (pictures and
 * files through FoF Upload), a heading, a link card and an optional poll. It
 * opens on the first click; the new thread goes to `onPosted`.
 *
 *   m(FeedComposer, { groupId, onPosted })
 */
export default class FeedComposer extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.reset();
  }

  onremove() {
    clearTimeout(this._previewTimer);
  }

  reset() {
    this.text = '';
    this.heading = '';
    this.open = false;
    this.busy = false;
    this.error = null;
    this.poll = null;
    // Core's editor reads its value once: a fresh one for the next post.
    this.composer = { editor: null };
    this.editorKey = (this.editorKey || 0) + 1;
    clearLinkPreview(this);
  }

  setText(value) {
    this.text = value;
    scheduleLinkPreview(this, value);
  }

  view() {
    return m('.SGFeed-composer', [
      m('.SGFeed-composerAvatar', Avatar(app.session.user, 'SGFeed-composerInitial')),
      m('.SGFeed-composerRight', [
        this.error ? m('.Alert.Alert--error', { style: 'margin-bottom:8px' }, this.error) : null,
        this.open
          ? [
              m('input.SGFeed-composerHeading', {
                key: 'heading',
                type: 'text',
                maxlength: 255,
                placeholder: t('heading_placeholder'),
                'aria-label': t('heading_placeholder'),
                value: this.heading,
                disabled: this.busy,
                oninput: (e) => (this.heading = e.target.value),
              }),
              m(GroupTextEditor, {
                key: this.editorKey,
                composer: this.composer,
                groupId: this.attrs.groupId,
                value: this.text,
                placeholder: t('feed_placeholder'),
                disabled: this.busy,
                onchange: (value) => this.setText(value),
                onsubmit: () => {
                  if (!this.disabled()) this.submit();
                },
                onTextEditorBuilt: () => this.composer.editor?.focus(),
              }),
            ]
          : m('button.SGFeed-composerPrompt', { type: 'button', onclick: () => (this.open = true) }, t('feed_placeholder')),
        this.open ? viewComposerLinkPreview(this) : null,
        this.poll ? PollComposer({ poll: this.poll, onChange: () => m.redraw() }) : null,
        this.open ? this.actions() : null,
      ]),
    ]);
  }

  /** Nothing to post yet, a picture still uploading, or text Scribe has to open. */
  disabled() {
    return this.busy || this.composer.uploading?.() || this.composer.locked || (isBlank(this.text) && !this.poll);
  }

  actions() {
    const disabled = this.disabled();

    return m('.SGFeed-composerActions', [
      m(
        'button.SGFeed-pollToggle',
        {
          type: 'button',
          className: this.poll ? 'is-active' : '',
          title: t(this.poll ? 'poll_remove' : 'poll_add'),
          onclick: () => (this.poll = this.poll ? null : { question: '', options: ['', ''], isMultiSelect: false }),
        },
        m('i.fa-solid.fa-square-poll-vertical')
      ),
      m('button.SGFeed-cancelBtn', { type: 'button', onclick: () => this.reset() }, t('cancel_edit')),
      m(
        'button.SGFeed-postBtn',
        { type: 'button', disabled, onclick: () => this.submit() },
        this.busy ? m('i.fa-solid.fa-spinner.fa-spin') : t('reply_button')
      ),
    ]);
  }

  /** A poll counts only with a question and at least two options. */
  pollData() {
    const options = this.poll?.options.map((o) => o.trim()).filter(Boolean) || [];

    return this.poll?.question.trim() && options.length >= 2
      ? { question: this.poll.question.trim(), options, isMultiSelect: this.poll.isMultiSelect }
      : null;
  }

  submit() {
    this.busy = true;
    this.error = null;

    app.store
      .createRecord('social-group-discussions')
      .save({
        groupId: Number(this.attrs.groupId),
        title: this.heading.trim() || undefined,
        content: this.text.trim(),
        linkPreview: this.linkPreview || null,
        poll: this.pollData(),
      })
      .then((discussion) => {
        this.reset();
        this.attrs.onPosted(discussion);
      })
      .catch((err) => {
        this.busy = false;
        this.error = errorText(err, app.translator.trans('ernestdefoe-social-groups.forum.groups.generic_error'));
      })
      .finally(() => m.redraw());
  }
}
