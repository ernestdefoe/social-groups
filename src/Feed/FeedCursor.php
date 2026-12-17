<?php

namespace ErnestDefoe\SocialGroups\Feed;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * A place in the Home feed. Both lists are ordered by (last post time, source,
 * id), newest first, where forum discussions are source 0 and group threads
 * source 1, so a page ends at one exact item and the next starts right after
 * it, however many items share a second.
 *
 * Written "<unix time>.<source>.<id>".
 */
final class FeedCursor
{
    public const DISCUSSIONS = 0;
    public const GROUP_THREADS = 1;

    private function __construct(
        public readonly int $time,
        public readonly int $source,
        public readonly int $id,
    ) {
    }

    public static function parse(?string $value): ?self
    {
        if ($value === null || ! preg_match('/^(\d{1,10})\.([01])\.(\d{1,18})$/', $value, $m)) {
            return null;
        }

        return new self((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    public static function at(Carbon $time, int $source, int $id): self
    {
        return new self($time->getTimestamp(), $source, $id);
    }

    public function __toString(): string
    {
        return $this->time.'.'.$this->source.'.'.$this->id;
    }

    /**
     * Keeps the rows of one source that come after this cursor.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param Builder<TModel> $query
     */
    public function after(Builder $query, string $timeColumn, string $idColumn, int $source): void
    {
        $time = Carbon::createFromTimestampUTC($this->time);

        if ($source < $this->source) {
            $query->where($timeColumn, '<=', $time);
        } elseif ($source > $this->source) {
            $query->where($timeColumn, '<', $time);
        } else {
            $query->where(fn (Builder $q) => $q->where($timeColumn, '<', $time)
                ->orWhere(fn (Builder $tie) => $tie->where($timeColumn, $time)->where($idColumn, '<', $this->id)));
        }
    }
}
