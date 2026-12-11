<?php

namespace App\Services;

use App\Exceptions\MatiereNonSupprimableException;
use App\Http\Requests\IndexMatiereRequest;
use App\Models\Matiere;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logique de gestion des matières (intitulé, coefficient, enseignant responsable).
 */
class MatiereService
{
    private const CHAMPS_MODIFIABLES = ['intitule', 'coefficient', 'enseignant_id'];

    private const PER_PAGE_DEFAUT = 15;

    /**
     * @param  array{search?: ?string, enseignant_id?: int|string|null, sort_by?: string, sort_dir?: string, per_page?: int|string}  $filtres  Filtres déjà validés (IndexMatiereRequest).
     * @return LengthAwarePaginator<int, Matiere>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $tri = $filtres['sort_by'] ?? 'intitule';
        // Défense en profondeur : seuls les champs explicitement autorisés peuvent servir au tri.
        $tri = in_array($tri, IndexMatiereRequest::TRIS_AUTORISES, true) ? $tri : 'intitule';
        $sens = ($filtres['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $enseignantId = $filtres['enseignant_id'] ?? null;
        $recherche = $filtres['search'] ?? null;

        $query = Matiere::query()
            ->with('enseignant')
            ->withCount('notes')
            ->when(
                filled($enseignantId),
                fn (Builder $query) => $query->where('enseignant_id', (int) $enseignantId)
            )
            ->when(
                filled($recherche),
                fn (Builder $query) => $this->appliquerRecherche($query, (string) $recherche)
            );

        // Tri sur l'intitulé insensible à la casse, comme l'index d'unicité lower(intitule).
        // $sens est borné à « asc » / « desc » ci-dessus : aucune valeur client n'est interpolée.
        if ($tri === 'intitule') {
            $query->orderByRaw("lower(intitule) {$sens}");
        } else {
            $query->orderBy($tri, $sens);
        }

        return $query
            ->orderBy('id', $sens)
            ->paginate((int) ($filtres['per_page'] ?? self::PER_PAGE_DEFAUT))
            ->withQueryString();
    }

    public function charger(Matiere $matiere): Matiere
    {
        return $matiere->load('enseignant')->loadCount('notes');
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees): Matiere
    {
        $matiere = $this->enregistrer(
            fn (): Matiere => Matiere::query()->create(Arr::only($donnees, self::CHAMPS_MODIFIABLES))
        );

        return $this->charger($matiere);
    }

    /**
     * Seuls les champs fournis sont modifiés : une clé absente ne devient jamais null.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Matiere $matiere, array $donnees): Matiere
    {
        $this->enregistrer(function () use ($matiere, $donnees): Matiere {
            $matiere->update(Arr::only($donnees, self::CHAMPS_MODIFIABLES));

            return $matiere;
        });

        return $this->charger($matiere->refresh());
    }

    /**
     * Supprime une matière sans jamais supprimer de notes : refusé (409) si elle en possède.
     *
     * @throws MatiereNonSupprimableException
     */
    public function supprimer(Matiere $matiere): void
    {
        try {
            DB::transaction(function () use ($matiere): void {
                // Verrou : une note qui référence la matière (FK) attend la fin de la transaction,
                // elle ne peut donc pas apparaître entre la vérification et la suppression.
                $verrouillee = Matiere::query()->whereKey($matiere->getKey())->lockForUpdate()->firstOrFail();

                $nombreDeNotes = $verrouillee->notes()->count();

                if ($nombreDeNotes > 0) {
                    throw MatiereNonSupprimableException::parceQuElleADesNotes($nombreDeNotes);
                }

                // Une matière utilisée par la configuration d'un programme (ECUE) n'est jamais supprimée.
                if ($verrouillee->programmeMatieres()->exists()) {
                    throw MatiereNonSupprimableException::parceQueDesDonneesLaReferencent();
                }

                $verrouillee->delete();
            });
        } catch (QueryException $exception) {
            // Filet de sécurité : violation de clé étrangère malgré la vérification (23503, ou 23001 pour une
            // clé étrangère RESTRICT sous PostgreSQL).
            if (in_array($exception->getCode(), ['23503', '23001'], true)) {
                throw MatiereNonSupprimableException::parceQueDesDonneesLaReferencent();
            }

            throw $exception;
        }
    }

    /**
     * Exécute une écriture en transaction. Les validations de la Form Request ne suffisent pas face
     * à deux requêtes simultanées : l'index lower(intitule) et les clés étrangères restent la
     * référence, et leurs violations sont converties en erreurs de validation (422), pas en 500.
     *
     * @param  Closure(): Matiere  $ecriture
     */
    private function enregistrer(Closure $ecriture): Matiere
    {
        try {
            return DB::transaction($ecriture);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['intitule' => ['Une matière portant cet intitulé existe déjà.']]);
            }

            if ($exception->getCode() === '23503') {
                throw ValidationException::withMessages(['enseignant_id' => ['L\'enseignant sélectionné n\'existe pas ou est inactif.']]);
            }

            throw $exception;
        }
    }

    /**
     * Recherche sur l'intitulé et sur l'enseignant (nom, prénom, nom complet dans les deux ordres).
     * Les jokers LIKE saisis par le client sont neutralisés.
     *
     * @param  Builder<Matiere>  $query
     */
    private function appliquerRecherche(Builder $query, string $terme): void
    {
        $motif = '%'.addcslashes(trim($terme), '%_\\').'%';

        $query->where(function (Builder $groupe) use ($motif): void {
            $groupe->where('intitule', 'ilike', $motif)
                ->orWhereHas('enseignant', function (Builder $enseignant) use ($motif): void {
                    $enseignant->where(function (Builder $champs) use ($motif): void {
                        $champs->where('nom', 'ilike', $motif)
                            ->orWhere('prenom', 'ilike', $motif)
                            ->orWhereRaw("(prenom || ' ' || nom) ilike ?", [$motif])
                            ->orWhereRaw("(nom || ' ' || prenom) ilike ?", [$motif]);
                    });
                });
        });
    }
}
