<?php

namespace ErnestDefoe\SocialGroups\Blog;

use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewArticleBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

/**
 * Tells a blog's followers about an article that has just gone live. Queued,
 * so a blog with thousands of followers never slows the request that
 * published it; it checks again that the article is still live.
 */
class NotifyArticleFollowers extends AbstractJob
{
    public function __construct(public int $articleId, public ?int $actorId)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $article = SocialGroupArticle::query()->with(['discussion', 'group'])->find($this->articleId);
        $thread = $article?->discussion;
        if ($article === null || $thread === null || $article->group === null || ! $article->isLive()) {
            return;
        }

        $author = User::query()->find($thread->user_id);
        $ids = SocialGroupMember::query()
            ->where('group_id', $article->group_id)
            ->whereNull('banned_at')
            ->where('user_id', '!=', (int) $thread->user_id)
            ->pluck('user_id')
            ->all();

        $notifications->sync(
            new SocialGroupNewArticleBlueprint($thread, $article, $author),
            $ids === [] ? [] : User::query()->whereIn('id', $ids)->get()->all()
        );
    }
}
