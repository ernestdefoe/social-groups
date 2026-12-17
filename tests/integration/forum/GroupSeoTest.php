<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The <head> of the group pages: each public group and thread describes
 * itself, and a private one says nothing to anyone outside it.
 */
class GroupSeoTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    /** Every word of group 2 and its thread a crawler must never read. */
    private const SECRETS = ['Secret Club', 'About Secret Club', 'Secret plans', 'The secret'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->seedGroups();
    }

    private function page(string $path, ?int $actor = null): string
    {
        $response = $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : []));
        $this->assertSame(200, $response->getStatusCode(), $path);

        return (string) $response->getBody();
    }

    private function head(string $html): string
    {
        return substr($html, 0, (int) strpos($html, '</head>'));
    }

    private function meta(string $html, string $name): ?string
    {
        $head = $this->head($html);
        if (preg_match('/<meta (?:name|property)="'.preg_quote($name, '/').'" content="([^"]*)"/', $head, $match)) {
            return html_entity_decode($match[1], ENT_QUOTES);
        }

        return null;
    }

    private function title(string $html): string
    {
        preg_match('#<title>(.*?)</title>#s', $html, $match);

        return html_entity_decode($match[1] ?? '', ENT_QUOTES);
    }

    #[Test]
    public function a_public_group_describes_itself()
    {
        $html = $this->page('/groups/public-open');

        $this->assertStringStartsWith('Public Open', $this->title($html));
        $this->assertSame('About Public Open', $this->meta($html, 'description'));
        $this->assertSame('Public Open', $this->meta($html, 'og:title'));
        $this->assertSame('About Public Open', $this->meta($html, 'og:description'));
        $this->assertStringEndsWith('/groups/public-open', (string) $this->meta($html, 'og:url'));
        $this->assertNull($this->meta($html, 'robots'));
        $this->assertStringContainsString('rel="canonical" href="http://localhost/groups/public-open"', $html);
        $this->assertStringContainsString('<h1>Public Open</h1>', $html, 'The crawler body names the group');
        $this->assertStringContainsString('href="http://localhost/groups/public-open/d/1">Hello public</a>', $html, 'and links its threads');
    }

    #[Test]
    public function a_public_thread_describes_itself_from_its_first_post()
    {
        $html = $this->page('/groups/public-open/d/1');

        $this->assertStringStartsWith('Hello public - Public Open', $this->title($html));
        $this->assertSame('Welcome everyone', $this->meta($html, 'description'));
        $this->assertSame('article', $this->meta($html, 'og:type'));
        $this->assertNull($this->meta($html, 'robots'));
    }

    #[Test]
    public function a_private_group_says_nothing_to_guests_or_outsiders()
    {
        foreach ([null => 'guest', 3 => 'outsider', 4 => 'kicked member'] as $actor => $who) {
            foreach (['/groups/secret-club', '/groups/secret-club/d/2', '/groups/2'] as $path) {
                $html = $this->page($path, $actor ?: null);

                foreach (self::SECRETS as $secret) {
                    $this->assertStringNotContainsStringIgnoringCase($secret, $html, "$who reads \"$secret\" on $path");
                }
                $this->assertSame('noindex, nofollow', $this->meta($html, 'robots'), "$who, $path");
                $this->assertStringNotContainsString('rel="canonical"', $html);
                $this->assertNull($this->meta($html, 'og:url'));
            }
        }
    }

    #[Test]
    public function a_private_group_looks_exactly_like_a_missing_one()
    {
        $strip = fn (string $html) => preg_replace('/\b(secret-club|no-such-group)\b|csrfToken":"[^"]+"|"time":"[^"]+"|\?v=\w+/', '', $this->head($html));

        $this->assertSame($strip($this->page('/groups/no-such-group')), $strip($this->page('/groups/secret-club')));
    }

    #[Test]
    public function members_see_their_private_group_named_but_it_stays_out_of_search_engines()
    {
        $html = $this->page('/groups/secret-club', 5);

        $this->assertStringStartsWith('Secret Club', $this->title($html));
        $this->assertSame('noindex, nofollow', $this->meta($html, 'robots'));
        $this->assertStringNotContainsString('<h1>Secret Club</h1>', $html, 'No crawler body for a private group');
    }

    #[Test]
    public function a_thread_of_another_group_is_not_found_under_this_one()
    {
        $html = $this->page('/groups/public-open/d/2', 5);

        $this->assertStringNotContainsString('Secret plans', $html);
        $this->assertSame('noindex, nofollow', $this->meta($html, 'robots'));
    }

    #[Test]
    public function a_forum_closed_to_guests_keeps_its_groups_out_of_meta()
    {
        $this->app();
        $this->database()->table('group_permission')->where('group_id', Group::GUEST_ID)->where('permission', 'viewForum')->delete();

        $html = $this->page('/groups/public-open');

        $this->assertStringNotContainsString('About Public Open', $html);
        $this->assertSame('noindex, nofollow', $this->meta($html, 'robots'));
    }

    #[Test]
    public function the_meta_tags_are_escaped()
    {
        $this->app();
        $this->database()->table('social_groups')->where('id', 1)->update(['name' => 'A "quoted" <b>name</b>', 'description' => '"><script>alert(1)</script>']);

        $html = $this->page('/groups/public-open');

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<b>name</b>', $html);
        $this->assertSame('A "quoted" <b>name</b>', $this->meta($html, 'og:title'));
    }

    #[Test]
    public function a_group_page_costs_the_same_queries_with_one_thread_or_twenty()
    {
        $this->app();
        $db = $this->database();
        $now = Carbon::now();
        $count = function (?int $actor) use ($db): int {
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->page('/groups/public-open', $actor);
            $ours = array_filter(array_column($db->getQueryLog(), 'query'), fn (string $sql) => preg_match('/^select [^(]*? from [`"]\w*social_group/', $sql) === 1);
            $db->disableQueryLog();

            return count($ours);
        };

        $one = [null => $count(null), 1 => $count(1), 5 => $count(5)];
        for ($i = 10; $i < 29; $i++) {
            $db->table('social_group_discussions')->insert(['id' => $i, 'group_id' => 1, 'user_id' => 2, 'title' => "T$i", 'comment_count' => 1, 'last_posted_at' => $now, 'last_posted_user_id' => 2, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ($one as $actor => $queries) {
            $this->assertSame($queries, $count($actor ?: null), "Actor $actor: our tables cost $queries queries for one thread");
        }
        $this->assertSame(2, $one[null], 'The group, then its threads');
    }
}
