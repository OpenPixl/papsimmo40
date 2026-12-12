<?php

namespace App\Enum;

/**
 * Partie qui prend en charge les honoraires d'agence sur une vente.
 * code() : valeur envoyée aux diffuseurs en colonne 302 (1 acquéreur, 2 vendeur, 3 partagés).
 */
enum ChargeHonoraires: string
{
    case Acquereur = 'acquereur';
    case Vendeur = 'vendeur';
    case Partages = 'partages';

    public function label(): string
    {
        return match ($this) {
            self::Acquereur => "À la charge de l'acquéreur",
            self::Vendeur => 'À la charge du vendeur',
            self::Partages => 'Partagés',
        };
    }

    public function code(): int
    {
        return match ($this) {
            self::Acquereur => 1,
            self::Vendeur => 2,
            self::Partages => 3,
        };
    }
}
