<?php

namespace App\Services;

use App\Models\Matiere;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Éditeur de brouillon : seul point d'écriture du contenu d'un programme depuis l'interface. Chaque opération
 * verrouille le programme (FOR UPDATE, le même verrou que ProgrammeService::changerStatut), revérifie qu'il est
 * « brouillon » ou « à corriger », délègue à ProgrammeService (règles de validation et d'intégrité existantes)
 * et journalise sur le programme, dans la même transaction. Une soumission à la revue concurrente ne peut donc
 * pas s'intercaler entre la vérification du statut et l'écriture.
 */
class EditionProgrammeService
{
    public function __construct(
        private readonly ProgrammeService $programmes,
        private readonly JournalAuditService $journal,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees): Programme
    {
        return $this->programmes->creer($donnees);
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifierInformations(Programme $programme, array $donnees): Programme
    {
        return $this->dansBrouillon($programme->getKey(), function (Programme $verrouille) use ($donnees): Programme {
            $champs = $this->programmes->modifierInformations($verrouille, $donnees);

            if ($champs !== []) {
                $this->journal->enregistrer('programme.modifie', $verrouille, ['champs' => $champs]);
            }

            return $verrouille;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function ajouterUnite(Programme $programme, array $donnees): UniteEnseignement
    {
        return $this->dansBrouillon($programme->getKey(), function (Programme $verrouille) use ($donnees): UniteEnseignement {
            $unite = $this->programmes->ajouterUnite($verrouille, $donnees);
            $this->journal->enregistrer('programme.unite_ajoutee', $verrouille, ['unite_id' => $unite->id, 'code' => $unite->code]);

            return $unite;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifierUnite(UniteEnseignement $unite, array $donnees): UniteEnseignement
    {
        return $this->dansBrouillon($unite->programme_id, function (Programme $verrouille) use ($unite, $donnees): UniteEnseignement {
            $unite->setRelation('programme', $verrouille);
            $avant = $unite->getAttributes();
            $unite = $this->programmes->modifierUnite($unite, $donnees);
            $champs = array_keys(array_diff_key($unite->getChanges(), ['updated_at' => true]));

            if ($champs !== []) {
                $this->journal->enregistrer('programme.unite_modifiee', $verrouille, ['unite_id' => $unite->id, 'code' => $avant['code'] ?? $unite->code, 'champs' => $champs]);
            }

            return $unite;
        });
    }

    public function supprimerUnite(UniteEnseignement $unite): void
    {
        $this->dansBrouillon($unite->programme_id, function (Programme $verrouille) use ($unite): void {
            $unite->setRelation('programme', $verrouille);
            $this->programmes->supprimerUnite($unite);
            $this->journal->enregistrer('programme.unite_supprimee', $verrouille, ['unite_id' => $unite->id, 'code' => $unite->code]);
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function ajouterMatiere(UniteEnseignement $unite, Matiere $matiere, array $donnees): ProgrammeMatiere
    {
        return $this->dansBrouillon($unite->programme_id, function (Programme $verrouille) use ($unite, $matiere, $donnees): ProgrammeMatiere {
            $unite->setRelation('programme', $verrouille);
            $ecue = $this->programmes->ajouterMatiere($unite, $matiere, $donnees);
            $this->journal->enregistrer('programme.ecue_ajoutee', $verrouille, ['programme_matiere_id' => $ecue->id, 'unite' => $unite->code, 'matiere' => $matiere->intitule]);

            return $ecue;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifierMatiere(ProgrammeMatiere $ecue, array $donnees): ProgrammeMatiere
    {
        $programmeId = $ecue->unite->programme_id;

        return $this->dansBrouillon($programmeId, function (Programme $verrouille) use ($ecue, $donnees): ProgrammeMatiere {
            $ecue->unite->setRelation('programme', $verrouille);
            $modifiee = $this->programmes->modifierMatiere($ecue, $donnees);
            $champs = array_keys(array_diff_key($modifiee->getChanges(), ['updated_at' => true]));

            if ($champs !== []) {
                $this->journal->enregistrer('programme.ecue_modifiee', $verrouille, ['programme_matiere_id' => $modifiee->id, 'champs' => $champs]);
            }

            return $modifiee;
        });
    }

    public function retirerMatiere(ProgrammeMatiere $ecue): void
    {
        $programmeId = $ecue->unite->programme_id;

        $this->dansBrouillon($programmeId, function (Programme $verrouille) use ($ecue): void {
            $ecue->unite->setRelation('programme', $verrouille);
            $regles = $this->programmes->retirerMatiere($ecue);
            $this->journal->enregistrer('programme.ecue_retiree', $verrouille, [
                'programme_matiere_id' => $ecue->id, 'unite' => $ecue->unite->code, 'matiere' => $ecue->matiere->intitule, 'regles_supprimees' => $regles,
            ]);
        });
    }

    /**
     * @template T
     *
     * @param  Closure(Programme): T  $operation
     * @return T
     *
     * @throws ValidationException
     */
    private function dansBrouillon(int $programmeId, Closure $operation): mixed
    {
        return DB::transaction(function () use ($programmeId, $operation): mixed {
            $verrouille = Programme::query()->whereKey($programmeId)->lockForUpdate()->firstOrFail();

            if (! $verrouille->statut->editableEnBrouillon()) {
                throw ValidationException::withMessages(['statut' => ["Un programme « {$verrouille->statut->libelle()} » ne se modifie pas dans l'éditeur : seuls les brouillons et les programmes à corriger le sont."]]);
            }

            return $operation($verrouille);
        });
    }
}
