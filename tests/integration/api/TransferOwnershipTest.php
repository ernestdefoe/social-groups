<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Transfer ownership: only the owner or a forum admin, only to an active
 * member who isn't muted or suspended; the old owner stays a moderator and
 * the new one is notified.
 *
 * Member rows: 1 is 2 (creator of group 1), 2 is 5 (its moderator), 3 is 6
 * (muted), 4 is 4 (removed); in group 2, 5 is 2 (creator), 6 is 5 (member).
 * 8 is a plain member of group 1 who is suspended from the forum.
 */
class TransferOwnershipTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    /** Core's per-user isAdmin() on lists of users (see ZzQueryCountProbeTest): not ours. */
    protected function allowedRepeatedQueries(): array
    {
        return ['group_user" on', 'group_user` on'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-suspend', 'ernestdefoe-social-groups');
        $this->seedGroups();
    }

    /** Boots the forum, then adds 8: a member of group 1 suspended from the forum. */
    private function seedSuspended(): void
    {
        $this->app();
        $this->database()->table('users')->insert(['id' => 8, 'username' => 'suspended', 'email' => 'suspended@machine.local', 'password' => 'too-obscure', 'is_email_confirmed' => 1, 'joined_at' => Carbon::now(), 'suspended_until' => Carbon::now()->addWeek()]);
        $this->database()->table('social_group_members')->insert(['id' => 20, 'group_id' => 1, 'user_id' => 8, 'role' => 'member', 'joined_at' => Carbon::now()]);
    }

    private function transfer(int $member, ?int $actor): array
    {
        return $this->json('POST', "/api/social-group-members/$member/transfer", $actor);
    }

    private function owner(int $group): int
    {
        return (int) $this->database()->table('social_groups')->where('id', $group)->value('user_id');
    }

    #[Test]
    public function the_owner_hands_the_group_to_a_member_and_stays_a_moderator()
    {
        [$status, $body] = $this->transfer(2, 2);
        $this->assertSame(200, $status, json_encode($body));
        $this->assertSame('creator', $body['data']['attributes']['role']);

        $this->assertSame(5, $this->owner(1));
        $roles = $this->database()->table('social_group_members')->where('group_id', 1)->whereIn('user_id', [2, 5])->orderBy('user_id')->pluck('role')->all();
        $this->assertSame(['moderator', 'creator'], $roles, 'The old owner stays on as a moderator');
        $this->assertSame(1, $this->database()->table('notifications')->where('type', 'socialGroupOwner')->where('user_id', 5)->where('subject_id', 1)->count(), 'The new owner is told');

        [, $group] = $this->json('GET', '/api/social-groups/1', 5);
        $this->assertTrue($group['data']['attributes']['isCreator']);
        $this->assertSame(403, $this->transfer(1, 2)[0], 'The old owner can no longer transfer it');
        $this->assertSame(200, $this->transfer(1, 5)[0], 'The new owner can (back to 2)');
        $this->assertSame(2, $this->owner(1));
    }

    #[Test]
    public function only_the_owner_or_a_forum_admin_may_transfer()
    {
        $this->assertSame(401, $this->transfer(2, null)[0], 'A guest');
        $this->assertSame(403, $this->transfer(3, 5)[0], 'The group\'s own moderator');
        $this->assertSame(403, $this->transfer(2, 3)[0], 'An outsider');
        $this->assertSame(403, $this->transfer(2, 7)[0], 'A forum-wide groups moderator who is not an admin');
        $this->assertSame(2, $this->owner(1), 'Nothing changed');

        $this->assertSame(200, $this->transfer(6, 1)[0], 'A forum admin');
        $this->assertSame(5, $this->owner(2));
    }

    #[Test]
    public function it_goes_only_to_an_active_member_who_can_run_the_group()
    {
        $this->seedSuspended();
        $this->assertSame(400, $this->transfer(3, 2)[0], 'Muted');
        $this->assertSame(400, $this->transfer(4, 2)[0], 'Removed from the group');
        $this->assertSame(400, $this->transfer(20, 2)[0], 'Suspended from the forum');
        $this->assertSame(400, $this->transfer(1, 2)[0], 'Already the owner');
        $this->assertSame(404, $this->transfer(999, 2)[0], 'No such membership');
        $this->assertSame(2, $this->owner(1));
        $this->assertSame(0, $this->database()->table('notifications')->where('type', 'socialGroupOwner')->count());
    }

    #[Test]
    public function the_picker_sees_who_is_suspended_and_a_page_of_members_costs_what_one_does()
    {
        $this->seedSuspended();
        [, $body] = $this->json('GET', '/api/social-group-members', 2, [], ['groupId' => 1, 'usernameStartsWith' => 'susp']);
        $this->assertSame([true], array_column(array_column($body['data'], 'attributes'), 'suspended'));

        $now = Carbon::now();
        $users = [];
        $members = [];
        for ($i = 0; $i < 20; $i++) {
            $users[] = ['id' => 100 + $i, 'username' => "runner$i", 'email' => "runner$i@machine.local", 'password' => 'x', 'is_email_confirmed' => 1, 'joined_at' => $now];
            $members[] = ['id' => 200 + $i, 'group_id' => 2, 'user_id' => 100 + $i, 'role' => 'member', 'joined_at' => $now];
        }
        $db = $this->database();
        $db->table('users')->insert($users);
        $db->table('social_group_members')->insert($members);

        $measure = function (int $limit) use ($db): array {
            $db->flushQueryLog();
            $db->enableQueryLog();
            [$status, $body] = $this->json('GET', '/api/social-group-members', 2, [], ['groupId' => 2, 'usernameStartsWith' => 'runner', 'page' => ['limit' => $limit]]);
            $count = count($db->getQueryLog());
            $db->disableQueryLog();
            $this->assertSame(200, $status, json_encode($body));

            return [$count, count($body['data'])];
        };

        [$one, $n1] = $measure(1);
        [$twenty, $n20] = $measure(20);
        $this->assertSame([1, 20], [$n1, $n20]);
        $this->assertLessThanOrEqual($one + 2, $twenty, "$one queries for 1 member, $twenty for 20");
    }

    #[Test]
    public function the_new_owner_is_told_only_once_the_change_is_committed()
    {
        $this->app();
        $db = $this->database();
        /*
         * The test harness runs after-commit callbacks inline. Use Laravel's
         * real manager, as a forum does, counting the harness's own wrapping
         * transaction (level 1) as the outermost.
         */
        $db->setTransactionManager(new class extends \Illuminate\Database\DatabaseTransactionsManager {
            public function afterCommitCallbacksShouldBeExecuted($level)
            {
                return $level <= 1;
            }
        });
        $ownership = $this->app()->getContainer()->make(\ErnestDefoe\SocialGroups\Service\Group\GroupOwnership::class);
        $group = fn () => \ErnestDefoe\SocialGroups\Model\SocialGroup::query()->findOrFail(1);
        $member = fn () => \ErnestDefoe\SocialGroups\Model\SocialGroupMember::query()->findOrFail(2);
        $told = fn () => $db->table('notifications')->where('type', 'socialGroupOwner')->count();

        try {
            $db->transaction(function () use ($ownership, $group, $member) {
                $ownership->transfer($group(), $member());

                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(2, $this->owner(1), 'Rolled back');
        $this->assertSame(0, $told(), 'No alert for a change that never happened');

        $db->transaction(function () use ($ownership, $group, $member, $told) {
            $ownership->transfer($group(), $member());
            $this->assertSame(0, $told(), 'Not before the commit');
        });
        $this->assertSame(5, $this->owner(1));
        $this->assertSame(1, $told(), 'Once committed');
    }
}
