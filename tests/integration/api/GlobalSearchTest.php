<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Groups tab of the forum search. It finds only what the searcher can
 * see, and nothing at all until an admin turns it on.
 *
 * 🚨 MySQL and MariaDB fulltext indexes see committed rows only, and the
 * harness wraps each test in a transaction, so there the seed is committed
 * and removed again in tearDown().
 */
class GlobalSearchTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    private bool $committed = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->setting('ernestdefoe-social-groups.global_search', '1');
        $this->seedGroups();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->committed) {
            $db = $this->database();
            /* Only what seedGroups() and the tests insert: the admin, core's groups and permissions stay. */
            foreach ([
                'social_group_post_reactions' => ['post_id', '>', 0],
                'social_group_posts' => ['id', '>', 0],
                'social_group_discussions' => ['id', '>', 0],
                'social_group_members' => ['id', '>', 0],
                'social_groups' => ['id', '>', 0],
                'group_user' => ['group_id', 5],
                'group_permission' => ['group_id', 5],
                'groups' => ['id', 5],
                'users' => ['id', '>', 1],
                'settings' => ['key', 'ernestdefoe-social-groups.global_search'],
            ] as $table => $where) {
                $db->table($table)->where(...$where)->delete();
            }
        }
    }

    /** Seeds, then makes the rows visible to MATCH … AGAINST. */
    private function ready(?callable $more = null): void
    {
        $this->app();
        if ($more) {
            $more($this->database());
        }

        if (in_array($this->database()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->database()->commit();
            $this->database()->beginTransaction();
            $this->committed = true;
        }
    }

    /** @return array{groups: list<string>, threads: list<string>} */
    private function search(string $q, ?int $actor = null): array
    {
        [$status, $groups] = $this->json('GET', '/api/social-groups', $actor, [], ['sgSearch' => $q]);
        $this->assertSame(200, $status);
        [$status, $threads] = $this->json('GET', '/api/social-group-discussions', $actor, [], ['sgSearch' => $q, 'include' => 'firstPost']);
        $this->assertSame(200, $status);

        return [
            'groups' => array_column(array_column($groups['data'], 'attributes'), 'name'),
            'threads' => array_column(array_column($threads['data'], 'attributes'), 'title'),
        ];
    }

    #[Test]
    public function it_finds_public_groups_and_threads_by_name_title_and_post()
    {
        $this->ready();

        $this->assertSame(['Public Open'], $this->search('public')['groups']);
        $this->assertSame(['Hello public'], $this->search('hello')['threads'], 'By title');
        $this->assertSame(['Hello public'], $this->search('welcome')['threads'], 'By a post');
        $this->assertSame(['Hello public'], $this->search('welc')['threads'], 'By the start of a word');
        $this->assertSame(['Approval Needed'], $this->search('about approval')['groups'], 'Every word, in name or description');
    }

    #[Test]
    public function a_private_group_never_shows_to_guests_outsiders_or_kicked_members()
    {
        $this->ready();

        foreach ([null => 'guest', 3 => 'outsider', 4 => 'kicked member'] as $actor => $who) {
            foreach (['secret', 'club', 'plans', 'the secret'] as $q) {
                $this->assertSame(['groups' => [], 'threads' => []], $this->search($q, $actor ?: null), "$who searching \"$q\"");
            }
        }
    }

    #[Test]
    public function members_and_admins_find_their_private_group()
    {
        $this->ready();

        foreach ([5 => 'member', 2 => 'owner', 1 => 'admin', 7 => 'global moderator'] as $actor => $who) {
            $found = $this->search('secret', $actor);
            $this->assertSame(['Secret Club'], $found['groups'], $who);
            $this->assertSame(['Secret plans'], $found['threads'], $who);
        }
    }

    #[Test]
    public function search_results_name_the_group_they_come_from()
    {
        $this->ready();

        [, $body] = $this->json('GET', '/api/social-group-discussions', null, [], ['sgSearch' => 'hello']);

        $this->assertSame('Public Open', $body['data'][0]['attributes']['groupName']);
        $this->assertSame('public-open', $body['data'][0]['attributes']['groupSlug']);
    }

    #[Test]
    public function nothing_is_found_while_the_setting_is_off()
    {
        $this->setting('ernestdefoe-social-groups.global_search', '0');
        $this->ready();

        $this->assertSame(['groups' => [], 'threads' => []], $this->search('public', 1));
    }

    #[Test]
    public function a_forum_closed_to_guests_shows_them_nothing()
    {
        $this->ready();
        // After ready(): a committed delete would outlive the test.
        $this->database()->table('group_permission')->where('group_id', Group::GUEST_ID)->where('permission', 'viewForum')->delete();

        $this->assertSame(['groups' => [], 'threads' => []], $this->search('public'));
    }

    #[Test]
    public function operators_and_wildcards_are_plain_text()
    {
        $this->ready();

        foreach (['%', '*', '+secret -public', '"hello', '\\', 'secret:*', "' OR 1=1 --"] as $q) {
            $found = $this->search($q, 3);
            $this->assertNotContains('Secret Club', $found['groups'], $q);
            $this->assertNotContains('Secret plans', $found['threads'], $q);
        }
        $this->assertSame(['groups' => [], 'threads' => []], $this->search('%'));
    }

    #[Test]
    public function the_gallery_thread_is_not_a_search_result()
    {
        $this->ready(fn ($db) => $db->table('social_group_discussions')->where('id', 1)->update(['is_gallery' => true]));

        $this->assertSame([], $this->search('hello')['threads']);
    }

    #[Test]
    public function twenty_results_cost_what_one_does()
    {
        $now = Carbon::now();
        $this->ready(function ($db) use ($now) {
            for ($i = 10; $i < 30; $i++) {
                $db->table('users')->insert(['id' => $i + 20, 'username' => "u$i", 'email' => "u$i@machine.local", 'password' => 'x', 'is_email_confirmed' => 1, 'joined_at' => $now]);
                $db->table('social_groups')->insert(['id' => $i, 'user_id' => $i + 20, 'name' => "Zebra club $i", 'slug' => "zebra-$i", 'description' => 'Stripes', 'color' => '#4A90E2', 'is_private' => false, 'membership_type' => 'open', 'member_count' => 1, 'created_at' => $now, 'updated_at' => $now]);
                $db->table('social_group_discussions')->insert(['id' => $i, 'group_id' => $i, 'user_id' => $i + 20, 'title' => "Zebra talk $i", 'comment_count' => 1, 'last_posted_at' => $now, 'last_posted_user_id' => $i + 20, 'created_at' => $now, 'updated_at' => $now]);
                $db->table('social_group_posts')->insert(['id' => $i, 'discussion_id' => $i, 'group_id' => $i, 'user_id' => $i + 20, 'content' => "Zebras $i", 'created_at' => $now, 'updated_at' => $now]);
                $db->table('social_group_post_reactions')->insert(['post_id' => $i, 'user_id' => 5, 'reaction' => 'like']);
            }
        });
        $db = $this->database();

        foreach (['/api/social-groups' => [], '/api/social-group-discussions' => ['include' => 'firstPost']] as $path => $extra) {
            foreach ([null => 'guest', 5 => 'member', 1 => 'admin'] as $actor => $who) {
                $counts = [];
                foreach ([1, 20] as $n) {
                    $db->flushQueryLog();
                    $db->enableQueryLog();
                    [$status, $body] = $this->json('GET', $path, $actor ?: null, [], ['sgSearch' => 'zebra', 'page' => ['limit' => $n]] + $extra);
                    $counts[$n] = count($db->getQueryLog());
                    $db->disableQueryLog();
                    $this->assertSame(200, $status);
                    $this->assertCount($n, $body['data'], "$path as $who, limit $n");
                }

                $this->assertLessThanOrEqual($counts[1] + 1, $counts[20], "$path as $who: {$counts[1]} queries for 1 result, {$counts[20]} for 20");
            }
        }
    }
}
