@props(['mention' => null])

@php
    $couleur = match ($mention) {
        'Très bien' => 'green',
        'Bien' => 'teal',
        'Assez bien' => 'sky',
        'Passable' => 'amber',
        default => 'zinc',
    };
@endphp

<flux:badge :color="$couleur" {{ $attributes }}>{{ $mention ?? 'Aucune mention' }}</flux:badge>
