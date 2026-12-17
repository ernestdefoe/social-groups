<?php

namespace ErnestDefoe\SocialGroups\Console;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use Flarum\Console\AbstractCommand;

/**
 * Every minute (Flarum's scheduler): scheduled articles that are due become
 * published and their blogs' followers are told. They are readable from
 * their time without it; this only marks them and sends the notification.
 */
class PublishScheduledArticles extends AbstractCommand
{
    public function __construct(protected ArticleWriter $writer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('social-groups:publish-scheduled')
            ->setDescription('Publish the blog articles whose scheduled time has come');
    }

    protected function fire(): int
    {
        $count = 0;
        SocialGroupArticle::query()
            ->where('status', SocialGroupArticle::SCHEDULED)
            ->where('publish_at', '<=', Carbon::now())
            ->orderBy('publish_at')
            ->chunkById(100, function ($articles) use (&$count) {
                foreach ($articles as $article) {
                    $this->writer->afterStatus($article, null);
                    $count++;
                }
            });

        $this->info("Published $count scheduled article(s).");

        return 0;
    }
}
