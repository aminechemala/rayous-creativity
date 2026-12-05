<?php
session_start();

// 1. Vérification des accès
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

$current_user_role = $_SESSION['user_role'];
$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($user_id === 0) {
    die("ID utilisateur invalide.");
}

// 2. Récupérer les informations de l'utilisateur ciblé
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$target_user = $stmt->fetch();

if (!$target_user) {
    die("Utilisateur introuvable.");
}

// Sécurité : Un confirmateur ne peut pas voir l'historique d'un Admin
if ($current_user_role === 'confirmateur' && $target_user['role'] === 'admin') {
    die("Accès non autorisé.");
}

// 3. Récupérer l'historique selon le rôle
$historique_commandes = [];
$titre_historique = "";

if ($target_user['role'] === 'client') {
    // Historique des achats du client
    $stmt_hist = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
    $stmt_hist->execute([$user_id]);
    $historique_commandes = $stmt_hist->fetchAll();
    $titre_historique = "Historique des achats";

} elseif ($target_user['role'] === 'confirmateur') {
    // Historique des commandes traitées par ce confirmateur
    $stmt_hist = $pdo->prepare("SELECT * FROM orders WHERE confirmateur_id = ? ORDER BY created_at DESC");
    $stmt_hist->execute([$user_id]);
    $historique_commandes = $stmt_hist->fetchAll();
    $titre_historique = "Commandes gérées par ce confirmateur";

} else {
    $titre_historique = "Les administrateurs ne gèrent pas directement les commandes.";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails Utilisateur | RAYOUS-CREATIVITY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --bg-color: #f4f6f8;
            --sidebar-bg: #ffffff;
            --sidebar-hover: #f1f2f4;
            --card-border: #dfe3e8;
            --text-main: #212b36;
            --text-muted: #637381;
            --primary-btn: #000000;
        }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; letter-spacing: -0.5px; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; transition: all 0.2s ease; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.02); background: #fff; }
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
        <a href="manage_users.php" class="active"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>

    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1400px;">
        
        <div class="mb-4">
            <a href="manage_users.php" class="text-decoration-none text-muted mb-2 d-inline-block"><i class="bi bi-arrow-left me-1"></i> Retour aux utilisateurs</a>
            <h2 class="fw-bold text-dark m-0">Profil et Historique</h2>
        </div>

        <div class="row">
            <!-- Carte Infos Utilisateur -->
            <div class="col-md-4 mb-4">
                <div class="card border-0 shadow-sm p-4">
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-dark text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 50px; height: 50px; font-size: 1.5rem;">
                            <?php echo strtoupper(substr($target_user['nom_complet'], 0, 1)); ?>
                        </div>
                        <div>
                            <h4 class="m-0 fw-bold"><?php echo htmlspecialchars($target_user['nom_complet']); ?></h4>
                            <span class="badge bg-secondary text-uppercase mt-1"><?php echo htmlspecialchars($target_user['role']); ?></span>
                        </div>
                    </div>
                    <hr>
                    <p class="mb-2 text-muted"><i class="bi bi-envelope me-2"></i> <?php echo htmlspecialchars($target_user['email']); ?></p>
                    <p class="mb-2 text-muted"><i class="bi bi-telephone me-2"></i> <?php echo htmlspecialchars($target_user['telephone'] ?? 'Non renseigné'); ?></p>
                    <p class="mb-2 text-muted"><i class="bi bi-geo-alt me-2"></i> <?php echo htmlspecialchars($target_user['adresse'] ?? 'Non renseignée'); ?> (Wilaya: <?php echo htmlspecialchars($target_user['wilaya_code'] ?? '-'); ?>)</p>
                    <p class="mb-0 text-muted small mt-3"><i class="bi bi-calendar3 me-2"></i> Inscrit le <?php echo date('d/m/Y', strtotime($target_user['created_at'])); ?></p>
                </div>
            </div>

            <!-- Carte Historique -->
            <div class="col-md-8 mb-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom p-4">
                        <h5 class="m-0 fw-bold"><?php echo $titre_historique; ?> <span class="badge bg-light text-dark border ms-2"><?php echo count($historique_commandes); ?></span></h5>
                    </div>
                    <div class="card-body p-0 table-responsive">
                        <?php if(empty($historique_commandes) && $target_user['role'] !== 'admin'): ?>
                            <div class="p-5 text-center text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-3"></i>
                                Aucun historique trouvé pour le moment.
                            </div>
                        <?php elseif($target_user['role'] !== 'admin'): ?>
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4">N° Cmd</th>
                                        <th>Date</th>
                                        <th>Livraison</th>
                                        <th>Montant</th>
                                        <th>Statut</th>
                                        <th class="pe-4 text-end">Détails</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($historique_commandes as $cmd): ?>
                                        <tr>
                                            <td class="ps-4 fw-bold">#<?php echo $cmd['id']; ?></td>
                                            <td class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></td>
                                            <td class="text-muted small"><?php echo htmlspecialchars($cmd['type_livraison']); ?></td>
                                            <td class="fw-semibold"><?php echo number_format($cmd['prix_total'], 2, ',', ' '); ?> DA</td>
                                            <td>
                                                <?php
                                                    $badgeClass = 'bg-secondary';
                                                    if($cmd['statut'] == 'livré') $badgeClass = 'bg-success';
                                                    if($cmd['statut'] == 'en cours') $badgeClass = 'bg-primary';
                                                    if($cmd['statut'] == 'annulé') $badgeClass = 'bg-danger';
                                                ?>
                                                <span class="badge <?php echo $badgeClass; ?> rounded-pill px-2 py-1"><?php echo ucfirst(htmlspecialchars($cmd['statut'])); ?></span>
                                            </td>
                                            <td class="pe-4 text-end">
                                                <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3">Voir</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>