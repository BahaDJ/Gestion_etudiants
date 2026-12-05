@props([
    'icon' => 'information-circle',
    'title',
    'description' => null,
])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 px-6 py-12 text-center') }}>
    <div class="rounded-full bg-zinc-100 p-3 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
        <flux:icon :name="$icon" class="size-6" />
    </div>
    <div>
        <flux:heading>{{ $title }}</flux:heading>
        @if ($description)
            <flux:text class="mt-1 max-w-md">{{ $description }}</flux:text>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="flex flex-wrap justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
