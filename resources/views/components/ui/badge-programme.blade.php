@props(['statut'])

@php
    $statut = $statut instanceof \App\Enums\StatutProgramme ? $statut : \App\Enums\StatutProgramme::tryFrom((string) $statut) ?? \App\Enums\StatutProgramme::Brouillon;
    $couleur = match ($statut) {
        \App\Enums\StatutProgramme::Valide => 'green',
        \App\Enums\StatutProgramme::Archive => 'zinc',
        \App\Enums\StatutProgramme::EnRevue => 'blue',
        \App\Enums\StatutProgramme::ACorriger => 'red',
        \App\Enums\StatutProgramme::Approuve => 'teal',
        \App\Enums\StatutProgramme::Brouillon => 'amber',
    };
@endphp

<flux:badge :color="$couleur" size="sm" {{ $attributes }}>{{ $statut->libelle() }}</flux:badge>
