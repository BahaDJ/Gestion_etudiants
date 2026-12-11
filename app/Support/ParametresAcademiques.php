<?php

namespace App\Support;

use App\Enums\TypeNote;

/**
 * Paramètres d'une version de règles académiques. Chaque paramètre est NULL tant que l'établissement ne l'a pas
 * décidé : le moteur rend alors le niveau concerné « non calculable » ou la décision « non déterminée », sans
 * jamais supposer de valeur (voir docs/ACADEMIC_DECISION_REGISTER.md).
 *
 * - correspondance        D02 : type de note (DS, TP, EXAMEN) → code de composante d'évaluation, ou null.
 * - combinaison           D02 : plusieurs notes d'une même composante ; seule valeur : moyenne_des_notes.
 * - dispense              D04 : exclure_composante (poids restants renormalisés) | non_reconnue (ECUE non calculable).
 * - ponderation_ue        D03 : poids des ECUE dans l'UE (coefficient | credits).
 * - ponderation_semestre  D03 : poids des UE dans le semestre (coefficient | credits).
 * - ponderation_annee     D03 : semestres_egaux | credits (crédits des UE de chaque semestre).
 * - seuil_validation      D04 : seuil (sur 20, deux décimales) de validation d'UE, de semestre et d'année.
 * - compensation          D04 : aucune | semestre | annee.
 * - arrondi_decimales / arrondi_mode   D04 : précision et mode de la valeur publiée (demi_superieur | troncature).
 * - mentions              D05 : liste [{seuil, libelle}] ; [] : aucune mention (décidé) ; null : non décidé.
 * - controle_eligibilite  D-RESIT-01 : ecue_des_ue_non_validees | ecue_sous_seuil_des_ue_non_validees.
 * - controle_effet        D-RESIT-02/03 : remplace | meilleure_note, appliqué à la composante controle_composante.
 * - controle_absence      D-RESIT-02 : note_principale_conservee | incomplet (absence à la session de contrôle).
 * - capitalisation        D-CAP-01 : aucune | ue_validee | ue_validee_hors_compensation.
 * - credits_compensation  D-CRED-01 : acquis | non_acquis (crédits d'une UE validée par compensation).
 * - progression           D-PROG-01 : annee_validee | credits_minimum (+ progression_credits_min).
 */
final readonly class ParametresAcademiques
{
    public const PONDERATIONS = ['coefficient', 'credits'];

    public const PONDERATIONS_ANNEE = ['semestres_egaux', 'credits'];

    public const COMPENSATIONS = ['aucune', 'semestre', 'annee'];

    public const MODES_ARRONDI = ['demi_superieur', 'troncature'];

    public const ELIGIBILITES_CONTROLE = ['ecue_des_ue_non_validees', 'ecue_sous_seuil_des_ue_non_validees'];

    public const EFFETS_CONTROLE = ['remplace', 'meilleure_note'];

    public const ABSENCES_CONTROLE = ['note_principale_conservee', 'incomplet'];

    public const CAPITALISATIONS = ['aucune', 'ue_validee', 'ue_validee_hors_compensation'];

    public const CREDITS_COMPENSATION = ['acquis', 'non_acquis'];

    public const PROGRESSIONS = ['annee_validee', 'credits_minimum'];

    /**
     * @param  array<string, string|null>  $correspondance
     * @param  list<array{seuil: Fraction, libelle: string}>|null  $mentions
     */
    private function __construct(
        public array $correspondance,
        public ?string $combinaison,
        public ?string $dispense,
        public ?string $ponderationUe,
        public ?string $ponderationSemestre,
        public ?string $ponderationAnnee,
        public ?Fraction $seuilValidation,
        public ?string $compensation,
        public ?int $arrondiDecimales,
        public ?string $arrondiMode,
        public ?array $mentions,
        public ?string $controleEligibilite = null,
        public ?string $controleEffet = null,
        public ?string $controleComposante = null,
        public ?string $capitalisation = null,
        public ?string $creditsCompensation = null,
        public ?string $progression = null,
        public ?int $progressionCreditsMin = null,
        public ?string $controleAbsence = null,
    ) {}

    /**
     * @param  array<string, mixed>  $brut  paramètres déjà validés par erreurs()
     */
    public static function depuis(array $brut): self
    {
        $correspondance = [];

        foreach (TypeNote::cases() as $type) {
            $code = $brut['correspondance'][$type->value] ?? null;
            $correspondance[$type->value] = is_string($code) && $code !== '' ? $code : null;
        }

        $mentions = null;

        if (is_array($brut['mentions'] ?? null)) {
            $mentions = [];

            foreach ($brut['mentions'] as $mention) {
                $mentions[] = ['seuil' => Fraction::depuisDecimal($mention['seuil']) ?? Fraction::zero(), 'libelle' => (string) $mention['libelle']];
            }

            usort($mentions, fn (array $a, array $b): int => $b['seuil']->comparer($a['seuil']));
        }

        $texte = fn (string $cle): ?string => is_string($brut[$cle] ?? null) && $brut[$cle] !== '' ? $brut[$cle] : null;
        $seuil = $brut['seuil_validation'] ?? null;

        return new self(
            $correspondance,
            $texte('combinaison'),
            $texte('dispense'),
            $texte('ponderation_ue'),
            $texte('ponderation_semestre'),
            $texte('ponderation_annee'),
            $seuil === null || $seuil === '' ? null : Fraction::depuisDecimal((string) $seuil),
            $texte('compensation'),
            isset($brut['arrondi_decimales']) && $brut['arrondi_decimales'] !== '' ? (int) $brut['arrondi_decimales'] : null,
            $texte('arrondi_mode'),
            $mentions,
            $texte('controle_eligibilite'),
            $texte('controle_effet'),
            $texte('controle_composante'),
            $texte('capitalisation'),
            $texte('credits_compensation'),
            $texte('progression'),
            isset($brut['progression_credits_min']) && $brut['progression_credits_min'] !== '' ? (int) $brut['progression_credits_min'] : null,
            $texte('controle_absence'),
        );
    }

    /**
     * Paramètres non décidés. Une version n'est soumise ni approuvée tant que cette liste n'est pas vide :
     * aucune version incomplète n'est jamais activée.
     *
     * @return list<string>
     */
    public function nonDecides(): array
    {
        return array_values(array_filter([
            in_array(null, $this->correspondance, true) ? 'Correspondance type de note → composante (D02)' : null,
            $this->combinaison === null ? 'Combinaison de plusieurs notes d\'une composante (D02)' : null,
            $this->dispense === null ? 'Traitement des dispenses (D04)' : null,
            $this->ponderationUe === null ? 'Pondération des ECUE dans l\'UE (D03)' : null,
            $this->ponderationSemestre === null ? 'Pondération des UE dans le semestre (D03)' : null,
            $this->ponderationAnnee === null ? 'Pondération des semestres dans l\'année (D03)' : null,
            $this->seuilValidation === null ? 'Seuil de validation (D04)' : null,
            $this->compensation === null ? 'Règle de compensation (D04)' : null,
            ! $this->arrondiDefini() ? 'Arrondi de la valeur publiée (D04)' : null,
            $this->mentions === null ? 'Mentions (D05)' : null,
            $this->controleEligibilite === null ? 'Éligibilité à la session de contrôle (D-RESIT-01)' : null,
            $this->controleEffet === null || $this->controleComposante === null ? 'Effet de la note de contrôle et composante concernée (D-RESIT-02)' : null,
            $this->controleAbsence === null ? 'Absence à la session de contrôle (D-RESIT-02)' : null,
            $this->capitalisation === null ? 'Capitalisation des UE (D-CAP-01)' : null,
            $this->creditsCompensation === null ? 'Crédits des UE validées par compensation (D-CRED-01)' : null,
            $this->progression === null || ($this->progression === 'credits_minimum' && $this->progressionCreditsMin === null) ? 'Règle de passage (D-PROG-01)' : null,
        ]));
    }

    /**
     * Validation des paramètres bruts. Les codes de composante autorisés sont fournis par l'appelant.
     *
     * @param  array<string, mixed>  $brut
     * @param  list<string>  $composantes
     * @return array<string, list<string>>
     */
    public static function erreurs(array $brut, array $composantes): array
    {
        $erreurs = [];
        $parmi = function (string $cle, array $valeurs) use ($brut, &$erreurs): void {
            $valeur = $brut[$cle] ?? null;

            if ($valeur !== null && $valeur !== '' && ! in_array($valeur, $valeurs, true)) {
                $erreurs["parametres.{$cle}"] = ['Valeur non autorisée.'];
            }
        };

        $correspondance = $brut['correspondance'] ?? [];

        if (! is_array($correspondance)) {
            $erreurs['parametres.correspondance'] = ['Correspondance invalide.'];
        } else {
            foreach ($correspondance as $type => $code) {
                if (TypeNote::tryFrom((string) $type) === null) {
                    $erreurs['parametres.correspondance'] = ["Type de note inconnu : {$type}."];
                } elseif ($code !== null && $code !== '' && ! in_array($code, $composantes, true)) {
                    $erreurs["parametres.correspondance.{$type}"] = ['Composante inconnue.'];
                }
            }
        }

        $parmi('combinaison', ['moyenne_des_notes']);
        $parmi('dispense', ['exclure_composante', 'non_reconnue']);
        $parmi('controle_eligibilite', self::ELIGIBILITES_CONTROLE);
        $parmi('controle_effet', self::EFFETS_CONTROLE);
        $parmi('controle_composante', $composantes);
        $parmi('capitalisation', self::CAPITALISATIONS);
        $parmi('controle_absence', self::ABSENCES_CONTROLE);
        $parmi('credits_compensation', self::CREDITS_COMPENSATION);
        $parmi('progression', self::PROGRESSIONS);

        $minimum = $brut['progression_credits_min'] ?? null;

        if ($minimum !== null && $minimum !== '' && (filter_var($minimum, FILTER_VALIDATE_INT) === false || (int) $minimum < 1 || (int) $minimum > 360)) {
            $erreurs['parametres.progression_credits_min'] = ['Nombre de crédits entre 1 et 360.'];
        }
        $parmi('ponderation_ue', self::PONDERATIONS);
        $parmi('ponderation_semestre', self::PONDERATIONS);
        $parmi('ponderation_annee', self::PONDERATIONS_ANNEE);
        $parmi('compensation', self::COMPENSATIONS);
        $parmi('arrondi_mode', self::MODES_ARRONDI);

        $seuil = $brut['seuil_validation'] ?? null;

        if ($seuil !== null && $seuil !== '' && (! is_scalar($seuil) || ($f = Fraction::depuisDecimal((string) $seuil)) === null || $f->comparer(new Fraction(20)) > 0)) {
            $erreurs['parametres.seuil_validation'] = ['Seuil sur 20 (deux décimales au plus).'];
        }

        $decimales = $brut['arrondi_decimales'] ?? null;

        if ($decimales !== null && $decimales !== '' && (filter_var($decimales, FILTER_VALIDATE_INT) === false || (int) $decimales < 0 || (int) $decimales > 3)) {
            $erreurs['parametres.arrondi_decimales'] = ['Entre 0 et 3 décimales.'];
        }

        $mentions = $brut['mentions'] ?? null;

        if ($mentions !== null && $mentions !== []) {
            if (! is_array($mentions)) {
                $erreurs['parametres.mentions'] = ['Liste de mentions invalide.'];
            } else {
                foreach ($mentions as $i => $mention) {
                    if (! is_array($mention) || trim((string) ($mention['libelle'] ?? '')) === '' || Fraction::depuisDecimal((string) ($mention['seuil'] ?? '')) === null) {
                        $erreurs["parametres.mentions.{$i}"] = ['Chaque mention exige un libellé et un seuil sur 20.'];
                    }
                }
            }
        }

        return $erreurs;
    }

    public function arrondir(Fraction $valeur): string
    {
        return $valeur->arrondir($this->arrondiDecimales ?? 2, $this->arrondiMode ?? 'demi_superieur');
    }

    /**
     * Arrondi effectivement défini par la version (sinon l'affichage par défaut, 2 décimales au demi supérieur, est signalé).
     */
    public function arrondiDefini(): bool
    {
        return $this->arrondiDecimales !== null && $this->arrondiMode !== null;
    }

    public function mention(Fraction $publiee): ?string
    {
        foreach ($this->mentions ?? [] as $mention) {
            if ($publiee->comparer($mention['seuil']) >= 0) {
                return $mention['libelle'];
            }
        }

        return null;
    }
}
