import app from 'flarum/forum/app';
import TextEditor from 'flarum/common/components/TextEditor';
import Button from 'flarum/common/components/Button';
import Tooltip from 'flarum/common/components/Tooltip';
import { registerMentionScope } from '../../utils/mentionScope';

/**
 * Flarum's own editor, in a group's composers: the toolbar Markdown, emoji,
 * mentions and FoF Upload bring, or Scribe in its place, without the dock.
 *
 *   m(GroupTextEditor, { composer, groupId, value, placeholder, submitLabel?, onchange, onsubmit, onblur? })
 *
 * `composer` is a plain object standing in for core's ComposerState: the
 * editor puts its driver on `composer.editor` (where every extension's button
 * looks for it), and `composer.uploading()` / `composer.locked` tell the page
 * when saving would lose something.
 *
 * 🚨 An allow-list, not a deny-list. Other extensions add buttons to every
 * TextEditor, and many of them belong to a discussion (polls, predictions,
 * "post as"…) or insert through `app.composer`, which is not this editor. A
 * button only shows here once we know it works in a group post; an extension
 * we have never seen can't put a dead button in.
 */
const TOOLBAR = ['markdown', 'mention', 'emoji'];
const CONTROLS = ['submit', 'fof-upload', 'fof-upload-media'];

/** What Scribe stores: the source starts with an HTML element. */
const EDITOR_HTML = /^\s*<(p|h[1-6]|ul|ol|li|blockquote|pre|div|figure|table|img|hr|br)[\s>/]/i;

function keep(items: any, allowed: string[]) {
  for (const key of Object.keys(items.toObject())) if (!allowed.includes(key)) items.remove(key);
  return items;
}

export default class GroupTextEditor extends TextEditor {
  private unscope: (() => void) | null = null;
  private locked = false;

  oninit(vnode: any) {
    super.oninit(vnode);

    /*
     * 🚨 Written with Scribe, opened without it. Scribe stores HTML; without
     * Scribe the formatter reads it as text, so saving it from a plain editor
     * would turn every heading and bold into visible tags. It still displays
     * as it was (the stored copy), so it is kept, and editing it waits for
     * Scribe to be switched back on.
     */
    this.locked = !('ernestdefoe-scribe' in (window as any).flarum.extensions) && EDITOR_HTML.test(this.attrs.value || '');
    this.attrs.composer.locked = this.locked;
    this.attrs.composer.uploading = () => !!(this as any).uploader?.uploading;
  }

  view(vnode: any) {
    if (this.locked) return m('.SGEditor-locked.Alert', app.translator.trans('ernestdefoe-social-groups.forum.editor.scribe_off'));
    const root: any = super.view(vnode);
    root.attrs.className = `${root.attrs.className || ''} SGTextEditor`.trim();
    return root;
  }

  oncreate(vnode: any) {
    // The page drew its save button before this said "locked": draw it again.
    if (this.locked) return void m.redraw();
    super.oncreate(vnode);

    const group = app.store.getById<any>('social-groups', String(this.attrs.groupId));
    // An unknown group counts as private: never offer the whole forum by mistake.
    if (this.attrs.groupId && (!group || group.isPrivate())) this.unscope = registerMentionScope(this.element, String(this.attrs.groupId));

    if (this.attrs.onblur) {
      this.element.addEventListener('focusout', (e: FocusEvent) => {
        if (!this.element.contains(e.relatedTarget as Node | null)) this.attrs.onblur();
      });
    }
  }

  onupdate(vnode: any) {
    if (!this.locked) super.onupdate(vnode);
  }

  onremove(vnode: any) {
    this.unscope?.();
    if (!this.locked) super.onremove?.(vnode);
  }

  /**
   * 🚨 Redraw on every change. Scribe reports changes from ProseMirror, not
   * from a Mithril event, so nothing else redraws the page: a Post button
   * that depends on the text stayed disabled after typing.
   */
  oninput(value: string) {
    super.oninput(value);
    m.redraw();
  }

  toolbarItems() {
    return keep(super.toolbarItems(), TOOLBAR);
  }

  controlItems() {
    const items = keep(super.controlItems(), CONTROLS);
    if (!this.attrs.submitLabel) items.remove('submit');

    // FoF Upload's library inserts into the dock's editor: open it on ours.
    if (items.has('fof-upload-media')) {
      const Modal = (window as any).flarum.reg.get('fof-upload', 'forum/components/FileManagerModal');
      if (Modal) items.setContent('fof-upload-media', this.mediaButton(Modal));
      else items.remove('fof-upload-media');
    }

    return items;
  }

  /** FoF Upload's drop target is a `.Composer`; ours is the editor itself. */
  fofUploadDragAndDropTarget() {
    return this.element;
  }

  private mediaButton(Modal: any) {
    return m(
      Tooltip,
      { text: app.translator.trans('fof-upload.forum.buttons.media') },
      m(Button, {
        className: 'Button fof-upload-button Button--icon',
        icon: 'fas fa-photo-video',
        onclick: (e: Event) => {
          e.preventDefault();
          app.modal.show(Modal, {
            uploader: (this as any).uploader,
            onSelect: (ids: string[]) => {
              const editor = this.attrs.composer.editor;
              ids
                .map((id) => app.store.getById<any>('files', id) || app.store.getById<any>('shared-files', id))
                .filter((file) => file && typeof file.bbcode === 'function')
                .forEach((file) => editor?.insertAtCursor(file.bbcode() + '\n', false));
            },
          });
        },
      })
    );
  }
}
