<?php

namespace ErnestDefoe\SocialGroups\Blog;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\Scope\HidesUnpublishedArticles;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Service\Group\GroupImages;
use ErnestDefoe\SocialGroups\Service\Post\PostWriter;
use Flarum\Formatter\Formatter;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tobyz\JsonApiServer\Exception\BadRequestException;

/**
 * Writing blog articles: the thread, its first post (the body) and the
 * article row move together, and an article reaches its followers once, the
 * first time it goes live.
 *
 * Who may do what is GroupAccess's: writing (canWriteArticle), going live
 * without approval (canPublishArticle) and changing one (canEditArticle). A
 * follower of a blog with editor approval asking to publish gets "pending".
 */
class ArticleWriter
{
    public const MAX_TITLE = 200;
    public const MAX_CONTENT = 100000;
    public const MAX_SUMMARY = 300;
    public const WORDS_PER_MINUTE = 220;

    /** Paths under a blog that an article slug must not take. */
    public const RESERVED_SLUGS = ['new', 'write', 'drafts', 'feed-rss', 'settings', 'about'];

    public function __construct(
        protected GroupAccess $access,
        protected Formatter $formatter,
        protected ConnectionInterface $db,
        protected Queue $queue,
        protected TranslatorInterface $translator,
        protected PostWriter $posts,
        protected GroupImages $images,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function create(SocialGroup $group, User $actor, array $input): SocialGroupArticle
    {
        if (! $this->access->canWriteArticle($actor, $group)) {
            throw new PermissionDeniedException();
        }

        $title = $this->title($input['title'] ?? '');
        $content = $this->content($input['content'] ?? '');
        $status = $this->status($group, $actor, (string) ($input['status'] ?? SocialGroupArticle::DRAFT), $input['publishAt'] ?? null);

        $article = $this->db->transaction(function () use ($group, $actor, $input, $title, $content, $status) {
            $now = Carbon::now();
            $comments = array_key_exists('commentsEnabled', $input) ? (bool) $input['commentsEnabled'] : (bool) $group->comments_default;

            $thread = new SocialGroupDiscussion();
            $thread->forceFill([
                'group_id' => $group->id,
                'user_id' => $actor->id,
                'title' => $title,
                'has_heading' => true,
                'comment_count' => 1,
                'last_posted_at' => $now,
                'last_posted_user_id' => $actor->id,
                'is_locked' => ! $comments,
            ])->save();

            SocialGroupPost::query()->create([
                'discussion_id' => $thread->id,
                'group_id' => $group->id,
                'user_id' => $actor->id,
                'content' => $content,
                'content_parsed' => $content !== '' ? $this->formatter->parse($content) : null,
            ]);

            $article = new SocialGroupArticle();
            $article->forceFill([
                'discussion_id' => $thread->id,
                'group_id' => $group->id,
                'user_id' => $actor->id,
                'slug' => $this->slug($group, (string) ($input['slug'] ?? '') ?: $title),
                'summary' => $this->summary($input['summary'] ?? null),
                'status' => $status[0],
                'publish_at' => $status[1],
                'seo_title' => $this->optional($input['seoTitle'] ?? null, 120),
                'seo_description' => $this->optional($input['seoDescription'] ?? null, 300),
                'comments_enabled' => $comments,
                'reading_minutes' => $this->readingMinutes($content),
            ])->save();

            return $article;
        });

        $this->afterStatus($article, $actor);

        return $article;
    }

    /** @param array<string, mixed> $input */
    public function update(SocialGroupArticle $article, User $actor, array $input): SocialGroupArticle
    {
        $group = $article->group;
        $thread = $article->discussion;
        if ($group === null || $thread === null || ! $this->access->canEditArticle($actor, $group, $article, (int) $article->user_id)) {
            throw new PermissionDeniedException();
        }

        $this->db->transaction(function () use ($article, $thread, $group, $actor, $input) {
            if (array_key_exists('title', $input)) {
                $thread->title = $this->title($input['title']);
            }
            if (array_key_exists('content', $input)) {
                $content = $this->content($input['content']);
                $first = SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)
                    ->where('discussion_id', $thread->id)->orderBy('created_at')->orderBy('id')->first();
                if ($first !== null) {
                    $first->content = $content;
                    $first->content_parsed = $content !== '' ? $this->formatter->parse($content) : null;
                    $first->save();
                }
                $article->reading_minutes = $this->readingMinutes($content);
            }
            if (array_key_exists('slug', $input)) {
                $slug = trim((string) $input['slug']);
                if ($slug !== '' && $slug !== $article->slug) {
                    $article->slug = $this->slug($group, $slug, (int) $article->id);
                }
            }
            if (array_key_exists('summary', $input)) {
                $article->summary = $this->summary($input['summary']);
            }
            if (array_key_exists('seoTitle', $input)) {
                $article->seo_title = $this->optional($input['seoTitle'], 120);
            }
            if (array_key_exists('seoDescription', $input)) {
                $article->seo_description = $this->optional($input['seoDescription'], 300);
            }
            if (array_key_exists('commentsEnabled', $input)) {
                $article->comments_enabled = (bool) $input['commentsEnabled'];
                $thread->is_locked = ! $article->comments_enabled;
            }
            if (array_key_exists('status', $input) || array_key_exists('publishAt', $input)) {
                [$status, $at] = $this->status($group, $actor, (string) ($input['status'] ?? $article->status), $input['publishAt'] ?? $article->publish_at?->toIso8601String());
                $article->status = $status;
                $article->publish_at = $at;
            }

            $thread->save();
            $article->save();
        });

        $this->afterStatus($article, $actor);

        return $article;
    }

    /**
     * The scheduler's job for one blog, run when the blog is listed so a
     * forum whose scheduler is not running still publishes on time.
     */
    public function publishDue(SocialGroup $group): void
    {
        $due = SocialGroupArticle::query()
            ->where('group_id', $group->id)
            ->where('status', SocialGroupArticle::SCHEDULED)
            ->where('publish_at', '<=', Carbon::now())
            ->get();

        foreach ($due as $article) {
            $this->afterStatus($article, null);
        }
    }

    /** The article, its thread, the thread's posts and its cover. */
    public function delete(SocialGroupArticle $article): void
    {
        $cover = $article->cover_path;

        $this->db->transaction(function () use ($article) {
            $this->posts->deleteThreadPosts((int) $article->discussion_id);
            SocialGroupDiscussion::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->whereKey($article->discussion_id)->delete();
            $article->newQuery()->whereKey($article->id)->delete();
        });

        if ($cover) {
            $this->images->remove($cover);
        }
    }

    /**
     * Brings the thread's times in line with the article's and, the first
     * time it is live, queues the followers' notification.
     */
    public function afterStatus(SocialGroupArticle $article, ?User $actor): void
    {
        if (! $article->isLive() || $article->published_at !== null) {
            return;
        }

        $live = $article->status === SocialGroupArticle::SCHEDULED && $article->publish_at !== null ? $article->publish_at : Carbon::now();
        $article->status = SocialGroupArticle::PUBLISHED;
        $article->published_at = $live;
        $article->save();

        SocialGroupDiscussion::query()->withoutGlobalScope(HidesUnpublishedArticles::class)
            ->whereKey($article->discussion_id)
            ->update(['last_posted_at' => $live, 'created_at' => $live]);

        $this->queue->push(new NotifyArticleFollowers((int) $article->id, $actor?->id));
    }

    /**
     * The status to store and its time. Going live (now or on a schedule)
     * without approval becomes "pending" in a blog where editors approve;
     * taking an article down, or approving one, is for those who may
     * publish.
     *
     * @return array{0: string, 1: Carbon|null}
     */
    private function status(SocialGroup $group, User $actor, string $status, mixed $publishAt): array
    {
        if (! in_array($status, SocialGroupArticle::STATUSES, true)) {
            throw new BadRequestException($this->trans('article_status_invalid'));
        }

        $at = null;
        if ($status === SocialGroupArticle::SCHEDULED) {
            try {
                $at = $publishAt ? Carbon::parse((string) $publishAt)->utc() : null;
            } catch (\Throwable) {
                $at = null;
            }
            if ($at === null) {
                throw new BadRequestException($this->trans('article_schedule_needs_time'));
            }
            if ($at->lte(Carbon::now())) {
                $status = SocialGroupArticle::PUBLISHED;
                $at = null;
            }
        }

        $goingLive = in_array($status, [SocialGroupArticle::PUBLISHED, SocialGroupArticle::SCHEDULED], true);
        if (($goingLive || $status === SocialGroupArticle::UNPUBLISHED) && ! $this->access->canPublishArticle($actor, $group)) {
            if ($goingLive && $group->publish_mode === 'members_review') {
                return [SocialGroupArticle::PENDING, $at];
            }

            throw new PermissionDeniedException();
        }

        return [$status, $at];
    }

    /** A slug free in this blog, never one of the blog's own paths. */
    private function slug(SocialGroup $group, string $from, ?int $except = null): string
    {
        $base = mb_substr(SocialGroup::baseSlug($from), 0, 100);
        if (in_array($base, self::RESERVED_SLUGS, true) || str_starts_with($base, 'group-')) {
            $base = 'article-'.$base;
        }

        $taken = SocialGroupArticle::query()
            ->where('group_id', $group->id)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->where(fn ($q) => $q->where('slug', $base)->orWhere('slug', 'like', addcslashes($base, '%_\\').'-%'))
            ->pluck('slug')
            ->flip();

        if (! isset($taken[$base])) {
            return $base;
        }
        for ($i = 2; isset($taken[$base.'-'.$i]); $i++) {
        }

        return $base.'-'.$i;
    }

    private function title(mixed $value): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
        if ($title === '') {
            throw new BadRequestException($this->trans('article_title_required'));
        }
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw new BadRequestException($this->trans('title_too_long'));
        }

        return $title;
    }

    private function content(mixed $value): string
    {
        $content = trim((string) $value);
        if (mb_strlen($content) > self::MAX_CONTENT) {
            throw new BadRequestException($this->trans('post_content_too_long'));
        }

        return $content;
    }

    private function summary(mixed $value): ?string
    {
        return $this->optional($value, self::MAX_SUMMARY);
    }

    private function optional(mixed $value, int $max): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function readingMinutes(string $content): int
    {
        $words = preg_split('/[^\p{L}\p{N}\']+/u', strip_tags($content), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, (int) ceil(count($words) / self::WORDS_PER_MINUTE));
    }

    private function trans(string $error): string
    {
        return $this->translator->trans('ernestdefoe-social-groups.lib.errors.'.$error);
    }
}
