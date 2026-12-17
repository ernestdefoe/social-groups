<?php

namespace ErnestDefoe\SocialGroups\Integration\Gdpr;

use ErnestDefoe\SocialGroups\Gdpr\GroupContentExport;
use Flarum\Gdpr\Data\Type;

/**
 * flarum/gdpr's entry for Social Groups: groups and blogs a member created,
 * their memberships and requests, threads, articles, posts, reactions and
 * poll votes. flarum/gdpr builds data types with `new`, so nothing can be
 * injected here: the export is plain queries, and anonymizing and deleting
 * happen in EraseGroupContent, on flarum/gdpr's Erased event.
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
        return [['social-groups/social-groups.json' => $this->encodeForExport((new GroupContentExport())->export($this->user))]];
    }

    /** See EraseGroupContent. */
    public function anonymize(): void
    {
    }

    /** See EraseGroupContent. */
    public function delete(): void
    {
    }
}
