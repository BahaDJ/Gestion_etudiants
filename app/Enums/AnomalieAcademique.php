<?php

namespace App\Enums;

/**
 * Anomalies relevées dans les documents sources et conservées avec les données importées.
 * Aucune n'est « corrigée » automatiquement : elles attendent une validation humaine (décision D12).
 */
enum AnomalieAcademique: string
{
    case CoefficientUeContradictoire = 'COEFFICIENT_UE_CONTRADICTOIRE';
    case CoefficientUeAbsent = 'COEFFICIENT_UE_ABSENT';
    case CoefficientEcueAbsent = 'COEFFICIENT_ECUE_ABSENT';
    case CreditsEcueIncoherentsAvecUe = 'CREDITS_ECUE_INCOHERENTS_AVEC_UE';
    case TotalHeuresIncoherent = 'TOTAL_HEURES_INCOHERENT';
    case TotalHeuresAbsent = 'TOTAL_HEURES_ABSENT';
    case TableauHoraireIllisible = 'TABLEAU_HORAIRE_ILLISIBLE';
    case HeuresTdTpIllisibles = 'HEURES_TD_TP_ILLISIBLES';
    case PonderationsAbsentes = 'PONDERATIONS_ABSENTES';
    case PonderationsAmbigues = 'PONDERATIONS_AMBIGUES';
    case RegimeControleContinuAvecExamenFinal = 'REGIME_CONTROLE_CONTINU_AVEC_EXAMEN_FINAL';
    case RegimeAbsent = 'REGIME_ABSENT';
    case CodeEcueDuplique = 'CODE_ECUE_DUPLIQUE';
    case CodeAnnexeDifferent = 'CODE_ANNEXE_DIFFERENT';
    case CodeEcueTypographieSuspecte = 'CODE_ECUE_TYPOGRAPHIE_SUSPECTE';
    case CodeUeSemestreIncoherent = 'CODE_UE_SEMESTRE_INCOHERENT';
    case IntituleAnnexeDifferent = 'INTITULE_ANNEXE_DIFFERENT';
    case AnnexeNonAppariee = 'ANNEXE_NON_APPARIEE';
    case AnnexeTitreRecopieDUneAutreEcue = 'ANNEXE_TITRE_RECOPIE_D_UNE_AUTRE_ECUE';
    case NumerotationDuplique = 'NUMEROTATION_3_1_DUPLIQUEE';
    case UniteOptionnelleRegleChoixAbsente = 'UNITE_OPTIONNELLE_REGLE_CHOIX_ABSENTE';

    /**
     * Les anomalies d'identification (intitulés et codes) sont signalées mais ne remettent pas en cause les
     * valeurs académiques lues (heures, crédits, coefficients, pondérations) : seules les autres anomalies
     * font passer un enregistrement à « à confirmer ».
     */
    public function affecteLesValeursAcademiques(): bool
    {
        return ! in_array($this, [
            self::CodeEcueDuplique,
            self::CodeAnnexeDifferent,
            self::CodeEcueTypographieSuspecte,
            self::CodeUeSemestreIncoherent,
            self::IntituleAnnexeDifferent,
            self::AnnexeNonAppariee,
            self::AnnexeTitreRecopieDUneAutreEcue,
            self::NumerotationDuplique,
        ], true);
    }

    public const CATEGORIE_CONTRADICTION = 'contradictions';

    public const CATEGORIE_MANQUANT = 'informations_manquantes';

    public const CATEGORIE_ILLISIBLE = 'valeurs_illisibles';

    public const CATEGORIE_DOUBLON = 'codes_dupliques';

    public const CATEGORIE_AMBIGU = 'ambiguites';

    /**
     * Catégorie utilisée par le rapport de revue de l'import.
     */
    public function categorie(): string
    {
        return match ($this) {
            self::CoefficientUeContradictoire,
            self::CreditsEcueIncoherentsAvecUe,
            self::TotalHeuresIncoherent,
            self::RegimeControleContinuAvecExamenFinal,
            self::CodeUeSemestreIncoherent,
            self::CodeAnnexeDifferent,
            self::IntituleAnnexeDifferent,
            self::AnnexeTitreRecopieDUneAutreEcue => self::CATEGORIE_CONTRADICTION,

            self::CoefficientUeAbsent,
            self::CoefficientEcueAbsent,
            self::TotalHeuresAbsent,
            self::PonderationsAbsentes,
            self::RegimeAbsent,
            self::UniteOptionnelleRegleChoixAbsente => self::CATEGORIE_MANQUANT,

            self::TableauHoraireIllisible,
            self::HeuresTdTpIllisibles => self::CATEGORIE_ILLISIBLE,

            self::CodeEcueDuplique => self::CATEGORIE_DOUBLON,

            self::PonderationsAmbigues,
            self::CodeEcueTypographieSuspecte,
            self::AnnexeNonAppariee,
            self::NumerotationDuplique => self::CATEGORIE_AMBIGU,
        };
    }
}
