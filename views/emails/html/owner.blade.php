@php($group = $blueprint->socialGroup)
<x-mail::html.notification>
    <x-slot:body>
        <p>{{ $translator->trans('ernestdefoe-social-groups.email.owner.body', ['name' => $group->name]) }}</p>
        <p><a href="{{ $url->to('forum')->route($group->kind === 'blog' ? 'ernestdefoe-social-groups.blog' : 'ernestdefoe-social-groups.show', ['slug' => $group->slug]) }}">{{ $translator->trans('ernestdefoe-social-groups.email.owner.button', ['name' => $group->name]) }}</a></p>
    </x-slot:body>
</x-mail::html.notification>
