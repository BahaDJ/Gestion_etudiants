<?php

namespace App\Support;

use App\Enums\AnomalieAcademique;
use App\Models\Programme;
use App\Models\ProgrammeMatiere;
use App\Models\UniteEnseignement;

/**
 * Une anomalie d'une UE ou d'un ECUE, calculée à la demande par DetectionAnomaliesService (jamais stockée).
 *
 * origine : « import » (code relevé dans la fiche, colonne « anomalies »), « detection » (constat objectif sur
 * les valeurs en base) ou « import_et_detection ».
 * etat : « ouverte » (une valeur reste à confirmer ou corriger), « en_cours » (une correction est ouverte),
 * « resolue » (chaque champ concerné a une correction appliquée, ou pondérations vérifiées), « decision »
 * (décision institutionnelle requise, aucune correction de valeur possible), « information » (simple signalement).
 */
final readonly class AnomalieDetectee
{
    public const ETATS = ['ouverte', 'en_cours', 'resolue', 'decision', 'information'];

    /**
     * @param  list<string>  $preuves
     * @param  array<string, int>  $correctionsOuvertes  champ => id de la correction ouverte
     */
    public function __construct(
        public AnomalieAcademique $code,
        public Programme $programme,
        public string $cibleType,
        public UniteEnseignement|ProgrammeMatiere $cible,
        public string $origine,
        public array $preuves,
        public string $etat,
        public array $correctionsOuvertes,
    ) {}

    /** Identifiant stable : même anomalie, même clé, à chaque détection. */
    public function cle(): string
    {
        return "{$this->cibleType}:{$this->cible->getKey()}:{$this->code->value}";
    }

    public function libelleCible(): string
    {
        return ChampsCorrigeables::libelleCible($this->cible);
    }

    /**
     * Champs proposables : ceux que l'anomalie met en doute, sans correction déjà ouverte.
     *
     * @return list<string>
     */
    public function champsProposables(): array
    {
        return array_values(array_filter($this->code->champs(), fn (string $champ): bool => ! isset($this->correctionsOuvertes[$champ])));
    }

    public function libelleEtat(): string
    {
        return match ($this->etat) {
            'ouverte' => 'À traiter',
            'en_cours' => 'Correction en cours',
            'resolue' => 'Résolue',
            'decision' => 'Décision requise',
            default => 'Information',
        };
    }
}
