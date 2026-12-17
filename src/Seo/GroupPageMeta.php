<?php

namespace ErnestDefoe\SocialGroups\Seo;

use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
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
        if (! $group->is_private) {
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
            path: '/groups/'.$group->slug,
            indexable: ! $group->is_private,
            image: $this->assets->resolve($group->banner_url ?: $group->image_url) ?: null,
            heading: $group->name,
            body: $group->description ? (string) $group->description : null,
            breadcrumb: [[$this->trans('forum.groups.title'), '/groups'], [$group->name, null]],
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
