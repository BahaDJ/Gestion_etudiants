<?php

namespace App\Support;

/**
 * Résultat d'un niveau de calcul (ecue, ue, semestre, annee) : valeur exacte, statut, décision, entrées utilisées,
 * poids, éléments manquants et explication lisible. Un résultat n'a de moyenne que s'il est « calcule ».
 */
final class NoeudResultat
{
    public const CALCULE = 'calcule';

    public const INCOMPLET = 'incomplet';

    public const NON_EVALUE = 'non_evalue';

    public const NON_CALCULABLE = 'non_calculable';

    public const VALIDEE = 'validee';

    public const VALIDEE_COMPENSATION = 'validee_par_compensation';

    public const NON_VALIDEE = 'non_validee';

    public const NON_DETERMINEE = 'non_determinee';

    /** @var list<array<string, mixed>> */
    public array $entrees = [];

    /** @var list<string> */
    public array $manquants = [];

    /** @var list<string> */
    public array $explication = [];

    /** @var list<NoeudResultat> */
    public array $enfants = [];

    public string $statut = self::CALCULE;

    public string $decision = self::NON_DETERMINEE;

    public ?Fraction $moyenne = null;

    public ?string $publiee = null;

    public ?string $mention = null;

    /** Poids de ce niveau dans le niveau supérieur (valeur exacte et base : coefficient, credits, poids…). */
    public ?string $poids = null;

    public ?string $basePoids = null;

    /** Identifiant de l'élément calculé : unite_enseignement_id (ue) ou programme_matiere_id (ecue). */
    public ?int $ref = null;

    public function __construct(public string $niveau, public string $code, public string $libelle) {}

    /**
     * Statut le plus défavorable : non_calculable > incomplet > non_evalue > calcule. Des enfants mêlant
     * calculés et non évalués donnent « incomplet » (évaluation partielle).
     *
     * @param  list<string>  $statuts
     */
    public static function statutAgrege(array $statuts): string
    {
        if ($statuts === []) {
            return self::NON_EVALUE;
        }

        if (in_array(self::NON_CALCULABLE, $statuts, true)) {
            return self::NON_CALCULABLE;
        }

        if (in_array(self::INCOMPLET, $statuts, true)) {
            return self::INCOMPLET;
        }

        $uniques = array_values(array_unique($statuts));

        return $uniques === [self::NON_EVALUE] ? self::NON_EVALUE : (in_array(self::NON_EVALUE, $uniques, true) ? self::INCOMPLET : self::CALCULE);
    }

    /**
     * Libellé d'un statut de calcul ou d'une décision, et sa couleur de badge.
     *
     * @return array{0: string, 1: string}
     */
    public static function libelle(string $code): array
    {
        return match ($code) {
            self::CALCULE => ['Calculé', 'green'],
            self::INCOMPLET => ['Incomplet', 'amber'],
            self::NON_EVALUE => ['Non évalué', 'zinc'],
            self::NON_CALCULABLE => ['Non calculable', 'red'],
            self::VALIDEE => ['Validé', 'green'],
            self::VALIDEE_COMPENSATION => ['Validé par compensation', 'teal'],
            self::NON_VALIDEE => ['Non validé', 'red'],
            default => ['Non déterminé', 'zinc'],
        };
    }

    public function nonCalculable(string $raison): self
    {
        $this->statut = self::NON_CALCULABLE;
        $this->moyenne = null;
        $this->explication[] = $raison;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'niveau' => $this->niveau,
            'ref' => $this->ref,
            'code' => $this->code,
            'libelle' => $this->libelle,
            'statut' => $this->statut,
            'decision' => $this->decision,
            'moyenne_exacte' => $this->moyenne === null ? null : (string) $this->moyenne,
            'moyenne' => $this->publiee,
            'mention' => $this->mention,
            'poids' => $this->poids,
            'base_poids' => $this->basePoids,
            'entrees' => $this->entrees,
            'manquants' => $this->manquants,
            'explication' => $this->explication,
            'enfants' => array_map(fn (self $e) => $e->toArray(), $this->enfants),
        ];
    }
}
