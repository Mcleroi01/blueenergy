<?php

/**
 * Règle unique du numéro de compteur (STS, 11 chiffres).
 *
 * Problème corrigé : Excel transforme 01234567890 en 1234567890 (cellule
 * numérique), et la base contient des numéros saisis avec et sans zéro.
 * Toute recherche de compteur doit passer par variantes() pour trouver
 * le compteur quel que soit le format stocké.
 */
class CompteurNumero
{
    const LONGUEUR_STS = 11;

    /**
     * Nettoie une valeur venant d'Excel, d'un formulaire ou de la base.
     * Retourne '' si la valeur est vide.
     */
    public static function nettoyer($valeur): string
    {
        if ($valeur === null) {
            return '';
        }
        if (is_float($valeur)) {
            // 12345678901.0 ou 1.2345678901E+10 -> "12345678901"
            return sprintf('%.0f', $valeur);
        }
        if (is_int($valeur)) {
            return (string)$valeur;
        }
        $v = (string)$valeur;
        // espaces insécables, apostrophe Excel "forcer texte", tabulations
        $v = str_replace(["\xC2\xA0", "'", "\t", "\r", "\n"], ' ', $v);
        $v = trim($v);
        if ($v === '') {
            return '';
        }
        // Notation scientifique copiée comme texte : "1.2345678901E+10"
        if (preg_match('/^\d+([.,]\d+)?[eE]\+?\d+$/', $v)) {
            return sprintf('%.0f', (float)str_replace(',', '.', $v));
        }
        // Numérique avec séparateurs : "012 345 678 90", "0123-4567-890", "12345678901.0"
        $sansSep = preg_replace('/[\s\-]/', '', $v);
        if (preg_match('/^\d+([.,]0+)?$/', $sansSep)) {
            return preg_replace('/[.,]0+$/', '', $sansSep);
        }
        // Numéro non numérique (ancien format, lettres) : on garde tel quel
        return strtoupper(preg_replace('/\s+/', '', $v));
    }

    public static function estNumerique(string $numero): bool
    {
        return $numero !== '' && ctype_digit($numero);
    }

    /**
     * Forme canonique : 11 chiffres avec zéros à gauche (si numérique et <= 11).
     */
    public static function normaliser($valeur): string
    {
        $n = self::nettoyer($valeur);
        if (!self::estNumerique($n)) {
            return $n;
        }
        if (strlen($n) < self::LONGUEUR_STS) {
            return str_pad($n, self::LONGUEUR_STS, '0', STR_PAD_LEFT);
        }
        return $n;
    }

    /**
     * Toutes les écritures possibles du même compteur en base :
     * sans zéro, avec 1, 2, … zéros, jusqu'à 12 caractères.
     * Utilisable dans un "IN (...)" (garde l'usage de l'index).
     */
    public static function variantes($valeur): array
    {
        $n = self::nettoyer($valeur);
        if ($n === '') {
            return [];
        }
        if (!self::estNumerique($n)) {
            return [$n];
        }
        $court = ltrim($n, '0');
        if ($court === '') {
            return []; // "0000" n'est pas un numéro
        }
        $max = max(self::LONGUEUR_STS + 1, strlen($n));
        $out = [];
        for ($v = $court; strlen($v) <= $max; $v = '0' . $v) {
            $out[] = $v;
        }
        return $out;
    }

    /** Deux numéros désignent-ils le même compteur ? */
    public static function identiques($a, $b): bool
    {
        $na = self::nettoyer($a);
        $nb = self::nettoyer($b);
        if ($na === '' || $nb === '') {
            return false;
        }
        if (self::estNumerique($na) && self::estNumerique($nb)) {
            return ltrim($na, '0') === ltrim($nb, '0');
        }
        return $na === $nb;
    }
}
