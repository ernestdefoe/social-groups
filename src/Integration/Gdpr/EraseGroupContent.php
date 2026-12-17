<?php

namespace ErnestDefoe\SocialGroups\Integration\Gdpr;

use ErnestDefoe\SocialGroups\Gdpr\GroupContent;
use Flarum\Gdpr\Events\Erased;
use Flarum\Gdpr\Models\ErasureRequest;

/**
 * A flarum/gdpr erasure, done to the member's group content once the
 * account itself is dealt with. Only their id is needed, so it works after
 * a deletion too.
 */
class EraseGroupContent
{
    public function __construct(private readonly GroupContent $content)
    {
    }

    public function handle(Erased $event): void
    {
        if ($event->mode === ErasureRequest::MODE_DELETION) {
            $this->content->erase($event->user);
        } elseif ($event->mode === ErasureRequest::MODE_ANONYMIZATION) {
            $this->content->anonymize($event->user);
        }
    }
}
