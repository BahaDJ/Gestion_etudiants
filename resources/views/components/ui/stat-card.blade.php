@props([
    'label',
    'value',
    'hint' => null,
    'icon' => null,
    'href' => null,
])

<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->class(['app-card block p-5', 'transition hover:border-accent' => $href]) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:text class="text-sm">{{ $label }}</flux:text>
            <div class="tabular mt-1 text-3xl font-semibold text-zinc-900 dark:text-white">{{ $value }}</div>
            @if ($hint)
                <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
            @endif
        </div>
        @if ($icon)
            <div class="rounded-lg bg-brand-50 p-2 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon :name="$icon" class="size-5" />
            </div>
        @endif
    </div>
</{{ $href ? 'a' : 'div' }}>
