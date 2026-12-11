<?php

namespace ErnestDefoe\SocialGroups\Kiosk;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use Flarum\Extension\ExtensionManager;
use Flarum\User\User;
use Illuminate\Contracts\Container\Container;

/**
 * Whether Kiosk says a member holds a paid group now. Fails closed without
 * Kiosk, so Social Groups never needs it installed. Kiosk answers from
 * memory, no query.
 */
class KioskPurchases
{
    public function __construct(
        private readonly ExtensionManager $extensions,
        private readonly Container $container,
    ) {
    }

    public function owns(User $actor, SocialGroup $group): bool
    {
        if (! $this->extensions->isEnabled('ernestdefoe-kiosk') || ! class_exists(\ErnestDefoe\Kiosk\Service\Access::class)) {
            return false;
        }

        // From the container, not the constructor: Kiosk is optional, so its
        // class cannot be a type-hinted dependency of this one.
        return $this->container->make(\ErnestDefoe\Kiosk\Service\Access::class)->has($actor, 'social-group', (int) $group->id);
    }
}
