@props([
    'title',
    'description' => null,
    'breadcrumbs' => [],
])

<div {{ $attributes->class('mb-6 space-y-3') }}>
    @if ($breadcrumbs)
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>Accueil</flux:breadcrumbs.item>
        @foreach ($breadcrumbs as $miette)
            @if (isset($miette['href']))
                <flux:breadcrumbs.item :href="$miette['href']" wire:navigate>{{ $miette['label'] }}</flux:breadcrumbs.item>
            @else
                <flux:breadcrumbs.item>{{ $miette['label'] }}</flux:breadcrumbs.item>
            @endif
        @endforeach
    </flux:breadcrumbs>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
            @if ($description)
                <flux:subheading class="mt-1">{{ $description }}</flux:subheading>
            @endif
        </div>

        @isset($actions)
            <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
</div>
