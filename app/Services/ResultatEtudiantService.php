<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\FeuilleNotes;
use App\Models\Note;

/**
 * Point d'entrée UNIQUE du calcul des résultats d'un étudiant (notes, moyennes, mention, statut).
 *
 * Règle appliquée (celle du cahier des charges, seule règle confirmée par le projet) :
 *  - moyenne d'une matière = moyenne arithmétique de ses notes (DS, EXAMEN, TP confondus) ;
 *  - moyenne générale = moyenne des matières pondérée par `matieres.coefficient` ;
 *  - mention et statut = seuils de config/scolarite.php, évalués par MoyenneService.
 *
 * Une matière sans coefficient (matière issue des fiches officielles, décision D10) n'est pas
 * comptée dans la moyenne générale : elle est signalée, jamais traitée comme coefficient 0 en silence.
 * Les formules d'UE, de semestre et d'année (D03), la validation (D04) et les mentions officielles (D05)
 * ne sont volontairement PAS implémentées : elles attendent une décision académique.
 */
class ResultatEtudiantService
{
    public function __construct(private readonly MoyenneService $moyennes) {}

    /**
     * @return array<string, mixed>
     */
    public function pour(Etudiant $etudiant): array
    {
        // Les notes de contrôle (rattrapage) n'entrent pas dans cette moyenne indicative : la mêler à la note de la
        // session principale fausserait la moyenne arithmétique. Leur effet relève du moteur académique (D-RESIT-02).
        $notes = $etudiant->notes()
            ->where(fn ($q) => $q->whereNull('feuille_notes_id')
                ->orWhereNotIn('feuille_notes_id', FeuilleNotes::query()->whereNotNull('session_controle_id')->select('id')))
            ->with('matiere:id,intitule,coefficient')
            ->orderBy('matiere_id')
            ->orderBy('id')
            ->get();

        $decimales = (int) config('scolarite.decimales');
        $matieres = [];
        $calculables = [];
        $sansCoefficient = 0;

        foreach ($notes->groupBy('matiere_id') as $lot) {
            $matiere = $lot->first()->matiere;
            $coefficient = $matiere->coefficient === null ? null : (float) $matiere->coefficient;
            $valeurs = $lot->map(fn (Note $note): float => (float) $note->valeur)->all();
            $prisEnCompte = $coefficient !== null && $coefficient > 0;
            $moyenne = $this->moyennes->moyenneMatiere($valeurs);

            if ($prisEnCompte) {
                $calculables[] = ['coefficient' => $coefficient, 'valeurs' => $valeurs];
            } else {
                $sansCoefficient++;
            }

            $matieres[] = [
                'matiere_id' => $matiere->id,
                'intitule' => $matiere->intitule,
                'coefficient' => $coefficient,
                'pris_en_compte' => $prisEnCompte,
                'moyenne' => $moyenne === null ? null : round($moyenne, $decimales),
                'notes' => $lot->map(fn (Note $note): array => [
                    'id' => $note->id,
                    'type' => $note->type->value,
                    'valeur' => (float) $note->valeur,
                    'programme_matiere_id' => $note->programme_matiere_id,
                ])->values()->all(),
            ];
        }

        $resultat = $this->moyennes->calculer($calculables);

        $avertissements = [];
        if ($sansCoefficient > 0) {
            $avertissements[] = "{$sansCoefficient} matière(s) sans coefficient ne sont pas prises en compte dans la moyenne générale.";
        }
        if ($notes->isEmpty()) {
            $avertissements[] = 'Aucune note enregistrée : aucune moyenne ne peut être calculée.';
        } elseif (! $resultat->aUneMoyenne()) {
            $avertissements[] = 'Aucune matière notée n\'a de coefficient : la moyenne générale ne peut pas être calculée.';
        }

        return [
            'etudiant_id' => $etudiant->getKey(),
            'notes_count' => $notes->count(),
            'matieres' => $matieres,
            'moyenne_generale' => $resultat->moyenne,
            'mention' => $resultat->mention,
            'statut' => $resultat->statut,
            // D05 : les seuils de mention du cahier des charges ne sont pas confirmés comme officiels.
            'mention_officielle' => false,
            'avertissements' => $avertissements,
        ];
    }
}
