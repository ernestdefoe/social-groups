<?php

namespace ErnestDefoe\SocialGroups\Service\Group;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Notification\SocialGroupOwnerBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Hands a group or blog to another member, and tells them. Every change of
 * owner goes through here, so each one sends the notification. The old
 * owner, if still in the group, stays on as a moderator.
 */
class GroupOwnership
{
    public function __construct(
        protected NotificationSyncer $notifications,
        protected ConnectionInterface $db,
    ) {
    }

    public function transfer(SocialGroup $group, SocialGroupMember $heir): void
    {
        $this->db->transaction(function () use ($group, $heir) {
            SocialGroupMember::query()
                ->where('group_id', $group->id)
                ->where('role', 'creator')
                ->whereKeyNot($heir->id)
                ->update(['role' => 'moderator']);

            $heir->role = 'creator';
            $heir->save();

            $group->user_id = $heir->user_id;
            $group->save();
        });

        /*
         * Only once the change is committed (the outermost transaction: a
         * GDPR erasure wraps this in its own), so a rollback never leaves a
         * "you're now the owner" alert and a queued email never runs early.
         */
        $this->db->afterCommit(function () use ($group, $heir) {
            $user = User::query()->find($heir->user_id);
            if ($user !== null) {
                $this->notifications->sync(new SocialGroupOwnerBlueprint($group), [$user]);
            }
        });
    }
}
