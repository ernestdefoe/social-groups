<?php

namespace ErnestDefoe\SocialGroups\Integration\Estuary;

use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Support\GroupAssetUrl;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Blog articles in Estuary's feed, by the time they went live. Allow-list:
 * published articles (published_at set) of blogs the actor can see, through
 * GroupAccess's own rule. Registered only while Estuary is enabled.
 */
class BlogArticleSource extends QuerySource
{
    public function __construct(
        private readonly GroupAccess $access,
        private readonly GroupAssetUrl $assets,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'social-groups-articles';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-social-groups.forum.blogs.articles');
    }

    public function icon(): string
    {
        return 'fas fa-feather';
    }

    public function color(): ?string
    {
        return null;
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('viewForum');
    }

    /** @return Builder<SocialGroupArticle> */
    protected function query(User $actor): Builder
    {
        $visible = $this->access->scopeVisible(SocialGroup::query()->select('social_groups.id'), $actor);

        return SocialGroupArticle::query()
            ->where('social_group_articles.status', SocialGroupArticle::PUBLISHED)
            ->whereNotNull('social_group_articles.published_at')
            ->whereIn('social_group_articles.group_id', $visible->toBase());
    }

    protected function publishedColumn(): string
    {
        return 'social_group_articles.published_at';
    }

    public function present(array $items, User $actor): array
    {
        $articles = $this->collect($items, SocialGroupArticle::class);
        $articles->load(['discussion', 'group']);
        $type = $this->translator->trans('ernestdefoe-social-groups.forum.blogs.article');

        $entries = [];
        foreach ($articles as $id => $article) {
            if ($article->group === null || $article->discussion === null) {
                continue;
            }
            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $article->id,
                publishedAt: self::stamp($article->published_at),
                type: $type,
                title: (string) $article->discussion->title,
                url: $this->url->to('forum')->route('ernestdefoe-social-groups.article', ['slug' => $article->group->slug, 'article' => $article->slug]),
                userId: (int) $article->user_id,
                excerpt: Text::excerpt((string) $article->summary),
                imageUrl: $article->cover_path ? $this->assets->resolve($article->cover_path) : null,
                context: $article->group->name,
            );
        }

        return $entries;
    }
}
