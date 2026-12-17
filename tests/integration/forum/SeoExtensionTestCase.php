<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * fof/seo and ernestdefoe/seo write robots, Open Graph and schema.org on every
 * page after the route content has run. The group pages go through their
 * drivers, so a private group's noindex survives and no tag appears twice.
 */
abstract class SeoExtensionTestCase extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension(...$this->seoExtensions(), ...['ernestdefoe-social-groups']);
        $this->seedGroups();
    }

    /** @return list<string> */
    abstract protected function seoExtensions(): array;

    private function head(string $path, ?int $actor = null): string
    {
        $response = $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : []));
        $this->assertSame(200, $response->getStatusCode(), $path);
        $html = (string) $response->getBody();

        return substr($html, 0, (int) strpos($html, '</head>'));
    }

    /** @return list<string> */
    private function all(string $head, string $name): array
    {
        preg_match_all('/<meta (?:name|property)="'.preg_quote($name, '/').'" content="([^"]*)"/', $head, $matches);

        return array_map(fn (string $v) => html_entity_decode($v, ENT_QUOTES), $matches[1]);
    }

    #[Test]
    public function a_private_group_stays_noindex_under_fof_seo()
    {
        foreach (['/groups/secret-club', '/groups/secret-club/d/2'] as $path) {
            $head = $this->head($path);

            $this->assertSame(['noindex, nofollow'], $this->all($head, 'robots'), $path);
            $this->assertStringNotContainsString('Secret', $head, $path);
            $this->assertStringNotContainsString('About Secret Club', $head);
        }
    }

    #[Test]
    public function a_public_group_has_one_set_of_tags()
    {
        $head = $this->head('/groups/public-open');

        $this->assertSame(['Public Open'], $this->all($head, 'og:title'));
        $this->assertSame(['About Public Open'], $this->all($head, 'description'));
        $this->assertSame(['About Public Open'], $this->all($head, 'og:description'));
        $this->assertSame(['index, follow'], $this->all($head, 'robots'));
        $this->assertSame(1, substr_count($head, 'rel="canonical"'));
        $this->assertStringContainsString('"@type":"CollectionPage"', $head);
    }

    #[Test]
    public function a_public_thread_is_a_forum_posting()
    {
        $head = $this->head('/groups/public-open/d/1');

        $this->assertSame(['Hello public - Public Open'], $this->all($head, 'og:title'));
        $this->assertSame(['Welcome everyone'], $this->all($head, 'description'));
        $this->assertStringContainsString('"@type":"DiscussionForumPosting"', $head);
    }
}
