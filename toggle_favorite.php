<?php
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once 'config/db.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
        exit;
    }
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}

if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Erreur de validation CSRF.']);
        exit;
    }
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}

$product_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($product_id > 0) {
    // Vérifier si le produit est déjà en favori
    $stmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ?");
    $stmt->execute([$user_id, $product_id]);
    $exists = $stmt->fetch();

    if ($exists) {
        // Supprimer des favoris
        $del = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND product_id = ?");
        $del->execute([$user_id, $product_id]);
        $action = 'removed';
    } else {
        // Ajouter aux favoris
        $ins = $pdo->prepare("INSERT INTO favorites (user_id, product_id) VALUES (?, ?)");
        $ins->execute([$user_id, $product_id]);
        $action = 'added';
    }

    // Récupérer le nouveau nombre total de favoris pour l'utilisateur
    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
    $stmt_count->execute([$user_id]);
    $favorites_count = $stmt_count->fetchColumn();

    // Détecter si c'est une requête AJAX
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'action' => $action,
            'favorites_count' => $favorites_count
        ]);
        exit;
    }
}

// Redirection classique si ce n'est pas de l'AJAX
header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
exit;