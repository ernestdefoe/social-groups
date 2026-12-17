<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * A post's optional title: shown as a heading when the author wrote one,
 * kept only for links and meta when it was taken from the first words.
 */
class HeadingTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->seedGroups();
    }

    /** @return array<string, mixed> */
    private function post(array $attributes): array
    {
        [$status, $body] = $this->json('POST', '/api/social-group-discussions', 2, ['data' => ['type' => 'social-group-discussions', 'attributes' => ['groupId' => 1] + $attributes]]);
        $this->assertSame(201, $status, json_encode($body));

        return $body['data']['attributes'];
    }

    #[Test]
    public function a_written_title_is_a_heading()
    {
        $made = $this->post(['title' => "  Our   spring\nmeetup  ", 'content' => 'Saturday at noon']);

        $this->assertSame('Our spring meetup', $made['title']);
        $this->assertTrue($made['hasHeading']);
    }

    #[Test]
    public function without_one_the_first_words_stand_in_but_are_no_heading()
    {
        $made = $this->post(['content' => 'Saturday at noon']);

        $this->assertSame('Saturday at noon', $made['title']);
        $this->assertFalse($made['hasHeading']);
    }

    #[Test]
    public function a_blank_title_is_no_title()
    {
        $made = $this->post(['title' => '   ', 'content' => 'Saturday at noon']);

        $this->assertSame('Saturday at noon', $made['title']);
        $this->assertFalse($made['hasHeading']);
    }
}
