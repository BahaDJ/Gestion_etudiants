<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Régularisation des comptes existants (antérieurs au provisionnement automatique). Lecture seule, sauf
 * provisionnerSurs() qui ne traite que les fiches SANS compte dont l'adresse n'est utilisée par aucun compte.
 * Tout le reste (adresse déjà prise, compte sans fiche, rôle manquant) est signalé pour décision humaine : jamais de
 * fusion, de rapprochement par e-mail, d'attribution de rôle ni de suppression automatiques.
 */
class ReconciliationComptesService
{
    public function __construct(private readonly ProvisionnementCompteService $provisionnement) {}

    /**
     * @return array{
     *     etudiants_a_provisionner: Collection<int, Etudiant>,
     *     enseignants_a_provisionner: Collection<int, Enseignant>,
     *     etudiants_conflit: Collection<int, array{fiche: Etudiant, compte: User}>,
     *     enseignants_conflit: Collection<int, array{fiche: Enseignant, compte: User}>,
     *     comptes_sans_fiche: Collection<int, User>,
     *     fiches_role_manquant: Collection<int, Etudiant|Enseignant>,
     *     fiches_compte_desactive: Collection<int, Etudiant|Enseignant>,
     *     comptes_non_actives: Collection<int, User>
     * }
     */
    public function rapport(): array
    {
        $etudiantsLibres = Etudiant::query()->with('classe:id,code')->whereNull('user_id')->orderBy('nom')->orderBy('prenom')->get();
        $enseignantsLibres = Enseignant::query()->whereNull('user_id')->where('actif', true)->orderBy('nom')->orderBy('prenom')->get();
        $emails = $etudiantsLibres->pluck('email')->merge($enseignantsLibres->pluck('email'))->map(fn ($e) => mb_strtolower((string) $e))->unique()->values();
        $homonymes = User::query()->whereIn(DB::raw('lower(email)'), $emails->all())->get()->keyBy(fn (User $u) => mb_strtolower($u->email));
        $conflit = fn (Etudiant|Enseignant $fiche): ?User => $homonymes->get(mb_strtolower($fiche->email));
        $conflitsEtudiants = [];
        $conflitsEnseignants = [];

        foreach ($etudiantsLibres as $fiche) {
            if (($compte = $conflit($fiche)) !== null) {
                $conflitsEtudiants[] = ['fiche' => $fiche, 'compte' => $compte];
            }
        }

        foreach ($enseignantsLibres as $fiche) {
            if (($compte = $conflit($fiche)) !== null) {
                $conflitsEnseignants[] = ['fiche' => $fiche, 'compte' => $compte];
            }
        }

        $avecRole = fn (Role $role) => fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->whereDoesntHave('attributionsRoles', fn (Builder $r) => $r->where('role', $role->value)));

        return [
            'etudiants_a_provisionner' => $etudiantsLibres->reject(fn (Etudiant $e): bool => $conflit($e) !== null)->values(),
            'enseignants_a_provisionner' => $enseignantsLibres->reject(fn (Enseignant $e): bool => $conflit($e) !== null)->values(),
            'etudiants_conflit' => collect($conflitsEtudiants),
            'enseignants_conflit' => collect($conflitsEnseignants),
            'comptes_sans_fiche' => User::query()->with('attributionsRoles')
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $e) => $e->whereHas('attributionsRoles', fn (Builder $r) => $r->where('role', Role::Etudiant->value))->doesntHave('etudiant'))
                    ->orWhere(fn (Builder $e) => $e->whereHas('attributionsRoles', fn (Builder $r) => $r->where('role', Role::Enseignant->value))->doesntHave('enseignant')))
                ->orderBy('name')->get(),
            'fiches_role_manquant' => Etudiant::query()->with('user:id,name,email')->where($avecRole(Role::Etudiant))->get()->toBase()
                ->merge(Enseignant::query()->with('user:id,name,email')->where($avecRole(Role::Enseignant))->get()),
            'fiches_compte_desactive' => Etudiant::query()->with('user:id,name,email')->whereHas('user', fn (Builder $u) => $u->where('actif', false))->get()->toBase()
                ->merge(Enseignant::query()->with('user:id,name,email')->where('actif', true)->whereHas('user', fn (Builder $u) => $u->where('actif', false))->get()),
            'comptes_non_actives' => User::query()->with('derniereInvitation')->where('actif', true)->whereNull('active_le')->orderBy('name')->get(),
        ];
    }

    /**
     * Provisionne les seules fiches sans compte et sans conflit d'adresse (une transaction par fiche ; une fiche
     * devenue conflictuelle entre-temps est simplement comptée comme telle).
     *
     * @return array{provisionnes: int, conflits: int, deja_lies: int}
     */
    public function provisionnerSurs(): array
    {
        $rapport = $this->rapport();
        $bilan = ['provisionnes' => 0, 'conflits' => 0, 'deja_lies' => 0];
        $compter = function (string $resultat) use (&$bilan): void {
            $cle = match ($resultat) {
                ProvisionnementCompteService::PROVISIONNE => 'provisionnes',
                ProvisionnementCompteService::CONFLIT_EMAIL => 'conflits',
                default => 'deja_lies',
            };
            $bilan[$cle]++;
        };

        foreach ($rapport['etudiants_a_provisionner'] as $etudiant) {
            $compter($this->provisionnement->etudiant($etudiant));
        }

        foreach ($rapport['enseignants_a_provisionner'] as $enseignant) {
            $compter($this->provisionnement->enseignant($enseignant));
        }

        return $bilan;
    }
}
