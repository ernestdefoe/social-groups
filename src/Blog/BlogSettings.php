<?php

namespace ErnestDefoe\SocialGroups\Blog;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The forum-wide blog settings, with their defaults registered in extend.php.
 */
class BlogSettings
{
    public const ALLOW = 'ernestdefoe-social-groups.allow_blogs';
    public const PER_MEMBER = 'ernestdefoe-social-groups.blogs_per_member';
    public const MEMBERS_EDIT = 'ernestdefoe-social-groups.members_edit_articles';

    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    /** New blogs (and switching a group to a blog) need this; existing blogs stay readable. */
    public function allowed(): bool
    {
        return (bool) $this->settings->get(self::ALLOW);
    }

    /** How many blogs one member may own; 0 means no limit. */
    public function perMember(): int
    {
        return max(0, (int) $this->settings->get(self::PER_MEMBER));
    }

    /** In an "all followers" blog, whether followers may edit each other's articles. */
    public function membersEditOthers(): bool
    {
        return (bool) $this->settings->get(self::MEMBERS_EDIT);
    }
}
