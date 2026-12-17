<?php

namespace ErnestDefoe\SocialGroups\Feed;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[sgBefore]=<cursor>` on core's discussion search: the Home feed's
 * forum half after a cursor. Going through core's search keeps every other
 * extension's say over which discussions a list shows (tags, hidden tags,
 * private messages). An unreadable cursor matches nothing.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class PostedBeforeFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'sgBefore';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $cursor = FeedCursor::parse($this->asString($value));
        $query = $state->getQuery();

        if ($cursor === null) {
            $query->whereIn('discussions.id', []);

            return;
        }

        $cursor->after($query, 'discussions.last_posted_at', 'discussions.id', FeedCursor::DISCUSSIONS);
    }
}
