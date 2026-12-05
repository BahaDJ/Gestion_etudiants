@props(['type'])

@php
    $valeur = $type instanceof \BackedEnum ? $type->value : (string) $type;
    $couleur = match ($valeur) {
        'DS' => 'blue',
        'EXAMEN' => 'violet',
        'TP' => 'teal',
        default => 'zinc',
    };
    $libelle = match ($valeur) {
        'EXAMEN' => 'Examen',
        default => $valeur,
    };
@endphp

<flux:badge :color="$couleur" size="sm" {{ $attributes }}>{{ $libelle }}</flux:badge>
