<?php

namespace App\Services;

use App\Exceptions\EtudiantNonSupprimableException;
use App\Http\Requests\IndexEtudiantRequest;
use App\Models\Classe;
use App\Models\Etudiant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Logique de gestion des dossiers étudiants. Un Etudiant est un dossier académique ; son compte de connexion est
 * provisionné à la création par ProvisionnementCompteService (même transaction), jamais modifié ici ensuite.
 */
class EtudiantService
{
    private const CHAMPS_MODIFIABLES = ['nom', 'prenom', 'email', 'classe_id'];

    private const PER_PAGE_DEFAUT = 15;

    /**
     * @param  array{search?: ?string, classe_id?: int|string|null, sans_note?: bool|int|string|null, sort_by?: string, sort_dir?: string, per_page?: int|string}  $filtres  Filtres déjà validés (IndexEtudiantRequest).
     * @return LengthAwarePaginator<int, Etudiant>
     */
    public function paginer(array $filtres): LengthAwarePaginator
    {
        $tri = $filtres['sort_by'] ?? 'nom';
        // Défense en profondeur : seuls les champs explicitement autorisés peuvent servir au tri.
        $tri = in_array($tri, IndexEtudiantRequest::TRIS_AUTORISES, true) ? $tri : 'nom';
        $sens = ($filtres['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $classeId = $filtres['classe_id'] ?? null;
        $recherche = $filtres['search'] ?? null;

        return Etudiant::query()
            ->with('classe')
            ->withCount('notes')
            ->when(
                filled($classeId),
                fn (Builder $query) => $query->where('classe_id', (int) $classeId)
            )
            ->when(
                filled($recherche),
                fn (Builder $query) => $this->appliquerRecherche($query, (string) $recherche)
            )
            // Étudiants sans aucune note (indicateur « À traiter » du tableau de bord).
            ->when((bool) ($filtres['sans_note'] ?? false), fn (Builder $query) => $query->doesntHave('notes'))
            ->orderBy($tri, $sens)
            ->orderBy('id', $sens)
            ->paginate((int) ($filtres['per_page'] ?? self::PER_PAGE_DEFAUT))
            ->withQueryString();
    }

    public function charger(Etudiant $etudiant): Etudiant
    {
        return $etudiant->load('classe')->loadCount('notes');
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees): Etudiant
    {
        // Fiche et compte (rôle, liaison, invitation) : tout ou rien ; le courriel part après validation.
        $etudiant = DB::transaction(function () use ($donnees): Etudiant {
            $etudiant = Etudiant::query()->create(Arr::only($donnees, self::CHAMPS_MODIFIABLES));
            app(ProvisionnementCompteService::class)->etudiant($etudiant);

            return $etudiant;
        });

        return $this->charger($etudiant->refresh());
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Etudiant $etudiant, array $donnees): Etudiant
    {
        DB::transaction(function () use ($etudiant, $donnees): void {
            $modifications = Arr::only($donnees, self::CHAMPS_MODIFIABLES);

            // Un étudiant inscrit change de classe par transfert d'inscription : l'historique est conservé (D08).
            if (isset($modifications['classe_id']) && (int) $modifications['classe_id'] !== $etudiant->classe_id && $etudiant->inscriptionActive()->exists()) {
                app(InscriptionService::class)->changerClasse($etudiant, Classe::query()->findOrFail((int) $modifications['classe_id']));
                unset($modifications['classe_id']);
            }

            $etudiant->update($modifications);
        });

        return $this->charger($etudiant->refresh());
    }

    /**
     * Supprime un dossier sans jamais supprimer de notes : refusé (409) s'il en possède.
     *
     * @throws EtudiantNonSupprimableException
     */
    public function supprimer(Etudiant $etudiant): void
    {
        try {
            DB::transaction(function () use ($etudiant): void {
                // Verrou pour éviter qu'une note soit ajoutée entre la vérification et la suppression.
                $verrouille = Etudiant::query()->whereKey($etudiant->getKey())->lockForUpdate()->firstOrFail();

                $nombreDeNotes = $verrouille->notes()->count();

                if ($nombreDeNotes > 0) {
                    throw EtudiantNonSupprimableException::parceQuIlADesNotes($nombreDeNotes);
                }

                // Le compte lié est conservé (jamais supprimé ici) mais ne peut plus être activé pour cette fiche.
                if ($verrouille->user !== null) {
                    app(InvitationCompteService::class)->revoquer($verrouille->user, 'fiche_supprimee');
                }

                $verrouille->delete();
            });
        } catch (QueryException $exception) {
            // Filet de sécurité : violation de clé étrangère (SQLSTATE 23503) malgré la vérification.
            if ($exception->getCode() === '23503') {
                throw EtudiantNonSupprimableException::parceQueDesDonneesLeReferencent();
            }

            throw $exception;
        }
    }

    /**
     * Recherche (nom, prénom, e-mail, nom complet, code de classe) : partagée par la liste des étudiants,
     * le filtre des notes et le choix d'un étudiant dans le formulaire de note.
     *
     * @param  Builder<Etudiant>  $query
     */
    public function appliquerRecherche(Builder $query, string $terme): void
    {
        $motif = '%'.addcslashes(trim($terme), '%_\\').'%';

        $query->where(function (Builder $groupe) use ($motif): void {
            $groupe->where('nom', 'ilike', $motif)
                ->orWhere('prenom', 'ilike', $motif)
                ->orWhere('email', 'ilike', $motif)
                ->orWhereRaw("(prenom || ' ' || nom) ilike ?", [$motif])
                ->orWhereRaw("(nom || ' ' || prenom) ilike ?", [$motif])
                ->orWhereHas('classe', fn (Builder $classe) => $classe->where('code', 'ilike', $motif));
        });
    }
}
