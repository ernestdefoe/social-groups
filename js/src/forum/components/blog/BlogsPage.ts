import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Link from 'flarum/common/components/Link';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import { blogUrl, tb } from './urls';

/** The blogs directory (/blogs): every blog the visitor can see, most followed first. */
export default class BlogsPage extends Page {
  blogs: any[] | null = null;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    app.setTitle(extractText(tb('title')));
    app.store
      .find<any[]>('social-groups', { groupKind: 'blog', page: { limit: 60 } })
      .then((blogs: any) => (this.blogs = blogs))
      .catch(() => (this.blogs = []))
      .finally(() => m.redraw());
  }

  view() {
    const canStart = app.session.user && app.data.canCreateSocialGroup && (app.forum.attribute('socialGroupsBlogs') || app.session.user.isAdmin());

    return m('.SGBlogsPage', [
      m('.container', [
        m('header.SGBlogsPage-header', [
          m('h1', tb('title')),
          canStart
            ? m(
                Button,
                {
                  className: 'Button Button--primary',
                  icon: 'fa-solid fa-feather',
                  onclick: () => import('../CreateGroupModal').then((mod) => app.modal.show(mod.default, { kind: 'blog' })),
                },
                tb('start_blog')
              )
            : null,
        ]),
        this.blogs === null
          ? m(LoadingIndicator, { display: 'block' })
          : this.blogs.length === 0
            ? m('p.SGBlogEmpty', tb('no_blogs'))
            : m(
                '.SGBlogsGrid',
                this.blogs.map((blog: any) =>
                  m(Link, { key: blog.id(), className: 'SGBlogTile', href: blogUrl(blog.slug()) }, [
                    m(
                      '.SGBlogTile-banner',
                      { style: { '--sg-group-color': blog.color() || 'var(--primary-color)' } },
                      blog.bannerUrl() ? m('img', { src: blog.bannerUrl(), alt: '', loading: 'lazy' }) : null
                    ),
                    m('.SGBlogTile-body', [
                      m('strong.SGBlogTile-name', blog.name()),
                      blog.attribute('tagline') ? m('span.SGBlogTile-tagline', blog.attribute('tagline')) : null,
                      m('span.SGBlogTile-meta', [
                        tb('article_count', { count: blog.attribute('articleCount') || 0 }),
                        ' · ',
                        tb('follower_count', { count: blog.attribute('memberCount') || 0 }),
                        blog.isPrivate() ? [' · ', m('i.fa-solid.fa-lock', { 'aria-label': extractText(tb('private')) })] : null,
                      ]),
                    ]),
                  ])
                )
              ),
      ]),
    ]);
  }
}
