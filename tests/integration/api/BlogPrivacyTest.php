<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Tests\integration\CommitsForFulltext;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * 🚨 An article that is not live (draft, pending, scheduled for later,
 * unpublished) reaches nobody but its author and its blog's editors, on
 * every surface that lists or shows group content. One test per surface,
 * each asked as a guest, an outsider, a removed member and a plain follower.
 *
 * Group 1 is a blog: 2 owns it, 5 is an editor, 6 a plain follower,
 * 4 was removed, 3 is an outsider. Every secret article's words contain
 * "Zanzibar", which nothing else does.
 */
class BlogPrivacyTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;
    use CommitsForFulltext;

    private const OUTSIDERS = [0 => 'guest', 3 => 'outsider', 4 => 'removed member', 6 => 'plain follower'];

    /** @var array<string, SocialGroupArticle> */
    private array $secret = [];

    private SocialGroupArticle $live;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->setting('ernestdefoe-social-groups.allow_blogs', '1');
        $this->setting('ernestdefoe-social-groups.global_search', '1');
        $this->setting('ernestdefoe-social-groups.home_feed', '1');
        $this->seedGroups();
    }

    private function seedArticles(): void
    {
        $this->app();
        $this->database()->table('social_groups')->where('id', 1)->update(['kind' => 'blog', 'publish_mode' => 'members_review']);
        $this->database()->table('social_group_members')->where('id', 3)->update(['muted_at' => null]);
        $group = SocialGroup::query()->findOrFail(1);
        $writer = $this->app()->getContainer()->make(ArticleWriter::class);
        $as = fn (int $id) => User::query()->findOrFail($id);

        $this->live = $writer->create($group, $as(2), ['title' => 'Open trail notes', 'content' => 'Everyone may read this', 'status' => 'published']);
        $this->secret['draft'] = $writer->create($group, $as(5), ['title' => 'Zanzibar draft', 'content' => 'Zanzibar draft words', 'summary' => 'Zanzibar summary']);
        $this->secret['scheduled'] = $writer->create($group, $as(5), ['title' => 'Zanzibar later', 'content' => 'Zanzibar later words', 'status' => 'scheduled', 'publishAt' => Carbon::now()->addDays(2)->toIso8601String()]);
        $this->secret['pending'] = $writer->create($group, $as(6), ['title' => 'Zanzibar submitted', 'content' => 'Zanzibar submitted words', 'status' => 'published']);
        $unpublished = $writer->create($group, $as(2), ['title' => 'Zanzibar taken down', 'content' => 'Zanzibar taken down words', 'status' => 'published']);
        $this->secret['unpublished'] = $writer->update($unpublished, $as(2), ['status' => 'unpublished']);

        $this->assertSame('pending', $this->secret['pending']->status, 'A follower asking to publish only submits');
        $this->commitForFulltext();
    }

    private function body(string $method, string $path, int $actor, array $query = []): string
    {
        [$status, $body] = $this->json($method, $path, $actor ?: null, [], $query);
        $this->assertSame(200, $status, "$path: ".json_encode($body));

        return json_encode($body);
    }

    private function assertNoSecret(string $text, string $who, string $where): void
    {
        $this->assertStringNotContainsString('Zanzibar', $text, "$who sees a hidden article on $where");
    }

    #[Test]
    public function article_listings_and_pages()
    {
        $this->seedArticles();

        foreach (self::OUTSIDERS as $actor => $who) {
            foreach (['', 'drafts', 'scheduled', 'pending', 'unpublished'] as $view) {
                if ($actor === 6 && $view === 'pending') {
                    continue; /* Their own submission: see the next test. */
                }
                $this->assertNoSecret($this->body('GET', '/api/social-group-articles', $actor, ['groupId' => 1] + ($view ? ['articleView' => $view] : [])), $who, "the $view list");
            }
            foreach ($this->secret as $kind => $article) {
                if ($actor === (int) $article->user_id) {
                    continue;
                }
                [$status] = $this->json('GET', '/api/social-group-articles/'.$article->id, $actor ?: null);
                $this->assertSame(404, $status, "$who opens the $kind article");
                $this->assertNoSecret($this->body('GET', '/api/social-group-articles', $actor, ['groupId' => 1, 'articleSlug' => $article->slug]), $who, "a $kind slug lookup");
            }
        }

        [, $live] = $this->json('GET', '/api/social-group-articles', null, [], ['groupId' => 1]);
        $this->assertSame(['Open trail notes'], array_column(array_column($live['data'], 'attributes'), 'title'));
    }

    #[Test]
    public function authors_and_editors_see_what_is_theirs_to_see()
    {
        $this->seedArticles();

        foreach ([2 => 'owner', 5 => 'editor', 1 => 'admin'] as $actor => $who) {
            foreach ($this->secret as $kind => $article) {
                $this->assertSame(200, $this->json('GET', '/api/social-group-articles/'.$article->id, $actor)[0], "$who opens the $kind article");
            }
        }

        $this->assertSame(200, $this->json('GET', '/api/social-group-articles/'.$this->secret['pending']->id, 6)[0], 'Its author');
        [$status, $mine] = $this->json('GET', '/api/social-group-articles', 6, [], ['groupId' => 1, 'articleView' => 'pending']);
        $this->assertSame(200, $status, json_encode($mine));
        $this->assertSame(['Zanzibar submitted'], array_column(array_column($mine['data'], 'attributes'), 'title'));
        [, $theirs] = $this->json('GET', '/api/social-group-articles', 6, [], ['groupId' => 1, 'articleView' => 'drafts']);
        $this->assertSame([], $theirs['data'], 'Not an editor\'s draft');
    }

    #[Test]
    public function threads_posts_and_the_group_feed()
    {
        $this->seedArticles();

        foreach (self::OUTSIDERS + [2 => 'owner', 5 => 'editor'] as $actor => $who) {
            $editor = in_array($actor, [2, 5], true);
            foreach ($this->secret as $kind => $article) {
                $this->assertSame(404, $this->json('GET', '/api/social-group-discussions/'.$article->discussion_id, $actor ?: null)[0], "$who opens the $kind article's thread");
                $posts = $this->body('GET', '/api/social-group-posts', $actor, ['discussionId' => $article->discussion_id]);
                if ($editor || ($actor === 6 && $kind === 'pending')) {
                    /* The same rule as the article itself: its editors and its author read its comments. */
                    $this->assertStringContainsString('Zanzibar', $posts, "$who reads the $kind article's posts");
                } else {
                    $this->assertNoSecret($posts, $who, "the $kind article's posts");
                }
            }
            $this->assertNoSecret($this->body('GET', '/api/social-group-discussions', $actor, ['groupId' => 1]), $who, 'the group feed');
        }
    }

    #[Test]
    public function search_the_home_feed_and_notifications()
    {
        $this->seedArticles();

        foreach (self::OUTSIDERS + [2 => 'owner', 5 => 'editor'] as $actor => $who) {
            $this->assertNoSecret($this->body('GET', '/api/social-group-discussions', $actor, ['sgSearch' => 'zanzibar']), $who, 'search');
            $this->assertNoSecret($this->body('GET', '/api/sg-home-feed', $actor), $who, 'the Home feed');
            if ($actor) {
                $this->assertNoSecret($this->body('GET', '/api/notifications', $actor), $who, 'notifications');
            }
        }
    }

    #[Test]
    public function page_titles_and_meta()
    {
        $this->seedArticles();

        foreach (self::OUTSIDERS as $actor => $who) {
            foreach ($this->secret as $kind => $article) {
                foreach (['/groups/public-open/d/'.$article->discussion_id, '/blogs/public-open/'.$article->slug, '/blogs/public-open'] as $path) {
                    $html = (string) $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : []))->getBody();
                    $this->assertNoSecret($html, $who, $path);
                }
            }
        }
    }
}
