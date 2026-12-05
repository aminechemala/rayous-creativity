<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// Génération du token CSRF pour sécuriser le formulaire
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// Traitement de la mise à jour des paramètres
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Erreur de validation du formulaire (CSRF invalid).");
    }

    $adresse = trim($_POST['adresse'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $facebook = trim($_POST['facebook'] ?? '');
    $instagram = trim($_POST['instagram'] ?? '');
    $tiktok = trim($_POST['tiktok'] ?? '');

    try {
        $stmt = $pdo->prepare("UPDATE site_settings SET adresse = ?, telephone = ?, facebook = ?, instagram = ?, tiktok = ? WHERE id = 1");
        if ($stmt->execute([$adresse, $telephone, $facebook, $instagram, $tiktok])) {
            $_SESSION['flash_message'] = "Les coordonnées du site ont été mises à jour avec succès.";
            $_SESSION['flash_type'] = "success";
            header('Location: admin_settings.php');
            exit;
        }
    } catch (PDOException $e) {
        $message = "Erreur technique : " . $e->getMessage();
        $message_type = "danger";
    }
}

// Récupération des messages flash après redirection
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    $message_type = $_SESSION['flash_type'];
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// Récupération des réglages actuels de la base de données
$stmt = $pdo->query("SELECT * FROM site_settings WHERE id = 1");
$settings = $stmt->fetch();

if (!$settings) {
    $settings = ['adresse' => '', 'telephone' => '', 'facebook' => '', 'instagram' => '', 'tiktok' => ''];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Paramètres du Site | RAYOUS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --sidebar-hover: #f1f2f4; --card-border: #dfe3e8; --text-main: #212b36; --text-muted: #637381; --primary-btn: #000000; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }
    </style>
</head>
<body>

<div class="d-flex">
    <!-- Sidebar -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="admin_settings.php" class="active"><i class="bi bi-gear"></i> Paramètres du site</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 900px;">
        <h2 class="fw-bold text-dark mb-4">Paramètres du Site</h2>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> rounded-3 shadow-sm mb-4 alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 p-4 p-md-5">
            <form action="admin_settings.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small text-muted fw-semibold">Adresse de l'entreprise</label>
                        <input type="text" name="adresse" class="form-control rounded-3" value="<?php echo htmlspecialchars($settings['adresse']); ?>" required>
                    </div>

                    <div class="col-12">
                        <label class="form-label small text-muted fw-semibold">Numéro de téléphone / WhatsApp</label>
                        <input type="text" name="telephone" class="form-control rounded-3" value="<?php echo htmlspecialchars($settings['telephone']); ?>" placeholder="+213 550 00 00 00" required>
                        <div class="form-text small text-muted">Ce numéro est affiché dans le footer et sert pour le lien direct WhatsApp.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label small text-muted fw-semibold">Lien Facebook</label>
                        <input type="url" name="facebook" class="form-control rounded-3" value="<?php echo htmlspecialchars($settings['facebook']); ?>" placeholder="https://web.facebook.com/...">
                    </div>

                    <div class="col-12">
                        <label class="form-label small text-muted fw-semibold">Lien Instagram</label>
                        <input type="url" name="instagram" class="form-control rounded-3" value="<?php echo htmlspecialchars($settings['instagram']); ?>" placeholder="https://instagram.com/...">
                    </div>

                    <div class="col-12">
                        <label class="form-label small text-muted fw-semibold">Lien TikTok</label>
                        <input type="url" name="tiktok" class="form-control rounded-3" value="<?php echo htmlspecialchars($settings['tiktok']); ?>" placeholder="https://tiktok.com/@...">
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-dark w-100 rounded-3 fw-bold py-2">Enregistrer les modifications</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>