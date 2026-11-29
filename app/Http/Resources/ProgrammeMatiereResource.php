<?php

namespace App\Http\Resources;

use App\Models\ProgrammeMatiere;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Configuration d'une matière dans un programme. Les valeurs inconnues restent null (jamais 0).
 *
 * @mixin ProgrammeMatiere
 */
class ProgrammeMatiereResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ordre' => $this->ordre,
            'matiere' => $this->whenLoaded('matiere', fn (): array => [
                'id' => $this->matiere->id,
                'intitule' => $this->matiere->intitule,
            ]),
            'code_ecue' => $this->code_ecue,
            'code_ecue_annexe' => $this->code_ecue_annexe,
            'intitule_annexe' => $this->intitule_annexe,
            'heures_cours' => self::nombre($this->heures_cours),
            'heures_td' => self::nombre($this->heures_td),
            'heures_tp' => self::nombre($this->heures_tp),
            'heures_autres' => self::nombre($this->heures_autres),
            'credits' => $this->credits,
            'coefficient' => self::nombre($this->coefficient),
            'regime' => $this->regime?->value,
            'evaluation_statut' => $this->evaluation_statut->value,
            'statut_donnees' => $this->statut_donnees->value,
            'anomalies' => $this->anomalies ?? [],
            'regles_evaluation' => $this->whenLoaded('regles', fn (): array => $this->regles
                ->map(fn ($regle): array => [
                    'composante' => $regle->composante->code,
                    'poids' => self::nombre($regle->poids),
                ])->values()->all()),
            'source_document' => $this->source_document,
            'source_section' => $this->source_section,
        ];
    }

    public static function nombre(?string $valeur): ?float
    {
        return $valeur === null ? null : (float) $valeur;
    }
}
