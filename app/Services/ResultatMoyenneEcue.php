<?php

namespace App\Services;

/**
 * Résultat immuable du calcul de la moyenne d'un ECUE.
 *
 * La moyenne est exacte (six décimales) et NON arrondie : la règle d'arrondi officielle n'est pas
 * confirmée (décision D04). Lorsque le calcul est impossible, « moyenne » est null et « raison »
 * explique pourquoi ; il n'y a jamais de valeur de repli (0, moyenne partielle…).
 */
final readonly class ResultatMoyenneEcue
{
    private function __construct(
        public bool $disponible,
        public ?string $moyenne,
        public ?string $raison,
    ) {}

    public static function disponible(string $moyenne): self
    {
        return new self(true, $moyenne, null);
    }

    public static function indisponible(string $raison): self
    {
        return new self(false, null, $raison);
    }

    /**
     * @return array{disponible: bool, moyenne: ?string, raison: ?string}
     */
    public function toArray(): array
    {
        return [
            'disponible' => $this->disponible,
            'moyenne' => $this->moyenne,
            'raison' => $this->raison,
        ];
    }
}
