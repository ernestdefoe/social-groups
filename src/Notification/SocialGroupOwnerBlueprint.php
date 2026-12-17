<?php

namespace ErnestDefoe\SocialGroups\Notification;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Notification\MailableInterface;
use Flarum\User\User;

/**
 * "You're now the owner of {name}", to the member a group or blog passed to.
 * An alert and, if they keep it on in their notification settings, an email.
 */
class SocialGroupOwnerBlueprint implements BlueprintInterface, AlertableInterface, MailableInterface, GroupNotification
{
    public function __construct(public readonly SocialGroup $socialGroup)
    {
    }

    public function getFromUser(): ?User
    {
        return null;
    }

    public function getSubject(): SocialGroup
    {
        return $this->socialGroup;
    }

    public function getData(): array
    {
        return ['groupId' => (int) $this->socialGroup->id];
    }

    public function group(): ?SocialGroup
    {
        return $this->socialGroup;
    }

    public static function getType(): string
    {
        return 'socialGroupOwner';
    }

    public static function getSubjectModel(): string
    {
        return SocialGroup::class;
    }

    public function getEmailViews(): array
    {
        return ['text' => 'ernestdefoe-social-groups::emails.plain.owner', 'html' => 'ernestdefoe-social-groups::emails.html.owner'];
    }

    public function getEmailSubject(TranslatorInterface $translator): string
    {
        return $translator->trans('ernestdefoe-social-groups.email.owner.subject', ['name' => $this->socialGroup->name]);
    }
}
