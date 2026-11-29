<?php

namespace App\Services\Import;

use App\Enums\AnomalieAcademique;

/**
 * Rapport structuré de revue de l'import officiel. Il distingue : valeurs vérifiées, données importées
 * mais à confirmer, éléments exclus, codes dupliqués, contradictions, informations manquantes (plus
 * valeurs illisibles et ambiguïtés), et les divergences entre le fichier source et la base.
 */
final class ImportRapport
{
    /** @var array<string, int> */
    public array $compteurs = [
        'programmes_crees' => 0,
        'programmes_existants' => 0,
        'unites_creees' => 0,
        'unites_existantes' => 0,
        'matieres_creees' => 0,
        'configurations_creees' => 0,
        'configurations_existantes' => 0,
        'regles_creees' => 0,
    ];

    /** @var array<string, int> */
    public array $verifiees = ['unites' => 0, 'ecue' => 0];

    /** @var list<array{reference: string, anomalies: list<string>}> */
    public array $aConfirmer = [];

    /** @var list<array{reference: string, raison: string}> */
    public array $exclus = [];

    /** @var list<array{reference: string, champs: list<string>}> */
    public array $divergences = [];

    /** @var array<string, list<array{reference: string, anomalie: string}>> */
    public array $anomalies = [
        AnomalieAcademique::CATEGORIE_DOUBLON => [],
        AnomalieAcademique::CATEGORIE_CONTRADICTION => [],
        AnomalieAcademique::CATEGORIE_MANQUANT => [],
        AnomalieAcademique::CATEGORIE_ILLISIBLE => [],
        AnomalieAcademique::CATEGORIE_AMBIGU => [],
    ];

    public bool $simulation = false;

    /**
     * @param  list<string>  $codesAnomalies
     */
    public function enregistrerDonnees(string $reference, string $statut, array $codesAnomalies, string $type): void
    {
        if ($statut === 'verifie') {
            $this->verifiees[$type]++;
        } else {
            $this->aConfirmer[] = ['reference' => $reference, 'anomalies' => $codesAnomalies];
        }

        // Toute anomalie est consignée, y compris celles d'identification qui ne rendent pas la donnée « à confirmer ».
        foreach ($codesAnomalies as $code) {
            $anomalie = AnomalieAcademique::from($code);
            $this->anomalies[$anomalie->categorie()][] = ['reference' => $reference, 'anomalie' => $code];
        }
    }

    public function exclure(string $reference, string $raison): void
    {
        $this->exclus[] = ['reference' => $reference, 'raison' => $raison];
    }

    /**
     * @param  list<string>  $champs
     */
    public function diverger(string $reference, array $champs): void
    {
        $this->divergences[] = ['reference' => $reference, 'champs' => $champs];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'simulation' => $this->simulation,
            'compteurs' => $this->compteurs,
            'valeurs_verifiees' => $this->verifiees,
            'importees_a_confirmer' => $this->aConfirmer,
            'exclues' => $this->exclus,
            'divergences_avec_la_base' => $this->divergences,
            ...$this->anomalies,
        ];
    }

    public function toMarkdown(): string
    {
        $lignes = ['# Rapport de revue — import des fiches matières', ''];
        $lignes[] = $this->simulation ? '*Simulation : rien n\'a été écrit en base.*' : '*Import exécuté.*';
        $lignes[] = '';
        $lignes[] = '## Compteurs';

        foreach ($this->compteurs as $nom => $valeur) {
            $lignes[] = "- {$nom} : {$valeur}";
        }

        $lignes[] = '';
        $lignes[] = "## 1. Valeurs vérifiées (lues sans ambiguïté)\n- UE entièrement vérifiées : {$this->verifiees['unites']}\n- ECUE entièrement vérifiés : {$this->verifiees['ecue']}";
        $lignes[] = '';
        $lignes[] = '## 2. Importés mais à confirmer';

        foreach ($this->aConfirmer as $element) {
            $lignes[] = "- {$element['reference']} : ".implode(', ', $element['anomalies']);
        }

        $lignes[] = '';
        $lignes[] = '## 3. Exclus ou indisponibles';

        foreach ($this->exclus as $element) {
            $lignes[] = "- {$element['reference']} : {$element['raison']}";
        }

        $titres = [
            AnomalieAcademique::CATEGORIE_DOUBLON => '4. Codes dupliqués',
            AnomalieAcademique::CATEGORIE_CONTRADICTION => '5. Contradictions',
            AnomalieAcademique::CATEGORIE_MANQUANT => '6. Informations manquantes',
            AnomalieAcademique::CATEGORIE_ILLISIBLE => '7. Valeurs illisibles',
            AnomalieAcademique::CATEGORIE_AMBIGU => '8. Ambiguïtés',
        ];

        foreach ($titres as $categorie => $titre) {
            $lignes[] = '';
            $lignes[] = "## {$titre}";

            foreach ($this->anomalies[$categorie] as $element) {
                $lignes[] = "- {$element['reference']} : {$element['anomalie']}";
            }
        }

        $lignes[] = '';
        $lignes[] = '## 9. Divergences entre le fichier source et la base (aucune modification appliquée)';

        foreach ($this->divergences as $element) {
            $lignes[] = "- {$element['reference']} : ".implode(', ', $element['champs']);
        }

        return implode("\n", $lignes)."\n";
    }
}
