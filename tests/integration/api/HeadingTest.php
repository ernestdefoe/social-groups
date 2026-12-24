<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Extend;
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
        // What BBCode and Scribe add to a real forum's formatter.
        $this->extend((new Extend\Formatter())->configure(function ($config) {
            $config->BBCodes->addFromRepository('B');
            $config->HTMLElements->allowElement('p');
            $config->HTMLElements->allowElement('strong');
        }));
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

    #[Test]
    public function the_first_words_are_taken_without_their_markup()
    {
        $this->assertSame('Saturday at noon', $this->post(['content' => '[b]Saturday[/b] at   noon'])['title']);
    }

    #[Test]
    public function the_first_words_of_html_from_scribe_are_taken_without_tags()
    {
        $this->assertSame('Saturday at noon', $this->post(['content' => '<p><strong>Saturday</strong> at noon</p>'])['title']);
    }

    #[Test]
    public function names_older_versions_took_with_their_markup_read_plain()
    {
        $this->app();
        $now = \Carbon\Carbon::now();
        foreach ([
            [40, '<p>Scribe <strong>check</strong> &amp; more</p>', false],
            [41, 'Run **short steps** and [b]lean[/b]', false],
            [42, 'x <y and z', false],
            [43, 'Our **own** heading', true],
            [44, 'Keep **short steps**, please', false],
            [45, 'Is it **good**?', false],
            [46, '[b]Rule[/b]: be kind', false],
            [47, 'un**believ**able', false],
            [48, '<p>One</p><p>Two</p>', false],
        ] as [$id, $title, $heading]) {
            $this->database()->table('social_group_discussions')->insert(['id' => $id, 'group_id' => 1, 'user_id' => 2, 'title' => $title, 'has_heading' => $heading, 'comment_count' => 1, 'last_posted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        }

        $title = fn (int $id) => $this->json('GET', "/api/social-group-discussions/$id", 2)[1]['data']['attributes']['title'];

        $this->assertSame('Scribe check & more', $title(40));
        $this->assertSame('Run short steps and lean', $title(41));
        $this->assertSame('x <y and z', $title(42), 'plain text is left alone');
        $this->assertSame('Our **own** heading', $title(43), 'a written heading is shown as written');
        // Marks inside a line leave no gap; what separates lines leaves a space.
        $this->assertSame('Keep short steps, please', $title(44));
        $this->assertSame('Is it good?', $title(45));
        $this->assertSame('Rule: be kind', $title(46));
        $this->assertSame('unbelievable', $title(47));
        $this->assertSame('One Two', $title(48));
    }
}
