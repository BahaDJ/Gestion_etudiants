<?php

namespace App\Services;

use App\Enums\StatutInscription;
use App\Models\Classe;
use App\Models\Programme;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des classes. Une classe n'est jamais supprimée : elle est archivée (actif = false), ce qui
 * conserve les inscriptions et les notes qui la référencent. Les inscriptions passent par InscriptionService
 * et le rattachement à un programme par ProgrammeService::rattacherClasse (programme validé uniquement).
 */
class ClasseService
{
    private const PER_PAGE_DEFAUT = 15;

    public function __construct(
        private readonly JournalAuditService $journal,
        private readonly ProgrammeService $programmes,
    ) {}

    /**
     * @param  array{search?: ?string, statut?: ?string, programme_id?: int|string|null, per_page?: int|string}  $filtres
     * @return LengthAwarePaginator<int, Classe>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $programmeId = filled($filtres['programme_id'] ?? null) ? (int) $filtres['programme_id'] : null;
        $motif = filled($filtres['search'] ?? null) ? '%'.addcslashes(trim((string) $filtres['search']), '%_\\').'%' : null;

        return $this->avecEffectifs(Classe::query())
            ->with('programme.specialite', 'programme.anneeUniversitaire')
            ->when($motif !== null, fn (Builder $q) => $q->where(fn (Builder $g) => $g->where('code', 'ilike', $motif)->orWhere('nom', 'ilike', $motif)))
            ->when(($filtres['statut'] ?? null) === 'actives', fn (Builder $q) => $q->where('actif', true))
            ->when(($filtres['statut'] ?? null) === 'archivees', fn (Builder $q) => $q->where('actif', false))
            ->when($programmeId !== null, fn (Builder $q) => $q->where('programme_id', $programmeId))
            ->orderByRaw('lower(code)')
            ->orderBy('id')
            ->paginate((int) ($filtres['per_page'] ?? self::PER_PAGE_DEFAUT))
            ->withQueryString();
    }

    public function charger(Classe $classe): Classe
    {
        return $classe->load('programme.specialite', 'programme.anneeUniversitaire')
            ->loadCount(['etudiants', 'inscriptions as inscriptions_actives_count' => fn (Builder $q) => $q->where('statut', StatutInscription::Active)]);
    }

    /**
     * @param  array{code: string, nom: string, programme_id?: int|string|null}  $donnees  Données validées (StoreClasseRequest).
     */
    public function creer(array $donnees): Classe
    {
        $classe = $this->enregistrer(function () use ($donnees): Classe {
            $classe = Classe::query()->create(Arr::only($donnees, ['code', 'nom']) + ['actif' => true]);
            $this->journal->enregistrer('classe.creee', $classe, ['code' => $classe->code]);

            if (filled($donnees['programme_id'] ?? null)) {
                $this->programmes->rattacherClasse($classe, Programme::query()->findOrFail((int) $donnees['programme_id']));
            }

            return $classe;
        });

        return $this->charger($classe);
    }

    /**
     * Seuls les champs fournis changent. Le programme d'une classe qui a des étudiants ne change plus :
     * leurs inscriptions et leurs notes en dépendent (un premier rattachement reste possible).
     *
     * @param  array{code?: string, nom?: string, programme_id?: int|string|null}  $donnees  Données validées (UpdateClasseRequest).
     *
     * @throws ValidationException
     */
    public function modifier(Classe $classe, array $donnees): Classe
    {
        $classe = $this->enregistrer(function () use ($classe, $donnees): Classe {
            $verrouillee = Classe::query()->whereKey($classe->getKey())->lockForUpdate()->firstOrFail();
            $verrouillee->fill(Arr::only($donnees, ['code', 'nom']));
            $champs = array_keys($verrouillee->getDirty());
            $verrouillee->save();

            if (array_key_exists('programme_id', $donnees)) {
                $cible = filled($donnees['programme_id']) ? (int) $donnees['programme_id'] : null;

                if ($cible !== $verrouillee->programme_id) {
                    $this->changerProgramme($verrouillee, $cible);
                    $champs[] = 'programme_id';
                }
            }

            if ($champs !== []) {
                $this->journal->enregistrer('classe.modifiee', $verrouillee, ['champs' => $champs]);
            }

            return $verrouillee;
        });

        return $this->charger($classe);
    }

    /**
     * Archive ou réactive. Archiver est refusé tant que des inscriptions actives y sont ouvertes :
     * une classe archivée n'accepte plus de nouvelle inscription (InscriptionService).
     *
     * @throws ValidationException
     */
    public function changerStatut(Classe $classe, bool $actif): Classe
    {
        $classe = DB::transaction(function () use ($classe, $actif): Classe {
            $verrouillee = Classe::query()->whereKey($classe->getKey())->lockForUpdate()->firstOrFail();

            if ($verrouillee->actif === $actif) {
                return $verrouillee;
            }

            if (! $actif) {
                $actives = $verrouillee->inscriptions()->where('statut', StatutInscription::Active)->count();

                if ($actives > 0) {
                    throw ValidationException::withMessages(['actif' => ["La classe compte {$actives} inscription(s) active(s) : clôturez-les ou transférez les étudiants avant de l'archiver."]]);
                }
            }

            $verrouillee->update(['actif' => $actif]);
            $this->journal->enregistrer($actif ? 'classe.reactivee' : 'classe.archivee', $verrouillee);

            return $verrouillee;
        });

        return $this->charger($classe);
    }

    /**
     * @param  Builder<Classe>  $query
     * @return Builder<Classe>
     */
    private function avecEffectifs(Builder $query): Builder
    {
        return $query->withCount(['etudiants', 'inscriptions as inscriptions_actives_count' => fn (Builder $q) => $q->where('statut', StatutInscription::Active)]);
    }

    /**
     * @throws ValidationException
     */
    private function changerProgramme(Classe $classe, ?int $programmeId): void
    {
        if ($classe->programme_id !== null && ($classe->etudiants()->exists() || $classe->inscriptions()->exists())) {
            throw ValidationException::withMessages(['programme_id' => ['Cette classe a déjà des étudiants ou des inscriptions : son programme ne peut plus être changé. Créez une nouvelle classe.']]);
        }

        if ($programmeId === null) {
            $classe->update(['programme_id' => null]);

            return;
        }

        $this->programmes->rattacherClasse($classe, Programme::query()->findOrFail($programmeId));
    }

    /**
     * L'index lower(code) reste la référence face à deux requêtes simultanées : sa violation devient une 422.
     *
     * @param  Closure(): Classe  $ecriture
     */
    private function enregistrer(Closure $ecriture): Classe
    {
        try {
            return DB::transaction($ecriture);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['code' => ['Une classe portant ce code existe déjà.']]);
            }

            throw $exception;
        }
    }
}
