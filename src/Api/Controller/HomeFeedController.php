<?php

namespace ErnestDefoe\SocialGroups\Api\Controller;

use ErnestDefoe\SocialGroups\Feed\FeedCursor;
use ErnestDefoe\SocialGroups\Feed\HomeFeed;
use Flarum\Http\Exception\RouteNotFoundException;
use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/sg-home-feed?cursor=…&limit=…: a custom route, not a resource
 * listing, because one page holds two resource types (core's discussions and
 * this extension's group threads), each fetched through its own API listing
 * so neither side's visibility rules are bypassed. Off until an admin turns
 * the Home feed on.
 */
class HomeFeedController implements RequestHandlerInterface
{
    public function __construct(protected HomeFeed $feed)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (! $this->feed->enabled()) {
            throw new RouteNotFoundException();
        }

        $params = $request->getQueryParams();
        $cursor = isset($params['cursor']) ? FeedCursor::parse((string) $params['cursor']) : null;
        if (isset($params['cursor']) && $cursor === null) {
            return new JsonResponse(['data' => [], 'included' => [], 'meta' => ['nextCursor' => null]], 200, ['Content-Type' => 'application/vnd.api+json']);
        }

        $document = $this->feed->page($request, RequestUtil::getActor($request), $cursor, (int) ($params['limit'] ?? HomeFeed::DEFAULT_LIMIT));

        return new JsonResponse($document, 200, ['Content-Type' => 'application/vnd.api+json']);
    }
}
