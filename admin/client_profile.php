<?php
session_start();

// 1. Vérification des accès (Admin et Confirmateur peuvent voir les profils clients)
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($user_id <= 0) {
    header('Location: manage_users.php');
    exit;
}

// 2. Récupérer les informations de l'utilisateur (Client ou Grossiste)
$stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$client = $stmt_user->fetch();

// Vérifier si l'utilisateur existe et s'il s'agit bien d'un client ou d'un grossiste
if (!$client || !in_array($client['role'], ['client', 'grossiste'])) {
    header('Location: manage_users.php');
    exit;
}

// 3. Récupérer les statistiques d'achat de ce client
$stats = $pdo->prepare("
    SELECT 
        COUNT(*) AS total_commandes,
        SUM(CASE WHEN statut IN ('livré', 'livre') THEN prix_total ELSE 0 END) AS montant_total_depense,
        COUNT(CASE WHEN statut IN ('confirmé', 'confirme') THEN 1 END) AS total_confirmes,
        COUNT(CASE WHEN statut IN ('en_attente') THEN 1 END) AS total_en_attente,
        COUNT(CASE WHEN statut IN ('annulé', 'annule') THEN 1 END) AS total_annules
    FROM orders 
    WHERE user_id = ?
");
$stats->execute([$user_id]);
$data_stats = $stats->fetch();

// 4. Récupérer la wilaya textuelle du client
$stmt_wilaya = $pdo->prepare("SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = ? LIMIT 1");
$stmt_wilaya->execute([$client['wilaya_code'] ?? 0]);
$wilaya_info = $stmt_wilaya->fetch();
$nom_wilaya = $wilaya_info ? $wilaya_info['wilaya_name_ascii'] : 'Non renseignée';

// 5. Récupérer l'historique des commandes passées par ce client
$stmt_history = $pdo->prepare("
    SELECT orders.*, 
    (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = ? LIMIT 1) AS wilaya_nom
    FROM orders
    WHERE orders.user_id = ?
    ORDER BY orders.created_at DESC
");
$stmt_history->execute([$client['wilaya_code'] ?? 0, $user_id]);
$historique = $stmt_history->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Client : <?php echo htmlspecialchars($client['nom_complet']); ?> | RAYOUS</title>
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
    <!-- Sidebar -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom fw-bold">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="manage_users.php" class="active"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>

    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1300px;">
        <div class="mb-4">
            <a href="manage_users.php" class="text-decoration-none text-dark fw-bold"><i class="bi bi-arrow-left me-2"></i> Retour à la gestion des utilisateurs</a>
        </div>

        <!-- En-tête Profil Client / Grossiste -->
        <div class="card p-4 shadow-sm border-0 mb-4">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <?php if($client['role'] === 'grossiste'): ?>
                        <span class="badge bg-danger mb-2 text-uppercase px-3 py-1">Grossiste</span>
                    <?php else: ?>
                        <span class="badge bg-primary mb-2 text-uppercase px-3 py-1">Client Standard</span>
                    <?php endif; ?>

                    <h2 class="fw-bold m-0"><?php echo htmlspecialchars($client['nom_complet']); ?></h2>
                    <p class="text-muted m-0 mt-1">
                        <i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($client['email']); ?> | 
                        <i class="bi bi-telephone ms-2 me-1"></i> <?php echo htmlspecialchars($client['telephone'] ?? 'Non renseigné'); ?>
                    </p>
                    <p class="text-muted m-0 mt-1">
                        <i class="bi bi-geo-alt me-1 text-danger"></i> <strong>Adresse :</strong> <?php echo htmlspecialchars($client['adresse'] ?? 'Non renseignée'); ?> (Wilaya : <strong><?php echo htmlspecialchars($nom_wilaya); ?></strong>)
                    </p>
                    <p class="text-muted m-0 mt-2 small">
                        <i class="bi bi-calendar-check text-success me-1"></i> <strong>Date d'inscription :</strong> 
                        <?php echo isset($client['created_at']) ? date('d/m/Y à H:i', strtotime($client['created_at'])) : 'Non disponible'; ?>
                    </p>
                </div>
                
                <!-- Statistiques rapides -->
                <div class="col-md-5 text-md-end mt-3 mt-md-0">
                    <div class="d-flex justify-content-around justify-content-md-end gap-2 text-center">
                        <div class="p-2 px-3 bg-light rounded-3 border">
                            <h5 class="fw-bold text-dark m-0"><?php echo $data_stats['total_commandes']; ?></h5>
                            <small class="text-muted" style="font-size: 0.75rem;">Commandes</small>
                        </div>
                        <div class="p-2 px-3 bg-light rounded-3 border">
                            <h5 class="fw-bold text-success m-0"><?php echo number_format($data_stats['montant_total_depense'] ?? 0, 0, ',', ' '); ?> <span class="fs-6">DA</span></h5>
                            <small class="text-muted" style="font-size: 0.75rem;">Total Dépensé</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Historique des commandes du client -->
        <h4 class="fw-bold mb-3">Historique des commandes de ce client</h4>
        <div class="card shadow-sm border-0">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">N° Commande</th>
                            <th>Date</th>
                            <th>Wilaya de livraison</th>
                            <th>Montant Total</th>
                            <th>Statut</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historique as $cmd): ?>
                            <tr>
                                <td class="ps-4 fw-bold">#<?php echo $cmd['id']; ?></td>
                                <td class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></td>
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
                                        <span class="badge bg-primary">Livré</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?php echo ucfirst($statut); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-4 text-end">
                                    <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3" title="Voir les détails"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($historique)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">Ce client n'a passé aucune commande pour le moment.</td></tr>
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