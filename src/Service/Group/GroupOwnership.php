<?php

namespace ErnestDefoe\SocialGroups\Service\Group;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Notification\SocialGroupOwnerBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;

/**
 * Hands a group or blog to another member, and tells them. Every change of
 * owner goes through here, so each one sends the notification.
 */
class GroupOwnership
{
    public function __construct(protected NotificationSyncer $notifications)
    {
    }

    public function transfer(SocialGroup $group, SocialGroupMember $heir): void
    {
        $heir->role = 'creator';
        $heir->save();

        $group->user_id = $heir->user_id;
        $group->save();

        $user = User::query()->find($heir->user_id);
        if ($user !== null) {
            $this->notifications->sync(new SocialGroupOwnerBlueprint($group), [$user]);
        }
    }
}
