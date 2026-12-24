<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Gdpr\GroupContent;
use ErnestDefoe\SocialGroups\Gdpr\GroupContentExport;
use ErnestDefoe\SocialGroups\Integration\Gdpr\SocialGroupsData;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Tests\integration\SeedsGroups;
use Flarum\Gdpr\DataProcessor;
use Flarum\Gdpr\Jobs\ErasureJob;
use Flarum\Gdpr\Models\ErasureRequest;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * flarum/gdpr: what a member's export holds, and what anonymizing and
 * deleting them does to their group content and everyone else's.
 *
 * On top of the shared seed (2 creates groups 1 and 2; thread 1 has 2's post
 * 1 and 5's post 2; thread 2 has only 2's post 3): 6 replies under 2's post,
 * 2 replies under 5's post, 2 reacts to 5's post and 5 to 2's, a poll in
 * thread 1 with a vote from each, a reply notification about 2's post, a
 * pending join request and a primary group for 2, and in blog 3 a draft
 * article by 3 that 2 never sees. Erasing 2 keeps 6's reply (it moves up
 * to the thread).
 */
class GdprTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use SeedsGroups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-gdpr', 'ernestdefoe-social-groups');
        $this->seedGroups();
        $now = Carbon::now();
        $this->prepareDatabase([
            'social_group_posts' => [
                ['id' => 4, 'discussion_id' => 1, 'group_id' => 1, 'user_id' => 6, 'parent_post_id' => 1, 'content' => 'Under the welcome', 'created_at' => $now->copy()->addSeconds(2), 'updated_at' => $now],
                ['id' => 5, 'discussion_id' => 1, 'group_id' => 1, 'user_id' => 2, 'parent_post_id' => 2, 'content' => 'You are welcome', 'created_at' => $now->copy()->addSeconds(3), 'updated_at' => $now],
            ],
            'social_group_post_reactions' => [
                ['post_id' => 2, 'user_id' => 2, 'reaction' => 'like'],
                ['post_id' => 1, 'user_id' => 5, 'reaction' => 'love'],
            ],
            'sg_polls' => [['id' => 1, 'discussion_id' => 1, 'question' => 'Trail or road?', 'created_at' => $now, 'updated_at' => $now]],
            'sg_poll_options' => [['id' => 1, 'poll_id' => 1, 'text' => 'Trail'], ['id' => 2, 'poll_id' => 1, 'text' => 'Road']],
            'sg_poll_votes' => [['id' => 1, 'poll_id' => 1, 'option_id' => 1, 'user_id' => 2], ['id' => 2, 'poll_id' => 1, 'option_id' => 2, 'user_id' => 5]],
            'notifications' => [
                ['id' => 3, 'user_id' => 2, 'from_user_id' => 6, 'type' => 'socialGroupNewReply', 'subject_id' => 4, 'created_at' => $now],
                ['id' => 1, 'user_id' => 5, 'from_user_id' => 2, 'type' => 'socialGroupNewReply', 'subject_id' => 5, 'created_at' => $now],
                ['id' => 2, 'user_id' => 6, 'from_user_id' => 5, 'type' => 'socialGroupNewReply', 'subject_id' => 2, 'created_at' => $now],
            ],
            'social_group_join_requests' => [['id' => 1, 'group_id' => 3, 'user_id' => 2, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]],
            'social_group_user_primary' => [['user_id' => 2, 'group_id' => 1]],
        ]);
    }

    private function content(): GroupContent
    {
        return $this->app()->getContainer()->make(GroupContent::class);
    }

    private function user(int $id): User
    {
        return User::query()->findOrFail($id);
    }

    /** An article by 2 in group 1 as a blog, with a comment from 5. */
    private function article(string $status = 'published'): SocialGroupArticle
    {
        $this->setting('ernestdefoe-social-groups.allow_blogs', '1');
        $this->app();
        $this->database()->table('social_groups')->where('id', 1)->update(['kind' => 'blog']);
        $article = $this->app()->getContainer()->make(ArticleWriter::class)
            ->create(SocialGroup::query()->findOrFail(1), $this->user(2), ['title' => 'Zanzibar notes', 'content' => 'Zanzibar body', 'status' => $status]);
        $this->database()->table('social_group_posts')->insert(['discussion_id' => $article->discussion_id, 'group_id' => 1, 'user_id' => 5, 'content' => 'Nice one', 'created_at' => Carbon::now()->addMinute(), 'updated_at' => Carbon::now()]);

        return $article;
    }

    private function rows(string $table, array $where = []): int
    {
        return $this->database()->table($table)->where($where)->count();
    }

    #[Test]
    public function the_data_type_is_registered_and_exports_a_file()
    {
        $this->app();
        $this->assertArrayHasKey(SocialGroupsData::class, $this->app()->getContainer()->make(DataProcessor::class)->types());

        $type = $this->app()->getContainer()->make(SocialGroupsData::class, ['user' => $this->user(2), 'erasureRequest' => null]);
        $files = $type->export();
        $this->assertSame(['social-groups/social-groups.json'], array_keys($files[0]));
        $this->assertStringContainsString('Welcome everyone', $files[0]['social-groups/social-groups.json']);
    }

    #[Test]
    public function the_export_holds_everything_they_made_and_nothing_of_anyone_elses()
    {
        $this->article('draft');
        $data = (new GroupContentExport())->export($this->user(2));

        $this->assertSame(['Public Open', 'Secret Club'], array_column($data['groups_created'], 'name'));
        $this->assertSame(['Public Open', 'Secret Club'], array_column($data['memberships'], 'group'));
        $this->assertSame(['Approval Needed'], array_column($data['join_requests'], 'group'));
        $this->assertSame(['Hello public', 'Secret plans', 'Zanzibar notes'], array_column($data['threads'], 'title'), 'A draft article is theirs too');
        $this->assertSame(['draft'], array_column($data['articles'], 'status'));
        $this->assertSame(['Welcome everyone', 'The secret', 'You are welcome', 'Zanzibar body'], array_column($data['posts'], 'content'));
        $this->assertSame([['post_id' => 2, 'reaction' => 'like']], array_map(fn ($r) => ['post_id' => (int) $r['post_id'], 'reaction' => $r['reaction']], $data['reactions']));
        $this->assertSame([['question' => 'Trail or road?', 'choice' => 'Trail']], array_map(fn ($v) => ['question' => $v['question'], 'choice' => $v['choice']], $data['poll_votes']));
        $this->assertSame('Public Open', $data['primary_group']);

        $text = json_encode($data);
        foreach (['Thanks!', 'Under the welcome', 'Nice one'] as $theirs) {
            $this->assertStringNotContainsString($theirs, $text, 'Someone else\'s post');
        }
    }

    #[Test]
    public function anonymizing_keeps_their_content_and_withdraws_a_pending_request()
    {
        $this->content()->anonymize($this->user(2));

        $this->assertSame(0, $this->rows('social_group_join_requests'));
        $this->assertSame(3, $this->rows('social_group_posts', ['user_id' => 2]));
        $this->assertSame(2, $this->rows('social_group_members', ['user_id' => 2]));
        $this->assertSame(1, $this->rows('sg_poll_votes', ['user_id' => 2]));
    }

    #[Test]
    public function deleting_removes_what_they_wrote_and_keeps_everyone_elses()
    {
        $article = $this->article();
        $this->content()->erase($this->user(2));

        $this->assertSame(0, $this->rows('social_group_posts', ['user_id' => 2]));
        $reply = $this->database()->table('social_group_posts')->where('id', 4)->first();
        $this->assertNotNull($reply, 'Another member\'s reply under their post stays');
        $this->assertNull($reply->parent_post_id, 'It moves up to the thread');
        $this->assertSame(1, $this->rows('social_group_posts', ['id' => 2]), 'Others\' posts stay');

        $this->assertSame(0, $this->rows('social_group_articles', ['id' => $article->id]), 'Their article, whole');
        $this->assertSame(0, $this->rows('social_group_discussions', ['id' => $article->discussion_id]));
        $this->assertSame(0, $this->rows('social_group_posts', ['discussion_id' => $article->discussion_id]));

        $thread = $this->database()->table('social_group_discussions')->where('id', 1)->first();
        $this->assertNotNull($thread, 'A thread with others\' posts left stays');
        $this->assertSame(2, (int) $thread->comment_count, '5\'s post and 6\'s reply');
        $this->assertSame(6, (int) $thread->last_posted_user_id);
        $this->assertSame(0, $this->rows('social_group_discussions', ['id' => 2]), 'A thread left empty goes');

        $this->assertSame(0, $this->rows('social_group_post_reactions', ['user_id' => 2]));
        $this->assertSame(0, $this->rows('social_group_post_reactions', ['post_id' => 1]));
        $this->assertSame(1, $this->rows('sg_poll_votes'), 'Only 5\'s vote is left');
        $this->assertSame(1, $this->rows('sg_polls'), 'The poll stays in the thread that stays');
        $this->assertSame([2, 3], $this->database()->table('notifications')->where('type', '!=', 'socialGroupOwner')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(), 'Only notifications about posts that are left (3 is addressed to them: core removes it with the account)');
        $this->assertSame(0, $this->rows('social_group_join_requests'));
        $this->assertSame(0, $this->rows('social_group_user_primary', ['user_id' => 2]));
        $this->assertSame(0, $this->rows('social_group_members', ['user_id' => 2]));
    }

    #[Test]
    public function their_groups_pass_to_the_next_in_line()
    {
        $this->content()->erase($this->user(2));

        $groups = $this->database()->table('social_groups')->whereIn('id', [1, 2])->orderBy('id')->get(['user_id', 'member_count']);
        $this->assertSame([[5, 2], [5, 1]], $groups->map(fn ($g) => [(int) $g->user_id, (int) $g->member_count])->all(), 'The moderator in group 1, the member in group 2; kicked members are not counted');
        $this->assertSame(['creator', 'creator'], $this->database()->table('social_group_members')->where('user_id', 5)->orderBy('group_id')->pluck('role')->all());

        $this->assertSame(200, $this->json('GET', '/api/social-groups/1', 5)[0]);
        $this->assertSame(200, $this->json('GET', '/api/sg-analytics/1', 5)[0], 'The new creator manages it');
    }

    #[Test]
    public function a_group_nobody_else_is_in_goes_with_them()
    {
        $this->content()->erase($this->user(3));

        $this->assertSame(0, $this->rows('social_groups', ['user_id' => 3]));
        $this->assertSame(2, $this->rows('social_groups'), 'Groups 1 and 2 are untouched');
        $this->assertSame(0, $this->rows('social_group_join_requests'), '2\'s request to group 3 goes with it');
        $this->assertSame(0, $this->rows('social_group_members', ['group_id' => 3]));
    }

    private function eraseThroughGdpr(int $user, string $mode): void
    {
        $this->setting('flarum-gdpr.allow-deletion', '1');
        $this->app();
        // The request as flarum/gdpr leaves it when it dispatches the job:
        // processed_at stays empty until the job is done. 2.1 also claims it
        // first (status processing, processing_started_at), and its job skips
        // a request that isn't claimed or already has processed_at.
        $row = ['id' => 1, 'user_id' => $user, 'verification_token' => 'x', 'status' => 'user_confirmed', 'created_at' => Carbon::now(), 'user_confirmed_at' => Carbon::now(), 'processed_by' => 1, 'processed_mode' => $mode];
        if ($this->database()->getSchemaBuilder()->hasColumn('gdpr_erasure', 'processing_started_at')) {
            $row['status'] = 'processing';
            $row['processing_started_at'] = Carbon::now();
        }
        $this->database()->table('gdpr_erasure')->insert($row);
        $job = new ErasureJob(ErasureRequest::query()->findOrFail(1));
        $this->app()->getContainer()->call([$job, 'handle']);
    }

    #[Test]
    public function flarum_gdprs_own_deletion_job_erases_their_group_content()
    {
        $this->eraseThroughGdpr(2, ErasureRequest::MODE_DELETION);

        $this->assertSame(0, $this->rows('users', ['id' => 2]), 'The account is gone');
        $this->assertSame(0, $this->rows('social_group_posts', ['user_id' => 2]));
        $this->assertSame(0, $this->rows('social_group_members', ['user_id' => 2]));
        $this->assertSame(5, (int) $this->database()->table('social_groups')->where('id', 1)->value('user_id'), 'Group 1 passed on');
        $this->assertSame(200, $this->json('GET', '/api/social-group-discussions/1', 5)[0], 'What is left still opens');
    }

    #[Test]
    public function flarum_gdprs_own_anonymization_job_keeps_their_group_content()
    {
        $this->eraseThroughGdpr(2, ErasureRequest::MODE_ANONYMIZATION);

        $this->assertSame(1, $this->rows('users', ['id' => 2]));
        $this->assertSame(3, $this->rows('social_group_posts', ['user_id' => 2]));
        $this->assertSame(0, $this->rows('social_group_join_requests'));
    }
}
