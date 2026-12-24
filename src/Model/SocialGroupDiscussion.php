<?php

namespace ErnestDefoe\SocialGroups\Model;

use ErnestDefoe\SocialGroups\Support\PlainTitle;

use ErnestDefoe\SocialGroups\Support\PendingDiscussionPayload;
use Flarum\Database\AbstractModel;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int         $id
 * @property int         $group_id
 * @property int         $user_id
 * @property string      $title
 * @property int         $comment_count
 * @property int|null    $last_posted_user_id
 * @property \Carbon\Carbon|null $last_posted_at
 * @property bool        $is_locked
 * @property bool        $is_pinned
 * @property bool        $is_gallery
 * @property bool        $has_heading  the title was written by the author
 * @property int|null    $shared_from_discussion_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property-read SocialGroup|null $group
 * @property-read User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SocialGroupPost> $posts
 * @property-read SocialGroupPost|null $firstPost
 * @property-read User|null $lastPostedUser
 * @property-read SocialGroupDiscussion|null $sharedFromDiscussion
 * @property-read SgPoll|null $poll
 * @property-read SocialGroupArticle|null $article
 */
class SocialGroupDiscussion extends AbstractModel
{
    protected $table = 'social_group_discussions';

    protected $guarded = [];

    public $timestamps = true;

    /**
     * The first post and poll, carried from creating() to created(). A real
     * typed property, so it never becomes an attribute and breaks the INSERT.
     */
    public ?PendingDiscussionPayload $_sgPending = null;

    protected $casts = [
        'is_locked' => 'boolean',
        'is_pinned' => 'boolean',
        'is_gallery' => 'boolean',
        'has_heading' => 'boolean',
        'last_posted_at' => 'datetime',
    ];

    /** Blog articles that are not live stay out of every query for threads. */
    protected static function booted(): void
    {
        static::addGlobalScope(new Scope\HidesUnpublishedArticles('id'));
    }

    /**
     * The article this thread carries, on a blog.
     *
     * @return HasOne<SocialGroupArticle, $this>
     */
    public function article(): HasOne
    {
        return $this->hasOne(SocialGroupArticle::class, 'discussion_id');
    }

    /** @return BelongsTo<SocialGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SocialGroup::class, 'group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<SocialGroupPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(SocialGroupPost::class, 'discussion_id');
    }

    /**
     * The oldest post, eager-loadable as one query for a whole page.
     *
     * @return HasOne<SocialGroupPost, $this>
     */
    public function firstPost(): HasOne
    {
        return $this->hasOne(SocialGroupPost::class, 'discussion_id')
            ->oldestOfMany('created_at');
    }

    /** @return BelongsTo<User, $this> */
    public function lastPostedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_posted_user_id');
    }

    /** @return BelongsTo<SocialGroupDiscussion, $this> */
    public function sharedFromDiscussion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'shared_from_discussion_id');
    }

    /**
     * Poll associated with the discussion (1:1).
     *
     * @return HasOne<SgPoll, $this>
     */
    public function poll(): HasOne
    {
        return $this->hasOne(SgPoll::class, 'discussion_id');
    }

    /** A name taken from the first words reads without the markup older versions kept in it. */
    public function getTitleAttribute(?string $value): ?string
    {
        return $value === null || $this->has_heading ? $value : PlainTitle::of($value);
    }
}
