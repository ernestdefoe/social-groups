<?php

namespace ErnestDefoe\SocialGroups\Integration\Gdpr;

use ErnestDefoe\SocialGroups\Gdpr\GroupContent;
use Flarum\Gdpr\Data\Type;

/**
 * flarum/gdpr's entry for Social Groups: groups and blogs a member created,
 * their memberships and requests, threads, articles, posts, reactions and
 * poll votes. flarum/gdpr builds data types with `new`, so the work is in
 * GroupContent, taken from the container.
 */
class SocialGroupsData extends Type
{
    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-social-groups.lib.gdpr.export');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-social-groups.lib.gdpr.anonymize');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-social-groups.lib.gdpr.delete');
    }

    public function export(): ?array
    {
        return [['social-groups/social-groups.json' => $this->encodeForExport(resolve(GroupContent::class)->export($this->user))]];
    }

    public function anonymize(): void
    {
        resolve(GroupContent::class)->anonymize($this->user);
    }

    public function delete(): void
    {
        resolve(GroupContent::class)->erase($this->user);
    }
}
