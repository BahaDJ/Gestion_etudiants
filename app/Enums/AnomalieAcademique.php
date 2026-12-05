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

    /** Description française : reformulation du code relevé à l'import, sans jugement sur la bonne valeur. */
    public function libelle(): string
    {
        return match ($this) {
            self::CoefficientUeContradictoire => 'Le coefficient de l\'UE diffère d\'une section à l\'autre de la fiche.',
            self::CoefficientUeAbsent => 'Le coefficient de l\'UE n\'apparaît pas dans la fiche.',
            self::CoefficientEcueAbsent => 'Le coefficient de l\'ECUE n\'apparaît pas dans la fiche.',
            self::CreditsEcueIncoherentsAvecUe => 'Les crédits des ECUE ne correspondent pas aux crédits de l\'UE.',
            self::TotalHeuresIncoherent => 'La somme des heures ne correspond pas au total indiqué dans la fiche.',
            self::TotalHeuresAbsent => 'La fiche n\'indique pas de total d\'heures : les heures n\'ont pas pu être recoupées.',
            self::TableauHoraireIllisible => 'Le tableau des heures est illisible dans la fiche.',
            self::HeuresTdTpIllisibles => 'Les heures de TD et de TP sont illisibles dans la fiche.',
            self::PonderationsAbsentes => 'La fiche ne donne pas les pondérations de l\'évaluation.',
            self::PonderationsAmbigues => 'Les pondérations de l\'évaluation sont ambiguës dans la fiche.',
            self::RegimeControleContinuAvecExamenFinal => 'Régime « contrôle continu » indiqué alors que la fiche prévoit un examen final.',
            self::RegimeAbsent => 'Le régime d\'évaluation n\'apparaît pas dans la fiche.',
            self::CodeEcueDuplique => 'Ce code ECUE est porté par plusieurs ECUE dans les fiches.',
            self::CodeAnnexeDifferent => 'Le code ECUE de l\'annexe diffère de celui du tableau §3.1.',
            self::CodeEcueTypographieSuspecte => 'Le code ECUE semble contenir une faute de frappe.',
            self::CodeUeSemestreIncoherent => 'Le code de l\'UE ne correspond pas à son semestre.',
            self::IntituleAnnexeDifferent => 'L\'intitulé de l\'annexe diffère de celui du tableau §3.1.',
            self::AnnexeNonAppariee => 'Aucune annexe n\'a pu être associée à cet ECUE.',
            self::AnnexeTitreRecopieDUneAutreEcue => 'Le titre de l\'annexe semble recopié d\'un autre ECUE.',
            self::NumerotationDuplique => 'La numérotation du tableau §3.1 est dupliquée dans la fiche.',
            self::UniteOptionnelleRegleChoixAbsente => 'L\'UE est optionnelle, mais la fiche ne précise pas la règle de choix.',
        };
    }

    /**
     * Champs que l'anomalie met en doute et qu'une correction D12 peut confirmer ou modifier. Vide : rien à
     * corriger par valeur (décision institutionnelle, pondérations, ou simple signalement d'identification).
     *
     * @return list<string>
     */
    public function champs(): array
    {
        return match ($this) {
            self::CoefficientUeContradictoire, self::CoefficientUeAbsent, self::CoefficientEcueAbsent => ['coefficient'],
            self::CreditsEcueIncoherentsAvecUe => ['credits'],
            self::TotalHeuresIncoherent, self::TotalHeuresAbsent, self::TableauHoraireIllisible => ['heures_cours', 'heures_td', 'heures_tp', 'heures_autres'],
            self::HeuresTdTpIllisibles => ['heures_td', 'heures_tp'],
            self::RegimeControleContinuAvecExamenFinal, self::RegimeAbsent => ['regime'],
            self::CodeEcueDuplique, self::CodeAnnexeDifferent, self::CodeEcueTypographieSuspecte => ['code_ecue'],
            self::CodeUeSemestreIncoherent => ['code', 'semestre'],
            default => [],
        };
    }

    /** « elevee » : une valeur académique est incertaine ; « faible » : identification seulement. */
    public function gravite(): string
    {
        return $this->affecteLesValeursAcademiques() ? 'elevee' : 'faible';
    }

    /**
     * « correction » : une valeur peut être confirmée ou corrigée ici ; « decision » : une décision
     * institutionnelle est nécessaire ; « signalement » : trace conservée, aucune valeur à corriger.
     */
    public function nature(): string
    {
        return match (true) {
            $this->champs() !== [] => 'correction',
            $this->affecteLesValeursAcademiques() => 'decision',
            default => 'signalement',
        };
    }

    public function actionRecommandee(): string
    {
        return match ($this->nature()) {
            'correction' => 'Vérifier la fiche officielle, puis confirmer ou corriger chaque champ concerné.',
            'decision' => 'Décision de l\'établissement requise (pondérations ou règle de choix) : aucune correction de valeur ici.',
            default => 'Aucune valeur à corriger : l\'écart reste tracé (référence des intitulés et codes, D14).',
        };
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
