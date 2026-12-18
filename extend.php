<?php

use ErnestDefoe\SocialGroups\Access\SocialGroupDiscussionPolicy;
use ErnestDefoe\SocialGroups\Access\SocialGroupJoinRequestPolicy;
use ErnestDefoe\SocialGroups\Access\SocialGroupMemberPolicy;
use ErnestDefoe\SocialGroups\Access\SocialGroupPolicy;
use ErnestDefoe\SocialGroups\Access\SocialGroupPostPolicy;
use ErnestDefoe\SocialGroups\Api\Controller\DeleteGroupMediaController;
use ErnestDefoe\SocialGroups\Api\Controller\FetchLinkPreviewController;
use ErnestDefoe\SocialGroups\Api\Controller\GroupAnalyticsController;
use ErnestDefoe\SocialGroups\Api\Controller\GroupRssFeedController;
use ErnestDefoe\SocialGroups\Api\Controller\HomeFeedController;
use ErnestDefoe\SocialGroups\Api\Controller\ListGroupMediaController;
use ErnestDefoe\SocialGroups\Api\Controller\Post\TypingStatusController;
use ErnestDefoe\SocialGroups\Api\Controller\StoreGroupMediaPostController;
use ErnestDefoe\SocialGroups\Api\ForumMarkupFields;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupArticleResource;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupDiscussionResource;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupJoinRequestResource;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupMemberResource;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupPostResource;
use ErnestDefoe\SocialGroups\Api\Resource\SocialGroupResource;
use ErnestDefoe\SocialGroups\Api\Resource\UserResourceFields;
use ErnestDefoe\SocialGroups\Api\ThrottleGroupWrites;
use ErnestDefoe\SocialGroups\Console\PublishScheduledArticles;
use ErnestDefoe\SocialGroups\Event\SocialGroupPostWasCreated;
use ErnestDefoe\SocialGroups\Feed\PostedBeforeFilter;
use ErnestDefoe\SocialGroups\Listener\BroadcastGroupPost;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupJoinRequest;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Notification\OnlyThoseWhoCanSeeTheGroup;
use ErnestDefoe\SocialGroups\Notification\SocialGroupJoinRequestBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewArticleBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewPostBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewReplyBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupOwnerBlueprint;
use ErnestDefoe\SocialGroups\Seo\ErnestdefoeSeoGroupPage;
use ErnestDefoe\SocialGroups\Seo\FofSeoGroupPage;
use ErnestDefoe\SocialGroups\Seo\GroupPageContent;
use ErnestDefoe\SocialGroups\SocialGroupsServiceProvider;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Extend;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Search\Database\DatabaseSearchDriver;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Psr\Http\Message\ServerRequestInterface;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/groups', 'ernestdefoe-social-groups.index', GroupPageContent::class)
        ->route('/groups/{slug}', 'ernestdefoe-social-groups.show', GroupPageContent::class)
        ->route('/groups/{slug}/d/{discussionId}', 'ernestdefoe-social-groups.discussion', GroupPageContent::class)
        ->route('/home-feed', 'ernestdefoe-social-groups.home')
        // Blogs. An article slug is [a-z0-9-] only, so /blogs/{slug}/feed.rss is never an article; "new" is reserved for /new/edit.
        ->route('/blogs', 'ernestdefoe-social-groups.blogs', GroupPageContent::class)
        ->route('/blogs/{slug}', 'ernestdefoe-social-groups.blog', GroupPageContent::class)
        ->route('/blogs/{slug}/{article:[a-z0-9-]+}', 'ernestdefoe-social-groups.article', GroupPageContent::class)
        ->route('/blogs/{slug}/{article:[a-z0-9-]+}/edit', 'ernestdefoe-social-groups.article.edit', GroupPageContent::class)
        ->content(function (Document $document, ServerRequestInterface $request) {
            $document->payload['canCreateSocialGroup'] = RequestUtil::getActor($request)->can('ernestdefoe-social-groups.create');
        }),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Routes('forum'))
        ->get('/groups/{slug}/feed.rss', 'ernestdefoe-social-groups.rss', GroupRssFeedController::class)
        ->get('/blogs/{slug}/feed.rss', 'ernestdefoe-social-groups.blog-rss', GroupRssFeedController::class),

    /**
     * The routes that are not CRUD on a resource. Everything else is served by
     * the resources below.
     */
    (new Extend\Routes('api'))
        ->get('/sg-analytics/{groupId}', 'social-groups.analytics', GroupAnalyticsController::class)
        ->get('/sg-link-preview', 'sg-link-preview', FetchLinkPreviewController::class)
        ->get('/sg-media/{groupId}', 'sg-media.list', ListGroupMediaController::class)
        ->post('/sg-media-post/{groupId}', 'sg-media-post.store', StoreGroupMediaPostController::class)
        ->delete('/sg-media-post/{postId}', 'sg-media-post.delete', DeleteGroupMediaController::class)
        ->post('/sg-typing', 'sg.typing', TypingStatusController::class)
        // One page holds core discussions AND group threads, each fetched through its own API listing: see HomeFeedController.
        ->get('/sg-home-feed', 'social-groups.home-feed', HomeFeedController::class),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addFilter(DiscussionSearcher::class, PostedBeforeFilter::class),

    (new Extend\ThrottleApi())
        ->set('socialGroupWrites', ThrottleGroupWrites::class),

    (new Extend\Middleware('api'))
        ->add(ThrottleGroupWrites::class),

    (new Extend\Event())
        ->listen(SocialGroupPostWasCreated::class, BroadcastGroupPost::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(ForumMarkupFields::class),

    (new Extend\ApiResource(UserResource::class))
        ->fields(UserResourceFields::class),

    new Extend\ApiResource(SocialGroupResource::class),
    new Extend\ApiResource(SocialGroupDiscussionResource::class),
    new Extend\ApiResource(SocialGroupPostResource::class),
    new Extend\ApiResource(SocialGroupMemberResource::class),
    new Extend\ApiResource(SocialGroupJoinRequestResource::class),
    new Extend\ApiResource(SocialGroupArticleResource::class),

    // Scheduled articles go live at their time (they are readable from then without it); this marks them and tells followers.
    (new Extend\Console())
        ->command(PublishScheduledArticles::class)
        ->schedule(PublishScheduledArticles::class, function (ScheduledEvent $event): void {
            $event->everyMinute()->withoutOverlapping();
        }),

    (new Extend\Policy())
        ->modelPolicy(SocialGroup::class, SocialGroupPolicy::class)
        ->modelPolicy(SocialGroupDiscussion::class, SocialGroupDiscussionPolicy::class)
        ->modelPolicy(SocialGroupPost::class, SocialGroupPostPolicy::class)
        ->modelPolicy(SocialGroupMember::class, SocialGroupMemberPolicy::class)
        ->modelPolicy(SocialGroupJoinRequest::class, SocialGroupJoinRequestPolicy::class),

    (new Extend\View())
        ->namespace('ernestdefoe-social-groups', __DIR__.'/views'),

    (new Extend\Notification())
        ->type(SocialGroupNewPostBlueprint::class, ['alert'])
        ->type(SocialGroupNewReplyBlueprint::class, ['alert'])
        ->type(SocialGroupJoinRequestBlueprint::class, ['alert'])
        ->type(SocialGroupNewArticleBlueprint::class, ['alert'])
        ->type(SocialGroupOwnerBlueprint::class, ['alert', 'email'])
        ->beforeSending(OnlyThoseWhoCanSeeTheGroup::class),

    (new Extend\ServiceProvider())
        ->register(SocialGroupsServiceProvider::class),

    // Sell groups through Kiosk; see Kiosk\GroupUnlock.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-kiosk', fn () => [
            new \ErnestDefoe\Kiosk\Extend\UnlockType('social-group', \ErnestDefoe\SocialGroups\Kiosk\GroupUnlock::class),
        ]),

    // fof/seo and ernestdefoe/seo write robots, Open Graph and schema.org on every page; the group pages describe themselves through them.
    (new Extend\Conditional())
        ->whenExtensionEnabled('fof-seo', fn () => [
            (new \FoF\Seo\Extend\SEO())
                ->addExtender('ernestdefoe_social_groups', FofSeoGroupPage::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-seo', fn () => [
            (new \Ernestdefoe\Seo\Extend\SEO())
                ->addExtender('ernestdefoe_social_groups', ErnestdefoeSeoGroupPage::class),
        ]),

    // Blog articles in Estuary's feed and fof/sitemap, each only while that extension is enabled.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-estuary', fn () => [
            (new \ErnestDefoe\Estuary\Extend\Feed())->source(\ErnestDefoe\SocialGroups\Integration\Estuary\BlogArticleSource::class),
        ])
        ->whenExtensionEnabled('fof-sitemap', fn () => [
            (new \FoF\Sitemap\Extend\Sitemap())
                ->addResource(\ErnestDefoe\SocialGroups\Integration\Sitemap\BlogsSitemap::class)
                ->addResource(\ErnestDefoe\SocialGroups\Integration\Sitemap\BlogArticlesSitemap::class),
        ])
        // flarum/gdpr: a member's group content in their export, and gone (or kept under the anonymized name) when they are erased.
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new \Flarum\Gdpr\Extend\UserData())->addType(\ErnestDefoe\SocialGroups\Integration\Gdpr\SocialGroupsData::class),
            (new Extend\Event())->listen(\Flarum\Gdpr\Events\Erased::class, \ErnestDefoe\SocialGroups\Integration\Gdpr\EraseGroupContent::class),
        ]),

    // Groups in the forum's search, and the Home feed: both off until an admin turns them on.
    (new Extend\Settings())
        ->default('ernestdefoe-social-groups.global_search', false)
        ->serializeToForum('socialGroupsGlobalSearch', 'ernestdefoe-social-groups.global_search', 'boolval')
        ->default('ernestdefoe-social-groups.allow_blogs', false)
        ->default('ernestdefoe-social-groups.blogs_per_member', 1)
        ->default('ernestdefoe-social-groups.members_edit_articles', false)
        ->serializeToForum('socialGroupsBlogs', 'ernestdefoe-social-groups.allow_blogs', 'boolval')
        ->default('ernestdefoe-social-groups.home_feed', false)
        ->serializeToForum('socialGroupsHomeFeed', 'ernestdefoe-social-groups.home_feed', 'boolval')
        ->default('ernestdefoe-social-groups.card_badges', 'profile')
        ->serializeToForum('socialGroupsCardBadges', 'ernestdefoe-social-groups.card_badges')
        ->default('ernestdefoe-social-groups.card_primary_picker', false)
        ->serializeToForum('socialGroupsCardPicker', 'ernestdefoe-social-groups.card_primary_picker', 'boolval'),

    // Offer "people who buy it" in the group editor only when Kiosk can sell it.
    (new Extend\Settings())
        ->serializeToForum('socialGroupsKiosk', 'extensions_enabled', fn ($enabled) => in_array('ernestdefoe-kiosk', (array) json_decode((string) $enabled, true), true)),

    // Listeners written for the old Ernestdefoe\SocialGroups\ spelling (before this release) still hear each event once.
    (new \Flarum\Extend\Event())
        ->listen(\ErnestDefoe\SocialGroups\Event\SocialGroupPostWasCreated::class, \ErnestDefoe\SocialGroups\Listener\OldEventNames::class),
];
