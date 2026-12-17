<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Gdpr\GroupContent;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * "You're now the owner of {name}": sent to the member a group passes to,
 * readable in their notification list, and twenty cost what one does.
 */
class OwnerNotificationTest extends TestCase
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

        $this->extension('ernestdefoe-social-groups');
        $this->seedGroups();
    }

    #[Test]
    public function the_member_a_group_passes_to_is_told()
    {
        $this->app();
        $this->app()->getContainer()->make(GroupContent::class)->erase(User::query()->findOrFail(2));

        $rows = $this->database()->table('notifications')->where('type', 'socialGroupOwner')->orderBy('subject_id')->get(['user_id', 'subject_id']);
        $this->assertSame([[5, 1], [5, 2]], $rows->map(fn ($r) => [(int) $r->user_id, (int) $r->subject_id])->all(), 'Groups 1 and 2 both passed to 5');

        [$status, $body] = $this->json('GET', '/api/notifications', 5, [], ['include' => 'subject']);
        $this->assertSame(200, $status, json_encode($body));
        $types = array_column(array_column($body['data'], 'attributes'), 'contentType');
        $this->assertSame(['socialGroupOwner', 'socialGroupOwner'], $types);
        $names = array_column(array_column(array_filter($body['included'] ?? [], fn ($i) => $i['type'] === 'social-groups'), 'attributes'), 'name');
        sort($names);
        $this->assertSame(['Public Open', 'Secret Club'], $names, 'The groups come along as their subjects');

        $this->assertSame(0, $this->database()->table('notifications')->where('type', 'socialGroupOwner')->where('user_id', '!=', 5)->count(), 'Nobody else');
    }

    #[Test]
    public function twenty_owner_notifications_cost_what_one_does()
    {
        $this->app();
        $db = $this->database();
        $now = Carbon::now();
        $groups = [];
        $members = [];
        for ($i = 0; $i < 20; $i++) {
            $id = 100 + $i;
            $groups[] = ['id' => $id, 'user_id' => 5, 'name' => "Group $i", 'slug' => "group-$i", 'description' => 'x', 'color' => '#4A90E2', 'is_private' => $i % 2 === 0, 'membership_type' => 'open', 'member_count' => 1, 'created_at' => $now, 'updated_at' => $now];
            $members[] = ['group_id' => $id, 'user_id' => 5, 'role' => 'creator', 'joined_at' => $now];
        }
        $db->table('social_groups')->insert($groups);
        $db->table('social_group_members')->insert($members);
        $db->table('notifications')->insert(array_map(fn ($g) => ['user_id' => 5, 'type' => 'socialGroupOwner', 'subject_id' => $g['id'], 'data' => json_encode(['groupId' => $g['id']]), 'created_at' => $now], $groups));

        $ours = fn (array $log) => count(array_filter(array_column($log, 'query'), fn (string $sql) => preg_match('/^select [^(]*? from [`"]\w*social_group/', $sql) === 1));
        $measure = function (int $limit) use ($db, $ours): array {
            $db->flushQueryLog();
            $db->enableQueryLog();
            [$status, $body] = $this->json('GET', '/api/notifications', 5, [], ['page' => ['limit' => $limit]]);
            $log = $db->getQueryLog();
            $db->disableQueryLog();
            $this->assertSame(200, $status, json_encode($body));

            return [count($log), $ours($log), count($body['data'] ?? [])];
        };

        $one = $measure(1);
        $twenty = $measure(20);
        $this->assertSame([1, 20], [$one[2], $twenty[2]]);
        $this->assertSame($one[1], $twenty[1], "our tables cost {$one[1]} queries for 1, {$twenty[1]} for 20");
        $this->assertLessThanOrEqual($one[0] + 2, $twenty[0], "{$one[0]} vs {$twenty[0]} in all");
    }
}
