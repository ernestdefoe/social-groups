import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Link from 'flarum/common/components/Link';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import { MarkdownToolbar } from '../../utils/markdownToolbar';
import { handleFiles, pastedImages, removeUpload, revokeAll, viewUploadChips } from '../../utils/uploads';
import { apiUpload } from '../../utils/http';
import { errorText } from '../../utils/errors';
import type SocialGroupArticle from '../../models/SocialGroupArticle';
import { articleUrl, blogUrl, editorUrl, tb } from './urls';

type Mode = 'draft' | 'scheduled' | 'published';

const AUTOSAVE_MS = 30000;

/**
 * Writing or editing an article (/blogs/:slug/:article/edit, "new" for a new
 * one). A new article is saved as a draft the first time; drafts save
 * themselves every 30 seconds while something changed. Where editors
 * approve, "Publish" by a follower submits the article instead.
 */
export default class ArticleEditorPage extends Page {
  group: any = null;
  article: SocialGroupArticle | null = null;
  failed: string | null = null;
  saving = false;
  dirty = false;
  timer: number | undefined;

  title = '';
  summary = '';
  content = '';
  slug = '';
  mode: Mode = 'draft';
  publishAt = '';
  commentsEnabled = true;
  seoTitle = '';
  seoDescription = '';
  coverUrl: string | null = null;
  coverFocus = '50,50';
  pendingCover: File | null = null;
  uploads: any[] = [];
  loadedFor = '';

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    this.bodyClass = 'App--sgEditor';
    this.load();
    this.timer = window.setInterval(() => this.autosave(), AUTOSAVE_MS);
  }

  onremove(vnode: Mithril.VnodeDOM) {
    super.onremove(vnode);
    window.clearInterval(this.timer);
    revokeAll(this.uploads);
  }

  onupdate() {
    if (this.loadedFor !== `${this.attrs.slug}/${this.attrs.article}`) this.load();
  }

  load() {
    this.loadedFor = `${this.attrs.slug}/${this.attrs.article}`;
    this.failed = null;

    app.store
      .find<any>('social-groups', this.attrs.slug, {}, { errorHandler: () => {} })
      .then((group: any) => {
        this.group = group;
        if (this.attrs.article === 'new') {
          this.commentsEnabled = group.attribute('commentsDefault') !== false;
          return null;
        }

        return app.store
          .find<SocialGroupArticle[]>('social-group-articles', { groupId: group.id(), articleSlug: this.attrs.article }, { errorHandler: () => {} })
          .then((list: any) => (list[0] ? app.store.find<SocialGroupArticle>('social-group-articles', list[0].id()) : Promise.reject()));
      })
      .then((article: SocialGroupArticle | null) => {
        if (article) this.fill(article);
        app.setTitle(extractText(tb(article ? 'edit_title' : 'write')));
        if (article && !article.attribute('canEdit')) this.failed = extractText(tb('cannot_edit'));
      })
      .catch(() => (this.failed = extractText(tb('not_found'))))
      .finally(() => m.redraw());
  }

  fill(article: SocialGroupArticle) {
    this.article = article;
    this.title = article.title();
    this.summary = article.attribute<string>('summary') || '';
    this.content = article.attribute<string>('content') || '';
    this.slug = article.slug();
    const status = article.status();
    this.mode = status === 'scheduled' ? 'scheduled' : status === 'published' ? 'published' : 'draft';
    this.publishAt = this.toLocalInput(article.attribute<string>('publishAt'));
    this.commentsEnabled = article.attribute('commentsEnabled') !== false;
    this.seoTitle = article.attribute<string>('seoTitle') || '';
    this.seoDescription = article.attribute<string>('seoDescription') || '';
    this.coverUrl = article.attribute<string | null>('coverUrl');
    this.coverFocus = article.attribute<string>('coverFocus') || '50,50';
    this.dirty = false;
  }

  toLocalInput(iso: string | null): string {
    if (!iso) return '';
    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  }

  change<K extends keyof this>(key: K, value: this[K]) {
    this[key] = value;
    this.dirty = true;
  }

  canPublish(): boolean {
    return this.article
      ? !!this.article.attribute('canPublish')
      : !!this.group?.attribute('canManage') || this.group?.attribute('publishMode') === 'members';
  }

  /** Drafts only, and only once there is a title: an untitled draft is never sent. */
  autosave() {
    if (!this.dirty || this.saving || this.mode !== 'draft' || !this.title.trim() || this.uploads.some((u) => u.uploading)) return;
    this.save(true);
  }

  save(quiet = false) {
    if (!this.title.trim()) {
      app.alerts.show({ type: 'error' }, tb('title_required'));
      return;
    }
    if (this.mode === 'scheduled' && !this.publishAt) {
      app.alerts.show({ type: 'error' }, tb('schedule_needs_time'));
      return;
    }

    this.saving = true;
    const attributes: Record<string, unknown> = {
      title: this.title.trim(),
      summary: this.summary.trim() || null,
      content: this.content,
      status: this.mode,
      publishAt: this.mode === 'scheduled' ? new Date(this.publishAt).toISOString() : null,
      commentsEnabled: this.commentsEnabled,
      seoTitle: this.seoTitle.trim() || null,
      seoDescription: this.seoDescription.trim() || null,
      coverFocus: this.coverFocus,
      ...(this.article && this.slug.trim() && this.slug !== this.article.slug() ? { slug: this.slug.trim() } : {}),
    };
    const record = this.article || app.store.createRecord<SocialGroupArticle>('social-group-articles');
    if (!this.article) attributes.groupId = Number(this.group.id());

    record
      .save(attributes)
      .then((article: SocialGroupArticle) => (this.pendingCover ? this.uploadCover(article, this.pendingCover).then(() => article) : article))
      .then((article: SocialGroupArticle) => {
        const created = !this.article;
        this.fill(article);
        if (!quiet) app.alerts.show({ type: 'success' }, tb(`saved_${article.status()}`));
        if (created || this.attrs.article !== article.slug()) {
          this.loadedFor = `${this.attrs.slug}/${article.slug()}`;
          m.route.set(editorUrl(this.attrs.slug, article.slug()), {}, { replace: true });
        }
      })
      .catch((err: any) =>
        app.alerts.show({ type: 'error' }, errorText(err, extractText(app.translator.trans('ernestdefoe-social-groups.forum.groups.generic_error'))))
      )
      .finally(() => {
        this.saving = false;
        m.redraw();
      });
  }

  pickCover(file: File) {
    if (this.article) {
      this.uploadCover(this.article, file).then(() => m.redraw());
    } else {
      this.pendingCover = file;
      this.coverUrl = URL.createObjectURL(file);
    }
  }

  uploadCover(article: SocialGroupArticle, file: File): Promise<void> {
    const form = new FormData();
    form.append('file', file);

    return apiUpload(`/social-group-articles/${article.id()}/cover`, form)
      .then((payload: any) => {
        app.store.pushPayload(payload);
        this.coverUrl = article.attribute<string | null>('coverUrl');
        this.pendingCover = null;
      })
      .catch((err: any) => app.alerts.show({ type: 'error' }, errorText(err, extractText(tb('cover_failed')))));
  }

  setFocus(e: MouseEvent) {
    const box = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const x = Math.round(((e.clientX - box.left) / box.width) * 100);
    const y = Math.round(((e.clientY - box.top) / box.height) * 100);
    this.change('coverFocus', `${Math.min(100, Math.max(0, x))},${Math.min(100, Math.max(0, y))}`);
  }

  remove() {
    if (!this.article || !confirm(extractText(tb('delete_confirm')))) return;
    const slug = this.attrs.slug;
    this.article.delete().then(() => m.route.set(blogUrl(slug)));
  }

  view() {
    if (this.failed) return m('.SGEditor', m('.container', m('p.SGBlogEmpty', this.failed)));
    if (!this.group) return m('.SGEditor', m(LoadingIndicator, { display: 'block' }));

    const focus = this.coverFocus.split(',');
    const status = this.article?.status();

    return m('.SGEditor', [
      m('header.SGEditor-bar', [
        m(
          Link,
          { className: 'Button Button--icon Button--link', href: blogUrl(this.attrs.slug), 'aria-label': extractText(tb('back_to_blog')) },
          m('i.fa-solid.fa-arrow-left')
        ),
        m('.SGEditor-barTitle', [
          m('strong', this.group.name()),
          m('span', status ? tb(`status_${status}`) : tb('status_new')),
          this.dirty ? m('span.SGEditor-unsaved', tb('unsaved')) : null,
        ]),
        this.article && status === 'published'
          ? m(Link, { className: 'Button', href: articleUrl(this.attrs.slug, this.article.slug()) }, tb('view_article'))
          : null,
        m(Button, { className: 'Button Button--primary', loading: this.saving, onclick: () => this.save() }, this.mainLabel()),
      ]),
      m('.SGEditor-layout', [
        m('main.SGEditor-main', [
          m('.SGEditor-cover', { className: this.coverUrl ? '' : 'is-empty' }, [
            this.coverUrl
              ? m(
                  'button.SGEditor-coverImage',
                  { type: 'button', 'aria-label': extractText(tb('cover_focus')), onclick: (e: MouseEvent) => this.setFocus(e) },
                  [
                    m('img', { src: this.coverUrl, alt: '', style: { objectPosition: `${focus[0]}% ${focus[1]}%` } }),
                    m('span.SGEditor-focus', { style: { left: `${focus[0]}%`, top: `${focus[1]}%` }, 'aria-hidden': 'true' }),
                  ]
                )
              : null,
            m('label.Button.SGEditor-coverPick', [
              m('input', {
                type: 'file',
                accept: 'image/jpeg,image/png,image/gif,image/webp',
                onchange: (e: any) => e.target.files[0] && this.pickCover(e.target.files[0]),
              }),
              m('i.fa-regular.fa-image', { 'aria-hidden': 'true' }),
              ' ',
              tb(this.coverUrl ? 'cover_change' : 'cover_add'),
            ]),
            this.coverUrl ? m('span.SGEditor-coverHint', tb('cover_focus')) : null,
          ]),
          m('label.SGEditor-titleLabel', [
            m('span.visually-hidden', tb('title_label')),
            m('input.SGEditor-title', {
              type: 'text',
              maxlength: 200,
              placeholder: extractText(tb('title_placeholder')),
              value: this.title,
              oninput: (e: any) => this.change('title', e.target.value),
            }),
          ]),
          m('label.SGEditor-field', [
            m('span', tb('summary_label')),
            m('textarea.FormControl', { rows: 2, maxlength: 300, value: this.summary, oninput: (e: any) => this.change('summary', e.target.value) }),
          ]),
          m('.SGMd-field.SGEditor-body', [
            MarkdownToolbar({ onChange: (next: string) => this.change('content', next), disabled: this.saving }),
            m('textarea.FormControl', {
              'aria-label': extractText(tb('body_label')),
              rows: 18,
              value: this.content,
              oninput: (e: any) => this.change('content', e.target.value),
              onpaste: (e: ClipboardEvent) => {
                const images = pastedImages(e);
                if (images.length && 'fof-upload' in flarum.extensions) {
                  e.preventDefault();
                  handleFiles(this, images, 'uploads', 'content');
                  this.dirty = true;
                }
              },
            }),
            viewUploadChips(this.uploads, (id: string) => removeUpload(this, id, 'uploads', 'content')),
          ]),
        ]),
        this.panel(),
      ]),
    ]);
  }

  mainLabel() {
    if (this.mode === 'draft') return tb('save_draft');
    if (!this.canPublish()) return tb('submit');
    if (this.mode === 'scheduled') return tb('schedule');

    return this.article?.status() === 'pending' ? tb('approve') : tb('publish');
  }

  panel(): Mithril.Children {
    const modes: Mode[] = ['draft', 'scheduled', 'published'];
    const slugBase = `/blogs/${this.attrs.slug}/`;
    const previewTitle = this.seoTitle.trim() || this.title.trim() || extractText(tb('title_placeholder'));
    const previewText = this.seoDescription.trim() || this.summary.trim();

    return m('aside.SGEditor-panel', [
      m('h2', tb('publishing')),
      m(
        '.SGEditor-modes[role=radiogroup]',
        { 'aria-label': extractText(tb('publishing')) },
        modes.map((mode) =>
          m(
            'button[role=radio]',
            {
              type: 'button',
              'aria-checked': this.mode === mode ? 'true' : 'false',
              className: this.mode === mode ? 'is-active' : '',
              onclick: () => this.change('mode', mode),
            },
            tb(`mode_${mode}`)
          )
        )
      ),
      this.mode === 'scheduled'
        ? m('label.SGEditor-field', [
            m('span', tb('publish_at')),
            m('input.FormControl', { type: 'datetime-local', value: this.publishAt, oninput: (e: any) => this.change('publishAt', e.target.value) }),
          ])
        : null,
      m('p.SGEditor-help', tb(this.canPublish() ? `mode_${this.mode}_help` : 'review_help')),
      this.article
        ? m('label.SGEditor-field', [
            m('span', tb('address_label')),
            m('.SGEditor-slug', [
              m('span', slugBase),
              m('input', { type: 'text', value: this.slug, oninput: (e: any) => this.change('slug', e.target.value) }),
            ]),
          ])
        : null,
      m('label.SGEditor-check', [
        m('input', { type: 'checkbox', checked: this.commentsEnabled, onchange: (e: any) => this.change('commentsEnabled', e.target.checked) }),
        tb('allow_comments'),
      ]),
      m('details.SGEditor-seo', { open: !!(this.seoTitle || this.seoDescription) }, [
        m('summary', tb('seo')),
        m('label.SGEditor-field', [
          m('span', tb('seo_title')),
          m('input.FormControl', {
            type: 'text',
            maxlength: 120,
            value: this.seoTitle,
            oninput: (e: any) => this.change('seoTitle', e.target.value),
          }),
        ]),
        m('label.SGEditor-field', [
          m('span', tb('seo_description')),
          m('textarea.FormControl', {
            rows: 3,
            maxlength: 300,
            value: this.seoDescription,
            oninput: (e: any) => this.change('seoDescription', e.target.value),
          }),
        ]),
        m('.SGEditor-serp', { 'aria-label': extractText(tb('seo_preview')) }, [
          m('span.SGEditor-serpUrl', `${location.host}${slugBase}${this.slug || '…'}`),
          m('span.SGEditor-serpTitle', previewTitle),
          previewText ? m('span.SGEditor-serpText', previewText) : null,
        ]),
      ]),
      this.article?.attribute('canDelete')
        ? m(Button, { className: 'Button Button--danger SGEditor-delete', onclick: () => this.remove() }, tb('delete'))
        : null,
    ]);
  }
}
