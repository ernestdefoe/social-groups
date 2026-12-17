<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Writing on a blog: who may write, publish and edit in each publishing
 * mode, the forum's blog settings, scheduling, comments and deleting.
 *
 * Group 1 ("Public Open") is a blog here: 2 owns it, 5 is its moderator (an
 * editor), 6 is muted, 4 was removed, 3 is an outsider.
 */
class BlogArticleTest extends TestCase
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

    private function blog(string $mode = 'editors'): SocialGroup
    {
        $this->app();
        $this->database()->table('social_groups')->where('id', 1)->update(['kind' => 'blog', 'publish_mode' => $mode]);

        return SocialGroup::query()->findOrFail(1);
    }

    /** @param array<string, mixed> $input */
    private function write(int $actor, array $input, string $mode = 'editors'): SocialGroupArticle
    {
        $group = $this->blog($mode);

        return $this->app()->getContainer()->make(ArticleWriter::class)
            ->create($group, User::query()->findOrFail($actor), $input + ['title' => 'Trail notes', 'content' => 'Body words here']);
    }

    /** @return array{0: int, 1: array<string, mixed>|null} */
    private function post(int $actor, array $attributes): array
    {
        return $this->json('POST', '/api/social-group-articles', $actor, ['data' => ['type' => 'social-group-articles', 'attributes' => ['groupId' => 1, 'title' => 'Trail notes', 'content' => 'Body'] + $attributes]]);
    }

    #[Test]
    public function only_editors_write_on_an_editors_blog()
    {
        $this->blog('editors');

        $this->assertSame(403, $this->post(3, [])[0], 'A follower');
        [$status, $body] = $this->post(5, ['status' => 'published']);
        $this->assertSame(201, $status, json_encode($body));
        $this->assertSame('published', $body['data']['attributes']['status']);
        $this->assertSame('trail-notes', $body['data']['attributes']['slug']);
    }

    #[Test]
    public function followers_publish_on_an_all_followers_blog()
    {
        $this->blog('members');

        [$status, $body] = $this->post(3, ['status' => 'published']);
        $this->assertSame(201, $status, json_encode($body));
        $this->assertSame('published', $body['data']['attributes']['status']);
    }

    #[Test]
    public function muted_and_removed_followers_cannot_write()
    {
        $this->blog('members');

        $this->assertSame(403, $this->post(6, [])[0], 'Muted');
        $this->assertSame(403, $this->post(4, [])[0], 'Removed');
    }

    #[Test]
    public function with_approval_a_follower_submits_and_an_editor_publishes()
    {
        $article = $this->write(3, ['status' => 'published'], 'members_review');
        $this->assertSame('pending', $article->status, 'Asking to publish becomes a submission');

        $this->assertSame(403, $this->json('PATCH', '/api/social-group-articles/'.$article->id, 3, ['data' => ['type' => 'social-group-articles', 'id' => (string) $article->id, 'attributes' => ['status' => 'unpublished']]])[0]);

        [$status, $body] = $this->json('PATCH', '/api/social-group-articles/'.$article->id, 5, ['data' => ['type' => 'social-group-articles', 'id' => (string) $article->id, 'attributes' => ['status' => 'published']]]);
        $this->assertSame(200, $status, json_encode($body));
        $this->assertSame('published', $body['data']['attributes']['status']);
        $this->assertNotNull($body['data']['attributes']['publishedAt']);
    }

    #[Test]
    public function followers_cannot_edit_others_articles_by_default()
    {
        $article = $this->write(5, ['status' => 'published'], 'members');

        $this->assertSame(403, $this->patch($article, 3));
        $this->assertSame(200, $this->patch($article, 2), 'The owner always can');
    }

    #[Test]
    public function followers_edit_others_articles_where_the_forum_allows_it()
    {
        $this->setting('ernestdefoe-social-groups.members_edit_articles', '1');
        $article = $this->write(5, ['status' => 'published'], 'members');

        $this->assertSame(200, $this->patch($article, 3));
        $this->assertSame(403, $this->patch($article, 6), 'Not while muted');
    }

    private function patch(SocialGroupArticle $article, int $actor): int
    {
        return $this->json('PATCH', '/api/social-group-articles/'.$article->id, $actor, ['data' => ['type' => 'social-group-articles', 'id' => (string) $article->id, 'attributes' => ['summary' => "Edited by $actor"]]])[0];
    }

    /** @return array{0: int, 1: array<string, mixed>|null} */
    private function createBlog(int $actor, string $name): array
    {
        return $this->json('POST', '/api/social-groups', $actor, ['data' => ['type' => 'social-groups', 'attributes' => ['name' => $name, 'kind' => 'blog']]]);
    }

    #[Test]
    public function blogs_need_the_forum_setting()
    {
        $this->setting('ernestdefoe-social-groups.allow_blogs', '0');

        $this->assertSame(400, $this->createBlog(2, 'Off blog')[0], 'Blogs are off');
        $this->assertSame(201, $this->createBlog(1, 'Staff blog')[0], 'Forum staff are exempt');
    }

    #[Test]
    public function one_blog_per_member_by_default_also_when_switching()
    {
        $this->app();
        $this->database()->table('social_groups')->where('id', 3)->update(['kind' => 'blog']);

        $this->assertSame(400, $this->createBlog(3, 'Second blog')[0]);
        [$status] = $this->json('PATCH', '/api/social-groups/4', 3, ['data' => ['type' => 'social-groups', 'id' => '4', 'attributes' => ['kind' => 'blog']]]);
        $this->assertSame(400, $status, 'Switching a group counts too');
    }

    #[Test]
    public function the_limit_can_be_raised_or_lifted()
    {
        $this->setting('ernestdefoe-social-groups.blogs_per_member', '0');
        $this->app();
        $this->database()->table('social_groups')->where('id', 3)->update(['kind' => 'blog']);

        $this->assertSame(201, $this->createBlog(3, 'Second blog')[0]);
    }

    #[Test]
    public function switching_kind_keeps_every_post_and_article()
    {
        $article = $this->write(2, ['status' => 'published']);

        [$status] = $this->json('PATCH', '/api/social-groups/1', 2, ['data' => ['type' => 'social-groups', 'id' => '1', 'attributes' => ['kind' => 'group']]]);
        $this->assertSame(200, $status);

        $this->assertSame(200, $this->json('GET', '/api/social-group-articles/'.$article->id)[0], 'The article is still readable');
        $this->assertSame(200, $this->json('GET', '/api/social-group-discussions/1')[0], 'The old thread too');
    }

    #[Test]
    public function a_scheduled_article_is_readable_from_its_time_and_the_scheduler_tells_followers()
    {
        $article = $this->write(2, ['status' => 'scheduled', 'publishAt' => Carbon::now()->addDay()->toIso8601String()]);
        $this->assertSame('scheduled', $article->status);
        $this->assertSame(404, $this->json('GET', '/api/social-group-articles/'.$article->id)[0], 'Not before its time');

        $this->database()->table('social_group_articles')->where('id', $article->id)->update(['publish_at' => Carbon::now()->subMinute()]);
        $this->assertSame(200, $this->json('GET', '/api/social-group-articles/'.$article->id)[0], 'From its time, without the scheduler');

        $this->app()->getContainer()->make(\ErnestDefoe\SocialGroups\Console\PublishScheduledArticles::class)
            ->run(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());

        $this->assertSame('published', SocialGroupArticle::query()->find($article->id)->status);
        $notified = $this->database()->table('notifications')->where('type', 'socialGroupNewArticle')->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame([3, 5, 6], $notified, 'Followers, not the author, not the removed member');
    }

    #[Test]
    public function drafts_tell_nobody_and_publishing_tells_followers_once()
    {
        $article = $this->write(2, ['status' => 'draft']);
        $this->assertSame(0, $this->database()->table('notifications')->where('type', 'socialGroupNewArticle')->count());

        $writer = $this->app()->getContainer()->make(ArticleWriter::class);
        $writer->update($article, User::query()->findOrFail(2), ['status' => 'published']);
        $writer->update($article->refresh(), User::query()->findOrFail(2), ['status' => 'unpublished']);
        $writer->update($article->refresh(), User::query()->findOrFail(2), ['status' => 'published']);

        $this->assertSame(3, $this->database()->table('notifications')->where('type', 'socialGroupNewArticle')->count(), 'Three followers, once each');
    }

    #[Test]
    public function an_article_without_comments_takes_no_replies()
    {
        $article = $this->write(2, ['status' => 'published', 'commentsEnabled' => false]);

        [$status] = $this->json('POST', '/api/social-group-posts', 5, ['data' => ['type' => 'social-group-posts', 'attributes' => ['discussionId' => $article->discussion_id, 'content' => 'A comment']]]);
        $this->assertNotSame(201, $status);
    }

    #[Test]
    public function a_blog_takes_articles_not_posts_and_the_directory_filters_by_kind()
    {
        $this->blog();

        [$status] = $this->json('POST', '/api/social-group-discussions', 2, ['data' => ['type' => 'social-group-discussions', 'attributes' => ['groupId' => 1, 'content' => 'A plain post']]]);
        $this->assertSame(403, $status);

        [, $blogs] = $this->json('GET', '/api/social-groups', null, [], ['groupKind' => 'blog']);
        $this->assertSame(['Public Open'], array_column(array_column($blogs['data'], 'attributes'), 'name'));
        [, $groups] = $this->json('GET', '/api/social-groups', null, [], ['groupKind' => 'group']);
        $this->assertNotContains('Public Open', array_column(array_column($groups['data'], 'attributes'), 'name'));
    }

    #[Test]
    public function slugs_are_free_in_their_blog_and_never_a_blog_path()
    {
        $a = $this->write(2, ['title' => 'New']);
        $b = $this->write(2, ['title' => 'Trail notes']);
        $c = $this->write(2, ['title' => 'Trail notes']);

        $this->assertSame('article-new', $a->slug);
        $this->assertSame('trail-notes', $b->slug);
        $this->assertSame('trail-notes-2', $c->slug);
    }

    #[Test]
    public function deleting_an_article_removes_its_thread_and_posts()
    {
        $article = $this->write(2, ['status' => 'draft']);

        $this->assertSame(204, $this->json('DELETE', '/api/social-group-articles/'.$article->id, 2)[0]);
        $this->assertSame(0, $this->database()->table('social_group_articles')->where('id', $article->id)->count());
        $this->assertSame(0, $this->database()->table('social_group_discussions')->where('id', $article->discussion_id)->count());
        $this->assertSame(0, $this->database()->table('social_group_posts')->where('discussion_id', $article->discussion_id)->count());
    }
}
