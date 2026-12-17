<?php

namespace ErnestDefoe\SocialGroups\Api\Resource;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Api\Resource\Concerns\ResolvesServices;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Service\Group\GroupOwnership;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Http\RequestUtil;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;
use Tobyz\JsonApiServer\Exception\BadRequestException;

/**
 * A group's members (`?groupId=`, narrowed with `?usernameStartsWith=`),
 * 50 to a page in the order they joined, and the moderation actions on one of
 * them. Kicked members keep their row with `banned_at` set and are not listed.
 *
 * @extends AbstractDatabaseResource<SocialGroupMember>
 */
class SocialGroupMemberResource extends AbstractDatabaseResource
{
    use ResolvesServices;

    public function __construct(
        protected Container $container,
    ) {
    }

    public function type(): string
    {
        return 'social-group-members';
    }

    public function model(): string
    {
        return SocialGroupMember::class;
    }

    public function scope(Builder $query, BaseContext $context): void
    {
        $query->with(['user', 'group']);

        if (! $context->listing(self::class)) {
            return;
        }

        $actor = RequestUtil::getActor($context->request);
        $group = SocialGroup::query()->find((int) ($context->request->getQueryParams()['groupId'] ?? 0));

        if ($group === null) {
            $query->whereRaw('1 = 0');

            return;
        }
        if (! $this->access()->canSee($actor, $group)) {
            throw new PermissionDeniedException();
        }

        $query->where('social_group_members.group_id', $group->id)
            ->whereNull('social_group_members.banned_at')
            ->orderBy('social_group_members.joined_at')
            ->orderBy('social_group_members.id');

        $term = trim((string) ($context->request->getQueryParams()['usernameStartsWith'] ?? ''));
        if ($term !== '') {
            $op = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('user', fn (Builder $u) => $u->where('username', $op, addcslashes($term, '%_\\').'%'));
        }
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['user'])
                ->paginate(50, 100),

            /** Kick: a soft delete, so a kicked member cannot simply rejoin. */
            Endpoint\Endpoint::make('social-group-members.kick')
                ->route('DELETE', '/{id}')
                ->authenticated()
                ->can('delete')
                ->action(fn (Context $context) => $this->kick($context->model)),

            Endpoint\Endpoint::make('social-group-members.promote')
                ->route('POST', '/{id}/promote')
                ->authenticated()
                ->can('promote')
                ->action(fn (Context $context) => $this->setRole($context->model, 'moderator')),

            Endpoint\Endpoint::make('social-group-members.demote')
                ->route('POST', '/{id}/demote')
                ->authenticated()
                ->can('demote')
                ->action(fn (Context $context) => $this->setRole($context->model, 'member')),

            /** Make this member the owner; the old owner stays on as a moderator. */
            Endpoint\Endpoint::make('social-group-members.transfer')
                ->route('POST', '/{id}/transfer')
                ->authenticated()
                ->can('transfer')
                ->action(fn (Context $context) => $this->transfer($context->model)),

            /** Mute: the member keeps reading but cannot post. */
            Endpoint\Endpoint::make('social-group-members.mute')
                ->route('POST', '/{id}/mute')
                ->authenticated()
                ->can('mute')
                ->action(fn (Context $context) => $this->setMuted($context->model, true)),

            Endpoint\Endpoint::make('social-group-members.unmute')
                ->route('POST', '/{id}/unmute')
                ->authenticated()
                ->can('mute')
                ->action(fn (Context $context) => $this->setMuted($context->model, false)),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('groupId')
                ->property('group_id'),

            Schema\Integer::make('userId')
                ->property('user_id'),

            Schema\Str::make('role'),

            /** Suspended from the forum (flarum/suspend): such a member can't be made the owner. */
            Schema\Boolean::make('suspended')
                ->get(fn (SocialGroupMember $m) => $this->suspended($m->user)),

            Schema\Str::make('displayName')
                ->get(fn (SocialGroupMember $m) => $m->user->display_name ?? ''),

            Schema\Str::make('avatarUrl')
                ->nullable()
                ->get(fn (SocialGroupMember $m) => $m->user?->avatar_url),

            Schema\Str::make('slug')
                ->nullable()
                ->get(fn (SocialGroupMember $m) => $m->user?->username),

            Schema\DateTime::make('joinedAt')
                ->property('joined_at')
                ->nullable(),

            /** Who is muted is the managers' business, and the member's own. */
            Schema\DateTime::make('mutedAt')
                ->property('muted_at')
                ->nullable()
                ->visible(fn (SocialGroupMember $m, Context $context) => (int) $context->getActor()->id === (int) $m->user_id
                    || ($m->group !== null && $this->access()->isManager($context->getActor(), $m->group))),

            Schema\Boolean::make('canMute')
                ->get(fn (SocialGroupMember $m, Context $context) => $this->canManage($m, $context)),

            Schema\Boolean::make('canRemove')
                ->get(fn (SocialGroupMember $m, Context $context) => $this->canManage($m, $context)),

            /** Changing roles: the owner and the privileged, never on the creator. */
            Schema\Boolean::make('canModerate')
                ->get(fn (SocialGroupMember $m, Context $context) => $m->group !== null
                    && $m->role !== 'creator'
                    && $this->access()->canEditGroup($context->getActor(), $m->group)),

            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),
        ];
    }

    private function canManage(SocialGroupMember $m, Context $context): bool
    {
        return $m->group !== null
            && $this->access()->canManageMember($context->getActor(), $m->group, (int) $m->user_id, (string) $m->role);
    }

    private function setRole(SocialGroupMember $member, string $role): SocialGroupMember
    {
        $this->assertActive($member);
        if ($member->role === 'creator') {
            throw new BadRequestException($this->error($role === 'moderator' ? 'cannot_promote_creator' : 'cannot_demote_creator'));
        }

        $member->role = $role;
        $member->save();

        return $member;
    }

    private function setMuted(SocialGroupMember $member, bool $muted): SocialGroupMember
    {
        $this->assertActive($member);

        $member->muted_at = $muted ? Carbon::now() : null;
        $member->save();

        return $member;
    }

    /**
     * Kicking twice is a no-op, not an error.
     */
    private function kick(SocialGroupMember $member): SocialGroupMember
    {
        if ($member->banned_at === null) {
            $member->banned_at = Carbon::now();
            $member->save();
            $member->group?->decrement('member_count');
        }

        return $member;
    }

    /**
     * Only to someone who can run the group: an active member, not muted,
     * not suspended from the forum, and not already its owner.
     */
    private function transfer(SocialGroupMember $member): SocialGroupMember
    {
        $this->assertActive($member);

        $group = $member->group;
        $user = $member->user;
        if ($group === null || $user === null) {
            throw new BadRequestException($this->error('not_active_member'));
        }
        if ($member->role === 'creator' || (int) $group->user_id === (int) $member->user_id) {
            throw new BadRequestException($this->error('already_owner'));
        }
        if ($member->muted_at !== null) {
            throw new BadRequestException($this->error('transfer_muted'));
        }
        if ($this->suspended($user)) {
            throw new BadRequestException($this->error('transfer_suspended'));
        }

        $this->container->make(GroupOwnership::class)->transfer($group, $member);
        $this->access()->flush();

        return $member->refresh();
    }

    /** flarum/suspend's column; absent (null) without that extension. */
    private function suspended(?User $user): bool
    {
        $until = $user?->getAttribute('suspended_until');

        return $until !== null && Carbon::parse($until)->isFuture();
    }

    private function assertActive(SocialGroupMember $member): void
    {
        if ($member->banned_at !== null) {
            throw new BadRequestException($this->error('not_active_member'));
        }
    }

    private function error(string $key): string
    {
        return $this->translator()->trans('ernestdefoe-social-groups.lib.errors.'.$key);
    }
}
