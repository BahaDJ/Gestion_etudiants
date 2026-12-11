<?php

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/**
 * Nombre rationnel exact (numérateur / dénominateur entiers, forme réduite) pour les calculs académiques :
 * moyennes et moyennes pondérées sans virgule flottante ni arrondi intermédiaire. L'arrondi n'a lieu
 * qu'à la publication ou à l'affichage (arrondir()).
 */
final readonly class Fraction
{
    public int $numerateur;

    public int $denominateur;

    public function __construct(int $numerateur, int $denominateur = 1)
    {
        if ($denominateur === 0) {
            throw new InvalidArgumentException('Dénominateur nul.');
        }

        if ($denominateur < 0) {
            $numerateur = -$numerateur;
            $denominateur = -$denominateur;
        }

        $pgcd = self::pgcd(abs($numerateur), $denominateur);
        $this->numerateur = intdiv($numerateur, $pgcd);
        $this->denominateur = intdiv($denominateur, $pgcd);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Valeur décimale positive ou nulle avec au plus deux décimales (note, poids, coefficient) ; null si invalide.
     */
    public static function depuisDecimal(string|int|float|null $valeur): ?self
    {
        $centiemes = Centiemes::depuis($valeur);

        return $centiemes === null ? null : new self($centiemes, 100);
    }

    /**
     * Valeur publiée (décimale positive, nombre quelconque de décimales, ex. « 9.995 ») ; exacte.
     */
    public static function depuisPubliee(string $publiee): self
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $publiee, $m) !== 1) {
            throw new InvalidArgumentException("Valeur publiée invalide : {$publiee}");
        }

        $decimales = $m[2] ?? '';

        return new self((int) ($m[1].$decimales), 10 ** strlen($decimales));
    }

    /**
     * Forme « num/den » produite par __toString().
     */
    public static function depuisTexte(string $texte): self
    {
        if (preg_match('/^(-?\d+)\/(\d+)$/', $texte, $m) !== 1) {
            throw new InvalidArgumentException("Fraction invalide : {$texte}");
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    public function plus(self $autre): self
    {
        return new self(
            self::verifier($this->numerateur * $autre->denominateur + $autre->numerateur * $this->denominateur),
            self::verifier($this->denominateur * $autre->denominateur),
        );
    }

    public function fois(self $autre): self
    {
        return new self(self::verifier($this->numerateur * $autre->numerateur), self::verifier($this->denominateur * $autre->denominateur));
    }

    public function divisePar(self $autre): self
    {
        if ($autre->numerateur === 0) {
            throw new InvalidArgumentException('Division par zéro.');
        }

        return new self(self::verifier($this->numerateur * $autre->denominateur), self::verifier($this->denominateur * $autre->numerateur));
    }

    public function comparer(self $autre): int
    {
        return self::verifier($this->numerateur * $autre->denominateur) <=> self::verifier($autre->numerateur * $this->denominateur);
    }

    public function estNul(): bool
    {
        return $this->numerateur === 0;
    }

    /**
     * Arrondi décimal d'une valeur positive ou nulle : « demi_superieur » (0,005 → 0,01) ou « troncature ».
     */
    public function arrondir(int $decimales, string $mode = 'demi_superieur'): string
    {
        if ($this->numerateur < 0) {
            throw new InvalidArgumentException('Arrondi défini pour les valeurs positives ou nulles seulement.');
        }

        $echelle = 10 ** $decimales;
        $produit = self::verifier($this->numerateur * $echelle);
        $unites = $mode === 'troncature'
            ? intdiv($produit, $this->denominateur)
            : intdiv(self::verifier(2 * $produit + $this->denominateur), 2 * $this->denominateur);

        return $decimales === 0 ? (string) $unites : sprintf('%d.%0'.$decimales.'d', intdiv($unites, $echelle), $unites % $echelle);
    }

    public function __toString(): string
    {
        return $this->numerateur.'/'.$this->denominateur;
    }

    private static function pgcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a === 0 ? 1 : $a;
    }

    private static function verifier(int|float $valeur): int
    {
        if (! is_int($valeur)) {
            throw new OverflowException('Dépassement de capacité dans un calcul exact.');
        }

        return $valeur;
    }
}
