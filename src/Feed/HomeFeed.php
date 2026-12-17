<?php

namespace ErnestDefoe\SocialGroups\Feed;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use Flarum\Api\Client;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The opt-in Home feed: forum discussions and group threads in one list,
 * newest activity first.
 *
 * Each half comes from its own API listing, so each keeps its own rules:
 * core's discussion search (with every extension's visibility and list rules)
 * and the group threads of every group GroupAccess lets the viewer see
 * (public groups, plus private ones they are an active member of). The two
 * pages are merged here and cut at one exact item (see FeedCursor).
 */
class HomeFeed
{
    public const SETTING = 'ernestdefoe-social-groups.home_feed';

    /** The group listing's query parameter: "1" for the first page, else a cursor. */
    public const PARAM = 'sgHome';

    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 50;

    public function __construct(
        protected Client $api,
        protected GroupAccess $access,
        protected SettingsRepositoryInterface $settings,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::SETTING);
    }

    /**
     * One page of the feed as a JSON:API document holding both resource types.
     *
     * @return array<string, mixed>
     */
    public function page(ServerRequestInterface $request, User $actor, ?FeedCursor $cursor, int $limit): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        $discussions = $this->list($request, $actor, '/discussions', array_filter([
            'sort' => '-lastPostedAt',
            'page' => ['limit' => $limit],
            'filter' => $cursor ? ['sgBefore' => (string) $cursor] : null,
        ]));
        $threads = $this->list($request, $actor, '/social-group-discussions', [
            self::PARAM => $cursor ? (string) $cursor : '1',
            'include' => 'user',
            'page' => ['limit' => $limit],
        ]);

        $items = [];
        foreach ([FeedCursor::DISCUSSIONS => $discussions, FeedCursor::GROUP_THREADS => $threads] as $source => $document) {
            foreach ($document['data'] ?? [] as $resource) {
                $at = $resource['attributes']['lastPostedAt'] ?? $resource['attributes']['createdAt'] ?? null;
                $items[] = [$at ? Carbon::parse($at) : Carbon::createFromTimestampUTC(0), $source, (int) $resource['id'], $resource];
            }
        }

        usort($items, fn (array $a, array $b) => [$b[0]->getTimestamp(), $b[1], $b[2]] <=> [$a[0]->getTimestamp(), $a[1], $a[2]]);

        $more = count($items) > $limit || isset($discussions['links']['next']) || isset($threads['links']['next']);
        $items = array_slice($items, 0, $limit);
        $last = end($items);

        return [
            'data' => array_column($items, 3),
            'included' => $this->included($discussions, $threads),
            'meta' => ['nextCursor' => $more && $last ? (string) FeedCursor::at($last[0], $last[1], $last[2]) : null],
        ];
    }

    /**
     * The group half: threads of every group the viewer can see, the gallery's
     * hidden thread left out, after the cursor, newest activity first.
     *
     * @param Builder<\ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion> $threads
     */
    public function threads(Builder $threads, User $actor, string $param): void
    {
        $cursor = FeedCursor::parse($param);
        if (! $this->enabled() || ($param !== '1' && $cursor === null)) {
            $threads->whereIn('social_group_discussions.id', []);

            return;
        }

        $visible = $this->access->scopeVisible(SocialGroup::query()->select('social_groups.id'), $actor);

        $threads
            ->whereIn('social_group_discussions.group_id', $visible->toBase())
            ->whereNotNull('social_group_discussions.last_posted_at')
            ->where(fn (Builder $q) => $q->whereNull('social_group_discussions.is_gallery')
                ->orWhere('social_group_discussions.is_gallery', false));

        $cursor?->after($threads, 'social_group_discussions.last_posted_at', 'social_group_discussions.id', FeedCursor::GROUP_THREADS);

        $threads
            ->orderByDesc('social_group_discussions.last_posted_at')
            ->orderByDesc('social_group_discussions.id');
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function list(ServerRequestInterface $request, User $actor, string $path, array $params): array
    {
        $response = $this->api
            ->withActor($actor)
            ->withParentRequest($request)
            ->withQueryParams($params)
            ->withoutErrorHandling()
            ->get($path);

        return json_decode((string) $response->getBody(), true) ?: [];
    }

    /**
     * Both halves' included resources, each once.
     *
     * @param array<string, mixed> ...$documents
     * @return list<array<string, mixed>>
     */
    private function included(array ...$documents): array
    {
        $seen = [];
        foreach ($documents as $document) {
            foreach ($document['included'] ?? [] as $resource) {
                $seen[$resource['type'].':'.$resource['id']] ??= $resource;
            }
        }

        return array_values($seen);
    }
}
