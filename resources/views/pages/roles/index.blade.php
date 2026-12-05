<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Catalogue des rôles et de leurs permissions, en lecture seule : les définitions sont versionnées
 * dans le code (App\Enums\Role) et ne peuvent pas être modifiées depuis l'interface. L'attribution
 * se fait depuis la fiche d'un utilisateur.
 */
new #[Title('Rôles et permissions')] class extends Component {
    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function effectifs(): array
    {
        return DB::table('user_roles')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('users.actif', true)
            ->groupBy('user_roles.role')
            ->selectRaw('user_roles.role as code, count(*) as total')
            ->pluck('total', 'code')
            ->map(fn ($n): int => (int) $n)
            ->all();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Rôles et permissions"
        description="Responsabilités disponibles et actions qu'elles autorisent. Propositions techniques, pas l'organigramme officiel de l'université."
        :breadcrumbs="[['label' => 'Rôles et permissions']]"
    />

    <flux:callout class="mb-6" icon="information-circle" variant="secondary">
        <flux:callout.text>
            Les définitions de rôles sont fixées dans le code et relues avant chaque mise en production : aucun compte, même
            super-administrateur, ne peut s'accorder de nouvelles permissions depuis l'interface. Une permission ne donne pas
            accès à toutes les ressources : le périmètre (programmes confiés, fiche enseignant liée) est vérifié à chaque action.
        </flux:callout.text>
    </flux:callout>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (Role::cases() as $role)
            <section wire:key="role-{{ $role->value }}" class="app-card p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <x-ui.badge-role :role="$role" />
                            @if ($role->estSysteme())
                                <flux:badge size="sm" color="zinc" icon="lock-closed">Rôle système</flux:badge>
                            @endif
                        </div>
                        <flux:text class="mt-2 text-sm">{{ $role->description() }}</flux:text>
                    </div>
                    <flux:link class="text-sm" :href="route('utilisateurs.index', ['role' => $role->value])" wire:navigate>
                        <span class="tabular">{{ $this->effectifs[$role->value] ?? 0 }}</span> compte(s) actif(s)
                    </flux:link>
                </div>

                @php($groupes = collect($role->permissions())->groupBy(fn (Permission $p): string => $p->groupe()))
                @if ($groupes->isEmpty())
                    <flux:text class="mt-4 text-sm">Aucune permission d'administration.</flux:text>
                @else
                    <dl class="mt-4 space-y-3 text-sm">
                        @foreach ($groupes as $groupe => $permissions)
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">{{ $groupe }}</dt>
                                <dd>
                                    <ul class="mt-1 list-inside list-disc">
                                        @foreach ($permissions as $permission)
                                            <li>{{ $permission->libelle() }}</li>
                                        @endforeach
                                    </ul>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                <flux:text class="mt-4 text-xs">
                    Attribuable par : {{ $role->estSysteme() ? 'un super-administrateur uniquement' : 'un administrateur académique ou un super-administrateur' }}.
                </flux:text>
            </section>
        @endforeach
    </div>
</div>
