<?php
session_start();
require_once 'config/db.php';

$token = $_GET['token'] ?? '';
$error = '';
$success = '';

if (empty($token)) {
    header('Location: login.php');
    exit();
}

// Vérifier si le token est valide et n'a pas expiré
$stmt = $pdo->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_expires > NOW()");
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    $error = "Ce lien de réinitialisation est invalide ou a expiré.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($new_password) || strlen($new_password) < 6) {
        $error = "Le mot de passe doit contenir au moins 6 caractères.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Les mots de passe ne correspondent pas.";
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        // Mettre à jour le mot de passe et supprimer le token utilisé
        $update = $pdo->prepare("UPDATE users SET mot_de_passe = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
        $update->execute([$hashed_password, $user['id']]);

        $success = "Votre mot de passe a été modifié avec succès ! Vous pouvez maintenant vous connecter.";
    }
}

include 'includes/header.php';
?>

<div class="container py-5" style="max-width: 500px;">
    <div class="card border-0 shadow-sm p-4 rounded-4" style="background-color: #ffffff;">
        <h3 class="fw-bold text-dark mb-2 text-center">Nouveau mot de passe</h3>
        <p class="text-muted text-center mb-4 small">Veuillez entrer votre nouveau mot de passe.</p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="alert alert-success py-2"><?php echo $success; ?></div>
            <div class="text-center mt-3">
                <a href="login.php" class="btn btn-pink rounded-pill px-4 py-2">Se connecter</a>
            </div>
        <?php elseif ($user): ?>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Nouveau mot de passe</label>
                    <input type="password" name="new_password" class="form-control" required placeholder="••••••••">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Confirmer le mot de passe</label>
                    <input type="password" name="confirm_password" class="form-control" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn btn-pink w-100 rounded-pill py-2 fw-semibold">Modifier le mot de passe</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>