<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Retourne la somme des quantités présentes dans le panier.
 * Cela garantit un seul mode de calcul du badge panier pour tout le projet.
 */
function getCartQuantity(): int {
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }

    return array_reduce($_SESSION['cart'], function ($carry, $item) {
        return $carry + max(0, (int) ($item['quantite'] ?? 0));
    }, 0);
}

/**
 * Retourne le nombre d'articles distincts dans le panier (nombre de clés dans la session cart).
 */
function getCartItemCount(): int {
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }

    return count(array_filter(array_keys($_SESSION['cart'])));
}

/**
 * Retourne le montant total du panier en utilisant les quantités et prix stockés en session.
 */
function getCartTotalAmount(): float {
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0.0;
    }

    return array_reduce($_SESSION['cart'], function ($carry, $item) {
        $prix = (float) ($item['prix'] ?? 0);
        $qty = max(0, (int) ($item['quantite'] ?? 0));
        return $carry + ($prix * $qty);
    }, 0.0);
}
