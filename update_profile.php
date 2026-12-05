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
        header('Location: account.php#profil');
        exit();
    }
    $user_id = $_SESSION['user_id'];
    
    $nom_complet = trim($_POST['nom_complet'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $adresse = trim($_POST['adresse'] ?? ''); // Utilise 'adresse' avec un 'e'

    if (empty($nom_complet) || empty($email)) {
        $_SESSION['error_message'] = "Le nom complet et l'e-mail sont obligatoires.";
        header('Location: account.php#profil');
        exit();
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error_message'] = "Adresse e-mail invalide.";
        header('Location: account.php#profil');
        exit();
    }

    try {
        $stmt_check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt_check->execute([$email, $user_id]);
        if ($stmt_check->fetch()) {
            $_SESSION['error_message'] = "Cet e-mail est déjà utilisé par un autre compte.";
            header('Location: account.php#profil');
            exit();
        }

        // Mise à jour avec 'nom_complet', 'telephone' et 'adresse'
        $stmt_update = $pdo->prepare("UPDATE users SET nom_complet = ?, email = ?, telephone = ?, adresse = ? WHERE id = ?");
        $stmt_update->execute([$nom_complet, $email, $telephone, $adresse, $user_id]);

        $_SESSION['user_nom'] = $nom_complet;
        $_SESSION['success_message'] = "Votre profil a été mis à jour avec succès.";
        header('Location: account.php#profil');
        exit();

    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Erreur technique : " . $e->getMessage();
        header('Location: account.php#profil');
        exit();
    }
} else {
    header('Location: account.php#profil');
    exit();
}