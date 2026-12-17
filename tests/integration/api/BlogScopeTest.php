<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Console\PublishScheduledArticles;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The article scope hides what is not live from every query. These are the
 * places that must still reach those rows: the scheduler, counters and stats,
 * the editors' view of comments, moderation, and deleting a thread, a group
 * or a user.
 *
 * Group 1 is a blog: 2 owns it, 5 is its moderator (an editor), 3 follows it,
 * 1 is the forum admin.
 */
class BlogScopeTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-social-groups');
        $this->setting('ernestdefoe-social-groups.allow_blogs', '1');
        $this->seedGroups();
        $this->prepareDatabase(['social_group_members' => [['id' => 10, 'group_id' => 1, 'user_id' => 3, 'role' => 'member', 'joined_at' => Carbon::now()]]]);
    }

    /** @param array<string, mixed> $input */
    private function write(array $input = []): SocialGroupArticle
    {
        $this->app();
        $this->database()->table('social_groups')->where('id', 1)->update(['kind' => 'blog', 'publish_mode' => 'editors']);

        return $this->app()->getContainer()->make(ArticleWriter::class)
            ->create(SocialGroup::query()->findOrFail(1), User::query()->findOrFail(5), $input + ['title' => 'Trail notes', 'content' => 'Body words here', 'status' => 'published']);
    }

    private function setStatus(SocialGroupArticle $article, string $status, int $actor = 5): void
    {
        [$code, $body] = $this->json('PATCH', '/api/social-group-articles/'.$article->id, $actor, ['data' => ['type' => 'social-group-articles', 'id' => (string) $article->id, 'attributes' => ['status' => $status]]]);
        $this->assertSame(200, $code, json_encode($body));
    }

    private function reply(SocialGroupArticle $article, int $actor = 3): int
    {
        [$code, $body] = $this->json('POST', '/api/social-group-posts', $actor, ['data' => ['type' => 'social-group-posts', 'attributes' => ['discussionId' => $article->discussion_id, 'content' => 'A comment']]]);
        $this->assertSame(201, $code, json_encode($body));

        return (int) $body['data']['id'];
    }

    private function commentCount(SocialGroupArticle $article): int
    {
        return (int) $this->database()->table('social_group_discussions')->where('id', $article->discussion_id)->value('comment_count');
    }

    private function totalPosts(): int
    {
        [, $body] = $this->json('GET', '/api/sg-analytics/1', 2);

        return (int) $body['summary']['totalPosts'];
    }

    #[Test]
    public function group_stats_hold_still_while_an_article_goes_draft_and_back()
    {
        $article = $this->write();
        $this->reply($article);
        $before = $this->totalPosts();
        $comments = $this->commentCount($article);

        foreach (['unpublished', 'draft', 'published'] as $status) {
            $this->setStatus($article, $status);
            $this->assertSame($before, $this->totalPosts(), "Posts in the stats once $status");
            $this->assertSame($comments, $this->commentCount($article), "Comment count once $status");
        }
    }

    #[Test]
    public function a_comment_deleted_while_its_article_is_unpublished_still_lowers_the_count()
    {
        $article = $this->write();
        $post = $this->reply($article);
        $this->reply($article, 2);
        $count = $this->commentCount($article);
        $this->setStatus($article, 'unpublished');

        $this->assertSame(204, $this->json('DELETE', "/api/social-group-posts/$post", 1)[0], 'A forum moderator reaches it');
        $this->assertSame($count - 1, $this->commentCount($article));

        $this->setStatus($article, 'published');
        [, $body] = $this->json('GET', '/api/social-group-articles/'.$article->id, 3);
        $this->assertSame($count - 2, $body['data']['attributes']['commentCount'], 'The first post is the article, not a comment');
    }

    #[Test]
    public function editors_and_the_author_see_an_unpublished_articles_comments_and_followers_do_not()
    {
        $article = $this->write();
        $this->reply($article);
        $this->setStatus($article, 'unpublished');

        $list = fn (int $actor) => $this->json('GET', '/api/social-group-posts', $actor, [], ['discussionId' => $article->discussion_id]);

        [$code, $body] = $list(2);
        $this->assertSame(200, $code);
        $this->assertCount(2, $body['data'], 'The owner sees the body and the comment');
        $this->assertCount(2, $list(5)[1]['data'], 'The author too');

        [$code, $body] = $list(3);
        $this->assertSame(200, $code);
        $this->assertSame([], $body['data'], 'A follower sees nothing');
        $this->assertSame([], $this->json('GET', '/api/social-group-posts', null, [], ['discussionId' => $article->discussion_id])[1]['data'], 'Nor a guest');
    }

    #[Test]
    public function a_comments_author_cannot_reach_it_once_the_article_is_hidden()
    {
        $article = $this->write();
        $post = $this->reply($article);
        $this->setStatus($article, 'unpublished');

        $this->assertSame(404, $this->json('DELETE', "/api/social-group-posts/$post", 3)[0], 'Its own author once it is hidden');
    }

    #[Test]
    public function the_scheduler_publishes_a_due_article_and_tells_followers()
    {
        $article = $this->write(['status' => 'scheduled', 'publishAt' => Carbon::now()->addDay()->toIso8601String()]);
        $this->assertSame('scheduled', $article->status);
        $this->database()->table('social_group_articles')->where('id', $article->id)->update(['publish_at' => Carbon::now()->subMinute()]);

        $command = $this->app()->getContainer()->make(PublishScheduledArticles::class);
        $output = new BufferedOutput();
        $command->run(new ArrayInput([]), $output);

        $this->assertStringContainsString('Published 1', $output->fetch());
        $this->assertSame('published', $this->database()->table('social_group_articles')->where('id', $article->id)->value('status'));
        $this->assertSame(1, $this->database()->table('notifications')->where('type', 'socialGroupNewArticle')->where('user_id', 3)->count());
        $this->assertSame(0, $this->database()->table('notifications')->where('type', 'socialGroupNewArticle')->where('user_id', 5)->count(), 'Not the author');
    }

    #[Test]
    public function deleting_an_articles_thread_takes_the_article_with_it()
    {
        $article = $this->write();
        $this->reply($article);

        $this->assertSame(204, $this->json('DELETE', '/api/social-group-discussions/'.$article->discussion_id, 1)[0]);
        $this->assertSame(0, $this->database()->table('social_group_articles')->where('id', $article->id)->count());
        $this->assertSame(0, $this->database()->table('social_group_posts')->where('discussion_id', $article->discussion_id)->count());
    }

    #[Test]
    public function deleting_a_blog_removes_its_drafts_too()
    {
        $draft = $this->write(['status' => 'draft', 'title' => 'Hidden draft']);
        $live = $this->write(['title' => 'Live one']);

        $this->assertSame(204, $this->json('DELETE', '/api/social-groups/1', 1)[0]);

        foreach ([$draft, $live] as $article) {
            $this->assertSame(0, $this->database()->table('social_group_articles')->where('id', $article->id)->count(), $article->status);
            $this->assertSame(0, $this->database()->table('social_group_discussions')->where('id', $article->discussion_id)->count());
            $this->assertSame(0, $this->database()->table('social_group_posts')->where('discussion_id', $article->discussion_id)->count());
        }
    }

    #[Test]
    public function deleting_the_author_leaves_their_articles_readable_and_their_drafts_hidden()
    {
        $live = $this->write();
        $draft = $this->write(['status' => 'draft', 'title' => 'Zanzibar draft']);

        $this->assertSame(204, $this->json('DELETE', '/api/users/5', 1)[0]);

        [$code, $body] = $this->json('GET', '/api/social-group-articles/'.$live->id);
        $this->assertSame(200, $code, json_encode($body));
        $this->assertSame(404, $this->json('GET', '/api/social-group-articles/'.$draft->id)[0]);
        $this->assertSame(404, $this->json('GET', '/api/social-group-articles/'.$draft->id, 3)[0]);
        $this->assertSame(200, $this->json('GET', '/api/social-group-articles/'.$draft->id, 2)[0], 'The owner still reaches the draft');

        [$code, $body] = $this->json('GET', '/api/social-group-articles', 2, [], ['groupId' => 1, 'articleView' => 'drafts']);
        $this->assertSame(200, $code, json_encode($body));
        $this->assertStringContainsString('Zanzibar', json_encode($body), 'In the owner\'s drafts list');
    }
}
