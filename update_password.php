<?php
session_start();
require_once 'config/db.php';

function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        $_SESSION['error_message'] = "Token CSRF invalide. Veuillez réessayer.";
        header('Location: account.php#securite');
        exit();
    }
    $user_id = $_SESSION['user_id'];
    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $_SESSION['error_message'] = "Tous les champs sont obligatoires.";
        header('Location: account.php#securite');
        exit();
    }

    if ($new_password !== $confirm_password) {
        $_SESSION['error_message'] = "Les nouveaux mots de passe ne correspondent pas.";
        header('Location: account.php#securite');
        exit();
    }

    if (strlen($new_password) < 6) {
        $_SESSION['error_message'] = "Le nouveau mot de passe doit contenir au moins 6 caractères.";
        header('Location: account.php#securite');
        exit();
    }

    try {
        // Vérification avec la colonne 'mot_de_passe'
        $stmt = $pdo->prepare("SELECT mot_de_passe FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();

        if ($user && password_verify($old_password, $user['mot_de_passe'])) {
            $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            // Mise à jour de 'mot_de_passe'
            $update_stmt = $pdo->prepare("UPDATE users SET mot_de_passe = ? WHERE id = ?");
            $update_stmt->execute([$new_hashed_password, $user_id]);

            $_SESSION['success_message'] = "Votre mot de passe a été mis à jour avec succès.";
            header('Location: account.php#securite');
            exit();
        } else {
            $_SESSION['error_message'] = "L'ancien mot de passe saisi est incorrect.";
            header('Location: account.php#securite');
            exit();
        }
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Erreur technique : " . $e->getMessage();
        header('Location: account.php#securite');
        exit();
    }
} else {
    header('Location: account.php#securite');
    exit();
}