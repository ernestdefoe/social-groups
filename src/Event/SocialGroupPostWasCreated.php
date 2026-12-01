<?php

namespace ErnestDefoe\SocialGroups\Event;

use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use Flarum\User\User;

/**
 * A reply was saved. BroadcastGroupPost announces it over flarum/realtime.
 */
class SocialGroupPostWasCreated
{
    public function __construct(
        public readonly SocialGroupPost $post,
        public readonly User $actor,
        public readonly SocialGroupDiscussion $discussion,
    ) {
    }
}
