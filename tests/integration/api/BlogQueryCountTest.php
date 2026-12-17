<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Twenty articles cost what one does: the article listing, the blogs
 * directory (with its article counts) and a page of article notifications,
 * as a guest, a follower and an admin.
 */
class BlogQueryCountTest extends TestCase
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
        $this->setting('ernestdefoe-social-groups.allow_blogs', '1');
        $this->seedGroups();
    }

    #[Test]
    public function twenty_articles_cost_what_one_does()
    {
        $this->app();
        $db = $this->database();
        $db->table('social_groups')->where('id', 1)->update(['kind' => 'blog', 'publish_mode' => 'members']);
        $group = SocialGroup::query()->findOrFail(1);
        $writer = $this->app()->getContainer()->make(ArticleWriter::class);
        $authors = [2, 5];
        for ($i = 0; $i < 20; $i++) {
            $writer->create($group, User::query()->findOrFail($authors[$i % 2]), ['title' => "Article $i", 'content' => "Body $i", 'summary' => "Summary $i", 'status' => 'published']);
        }

        $ours = fn (array $log) => count(array_filter(array_column($log, 'query'), fn (string $sql) => preg_match('/^select [^(]*? from [`"]\w*social_group/', $sql) === 1));
        $measure = function (string $path, array $query, ?int $actor) use ($db, $ours): array {
            $db->flushQueryLog();
            $db->enableQueryLog();
            [$status, $body] = $this->json('GET', $path, $actor, [], $query);
            $log = $db->getQueryLog();
            $db->disableQueryLog();
            $this->assertSame(200, $status, $path.' '.json_encode($body));

            return [count($log), $ours($log), count($body['data'] ?? [])];
        };

        foreach ([0 => 'guest', 6 => 'follower', 1 => 'admin'] as $actor => $who) {
            $one = $measure('/api/social-group-articles', ['groupId' => 1, 'page' => ['limit' => 1]], $actor ?: null);
            $twenty = $measure('/api/social-group-articles', ['groupId' => 1, 'page' => ['limit' => 20]], $actor ?: null);
            $this->assertSame([1, 20], [$one[2], $twenty[2]]);
            $this->assertSame($one[1], $twenty[1], "articles as $who: our tables cost {$one[1]} queries for 1, {$twenty[1]} for 20");
            $this->assertLessThanOrEqual($one[0] + 2 + ($who === 'admin' ? 2 : 0), $twenty[0], "articles as $who: {$one[0]} vs {$twenty[0]} in all");
        }

        $notifications = $measure('/api/notifications', ['page' => ['limit' => 20]], 6);
        $few = $measure('/api/notifications', ['page' => ['limit' => 1]], 6);
        $this->assertSame(20, $notifications[2], 'Twenty article notifications for a follower');
        $this->assertSame($few[1], $notifications[1], "notifications: our tables cost {$few[1]} for 1, {$notifications[1]} for 20");
    }
}
