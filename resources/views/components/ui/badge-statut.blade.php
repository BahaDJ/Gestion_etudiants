@props(['statut' => null])

@if ($statut === 'Admis')
    <flux:badge color="green" icon="check-circle" {{ $attributes }}>Admis</flux:badge>
@elseif ($statut === 'Ajourné')
    <flux:badge color="red" icon="x-circle" {{ $attributes }}>Ajourné</flux:badge>
@else
    <flux:badge color="zinc" {{ $attributes }}>Non évalué</flux:badge>
@endif
