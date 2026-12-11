<?php

namespace App\Services;

use App\Enums\StatutFeuille;
use App\Enums\StatutSessionControle;
use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\InscriptionControle;
use App\Models\ProgrammeMatiere;
use App\Models\SaisieNote;
use App\Models\SessionControle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Espace enseignant : vues en lecture sur le périmètre de l'enseignant connecté, sans aucune écriture (les notes
 * passent exclusivement par FeuilleNotesService). Le périmètre est celui des affectations EN COURS de la fiche liée
 * (FeuilleNotesService::matieresEnseignees, même règle que FeuilleNotesPolicy) ; les étudiants visibles sont ceux de
 * l'effectif de ces matières (classe actuelle dans le programme de la matière, même règle que les feuilles).
 */
class EspaceEnseignantService
{
    public function __construct(private readonly FeuilleNotesService $feuilles) {}

    /**
     * Compteurs réels du tableau de bord, limités au périmètre de l'enseignant.
     *
     * @return array{matieres: int, programmes: int, classes: int, etudiants: int, feuilles: array<string, int>, a_corriger: int, controles: list<array{session: SessionControle, matiere: ProgrammeMatiere, inscrits: int, feuille: FeuilleNotes|null}>}
     */
    public function tableauDeBord(User $user): array
    {
        $matieres = $this->feuilles->matieresEnseignees($user);
        $programmes = ProgrammeMatiere::query()->whereIn('programme_matieres.id', $matieres)
            ->join('unites_enseignement', 'unites_enseignement.id', '=', 'programme_matieres.unite_enseignement_id')
            ->distinct()->pluck('unites_enseignement.programme_id')->all();
        $etudiants = Etudiant::query()->whereHas('classe', fn (Builder $q) => $q->whereIn('programme_id', $programmes));
        $mesFeuilles = FeuilleNotes::query()->whereIn('programme_matiere_id', $this->feuilles->matieresEnseignees($user, actuellement: false));

        return [
            'matieres' => count($matieres),
            'programmes' => count($programmes),
            'classes' => (clone $etudiants)->distinct()->count('classe_id'),
            'etudiants' => $etudiants->count(),
            'feuilles' => (clone $mesFeuilles)->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut')->map(fn ($n): int => (int) $n)->all(),
            'a_corriger' => (clone $mesFeuilles)->where('statut', StatutFeuille::Brouillon->value)->whereNotNull('motif_renvoi')->count(),
            'controles' => $this->controles($user),
        ];
    }

    /**
     * Sessions de contrôle en phase d'examens qui concernent les matières en cours de l'enseignant, avec le nombre
     * d'inscrits par élément et la feuille de contrôle existante (au plus une par élément et par session).
     *
     * @return list<array{session: SessionControle, matiere: ProgrammeMatiere, inscrits: int, feuille: FeuilleNotes|null}>
     */
    public function controles(User $user): array
    {
        $lignes = [];
        $matieres = ProgrammeMatiere::query()->whereIn('id', $this->feuilles->matieresEnseignees($user))->with(['unite', 'matiere:id,intitule'])->get();

        foreach ($matieres as $pm) {
            $sessions = SessionControle::query()->where('programme_id', $pm->unite->programme_id)->where('semestre', $pm->unite->semestre)
                ->where('statut', StatutSessionControle::Examens->value)->get();

            foreach ($sessions as $session) {
                $inscrits = InscriptionControle::query()->where('session_controle_id', $session->id)->where('programme_matiere_id', $pm->id)
                    ->where('statut', InscriptionControle::INSCRITE)->count();

                if ($inscrits > 0) {
                    $feuille = FeuilleNotes::query()->where('session_controle_id', $session->id)->where('programme_matiere_id', $pm->id)->first();
                    $lignes[] = ['session' => $session, 'matiere' => $pm, 'inscrits' => $inscrits, 'feuille' => $feuille];
                }
            }
        }

        return $lignes;
    }

    /**
     * Étudiants de l'effectif des matières en cours de l'enseignant (une matière précise si demandée et enseignée).
     *
     * @return Builder<Etudiant>
     */
    public function etudiants(User $user, ?int $programmeMatiereId = null, string $recherche = ''): Builder
    {
        $matieres = $this->feuilles->matieresEnseignees($user);

        if ($programmeMatiereId !== null) {
            $matieres = in_array($programmeMatiereId, $matieres, true) ? [$programmeMatiereId] : [];
        }

        $programmes = ProgrammeMatiere::query()->whereIn('programme_matieres.id', $matieres)
            ->join('unites_enseignement', 'unites_enseignement.id', '=', 'programme_matieres.unite_enseignement_id')
            ->distinct()->pluck('unites_enseignement.programme_id')->all();

        return Etudiant::query()->with('classe:id,code,nom')
            ->whereHas('classe', fn (Builder $q) => $q->whereIn('programme_id', $programmes))
            ->when(trim($recherche) !== '', fn (Builder $q) => $q->where(fn (Builder $g) => $g
                ->where('nom', 'ilike', '%'.addcslashes(trim($recherche), '%_\\').'%')
                ->orWhere('prenom', 'ilike', '%'.addcslashes(trim($recherche), '%_\\').'%')
                ->orWhereRaw("(prenom || ' ' || nom) ilike ?", ['%'.addcslashes(trim($recherche), '%_\\').'%'])))
            ->orderBy('nom')->orderBy('prenom')->orderBy('id');
    }

    public function peutVoir(User $user, Etudiant $etudiant): bool
    {
        return $this->etudiants($user)->whereKey($etudiant->id)->exists();
    }

    /**
     * Saisies de cet étudiant sur les feuilles des matières en cours de l'enseignant (ses propres feuilles, tous
     * statuts : il en est l'auteur). Aucune note d'une autre matière, aucun résultat calculé.
     *
     * @return Collection<int, SaisieNote>
     */
    public function saisiesDe(User $user, Etudiant $etudiant): Collection
    {
        return SaisieNote::query()->where('etudiant_id', $etudiant->id)
            ->whereHas('feuille', fn (Builder $q) => $q->whereIn('programme_matiere_id', $this->feuilles->matieresEnseignees($user)))
            ->with(['feuille:id,programme_matiere_id,session_controle_id,type,libelle,statut', 'feuille.programmeMatiere.matiere:id,intitule'])
            ->orderBy('feuille_notes_id')->get()->toBase();
    }
}
