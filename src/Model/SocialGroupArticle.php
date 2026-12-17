<?php

namespace ErnestDefoe\SocialGroups\Model;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A blog article: the thread holds its title, the thread's first post its
 * body and the replies its comments.
 *
 * Status: draft (only its author and the blog's editors), pending (submitted
 * for an editor's approval), scheduled (goes live at publish_at), published,
 * unpublished (taken down, kept for its author and editors).
 *
 * @property int $id
 * @property int $discussion_id
 * @property int $group_id
 * @property int $user_id  the author
 * @property string $slug
 * @property string|null $summary
 * @property string|null $cover_path
 * @property string|null $cover_focus  "x,y" in percent, the point a crop keeps
 * @property string $status
 * @property Carbon|null $publish_at
 * @property Carbon|null $published_at
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $comments_enabled
 * @property int $reading_minutes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SocialGroupDiscussion|null $discussion
 * @property-read SocialGroup|null $group
 * @property-read \Flarum\User\User|null $author
 */
class SocialGroupArticle extends AbstractModel
{
    public const DRAFT = 'draft';
    public const PENDING = 'pending';
    public const SCHEDULED = 'scheduled';
    public const PUBLISHED = 'published';
    public const UNPUBLISHED = 'unpublished';

    public const STATUSES = [self::DRAFT, self::PENDING, self::SCHEDULED, self::PUBLISHED, self::UNPUBLISHED];

    protected $table = 'social_group_articles';

    public $timestamps = true;

    protected $casts = [
        'publish_at' => 'datetime',
        'published_at' => 'datetime',
        'comments_enabled' => 'boolean',
        'reading_minutes' => 'integer',
    ];

    /**
     * Readable by everyone who can see its blog: published, or scheduled and
     * already due (the scheduler may not have run yet).
     */
    public function isLive(?Carbon $now = null): bool
    {
        return $this->status === self::PUBLISHED
            || ($this->status === self::SCHEDULED && $this->publish_at !== null && $this->publish_at->lte($now ?? Carbon::now()));
    }

    /** @return BelongsTo<SocialGroupDiscussion, $this> */
    public function discussion(): BelongsTo
    {
        return $this->belongsTo(SocialGroupDiscussion::class, 'discussion_id')->withoutGlobalScope(Scope\HidesUnpublishedArticles::class);
    }

    /** @return BelongsTo<\Flarum\User\User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(\Flarum\User\User::class, 'user_id');
    }

    /** @return BelongsTo<SocialGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SocialGroup::class, 'group_id');
    }
}
