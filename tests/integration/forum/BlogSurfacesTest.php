<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Where a blog shows outside its own pages: page meta, RSS, the sitemap,
 * the Home feed and search. Group 1 ("Public Open") and group 2 ("Secret
 * Club", private) are blogs here, each with one live article and one draft.
 */
class BlogSurfacesTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    private SocialGroupArticle $live;

    private SocialGroupArticle $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->setting('ernestdefoe-social-groups.home_feed', '1');
        $this->seedGroups();
    }

    private function seed(): void
    {
        $this->app();
        $this->database()->table('social_groups')->whereIn('id', [1, 2])->update(['kind' => 'blog', 'tagline' => 'Notes from the trail']);
        $writer = $this->app()->getContainer()->make(ArticleWriter::class);
        $owner = User::query()->findOrFail(2);
        $public = SocialGroup::query()->findOrFail(1);
        $private = SocialGroup::query()->findOrFail(2);

        $this->live = $writer->create($public, $owner, ['title' => 'Planning a long run', 'content' => 'Start slow and stay steady', 'summary' => 'How we plan long runs', 'seoTitle' => 'Long run planning', 'status' => 'published']);
        $this->draft = $writer->create($public, $owner, ['title' => 'Unfinished thoughts', 'content' => 'Not ready yet']);
        $writer->create($private, $owner, ['title' => 'Members only piece', 'content' => 'For members', 'status' => 'published']);
    }

    private function page(string $path, ?int $actor = null): string
    {
        $response = $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : []));
        $this->assertSame(200, $response->getStatusCode(), $path);

        return (string) $response->getBody();
    }

    private function meta(string $html, string $name): ?string
    {
        $head = substr($html, 0, (int) strpos($html, '</head>'));

        return preg_match('/<meta (?:name|property)="'.preg_quote($name, '/').'" content="([^"]*)"/', $head, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
    }

    #[Test]
    public function a_blog_page_describes_the_blog_and_links_its_live_articles()
    {
        $this->seed();
        $html = $this->page('/blogs/public-open');

        $this->assertStringContainsString('rel="canonical" href="http://localhost/blogs/public-open"', $html);
        $this->assertStringContainsString('href="http://localhost/blogs/public-open/planning-a-long-run">Planning a long run</a>', $html);
        $this->assertStringNotContainsString('Unfinished', $html);

        $this->assertStringContainsString('rel="canonical" href="http://localhost/blogs/public-open"', $this->page('/groups/public-open'), 'The group address points to the blog');
    }

    #[Test]
    public function an_article_page_describes_the_article()
    {
        $this->seed();
        $html = $this->page('/blogs/public-open/planning-a-long-run');

        $this->assertSame('Long run planning - Public Open', $this->meta($html, 'og:title'), 'The SEO title wins');
        $this->assertSame('How we plan long runs', $this->meta($html, 'description'), 'Then the summary');
        $this->assertSame('article', $this->meta($html, 'og:type'));
        $this->assertNull($this->meta($html, 'robots'));
        $this->assertStringContainsString('<h1>Planning a long run</h1>', $html);

        $thread = $this->page('/groups/public-open/d/'.$this->live->discussion_id);
        $this->assertStringContainsString('rel="canonical" href="http://localhost/blogs/public-open/planning-a-long-run"', $thread, 'The thread points to its article');
    }

    #[Test]
    public function a_draft_page_is_empty_and_noindex_even_for_its_editors()
    {
        $this->seed();

        foreach ([null, 2] as $actor) {
            $html = $this->page('/blogs/public-open/'.$this->draft->slug, $actor);
            $this->assertStringNotContainsString('Unfinished', $html);
            $this->assertStringNotContainsString('Not ready yet', $html);
            $this->assertSame('noindex, nofollow', $this->meta($html, 'robots'));
        }
    }

    #[Test]
    public function rss_lists_live_articles_of_public_blogs_only()
    {
        $this->seed();

        $rss = (string) $this->send($this->request('GET', '/blogs/public-open/feed.rss'))->getBody();
        $this->assertStringContainsString('<link>http://localhost/blogs/public-open/planning-a-long-run</link>', $rss);
        $this->assertStringContainsString('<description>How we plan long runs</description>', $rss);
        $this->assertStringNotContainsString('Unfinished', $rss);

        $private = $this->send($this->request('GET', '/blogs/secret-club/feed.rss'));
        $this->assertSame(403, $private->getStatusCode());
        $this->assertStringNotContainsString('Members only', (string) $private->getBody());
    }

    #[Test]
    public function the_home_feed_and_search_link_articles_to_their_pages()
    {
        $this->setting('ernestdefoe-social-groups.global_search', '1');
        $this->seed();

        [, $feed] = $this->json('GET', '/api/sg-home-feed');
        $item = collect($feed['data'])->first(fn ($r) => $r['type'] === 'social-group-discussions' && $r['id'] === (string) $this->live->discussion_id);
        $this->assertNotNull($item);
        $this->assertSame('planning-a-long-run', $item['attributes']['articleSlug']);
        $this->assertStringNotContainsString('Unfinished', json_encode($feed));
        $this->assertStringNotContainsString('Members only', json_encode($feed));
    }

    #[Test]
    public function the_group_feed_leaves_articles_to_the_articles_tab()
    {
        $this->seed();

        [, $body] = $this->json('GET', '/api/social-group-discussions', 2, [], ['groupId' => 1]);
        $this->assertNotContains('Planning a long run', array_column(array_column($body['data'], 'attributes'), 'title'));
        $this->assertContains('Hello public', array_column(array_column($body['data'], 'attributes'), 'title'), 'Earlier posts stay');
    }
}
