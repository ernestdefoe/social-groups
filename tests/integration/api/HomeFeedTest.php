<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The opt-in Home feed: forum discussions and group threads in one list.
 * Each viewer gets public groups plus the private groups they are an active
 * member of, and the forum discussions core would list for them.
 */
class HomeFeedTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->setting('ernestdefoe-social-groups.home_feed', '1');
        $this->seedGroups();

        $at = Carbon::now()->subHour();
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'Forum news', 'user_id' => 2, 'comment_count' => 1, 'first_post_id' => 1, 'last_post_id' => 1, 'last_post_number' => 1, 'created_at' => $at, 'last_posted_at' => $at, 'is_private' => false],
                ['id' => 2, 'title' => 'Private forum chat', 'user_id' => 2, 'comment_count' => 1, 'first_post_id' => 2, 'last_post_id' => 2, 'last_post_number' => 1, 'created_at' => $at, 'last_posted_at' => $at, 'is_private' => true],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>News</p></t>', 'created_at' => $at],
                ['id' => 2, 'discussion_id' => 2, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Private</p></t>', 'created_at' => $at, 'is_private' => true],
            ],
        ]);
    }

    /**
     * Core asks each listed user isAdmin() (their groups) when an admin views
     * a list of users; see ZzQueryCountProbeTest. Both quote styles.
     */
    protected function allowedRepeatedQueries(): array
    {
        return ['group_user" on', 'group_user` on'];
    }

    /** @return array{0: int, 1: array<string, mixed>|null} */
    private function feed(?int $actor = null, array $query = []): array
    {
        return $this->json('GET', '/api/sg-home-feed', $actor, [], $query);
    }

    /** @return list<string> */
    private function titles(?int $actor = null): array
    {
        [$status, $body] = $this->feed($actor);
        $this->assertSame(200, $status, json_encode($body));

        return array_map(fn (array $r) => $r['attributes']['title'], $body['data']);
    }

    #[Test]
    public function it_is_not_there_until_an_admin_turns_it_on()
    {
        $this->setting('ernestdefoe-social-groups.home_feed', '0');

        $this->assertSame(404, $this->feed(1)[0]);
        [, $body] = $this->json('GET', '/api/social-group-discussions', 1, [], ['sgHome' => '1']);
        $this->assertSame([], $body['data'], 'The group half is closed too');
    }

    #[Test]
    public function it_lists_forum_discussions_and_public_group_threads_together()
    {
        $titles = $this->titles();

        $this->assertContains('Forum news', $titles);
        $this->assertContains('Hello public', $titles);
        $this->assertSame(['Hello public', 'Forum news'], $titles, 'Newest activity first');
    }

    #[Test]
    public function a_private_group_never_shows_to_guests_outsiders_or_kicked_members()
    {
        foreach ([null => 'guest', 3 => 'outsider', 4 => 'kicked member'] as $actor => $who) {
            $this->assertNotContains('Secret plans', $this->titles($actor ?: null), $who);
        }

        [, $body] = $this->feed(3);
        $this->assertStringNotContainsString('Secret', json_encode($body), 'Not even in what is included');
    }

    #[Test]
    public function members_see_their_own_private_groups()
    {
        foreach ([5 => 'member', 2 => 'owner', 1 => 'admin'] as $actor => $who) {
            $this->assertContains('Secret plans', $this->titles($actor), $who);
        }
    }

    #[Test]
    public function forum_discussions_follow_cores_own_rules()
    {
        foreach ([null, 3, 5] as $actor) {
            $this->assertNotContains('Private forum chat', $this->titles($actor));
        }
    }

    #[Test]
    public function a_forum_closed_to_guests_shows_them_nothing()
    {
        $this->app();
        $this->database()->table('group_permission')->where('group_id', Group::GUEST_ID)->where('permission', 'viewForum')->delete();

        [, $body] = $this->feed();
        $this->assertSame([], $body['data'] ?? []);
        $this->assertStringNotContainsString('Hello public', json_encode($body));
        $this->assertStringNotContainsString('Forum news', json_encode($body));
    }

    #[Test]
    public function the_gallery_thread_stays_out()
    {
        $this->app();
        $this->database()->table('social_group_discussions')->where('id', 1)->update(['is_gallery' => true]);

        $this->assertNotContains('Hello public', $this->titles());
    }

    #[Test]
    public function pages_follow_on_exactly_even_when_many_items_share_a_second()
    {
        $this->app();
        $db = $this->database();
        $same = Carbon::now()->subMinutes(5)->startOfSecond();
        for ($i = 10; $i < 17; $i++) {
            $db->table('social_group_discussions')->insert(['id' => $i, 'group_id' => 1, 'user_id' => 2, 'title' => "G$i", 'comment_count' => 1, 'last_posted_at' => $same, 'last_posted_user_id' => 2, 'created_at' => $same, 'updated_at' => $same]);
            $db->table('discussions')->insert(['id' => $i, 'title' => "D$i", 'slug' => "d$i", 'user_id' => 2, 'comment_count' => 1, 'created_at' => $same, 'last_posted_at' => $same, 'is_private' => false]);
        }

        $seen = [];
        $cursor = null;
        for ($guard = 0; $guard < 20; $guard++) {
            [$status, $body] = $this->feed(null, array_filter(['limit' => 3, 'cursor' => $cursor]));
            $this->assertSame(200, $status, json_encode($body));
            foreach ($body['data'] as $r) {
                $seen[] = $r['type'].':'.$r['id'];
            }
            $cursor = $body['meta']['nextCursor'];
            if ($cursor === null) {
                break;
            }
        }

        $this->assertSame(count($seen), count(array_unique($seen)), 'No item twice: '.implode(' ', $seen));
        $this->assertCount(16, $seen, '7 + 7 tied, plus "Hello public" and "Forum news": '.implode(' ', $seen));
        $tied = array_values(array_filter($seen, fn (string $k) => (int) explode(':', $k)[1] >= 10));
        $this->assertSame(
            ['social-group-discussions:16', 'social-group-discussions:15', 'social-group-discussions:14', 'social-group-discussions:13', 'social-group-discussions:12', 'social-group-discussions:11', 'social-group-discussions:10',
                'discussions:16', 'discussions:15', 'discussions:14', 'discussions:13', 'discussions:12', 'discussions:11', 'discussions:10'],
            $tied,
            'Within a second: group threads, then discussions, each by id'
        );
    }

    /**
     * 2.11.0 served the page at /feed, which Estuary already owns: FastRoute
     * refused the second route and the whole forum answered 500. The page
     * now lives at /home-feed, beside another extension's /feed.
     */
    #[Test]
    public function the_page_lives_beside_another_extensions_feed()
    {
        $this->extend((new Extend\Frontend('forum'))->route('/feed', 'another-extension.feed'));

        $this->assertSame(200, $this->send($this->request('GET', '/home-feed'))->getStatusCode());
        $this->assertSame(200, $this->send($this->request('GET', '/feed'))->getStatusCode());
    }

    #[Test]
    public function an_unreadable_cursor_is_an_empty_page()
    {
        foreach (['x', '1.2.3', '-1.0.1', '1.0.1 OR 1=1'] as $cursor) {
            [$status, $body] = $this->feed(null, ['cursor' => $cursor]);
            $this->assertSame(200, $status);
            $this->assertSame([], $body['data'], $cursor);
        }
        [, $body] = $this->json('GET', '/api/social-group-discussions', null, [], ['sgHome' => 'nonsense']);
        $this->assertSame([], $body['data']);
    }

    #[Test]
    public function twenty_items_cost_what_one_does()
    {
        $this->app();
        $db = $this->database();
        $now = Carbon::now()->subMinutes(2);
        for ($i = 10; $i < 30; $i++) {
            $db->table('users')->insert(['id' => $i + 20, 'username' => "u$i", 'email' => "u$i@machine.local", 'password' => 'x', 'is_email_confirmed' => 1, 'joined_at' => $now]);
            $db->table('social_group_discussions')->insert(['id' => $i, 'group_id' => 1, 'user_id' => $i + 20, 'title' => "G$i", 'comment_count' => 1, 'last_posted_at' => $now, 'last_posted_user_id' => $i + 20, 'created_at' => $now, 'updated_at' => $now]);
            $db->table('social_group_posts')->insert(['id' => $i, 'discussion_id' => $i, 'group_id' => 1, 'user_id' => $i + 20, 'content' => "P$i", 'created_at' => $now, 'updated_at' => $now]);
            $db->table('discussions')->insert(['id' => $i, 'title' => "D$i", 'slug' => "d$i", 'user_id' => $i + 20, 'comment_count' => 1, 'created_at' => $now, 'last_posted_at' => $now, 'last_posted_user_id' => $i + 20, 'is_private' => false]);
        }

        $ours = fn (array $log) => count(array_filter(array_column($log, 'query'), fn (string $sql) => preg_match('/^select [^(]*? from [`"]\w*social_group/', $sql) === 1));

        foreach ([null => 'guest', 5 => 'member', 1 => 'admin'] as $actor => $who) {
            $counts = [];
            foreach ([1, 20] as $n) {
                $db->flushQueryLog();
                $db->enableQueryLog();
                [$status, $body] = $this->feed($actor ?: null, ['limit' => $n]);
                $log = $db->getQueryLog();
                $db->disableQueryLog();
                $this->assertSame(200, $status);
                $this->assertCount($n, $body['data'], "$who, limit $n");
                $counts[$n] = [count($log), $ours($log)];
            }

            $this->assertSame($counts[1][1], $counts[20][1], "$who: our tables cost {$counts[1][1]} queries for 1 item, {$counts[20][1]} for 20");
            /* Core lists users with a per-user isAdmin() for admins (see ZzQueryCountProbeTest): not ours. */
            $allowed = 2 + ($who === 'admin' ? 2 * 19 : 0);
            $this->assertLessThanOrEqual($counts[1][0] + $allowed, $counts[20][0], "$who: {$counts[1][0]} queries in all for 1 item, {$counts[20][0]} for 20");
        }
    }
}
