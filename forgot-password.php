<?php
session_start();

// Inclusion de la base de données si ce n'est pas déjà fait
if (!isset($pdo) && file_exists('config/db.php')) {
    require_once 'config/db.php';
}

// Valeurs par défaut (identiques au footer)
$telephone = "+213 XX XX XX XX";

// Récupération depuis la base de données si $pdo existe
if (isset($pdo)) {
    try {
        $stmt_settings = $pdo->query("SELECT telephone FROM site_settings WHERE id = 1");
        $row_settings = $stmt_settings->fetch();
        if ($row_settings && !empty($row_settings['telephone'])) {
            $telephone = $row_settings['telephone'];
        }
    } catch (Exception $e) {
        // Garde la valeur par défaut en cas d'erreur
    }
}

// Nettoyage du numéro pour les liens cliquables (enlève les espaces, le +, etc.)
$phone_clean = preg_replace('/[^0-9]/', '', $telephone);

include 'includes/header.php';
?>

<div class="container py-5" style="max-width: 500px;">
    <div class="card border-0 shadow-sm p-4 rounded-4" style="background-color: #ffffff;">
        <!-- Icône de support -->
        <div class="text-center mb-3">
            <div class="bg-light d-inline-flex p-3 rounded-circle" style="color: #d63384; font-size: 2rem;">
                <i class="bi bi-headset"></i>
            </div>
        </div>

        <h3 class="fw-bold text-dark mb-2 text-center">Mot de passe oublié ?</h3>
        <p class="text-muted text-center mb-4 small">
            Pour réinitialiser votre mot de passe en toute sécurité, veuillez contacter notre service client. Notre équipe se chargera de le réinitialiser pour vous.
        </p>

        <!-- Bloc Numéro de téléphone (récupéré automatiquement) -->
        <div class="alert alert-light border text-center py-3 mb-4 rounded-3" style="border-color: #f8d7da !important;">
            <span class="d-block text-muted small mb-1">Appelez-nous au :</span>
            <a href="tel:<?php echo $phone_clean; ?>" class="fw-bold fs-5 text-decoration-none" style="color: #d63384;">
                <i class="bi bi-telephone-fill me-2"></i> <?php echo htmlspecialchars($telephone); ?>
            </a>
        </div>

        <!-- Bouton WhatsApp -->
        <div class="text-center mb-4">
            <a href="https://wa.me/<?php echo $phone_clean; ?>?text=Bonjour,%20j'ai%20oublié%20mon%20mot%20de%20passe%20sur%20RAYOUS-CREATIVITY" target="_blank" class="btn btn-success w-100 rounded-pill py-2 fw-semibold d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-whatsapp fs-5"></i> Contacter via WhatsApp
            </a>
        </div>

        <div class="text-center mt-2">
            <a href="login.php" class="text-muted small text-decoration-none fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Retour à la connexion
            </a>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>