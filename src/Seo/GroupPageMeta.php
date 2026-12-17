<?php

namespace ErnestDefoe\SocialGroups\Seo;

use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Support\GroupAssetUrl;
use Flarum\Http\RequestUtil;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use WeakMap;

/**
 * The title, description and indexing of the three group pages, built once
 * per request and shared by our own page content and the fof/seo driver.
 *
 * 🚨 A group the visitor cannot see (private, login-restricted forum, or no
 * such group) is described exactly like a missing one: a generic title, no
 * description, noindex. Nothing in <head> tells a private group from a typo.
 */
class GroupPageMeta
{
    public const INDEX = 'ernestdefoe-social-groups.index';
    public const SHOW = 'ernestdefoe-social-groups.show';
    public const DISCUSSION = 'ernestdefoe-social-groups.discussion';
    public const BLOGS = 'ernestdefoe-social-groups.blogs';
    public const BLOG = 'ernestdefoe-social-groups.blog';
    public const ARTICLE = 'ernestdefoe-social-groups.article';
    public const ARTICLE_EDIT = 'ernestdefoe-social-groups.article.edit';

    /** Every page this class describes, for the SEO extensions' drivers. */
    public const ROUTES = [self::INDEX, self::SHOW, self::DISCUSSION, self::BLOGS, self::BLOG, self::ARTICLE, self::ARTICLE_EDIT];

    public const DESCRIPTION_LENGTH = 160;

    /** Threads listed for crawlers on a group page. */
    public const LINKS = 20;

    /** @var WeakMap<ServerRequestInterface, ?PageMeta> */
    private WeakMap $built;

    public function __construct(
        protected GroupAccess $access,
        protected GroupAssetUrl $assets,
        protected TranslatorInterface $translator,
    ) {
        $this->built = new WeakMap();
    }

    public function for(ServerRequestInterface $request): ?PageMeta
    {
        if (! $this->built->offsetExists($request)) {
            $this->built[$request] = $this->build($request);
        }

        return $this->built[$request];
    }

    private function build(ServerRequestInterface $request): ?PageMeta
    {
        $route = (string) $request->getAttribute('routeName');
        $params = (array) $request->getAttribute('routeParameters', []);
        $actor = RequestUtil::getActor($request);

        return match ($route) {
            self::INDEX => $this->index($actor),
            self::SHOW => $this->group($actor, (string) ($params['slug'] ?? '')),
            self::DISCUSSION => $this->thread($actor, (string) ($params['slug'] ?? ''), (string) ($params['discussionId'] ?? '')),
            self::BLOGS => $this->blogs($actor),
            self::BLOG => $this->group($actor, (string) ($params['slug'] ?? '')),
            self::ARTICLE => $this->article($actor, (string) ($params['slug'] ?? ''), (string) ($params['article'] ?? '')),
            self::ARTICLE_EDIT => $this->hidden((string) ($params['slug'] ?? '')),
            default => null,
        };
    }

    private function index(User $actor): PageMeta
    {
        $title = $this->trans('forum.groups.title');

        return new PageMeta(
            title: $title,
            description: $this->trans('forum.seo.index_description'),
            path: '/groups',
            indexable: $actor->hasPermission('viewForum'),
            heading: $title,
            breadcrumb: [[$title, null]],
        );
    }

    private function group(User $actor, string $slug): PageMeta
    {
        $group = $this->visibleGroup($actor, $slug);
        if ($group === null) {
            return $this->hidden($slug);
        }

        $links = [];
        if (! $group->is_private && $group->isBlog()) {
            foreach ($this->liveArticles($group)->limit(self::LINKS)->get() as $article) {
                $links[] = [(string) $article->discussion?->title, $this->articlePath($group, $article)];
            }
        } elseif (! $group->is_private) {
            $threads = SocialGroupDiscussion::query()
                ->where('group_id', $group->id)
                ->where(fn ($q) => $q->whereNull('is_gallery')->orWhere('is_gallery', false))
                ->orderByDesc('is_pinned')
                ->orderByDesc('last_posted_at')
                ->limit(self::LINKS)
                ->toBase()
                ->get(['id', 'title']);

            foreach ($threads as $thread) {
                $links[] = [(string) $thread->title, $this->threadPath($group, (int) $thread->id)];
            }
        }

        return new PageMeta(
            title: $group->name,
            description: $this->excerpt((string) $group->description) ?: $this->trans('forum.seo.group_description', ['name' => $group->name]),
            path: ($group->isBlog() ? '/blogs/' : '/groups/').$group->slug,
            indexable: ! $group->is_private,
            image: $this->assets->resolve($group->banner_url ?: $group->image_url) ?: null,
            heading: $group->name,
            body: trim($group->tagline."\n\n".$group->description) ?: null,
            breadcrumb: $group->isBlog()
                ? [[$this->trans('forum.blogs.title'), '/blogs'], [$group->name, null]]
                : [[$this->trans('forum.groups.title'), '/groups'], [$group->name, null]],
            schema: $group->isBlog() ? 'Blog' : null,
            links: $links,
        );
    }

    private function thread(User $actor, string $slug, string $id): PageMeta
    {
        $group = $this->visibleGroup($actor, $slug);
        $thread = $group !== null && ctype_digit($id)
            ? SocialGroupDiscussion::query()->where('group_id', $group->id)->find((int) $id)
            : null;

        if ($group === null || $thread === null) {
            return $this->hidden($slug, $id);
        }

        $first = SocialGroupPost::query()
            ->where('discussion_id', $thread->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->toBase()
            ->first(['content']);
        $content = (string) ($first->content ?? '');

        /* An article's thread is the article: describe and point to that page. */
        $article = SocialGroupArticle::query()->where('discussion_id', $thread->id)->first();
        if ($article !== null) {
            return $this->describeArticle($group, $article, $thread, $content);
        }

        return new PageMeta(
            title: $thread->title.' - '.$group->name,
            description: $this->excerpt($content) ?: $this->excerpt($thread->title),
            path: $this->threadPath($group, (int) $thread->id),
            indexable: ! $group->is_private,
            type: 'article',
            image: $this->assets->resolve($group->banner_url ?: $group->image_url) ?: null,
            heading: $thread->title,
            body: $content !== '' ? $content : null,
            breadcrumb: [[$this->trans('forum.groups.title'), '/groups'], [$group->name, '/groups/'.$group->slug], [$thread->title, null]],
            publishedAt: $thread->created_at?->toIso8601String(),
            updatedAt: $thread->last_posted_at?->toIso8601String(),
        );
    }

    private function blogs(User $actor): PageMeta
    {
        $title = $this->trans('forum.blogs.title');
        $links = [];
        if ($actor->hasPermission('viewForum')) {
            $blogs = SocialGroup::query()->where('kind', 'blog')->where('is_private', false)
                ->orderByDesc('member_count')->limit(self::LINKS)->toBase()->get(['name', 'slug']);
            foreach ($blogs as $blog) {
                $links[] = [(string) $blog->name, '/blogs/'.$blog->slug];
            }
        }

        return new PageMeta(
            title: $title,
            description: $this->trans('forum.seo.blogs_description'),
            path: '/blogs',
            indexable: $actor->hasPermission('viewForum'),
            heading: $title,
            breadcrumb: [[$title, null]],
            links: $links,
        );
    }

    /**
     * 🚨 Only a live article is described; one that is not (a draft, a
     * submission, a scheduled one not yet due, one taken down) looks like a
     * missing page to everyone, its author and editors included, since
     * crawlers and link previews must never see it.
     */
    private function article(User $actor, string $slug, string $articleSlug): PageMeta
    {
        $group = $this->visibleGroup($actor, $slug);
        $article = $group !== null && $articleSlug !== ''
            ? SocialGroupArticle::query()->where('group_id', $group->id)->where('slug', $articleSlug)->first()
            : null;
        $thread = $article?->discussion;

        if ($group === null || $article === null || $thread === null || ! $article->isLive()) {
            return $this->hidden($slug, null);
        }

        $first = SocialGroupPost::query()->where('discussion_id', $thread->id)->orderBy('created_at')->orderBy('id')->toBase()->first(['content']);

        return $this->describeArticle($group, $article, $thread, (string) ($first->content ?? ''));
    }

    private function describeArticle(SocialGroup $group, SocialGroupArticle $article, SocialGroupDiscussion $thread, string $content): PageMeta
    {
        $title = $article->seo_title ?: $thread->title;

        return new PageMeta(
            title: $title.' - '.$group->name,
            description: $article->seo_description ?: ($article->summary ?: ($this->excerpt($content) ?: $this->excerpt($thread->title))),
            path: $this->articlePath($group, $article),
            indexable: ! $group->is_private && $article->isLive(),
            type: 'article',
            image: $this->assets->resolve($article->cover_path ?: ($group->banner_url ?: $group->image_url)) ?: null,
            heading: $thread->title,
            body: trim(($article->summary ?? '')."\n\n".$content) ?: null,
            breadcrumb: [[$this->trans('forum.blogs.title'), '/blogs'], [$group->name, '/blogs/'.$group->slug], [$thread->title, null]],
            publishedAt: ($article->published_at ?? $article->publish_at)?->toIso8601String(),
            updatedAt: $article->updated_at?->toIso8601String(),
            schema: 'BlogPosting',
        );
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<SocialGroupArticle>
     */
    private function liveArticles(SocialGroup $group): \Illuminate\Database\Eloquent\Builder
    {
        return SocialGroupArticle::query()
            ->where('group_id', $group->id)
            ->where(fn ($q) => $q->where('status', SocialGroupArticle::PUBLISHED)
                ->orWhere(fn ($due) => $due->where('status', SocialGroupArticle::SCHEDULED)->where('publish_at', '<=', \Carbon\Carbon::now())))
            ->with('discussion')
            ->orderByDesc('published_at');
    }

    private function articlePath(SocialGroup $group, SocialGroupArticle $article): string
    {
        return '/blogs/'.$group->slug.'/'.$article->slug;
    }

    /**
     * Slug first, then id, like the API's lookup, and only if the visitor
     * can see it.
     */
    private function visibleGroup(User $actor, string $slug): ?SocialGroup
    {
        if ($slug === '') {
            return null;
        }

        $group = SocialGroup::query()->where('slug', $slug)->first()
            ?? (ctype_digit($slug) ? SocialGroup::query()->find((int) $slug) : null);

        return $group !== null && $this->access->canSee($actor, $group) ? $group : null;
    }

    private function hidden(string $slug, ?string $id = null): PageMeta
    {
        return new PageMeta(
            title: $this->trans('forum.groups.title'),
            description: null,
            path: '/groups/'.rawurlencode($slug).($id !== null ? '/d/'.rawurlencode($id) : ''),
            indexable: false,
        );
    }

    private function threadPath(SocialGroup $group, int $id): string
    {
        return '/groups/'.$group->slug.'/d/'.$id;
    }

    /**
     * Plain text of a post or description: markup, links and images reduced to
     * their words, cut at a word near the limit.
     */
    public function excerpt(string $text): string
    {
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text);
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
        $text = (string) preg_replace('/\[\/?[a-z*][^\]]*\]/iu', ' ', $text);
        $text = strip_tags($text);
        $text = (string) preg_replace('/[#>*_`~|]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (mb_strlen($text) <= self::DESCRIPTION_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > self::DESCRIPTION_LENGTH / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:').'…';
    }

    /** @param array<string, string> $params */
    private function trans(string $key, array $params = []): string
    {
        return $this->translator->trans('ernestdefoe-social-groups.'.$key, $params);
    }
}
