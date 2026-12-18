<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Post authors carry their group badges (sgGroups) only when the forum shows
 * badges on hover cards; user endpoints, which the profile page loads, always
 * do. Either way 1 author or 20 cost the same queries, and a private group
 * never reaches someone who can't see it.
 */
class PostAuthorGroupsCostTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-social-groups');
        $this->seedGroups();
    }

    /** Core asks each listed user isAdmin() when an admin reads users (see ZzQueryCountProbeTest). */
    protected function allowedRepeatedQueries(): array
    {
        return ['group_user" on', 'group_user` on'];
    }

    private function seedAuthors(string $cardBadges = 'profile'): void
    {
        $this->setting('ernestdefoe-social-groups.card_badges', $cardBadges);
        $this->app();
        $now = Carbon::now();
        $db = $this->database();
        for ($u = 20; $u < 40; $u++) {
            $db->table('users')->insert(['id' => $u, 'username' => "author$u", 'email' => "a$u@x.test", 'password' => 'x', 'is_email_confirmed' => 1, 'joined_at' => $now]);
            $db->table('social_group_members')->insert([
                ['id' => 100 + $u, 'group_id' => 1, 'user_id' => $u, 'role' => 'member', 'joined_at' => $now],
                ['id' => 200 + $u, 'group_id' => 2, 'user_id' => $u, 'role' => 'member', 'joined_at' => $now],
            ]);
        }
        foreach ([[10, 1], [11, 20]] as [$discussion, $posts]) {
            $first = $discussion * 100;
            $db->table('discussions')->insert(['id' => $discussion, 'title' => "D$discussion", 'slug' => "d$discussion", 'user_id' => 20, 'comment_count' => $posts, 'last_post_number' => $posts, 'created_at' => $now, 'last_posted_at' => $now, 'is_private' => false]);
            for ($n = 0; $n < $posts; $n++) {
                $db->table('posts')->insert(['id' => $first + $n, 'discussion_id' => $discussion, 'number' => $n + 1, 'user_id' => 20 + $n, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>', 'created_at' => $now]);
            }
            $db->table('discussions')->where('id', $discussion)->update(['first_post_id' => $first, 'last_post_id' => $first + $posts - 1]);
        }
    }

    /** @return array{queries: int, bytes: int, bytesWithoutGroups: int, users: int, privateSeen: bool, withGroups: int} */
    private function measure(int $discussion, ?int $actor): array
    {
        $queries = 0;
        $counting = true;
        $this->database()->listen(function () use (&$queries, &$counting) {
            if ($counting) {
                $queries++;
            }
        });
        // The post stream a discussion page loads (core's default includes: each post's author).
        $request = $this->request('GET', '/api/posts', $actor ? ['authenticatedAs' => $actor] : [])
            ->withQueryParams(['filter' => ['discussion' => (string) $discussion], 'page' => ['limit' => 20]]);
        $response = $this->send($request);
        $this->assertSame(200, $response->getStatusCode());
        $counting = false;
        $body = (string) $response->getBody();
        $doc = json_decode($body, true);
        $users = array_values(array_filter($doc['included'], fn ($r) => $r['type'] === 'users'));
        $privateSeen = false;
        $withGroups = count(array_filter($users, fn ($u) => array_key_exists('sgGroups', $u['attributes'])));
        foreach ($users as $u) {
            foreach ($u['attributes']['sgGroups'] ?? [] as $g) {
                $privateSeen = $privateSeen || $g['slug'] === 'secret-club';
            }
        }
        $full = json_encode($doc);
        foreach ($doc['included'] as &$r) {
            if ($r['type'] === 'users') {
                unset($r['attributes']['sgGroups'], $r['attributes']['sgPrimaryGroup']);
            }
        }
        unset($r);

        return ['queries' => $queries, 'bytes' => strlen($full), 'bytesWithoutGroups' => strlen(json_encode($doc)), 'users' => count($users), 'privateSeen' => $privateSeen, 'withGroups' => $withGroups];
    }

    #[Test]
    public function post_authors_carry_no_badges_by_default(): void
    {
        $this->seedAuthors();

        $this->assertSame(0, $this->measure(11, null)['withGroups']);
    }

    #[Test]
    public function post_authors_carry_badges_when_hover_cards_show_them(): void
    {
        $this->seedAuthors('everywhere');

        $this->assertSame(20, $this->measure(11, null)['withGroups']);
    }

    #[Test]
    public function the_profile_page_user_keeps_its_badges_with_the_default(): void
    {
        $this->seedAuthors();

        $response = $this->send($this->request('GET', '/api/users/20'));
        $this->assertSame(200, $response->getStatusCode());
        $groups = json_decode((string) $response->getBody(), true)['data']['attributes']['sgGroups'];
        $this->assertSame(['public-open'], array_column($groups, 'slug'));

        // The member themselves always gets theirs (the primary group picker).
        $own = json_decode((string) $this->send($this->request('GET', '/api/users/20', ['authenticatedAs' => 20]))->getBody(), true);
        $this->assertCount(2, $own['data']['attributes']['sgGroups']);
    }

    #[Test]
    public function one_or_twenty_authors_cost_the_same_queries(): void
    {
        $this->seedAuthors(getenv('SG_CARD_BADGES') ?: 'everywhere');

        foreach (['guest' => null, 'admin' => 1] as $who => $actor) {
            $this->measure(10, $actor); // warm-up: settings, permissions, extensions boot
            $one = $this->measure(10, $actor);
            $twenty = $this->measure(11, $actor);
            if (getenv('SG_PRINT_COST')) {
                file_put_contents((string) getenv('SG_PRINT_COST'), sprintf("%s: 1 author %d queries %d bytes (%d without groups) | 20 authors %d queries %d bytes (%d without groups), users %d, private seen %s\n", $who, $one['queries'], $one['bytes'], $one['bytesWithoutGroups'], $twenty['queries'], $twenty['bytes'], $twenty['bytesWithoutGroups'], $twenty['users'], var_export($twenty['privateSeen'], true)), FILE_APPEND);
            }
            $this->assertSame($one['queries'], $twenty['queries'], "$who: queries grow with authors");
            $this->assertGreaterThanOrEqual(20, $twenty['users']);
        }
    }

    #[Test]
    public function a_guest_never_sees_a_private_group_on_a_post_author(): void
    {
        $this->seedAuthors('everywhere');

        $guest = $this->measure(11, null);
        $member = $this->measure(11, 20);

        $this->assertFalse($guest['privateSeen']);
        $this->assertTrue($member['privateSeen']);
    }
}
