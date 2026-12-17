<?php

namespace ErnestDefoe\SocialGroups\Notification;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\User\User;

/**
 * A new article on a blog the recipient follows. The subject is the
 * article's thread, which has an API resource and is hidden by its own
 * scope while the article is not live. The data holds ids only.
 */
class SocialGroupNewArticleBlueprint implements BlueprintInterface, AlertableInterface, GroupNotification
{
    public function __construct(
        public readonly SocialGroupDiscussion $discussion,
        public readonly SocialGroupArticle $article,
        public readonly ?User $author,
    ) {
    }

    public function getFromUser(): ?User
    {
        return $this->author;
    }

    public function getSubject(): SocialGroupDiscussion
    {
        return $this->discussion;
    }

    public function getData(): array
    {
        return [
            'discussionId' => (int) $this->discussion->id,
            'articleId' => (int) $this->article->id,
            'groupId' => (int) $this->article->group_id,
        ];
    }

    public function group(): ?SocialGroup
    {
        return $this->article->group;
    }

    public static function getType(): string
    {
        return 'socialGroupNewArticle';
    }

    public static function getSubjectModel(): string
    {
        return SocialGroupDiscussion::class;
    }
}
