@php($group = $blueprint->socialGroup)
<x-mail::plain.notification>
<x-slot:body>
{!! $translator->trans('ernestdefoe-social-groups.email.owner.body', ['name' => $group->name]) !!}

{!! $translator->trans('ernestdefoe-social-groups.email.owner.button', ['name' => $group->name]) !!}: {{ $url->to('forum')->route($group->kind === 'blog' ? 'ernestdefoe-social-groups.blog' : 'ernestdefoe-social-groups.show', ['slug' => $group->slug]) }}
</x-slot:body>
</x-mail::plain.notification>
