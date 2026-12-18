<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The user card's two rows: group badges on the profile page only (the
 * default), also on the card that opens from a post, or nowhere; and the
 * primary group picker on the member's own profile, or not. The forum payload
 * tells the card which.
 */
class CardRowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
    }

    /** @return array<string, mixed> */
    private function forum(): array
    {
        $response = $this->send($this->request('GET', '/api'));
        $this->assertSame(200, $response->getStatusCode());

        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function the_defaults_keep_what_members_see_today(): void
    {
        $forum = $this->forum();

        $this->assertSame('profile', $forum['socialGroupsCardBadges']);
        $this->assertTrue($forum['socialGroupsCardPicker']);
    }

    #[Test]
    public function each_row_follows_its_own_setting(): void
    {
        $this->setting('ernestdefoe-social-groups.card_badges', 'hidden');
        $this->setting('ernestdefoe-social-groups.card_primary_picker', '0');

        $forum = $this->forum();

        $this->assertSame('hidden', $forum['socialGroupsCardBadges']);
        $this->assertFalse($forum['socialGroupsCardPicker']);
    }
}
