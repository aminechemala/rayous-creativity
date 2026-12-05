<?php
session_start();

// 1. Vérification des accès
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($user_id <= 0) {
    header('Location: orders.php');
    exit;
}

// 2. Récupérer les informations de l'utilisateur (Confirmateur)
$stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$confirmateur = $stmt_user->fetch();

if (!$confirmateur) {
    header('Location: orders.php');
    exit;
}

// 3. Récupérer les statistiques de cet employé (via confirmateur_id)
$stats = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN statut IN ('confirmé', 'confirme') THEN 1 END) AS total_confirmes,
        COUNT(CASE WHEN statut IN ('annulé', 'annule') THEN 1 END) AS total_annules,
        COUNT(CASE WHEN statut IN ('expédié', 'expedie', 'livré', 'livre') THEN 1 END) AS total_autres,
        COUNT(*) AS total_traitees
    FROM orders 
    WHERE confirmateur_id = ?
");
$stats->execute([$user_id]);
$data_stats = $stats->fetch();

// 4. Récupérer l'historique complet des commandes gérées par ce confirmateur
$stmt_history = $pdo->prepare("
    SELECT orders.*, users.nom_complet, users.telephone,
    ac.wilaya_name_ascii AS wilaya_nom
    FROM orders
    JOIN users ON orders.user_id = users.id
    LEFT JOIN algeria_cities ac ON users.wilaya_code = ac.wilaya_code
    WHERE orders.confirmateur_id = ?
    GROUP BY orders.id
    ORDER BY orders.created_at DESC
");
$stmt_history->execute([$user_id]);
$historique = $stmt_history->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil de <?php echo htmlspecialchars($confirmateur['nom_complet']); ?> | RAYOUS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --card-border: #dfe3e8; --text-main: #212b36; --text-muted: #637381; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; }
        .sidebar a:hover { background-color: #f1f2f4; color: var(--text-main); }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }
    </style>
</head>
<body>
<div class="d-flex">
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom fw-bold">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>

    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1300px;">
        <div class="mb-4">
            <?php if(isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                <a href="manage_users.php" class="text-decoration-none text-dark fw-bold"><i class="bi bi-arrow-left me-2"></i> Retour à la gestion des utilisateurs</a>
            <?php else: ?>
                <a href="orders.php" class="text-decoration-none text-dark fw-bold"><i class="bi bi-arrow-left me-2"></i> Retour aux commandes</a>
            <?php endif; ?>
        </div>

        <!-- En-tête Profil -->
        <div class="card p-4 shadow-sm border-0 mb-4">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <span class="badge bg-dark mb-2 text-uppercase"><?php echo htmlspecialchars($confirmateur['role'] ?? 'Confirmateur'); ?></span>
                    <h2 class="fw-bold m-0"><?php echo htmlspecialchars($confirmateur['nom_complet']); ?></h2>
                    <p class="text-muted m-0 mt-1">
                        <i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($confirmateur['email']); ?> | 
                        <i class="bi bi-telephone ms-2 me-1"></i> <?php echo htmlspecialchars($confirmateur['telephone'] ?? 'Non renseigné'); ?>
                    </p>
                    <p class="text-muted m-0 mt-2 small">
                        <i class="bi bi-calendar-check text-primary me-1"></i> <strong>Date de recrutement :</strong> 
                        <?php echo isset($confirmateur['created_at']) ? date('d/m/Y à H:i', strtotime($confirmateur['created_at'])) : 'Non disponible'; ?>
                    </p>
                </div>
                <div class="col-md-5 text-md-end mt-3 mt-md-0">
                    <div class="d-flex justify-content-around justify-content-md-end gap-2 text-center">
                        <div class="p-2 px-3 bg-light rounded-3 border">
                            <h5 class="fw-bold text-dark m-0"><?php echo $data_stats['total_traitees']; ?></h5>
                            <small class="text-muted" style="font-size: 0.75rem;">Total</small>
                        </div>
                        <div class="p-2 px-3 bg-light rounded-3 border">
                            <h5 class="fw-bold text-success m-0"><?php echo $data_stats['total_confirmes']; ?></h5>
                            <small class="text-muted" style="font-size: 0.75rem;">Confirmées</small>
                        </div>
                        <div class="p-2 px-3 bg-light rounded-3 border">
                            <h5 class="fw-bold text-danger m-0"><?php echo $data_stats['total_annules']; ?></h5>
                            <small class="text-muted" style="font-size: 0.75rem;">Annulées</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Historique des actions du confirmateur -->
        <h4 class="fw-bold mb-3">Historique des commandes traitées</h4>
        <div class="card shadow-sm border-0">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">N° Commande</th>
                            <th>Date</th>
                            <th>Client</th>
                            <th>Wilaya</th>
                            <th>Montant</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historique as $cmd): ?>
                            <tr>
                                <td class="ps-4 fw-bold">#<?php echo $cmd['id']; ?></td>
                                <td class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></td>
                                <td>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($cmd['nom_complet']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($cmd['telephone']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'N/A'); ?></td>
                                <td class="fw-bold"><?php echo number_format($cmd['prix_total'], 0, ',', ' '); ?> DA</td>
                                <td>
                                    <?php 
                                    $statut = strtolower($cmd['statut']);
                                    if ($statut === 'confirmé' || $statut === 'confirme'): ?>
                                        <span class="badge bg-success">Confirmé</span>
                                    <?php elseif ($statut === 'annulé' || $statut === 'annule'): ?>
                                        <span class="badge bg-danger">Annulé</span>
                                    <?php elseif ($statut === 'expédié' || $statut === 'expedie'): ?>
                                        <span class="badge bg-info text-dark">Expédié</span>
                                    <?php elseif ($statut === 'livré' || $statut === 'livre'): ?>
                                        <span class="badge bg-primary">Livrées</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?php echo ucfirst($statut); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($historique)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">Aucune commande traitée par ce confirmateur pour le moment.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>