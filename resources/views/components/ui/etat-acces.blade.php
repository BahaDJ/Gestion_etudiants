@props(['user'])

@php
    $etat = $user->etatAcces();
    [$libelle, $couleur] = App\Models\User::libelleEtatAcces($etat);
    $invitation = $user->derniereInvitation;
@endphp

<span {{ $attributes->class('inline-flex flex-wrap items-center gap-1') }}>
    <flux:badge size="sm" :color="$couleur">{{ $libelle }}</flux:badge>
    @if ($etat === App\Models\InvitationCompte::EN_ATTENTE)
        <span class="text-xs text-zinc-500 dark:text-zinc-400">expire le {{ $invitation->expire_le->format('d/m/Y') }}</span>
    @elseif ($etat === 'active' && $user->derniere_connexion_le)
        <span class="text-xs text-zinc-500 dark:text-zinc-400">dernière connexion {{ $user->derniere_connexion_le->format('d/m/Y') }}</span>
    @endif
</span>
