<?php

namespace ErnestDefoe\SocialGroups\Api\Resource;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Api\Resource\Concerns\ResolvesServices;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\Scope\HidesUnpublishedArticles;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Service\Group\GroupImages;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Formatter\Formatter;
use Flarum\Http\RequestUtil;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * Blog articles. The listing is one blog's (`?groupId=`), and `articleView` picks
 * what it shows: `live` (default) for everyone who can see the blog;
 * `drafts`, `scheduled`, `pending` and `unpublished` list everything of that
 * status for the blog's editors, and only one's own for anyone else.
 * `articleSlug` finds one by its address. (JSON:API refuses all-lowercase
 * parameter names, hence not `view` and `slug`.).
 *
 * 🚨 Articles that are not live are hidden from every thread and post query
 * by HidesUnpublishedArticles; this resource is the one place that reads
 * them, and it decides per viewer (GroupAccess::canReadArticle).
 *
 * @extends AbstractDatabaseResource<SocialGroupArticle>
 */
class SocialGroupArticleResource extends AbstractDatabaseResource
{
    use ResolvesServices;

    /** The listing's views, and the status each lists. */
    public const VIEWS = [
        'drafts' => SocialGroupArticle::DRAFT,
        'scheduled' => SocialGroupArticle::SCHEDULED,
        'pending' => SocialGroupArticle::PENDING,
        'unpublished' => SocialGroupArticle::UNPUBLISHED,
    ];

    public function __construct(
        protected Container $container,
    ) {
    }

    public function type(): string
    {
        return 'social-group-articles';
    }

    public function model(): string
    {
        return SocialGroupArticle::class;
    }

    public function find(string $id, BaseContext $context): ?object
    {
        $article = ctype_digit($id) ? SocialGroupArticle::query()->with(['group', 'discussion'])->find((int) $id) : null;

        return $article !== null && $this->readable($article, RequestUtil::getActor($context->request)) ? $article : null;
    }

    public function scope(Builder $query, BaseContext $context): void
    {
        if (! $context->listing(self::class)) {
            return;
        }

        $actor = RequestUtil::getActor($context->request);
        $params = $context->request->getQueryParams();
        $group = SocialGroup::query()->find((int) ($params['groupId'] ?? 0));

        if ($group === null || ! $this->access()->canSee($actor, $group)) {
            $query->whereIn('social_group_articles.id', []);

            return;
        }

        $this->container->make(ArticleWriter::class)->publishDue($group);

        $view = self::VIEWS[(string) ($params['articleView'] ?? '')] ?? null;
        $query->where('social_group_articles.group_id', $group->id);
        $slug = isset($params['articleSlug']) && is_string($params['articleSlug']) ? $params['articleSlug'] : null;

        if ($slug !== null && $view === null) {
            /* One article by its address, whatever its status, for those who may read it (the editor opens drafts this way). */
            $query->where('social_group_articles.slug', $slug);
            if (! $this->access()->isManager($actor, $group)) {
                $query->where(fn (Builder $q) => $q->where('social_group_articles.status', SocialGroupArticle::PUBLISHED)
                    ->orWhere(fn (Builder $due) => $due->where('social_group_articles.status', SocialGroupArticle::SCHEDULED)
                        ->where('social_group_articles.publish_at', '<=', Carbon::now()))
                    ->orWhere('social_group_articles.user_id', $actor->exists ? $actor->id : 0));
            }
        } elseif ($view === null) {
            $query->where(fn (Builder $q) => $q->where('social_group_articles.status', SocialGroupArticle::PUBLISHED)
                ->orWhere(fn (Builder $due) => $due->where('social_group_articles.status', SocialGroupArticle::SCHEDULED)
                    ->where('social_group_articles.publish_at', '<=', Carbon::now())));
        } else {
            $query->where('social_group_articles.status', $view);
            if (! $this->access()->isManager($actor, $group)) {
                $query->where('social_group_articles.user_id', $actor->exists ? $actor->id : 0);
            }
        }


        /* Pinned first, then newest live (or newest written, for the other views). */
        $grammar = $query->getQuery()->getGrammar();
        $query->with(['group', 'discussion'])
            ->orderByDesc(
                $query->getQuery()->newQuery()
                    ->select('is_pinned')->from('social_group_discussions')
                    ->whereColumn('social_group_discussions.id', 'social_group_articles.discussion_id')
            )
            ->orderByRaw('coalesce('.$grammar->wrap('social_group_articles.published_at').', '.$grammar->wrap('social_group_articles.publish_at').', '.$grammar->wrap('social_group_articles.created_at').') desc')
            ->orderByDesc('social_group_articles.id');
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->paginate(12, 50)
                ->defaultInclude(['author']),

            Endpoint\Show::make()
                ->defaultInclude(['author']),

            Endpoint\Create::make()
                ->authenticated()
                ->defaultInclude(['author']),

            Endpoint\Update::make()
                ->authenticated(),

            Endpoint\Delete::make()
                ->authenticated(),

            Endpoint\Endpoint::make('social-groups.article-cover')
                ->route('POST', '/{id}/cover')
                ->authenticated()
                ->action(function (Context $context) {
                    $article = $context->model;
                    $this->assertEditable($article, $context->getActor());
                    $images = $this->container->make(GroupImages::class);
                    $key = $images->encode($context->request->getUploadedFiles()['file'] ?? null, [1920, 1080], 'social-groups/articles/'.$article->id.'-cover');
                    $old = $article->cover_path;
                    $article->cover_path = $key;
                    $article->save();
                    if ($old) {
                        $images->remove($old);
                    }

                    return $article;
                }),

            Endpoint\Endpoint::make('social-groups.article-cover-delete')
                ->route('DELETE', '/{id}/cover')
                ->authenticated()
                ->action(function (Context $context) {
                    $article = $context->model;
                    $this->assertEditable($article, $context->getActor());
                    if ($article->cover_path) {
                        $this->container->make(GroupImages::class)->remove($article->cover_path);
                        $article->cover_path = null;
                        $article->save();
                    }

                    return $article;
                }),
        ];
    }

    public function fields(): array
    {
        /* Written by ArticleWriter from the request body, never by a setter. */
        $written = fn () => null;

        return [
            Schema\Integer::make('groupId')
                ->property('group_id')
                ->writableOnCreate()
                ->set($written),

            Schema\Str::make('title')
                ->writable()
                ->get(fn (SocialGroupArticle $a) => (string) $a->discussion?->title)
                ->set($written),

            Schema\Str::make('slug')
                ->writable()
                ->set($written),

            Schema\Str::make('summary')
                ->nullable()
                ->writable()
                ->set($written),

            /** The source, for its editors only, and only on one article. */
            Schema\Str::make('content')
                ->nullable()
                ->writable()
                ->visible(fn (SocialGroupArticle $a, Context $context) => $context->endpoint instanceof Endpoint\Show && $this->editable($a, $context->getActor()))
                ->get(fn (SocialGroupArticle $a) => (string) $this->firstPost($a)?->content)
                ->set($written),

            /** The rendered body, on one article only (cards have the summary). */
            Schema\Str::make('contentHtml')
                ->nullable()
                ->visible(fn (SocialGroupArticle $a, Context $context) => ! $context->endpoint instanceof Endpoint\Index)
                ->get(fn (SocialGroupArticle $a) => $this->render($a)),

            Schema\Str::make('coverUrl')
                ->nullable()
                ->get(fn (SocialGroupArticle $a) => $a->cover_path ? $this->assetUrl()->resolve($a->cover_path) : null),

            Schema\Str::make('coverFocus')
                ->nullable()
                ->writable()
                ->regex('/^\d{1,3},\d{1,3}$/')
                ->set(fn (SocialGroupArticle $a, ?string $value) => $a->cover_focus = $value),

            Schema\Str::make('status')
                ->writable()
                ->set($written),

            Schema\DateTime::make('publishAt')
                ->property('publish_at')
                ->nullable()
                ->writable()
                ->set($written),

            Schema\DateTime::make('publishedAt')
                ->property('published_at')
                ->nullable(),

            Schema\Str::make('seoTitle')
                ->property('seo_title')
                ->nullable()
                ->writable()
                ->set($written),

            Schema\Str::make('seoDescription')
                ->property('seo_description')
                ->nullable()
                ->writable()
                ->set($written),

            Schema\Boolean::make('commentsEnabled')
                ->property('comments_enabled')
                ->writable()
                ->set($written),

            Schema\Integer::make('readingMinutes')
                ->property('reading_minutes'),

            Schema\Integer::make('discussionId')
                ->property('discussion_id'),

            Schema\Integer::make('commentCount')
                ->get(fn (SocialGroupArticle $a) => max(0, (int) $a->discussion?->comment_count - 1)),

            Schema\Boolean::make('isPinned')
                ->get(fn (SocialGroupArticle $a) => (bool) $a->discussion?->is_pinned),

            Schema\Str::make('groupSlug')
                ->get(fn (SocialGroupArticle $a) => (string) $a->group?->slug),

            Schema\Str::make('groupName')
                ->get(fn (SocialGroupArticle $a) => (string) $a->group?->name),

            Schema\Str::make('groupColor')
                ->nullable()
                ->get(fn (SocialGroupArticle $a) => $a->group?->color),

            Schema\DateTime::make('createdAt'),

            Schema\DateTime::make('updatedAt'),

            Schema\Boolean::make('canEdit')
                ->get(fn (SocialGroupArticle $a, Context $context) => $this->editable($a, $context->getActor())),

            Schema\Boolean::make('canPublish')
                ->get(fn (SocialGroupArticle $a, Context $context) => $a->group !== null && $this->access()->canPublishArticle($context->getActor(), $a->group)),

            Schema\Boolean::make('canDelete')
                ->get(fn (SocialGroupArticle $a, Context $context) => $a->group !== null && $this->access()->canDeleteContent($context->getActor(), $a->group, (int) $a->user_id)),

            Schema\Relationship\ToOne::make('author')
                ->type('users')
                ->includable(),
        ];
    }

    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $input = $this->input($context);
        $group = SocialGroup::query()->find((int) ($input['groupId'] ?? 0));
        if ($group === null) {
            throw new PermissionDeniedException();
        }

        $article = $this->container->make(ArticleWriter::class)->create($group, $context->getActor(), $input);
        if (isset($input['coverFocus']) && is_string($input['coverFocus']) && preg_match('/^\d{1,3},\d{1,3}$/', $input['coverFocus'])) {
            $article->cover_focus = $input['coverFocus'];
        }

        return $article->load(['group', 'discussion']);
    }

    public function updating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        return $this->container->make(ArticleWriter::class)->update($model, $context->getActor(), $this->input($context));
    }

    public function deleting(object $model, BaseContext $context): void
    {
        /** @var Context $context */
        $group = $model->group;
        if ($group === null || ! $this->access()->canDeleteContent($context->getActor(), $group, (int) $model->user_id)) {
            throw new PermissionDeniedException();
        }

        $this->container->make(ArticleWriter::class)->delete($model);
    }

    private function readable(SocialGroupArticle $article, User $actor): bool
    {
        return $article->group !== null && $this->access()->canReadArticle($actor, $article->group, $article, (int) $article->user_id);
    }

    private function editable(SocialGroupArticle $article, User $actor): bool
    {
        return $article->group !== null && $this->access()->canEditArticle($actor, $article->group, $article, (int) $article->user_id);
    }

    private function assertEditable(SocialGroupArticle $article, User $actor): void
    {
        if (! $this->editable($article, $actor)) {
            throw new PermissionDeniedException();
        }
    }

    private function firstPost(SocialGroupArticle $article): ?SocialGroupPost
    {
        return SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)
            ->where('discussion_id', $article->discussion_id)
            ->orderBy('created_at')->orderBy('id')
            ->first();
    }

    private function render(SocialGroupArticle $article): string
    {
        $post = $this->firstPost($article);
        if ($post?->content_parsed === null) {
            return '';
        }

        try {
            return $this->container->make(Formatter::class)->render($post->content_parsed);
        } catch (\Throwable $e) {
            $this->log()->warning('[social-groups] Article body failed to render', ['article' => $article->id, 'exception' => $e::class]);

            return '';
        }
    }

    /** @return array<string, mixed> */
    private function input(Context $context): array
    {
        return (array) ($context->request->getParsedBody()['data']['attributes'] ?? []);
    }
}
