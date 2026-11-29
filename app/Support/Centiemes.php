<?php

namespace App\Support;

/**
 * Arithmétique décimale exacte sur des valeurs à deux décimales (notes, pondérations) représentées
 * par des entiers « en centièmes » : aucune opération en virgule flottante n'intervient dans les
 * calculs académiques.
 */
final class Centiemes
{
    /**
     * Convertit « 12 », « 12.5 », « 12,50 », 12 ou 12.5 en centièmes (1250). Retourne null si la
     * valeur n'est pas un nombre décimal positif ou nul avec au plus deux décimales.
     */
    public static function depuis(string|int|float|null $valeur): ?int
    {
        if ($valeur === null) {
            return null;
        }

        if (is_float($valeur)) {
            if (! is_finite($valeur)) {
                return null;
            }

            $valeur = rtrim(rtrim(sprintf('%.10F', $valeur), '0'), '.');
        }

        $texte = str_replace(',', '.', trim((string) $valeur));

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $texte, $morceaux) !== 1) {
            return null;
        }

        $decimales = str_pad($morceaux[2] ?? '', 2, '0');

        return ((int) $morceaux[1]) * 100 + (int) $decimales;
    }

    /**
     * Formate un entier exprimé en unités de 10^-$decimales (par défaut 10^-6) : 12500000 → « 12.500000 ».
     */
    public static function formater(int $valeur, int $decimales = 6): string
    {
        $diviseur = 10 ** $decimales;

        return sprintf('%d.%0'.$decimales.'d', intdiv($valeur, $diviseur), $valeur % $diviseur);
    }
}
