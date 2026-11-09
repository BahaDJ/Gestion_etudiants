<?php

namespace App\Services;

/**
 * Calcul de la moyenne pondérée, de la mention et du statut (RG2, RG3, RG6, RG7).
 *
 * Aucun résultat n'est stocké. La configuration (config/scolarite.php) peut être
 * passée explicitement, ce qui rend le service testable sans conteneur Laravel.
 *
 * @phpstan-type Matiere array{coefficient: numeric-string|int|float, valeurs: array<array-key, numeric-string|int|float>}
 * @phpstan-type Config array{decimales: int, admission: array{seuil: int|float}, mentions: list<array{seuil: int|float, libelle: string}>}
 */
class MoyenneService
{
    /** @var Config */
    private array $config;

    /**
     * @param  Config|null  $config
     */
    public function __construct(?array $config = null)
    {
        /** @var Config $resolue */
        $resolue = $config ?? config('scolarite');

        $mentions = $resolue['mentions'];
        usort($mentions, static fn (array $a, array $b): int => $b['seuil'] <=> $a['seuil']);
        $resolue['mentions'] = $mentions;

        $this->config = $resolue;
    }

    /**
     * Moyenne arithmétique des notes d'une matière, tous types confondus ; null sans note.
     *
     * @param  array<array-key, numeric-string|int|float>  $valeurs
     */
    public function moyenneMatiere(array $valeurs): ?float
    {
        if ($valeurs === []) {
            return null;
        }

        return array_sum(array_map(floatval(...), $valeurs)) / count($valeurs);
    }

    /**
     * Moyenne générale = Σ(moyenne matière × coefficient) / Σ coefficients,
     * sur les matières ayant au moins une note, arrondie à la précision publiée.
     *
     * @param  array<array-key, Matiere>  $matieres
     */
    public function moyenneGenerale(array $matieres): ?float
    {
        $somme = 0.0;
        $coefficients = 0.0;

        foreach ($matieres as $matiere) {
            $moyenne = $this->moyenneMatiere($matiere['valeurs']);
            $coefficient = (float) $matiere['coefficient'];

            if ($moyenne === null || $coefficient <= 0) {
                continue;
            }

            $somme += $moyenne * $coefficient;
            $coefficients += $coefficient;
        }

        if ($coefficients <= 0.0) {
            return null;
        }

        return round($somme / $coefficients, $this->config['decimales']);
    }

    /**
     * @param  array<array-key, Matiere>  $matieres
     */
    public function calculer(array $matieres): ResultatMoyenne
    {
        $moyenne = $this->moyenneGenerale($matieres);

        if ($moyenne === null) {
            return new ResultatMoyenne(null, null, null);
        }

        return new ResultatMoyenne($moyenne, $this->mention($moyenne), $this->statut($moyenne));
    }

    /**
     * Mention évaluée sur la moyenne arrondie ; aucune mention sous le seuil d'admission.
     */
    public function mention(float $moyenne): ?string
    {
        $moyenne = $this->arrondir($moyenne);

        if ($moyenne < $this->config['admission']['seuil']) {
            return null;
        }

        foreach ($this->config['mentions'] as $mention) {
            if ($moyenne >= $mention['seuil']) {
                return $mention['libelle'];
            }
        }

        return null;
    }

    public function statut(float $moyenne): string
    {
        return $this->arrondir($moyenne) >= $this->config['admission']['seuil'] ? 'Admis' : 'Ajourné';
    }

    private function arrondir(float $moyenne): float
    {
        return round($moyenne, $this->config['decimales']);
    }
}
