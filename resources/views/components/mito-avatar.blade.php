@props(['size' => 'h-10 w-10'])

<img src="{{ config('sentimeter.agent_avatar') }}" alt="Mito, your wellbeing companion"
    {{ $attributes->merge(['class' => "mito-avatar {$size} rounded-full bg-white object-cover shadow-md ring-1 ring-indigo-100"]) }}>
