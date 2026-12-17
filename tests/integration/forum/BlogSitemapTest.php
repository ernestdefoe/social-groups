<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * With fof/sitemap: public blogs and their live articles are listed; drafts
 * and private blogs never are.
 */
class BlogSitemapTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap', 'ernestdefoe-social-groups');
        $this->seedGroups();
    }

    /** Every <loc> of the sitemap, following an index to its parts. */
    private function sitemap(): string
    {
        $xml = (string) $this->send($this->request('GET', '/sitemap.xml'))->getBody();
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);
        $all = $xml;
        if (str_contains($xml, '<sitemapindex')) {
            foreach ($m[1] as $loc) {
                $all .= (string) $this->send($this->request('GET', (string) parse_url($loc, PHP_URL_PATH)))->getBody();
            }
        }

        return $all;
    }

    #[Test]
    public function public_blogs_and_live_articles_only()
    {
        $this->app();
        $this->database()->table('social_groups')->whereIn('id', [1, 2])->update(['kind' => 'blog']);
        $writer = $this->app()->getContainer()->make(ArticleWriter::class);
        $owner = User::query()->findOrFail(2);
        $writer->create(SocialGroup::query()->findOrFail(1), $owner, ['title' => 'Live piece', 'content' => 'x', 'status' => 'published']);
        $writer->create(SocialGroup::query()->findOrFail(1), $owner, ['title' => 'Draft piece', 'content' => 'x']);
        $writer->create(SocialGroup::query()->findOrFail(2), $owner, ['title' => 'Private piece', 'content' => 'x', 'status' => 'published']);

        $xml = $this->sitemap();

        $this->assertStringContainsString('/blogs/public-open</loc>', $xml);
        $this->assertStringContainsString('/blogs/public-open/live-piece</loc>', $xml);
        $this->assertStringNotContainsString('draft-piece', $xml);
        $this->assertStringNotContainsString('secret-club', $xml);
        $this->assertStringNotContainsString('private-piece', $xml);
    }
}
