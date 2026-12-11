<?php

namespace App\Services;

use App\Models\AffectationEnseignant;
use App\Models\Enseignant;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fiches enseignants (profil académique). Une fiche n'est jamais supprimée : elle est désactivée. Le compte de
 * connexion est provisionné à la création (ProvisionnementCompteService, même transaction) ; ensuite il reste géré
 * par CompteEnseignantService (liaison, D09) et UtilisateurService : rien ici ne le modifie ni ne le désactive.
 */
class EnseignantService
{
    private const PER_PAGE_DEFAUT = 15;

    public function __construct(private readonly JournalAuditService $journal) {}

    /**
     * @param  array{search?: ?string, statut?: ?string, compte?: ?string, per_page?: int|string}  $filtres
     * @return LengthAwarePaginator<int, Enseignant>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $terme = trim((string) ($filtres['search'] ?? ''));
        $motif = '%'.addcslashes($terme, '%_\\').'%';
        $statut = $filtres['statut'] ?? null;
        $compte = $filtres['compte'] ?? null;

        return $this->avecCompteurs(Enseignant::query())
            ->when($terme !== '', fn (Builder $q) => $q->where(fn (Builder $g) => $g
                ->where('nom', 'ilike', $motif)->orWhere('prenom', 'ilike', $motif)->orWhere('email', 'ilike', $motif)
                ->orWhereRaw("(prenom || ' ' || nom) ilike ?", [$motif])
                ->orWhereRaw("(nom || ' ' || prenom) ilike ?", [$motif])))
            ->when($statut === 'actifs', fn (Builder $q) => $q->where('actif', true))
            ->when($statut === 'inactifs', fn (Builder $q) => $q->where('actif', false))
            ->when($compte === 'lie', fn (Builder $q) => $q->whereNotNull('user_id'))
            ->when($compte === 'non_lie', fn (Builder $q) => $q->whereNull('user_id'))
            ->orderByRaw('lower(nom)')->orderByRaw('lower(prenom)')->orderBy('id')
            ->paginate((int) ($filtres['per_page'] ?? self::PER_PAGE_DEFAUT))
            ->withQueryString();
    }

    public function charger(Enseignant $enseignant): Enseignant
    {
        return $enseignant->loadCount([
            'matieres',
            'affectations',
            'affectations as affectations_en_cours_count' => fn (Builder $q) => $this->enCoursOuAVenir($q),
        ]);
    }

    /**
     * @param  array{nom: string, prenom: string, email: string}  $donnees  Données validées (StoreEnseignantRequest).
     */
    public function creer(array $donnees): Enseignant
    {
        $enseignant = $this->enregistrer(function () use ($donnees): Enseignant {
            $enseignant = Enseignant::query()->create(Arr::only($donnees, ['nom', 'prenom', 'email']) + ['actif' => true]);
            $this->journal->enregistrer('enseignant.cree', $enseignant);
            app(ProvisionnementCompteService::class)->enseignant($enseignant);

            return $enseignant;
        });

        return $this->charger($enseignant->refresh());
    }

    /**
     * Seuls les champs de la fiche changent : ni le compte lié, ni les affectations, ni les matières.
     *
     * @param  array{nom?: string, prenom?: string, email?: string}  $donnees  Données validées (UpdateEnseignantRequest).
     */
    public function modifier(Enseignant $enseignant, array $donnees): Enseignant
    {
        $enseignant = $this->enregistrer(function () use ($enseignant, $donnees): Enseignant {
            $verrouille = Enseignant::query()->whereKey($enseignant->getKey())->lockForUpdate()->firstOrFail();
            $verrouille->fill(Arr::only($donnees, ['nom', 'prenom', 'email']));
            $champs = array_keys($verrouille->getDirty());

            if ($champs !== []) {
                $verrouille->save();
                $this->journal->enregistrer('enseignant.modifie', $verrouille, ['champs' => $champs]);
            }

            return $verrouille;
        });

        return $this->charger($enseignant);
    }

    /**
     * Active ou désactive la fiche. Désactiver est refusé tant qu'une affectation est en cours ou à venir :
     * aucune affectation n'est close ni supprimée automatiquement (un remplacement est une décision explicite,
     * faite depuis le programme). Le compte lié n'est pas modifié.
     *
     * @throws ValidationException
     */
    public function changerStatut(Enseignant $enseignant, bool $actif): Enseignant
    {
        $enseignant = DB::transaction(function () use ($enseignant, $actif): Enseignant {
            $verrouille = Enseignant::query()->whereKey($enseignant->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouille->actif === $actif) {
                return $verrouille;
            }

            if (! $actif) {
                $enCours = $this->enCoursOuAVenir($verrouille->affectations()->getQuery())->count();

                if ($enCours > 0) {
                    throw ValidationException::withMessages(['actif' => ["Cet enseignant a {$enCours} affectation(s) en cours ou à venir : remplacez-le depuis le programme concerné avant de désactiver sa fiche."]]);
                }
            }

            $verrouille->update(['actif' => $actif]);
            $this->journal->enregistrer($actif ? 'enseignant.active' : 'enseignant.desactive', $verrouille);

            return $verrouille;
        });

        return $this->charger($enseignant);
    }

    /**
     * @param  Builder<Enseignant>  $query
     * @return Builder<Enseignant>
     */
    private function avecCompteurs(Builder $query): Builder
    {
        return $query->withCount([
            'matieres',
            'affectations as affectations_en_cours_count' => fn (Builder $q) => $this->enCoursOuAVenir($q),
        ]);
    }

    /**
     * Affectations dont la période n'est pas terminée (fin absente ou ≥ aujourd'hui).
     *
     * @param  Builder<AffectationEnseignant>  $query
     * @return Builder<AffectationEnseignant>
     */
    private function enCoursOuAVenir(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', Carbon::today()->toDateString()));
    }

    /**
     * L'index lower(email) reste la référence face à deux requêtes simultanées : sa violation devient une 422.
     *
     * @param  Closure(): Enseignant  $ecriture
     */
    private function enregistrer(Closure $ecriture): Enseignant
    {
        try {
            return DB::transaction($ecriture);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['email' => ['Une fiche enseignant utilise déjà cette adresse e-mail.']]);
            }

            throw $exception;
        }
    }
}
