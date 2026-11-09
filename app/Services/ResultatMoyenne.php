<?php

namespace App\Services;

/**
 * Résultat immuable d'un calcul de moyenne générale.
 * Sans aucune note : moyenne, mention et statut valent tous null.
 */
final readonly class ResultatMoyenne
{
    public function __construct(
        public ?float $moyenne,
        public ?string $mention,
        public ?string $statut,
    ) {}

    public function aUneMoyenne(): bool
    {
        return $this->moyenne !== null;
    }

    /**
     * @return array{moyenne: ?float, mention: ?string, statut: ?string}
     */
    public function toArray(): array
    {
        return [
            'moyenne' => $this->moyenne,
            'mention' => $this->mention,
            'statut' => $this->statut,
        ];
    }
}
