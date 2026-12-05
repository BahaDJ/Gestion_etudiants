@props(['role'])

@php
    /** @var \App\Enums\Role $role */
    $couleur = match ($role) {
        \App\Enums\Role::SuperAdmin => 'red',
        \App\Enums\Role::AdminAcademique => 'amber',
        \App\Enums\Role::Scolarite => 'blue',
        \App\Enums\Role::Coordinateur => 'teal',
        \App\Enums\Role::Enseignant => 'green',
        \App\Enums\Role::Etudiant => 'zinc',
    };
@endphp

<flux:badge size="sm" :color="$couleur" {{ $attributes }}>{{ $role->libelle() }}</flux:badge>
