<?php
session_start();

// 1. Vérification des accès : Seuls l'Admin et le Confirmateur peuvent accéder au tableau de bord
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// === NOUVEAU : POINT D'ENTRÉE AJAX POUR LA MISE À JOUR EN TEMPS RÉEL ===
if (isset($_GET['ajax_stats'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'total_products' => (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn(),
        'total_orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(),
        'total_clients' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn(),
        'total_grossistes' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'grossiste'")->fetchColumn(),
        'commandes_en_attente' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE statut = 'en_attente'")->fetchColumn()
    ]);
    exit;
}
// =========================================================================

$message = "";
$message_type = "success";

// --- 2. LOGIQUE DE MISE À JOUR DES FRAIS DE LIVRAISON (Sur algeria_cities) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // Modifier les frais d'une wilaya existante
    if ($_POST['action'] === 'edit_shipping') {
        $wilaya_code = htmlspecialchars($_POST['wilaya_code']);
        $frais_domicile = floatval($_POST['frais_domicile']);
        $frais_stop_desk = floatval($_POST['frais_stop_desk']);
        
        $stmt = $pdo->prepare("UPDATE algeria_cities SET frais_domicile = ?, frais_stop_desk = ? WHERE wilaya_code = ?");
        if ($stmt->execute([$frais_domicile, $frais_stop_desk, $wilaya_code])) {
            $message = "Frais de livraison pour la Wilaya #" . sprintf("%02d", $wilaya_code) . " mis à jour avec succès !";
            $message_type = "success";
        }
    }
    
    // Réinitialiser / Vider les frais d'une wilaya
    if ($_POST['action'] === 'reset_shipping') {
        $wilaya_code = htmlspecialchars($_POST['wilaya_code']);
        $stmt = $pdo->prepare("UPDATE algeria_cities SET frais_domicile = 0, frais_stop_desk = 0 WHERE wilaya_code = ?");
        if ($stmt->execute([$wilaya_code])) {
            $message = "Frais réinitialisés à 0 DA pour la Wilaya #" . sprintf("%02d", $wilaya_code) . ".";
            $message_type = "warning";
        }
    }
}

// --- 3. STATISTIQUES GLOBALES (Chargement initial) ---
$total_products = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$total_orders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$total_clients = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();
$total_grossistes = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'grossiste'")->fetchColumn();
$total_categories = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
$commandes_en_attente = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE statut = 'en_attente'")->fetchColumn();

// --- 4. STATISTIQUES TEMPORELLES (Revenus sécurisés) ---
$aujourdhui = date('Y-m-d');
$mois_en_cours = date('Y-m');
$annee_en_cours = date('Y');

$stmt_jour = $pdo->prepare("SELECT SUM(prix_total) FROM orders WHERE DATE(created_at) = ? AND statut = 'livré'");
$stmt_jour->execute([$aujourdhui]);
$total_caisse_jour = $stmt_jour->fetchColumn() ?? 0;

$stmt_mois = $pdo->prepare("SELECT SUM(prix_total) FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = ? AND statut = 'livré'");
$stmt_mois->execute([$mois_en_cours]);
$total_caisse_mois = $stmt_mois->fetchColumn() ?? 0;

$stmt_annee = $pdo->prepare("SELECT SUM(prix_total) FROM orders WHERE YEAR(created_at) = ? AND statut = 'livré'");
$stmt_annee->execute([$annee_en_cours]);
$total_caisse_annee = $stmt_annee->fetchColumn() ?? 0;

// --- 5. DONNÉES POUR GRAPHIQUE (6 derniers mois) ---
$chart_labels = [];
$chart_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month_val = date('Y-m', strtotime("-$i months"));
    $month_label = date('M Y', strtotime("-$i months"));
    $chart_labels[] = $month_label;
    
    $stmt_chart = $pdo->prepare("SELECT SUM(prix_total) FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = ? AND statut = 'livré'");
    $stmt_chart->execute([$month_val]);
    $sum = $stmt_chart->fetchColumn() ?? 0;
    $chart_data[] = (float)$sum;
}

// --- 6. DERNIÈRES COMMANDES ---
$sql_cmds = "SELECT orders.*, users.nom_complet, users.telephone, users.adresse, users.wilaya_code, users.role AS user_role,
            (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = users.wilaya_code LIMIT 1) AS wilaya_nom 
        FROM orders 
        LEFT JOIN users ON orders.user_id = users.id
        ORDER BY orders.created_at DESC LIMIT 5";
$commandes = $pdo->query($sql_cmds)->fetchAll();

// --- 7. DERNIERS CLIENTS & GROSSISTES INSCRITS ---
$derniers_clients = $pdo->query("SELECT id, nom_complet, email, role, created_at FROM users WHERE role IN ('client', 'grossiste') ORDER BY created_at DESC LIMIT 5")->fetchAll();

// --- 8. PRODUITS EN RUPTURE & MEILLEURES VENTES ---
$produits_rupture = [];
$best_sellers = [];
try {
    $produits_rupture = $pdo->query("SELECT id, nom, stock FROM products WHERE stock <= 0 LIMIT 5")->fetchAll();
    $best_sellers = $pdo->query("SELECT p.nom, SUM(oi.quantite) as total_vendu 
                                 FROM order_items oi 
                                 JOIN products p ON oi.product_id = p.id 
                                 GROUP BY p.id, p.nom 
                                 ORDER BY total_vendu DESC LIMIT 5")->fetchAll();
} catch (Exception $e) { }

// --- 9. RÉCUPÉRATION DES 58 WILAYAS ET DE LEURS FRAIS ---
$wilayas = $pdo->query("SELECT wilaya_code, MAX(wilaya_name_ascii) AS wilaya_nom, MAX(frais_domicile) AS frais_domicile, MAX(frais_stop_desk) AS frais_stop_desk FROM algeria_cities GROUP BY wilaya_code ORDER BY CAST(wilaya_code AS UNSIGNED) ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Tableau de Bord | RAYOUS-CREATIVITY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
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

        body { 
            background-color: var(--bg-color); 
            color: var(--text-main);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        .sidebar { 
            min-height: 100vh; 
            background-color: var(--sidebar-bg); 
            border-right: 1px solid var(--card-border);
            position: sticky;
            top: 0;
        }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; letter-spacing: -0.5px; }
        .sidebar a, .sidebar button { 
            color: var(--text-muted); 
            text-decoration: none; 
            display: flex; 
            align-items: center;
            padding: 10px 15px; 
            margin: 4px 12px;
            border-radius: 8px;
            border: none; 
            background: transparent; 
            font-weight: 500;
            transition: all 0.2s ease;
            width: calc(100% - 24px);
        }
        .sidebar a i, .sidebar button i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover, .sidebar button:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }

        .card { 
            border: 1px solid var(--card-border); 
            border-radius: 12px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            background: #fff;
        }
        .hover-card { text-decoration: none; color: inherit; display: block; }
        .hover-card:hover { 
            transform: translateY(-4px); 
            box-shadow: 0 10px 20px rgba(0,0,0,0.08); 
        }
        
        .stat-icon {
            width: 48px; height: 48px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
        }
        
        .fade-in { animation: fadeIn 0.5s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

        .badge-status { padding: 6px 12px; border-radius: 20px; font-weight: 500; font-size: 0.85rem; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }
        .bg-soft-purple { background-color: #f3e5f5; color: #7b1fa2; }

        .table > :not(caption) > * > * { padding: 1rem 1rem; border-bottom-color: var(--card-border); }
        
        .form-control, .form-select { border-color: var(--card-border); border-radius: 8px; box-shadow: none; }
        .form-control:focus, .form-select:focus { border-color: #999; box-shadow: 0 0 0 0.2rem rgba(0,0,0,0.05); }
    </style>
</head>
<body>

<div class="d-flex">
    <!-- Sidebar Navigation -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php" class="active"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <button type="button" data-bs-toggle="modal" data-bs-target="#shippingModal">
            <i class="bi bi-truck"></i> Tarifs Livraison
        </button>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="admin_settings.php"><i class="bi bi-gear"></i> Coordonnées d'entreprise</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto fade-in" style="max-width: 1400px;">
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold m-0 text-dark">Vue d'ensemble</h2>
                <small class="text-muted">Performances de la boutique & suivi analytique</small>
            </div>
            <button type="button" class="btn btn-dark btn-sm rounded-3 px-3" data-bs-toggle="modal" data-bs-target="#shippingModal">
                <i class="bi bi-truck me-1"></i> Gérer la Livraison (58 Wilayas)
            </button>
        </div>

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
                <i class="bi bi-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!-- Cartes Statistiques Financières -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Caisse du jour</p>
                            <h3 class="fw-bold mb-0 text-dark"><?php echo number_format($total_caisse_jour, 2, ',', ' '); ?> <span class="fs-6 text-muted">DA</span></h3>
                        </div>
                        <div class="stat-icon bg-soft-primary"><i class="bi bi-currency-exchange"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Caisse du mois</p>
                            <h3 class="fw-bold mb-0 text-dark"><?php echo number_format($total_caisse_mois, 2, ',', ' '); ?> <span class="fs-6 text-muted">DA</span></h3>
                        </div>
                        <div class="stat-icon bg-soft-success"><i class="bi bi-graph-up-arrow"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Caisse annuelle</p>
                            <h3 class="fw-bold mb-0 text-dark"><?php echo number_format($total_caisse_annee, 2, ',', ' '); ?> <span class="fs-6 text-muted">DA</span></h3>
                        </div>
                        <div class="stat-icon bg-soft-warning"><i class="bi bi-bank"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cartes Statistiques Volumes & Grossistes -->
        <div class="row g-3 mb-5">
            <div class="col-6 col-md-2dot4 col-lg flex-fill">
                <a href="orders.php" class="card p-3 hover-card">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-bag-check fs-3 text-muted"></i>
                        <div>
                            <h5 class="fw-bold m-0" id="stat-total-orders"><?php echo $total_orders; ?></h5>
                            <span class="text-muted small">Commandes</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-2dot4 col-lg flex-fill">
                <a href="orders.php?status=en_attente" class="card p-3 hover-card border-warning border-opacity-50">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-hourglass-split fs-3 text-warning"></i>
                        <div>
                            <h5 class="fw-bold m-0" id="stat-pending-orders"><?php echo $commandes_en_attente; ?></h5>
                            <span class="text-muted small">En attente</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-2dot4 col-lg flex-fill">
                <a href="products.php" class="card p-3 hover-card">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-box fs-3 text-muted"></i>
                        <div>
                            <h5 class="fw-bold m-0" id="stat-total-products"><?php echo $total_products; ?></h5>
                            <span class="text-muted small">Produits</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-2dot4 col-lg flex-fill">
                <a href="manage_users.php?role=client" class="card p-3 hover-card">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-person fs-3 text-muted"></i>
                        <div>
                            <h5 class="fw-bold m-0" id="stat-total-clients"><?php echo $total_clients; ?></h5>
                            <span class="text-muted small">Clients</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-12 col-md-2dot4 col-lg flex-fill">
                <a href="manage_users.php?role=grossiste" class="card p-3 hover-card border-purple border-opacity-50" style="background-color: #faf5fb;">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-buildings fs-3" style="color: #7b1fa2;"></i>
                        <div>
                            <h5 class="fw-bold m-0 text-purple" id="stat-total-grossistes"><?php echo $total_grossistes; ?></h5>
                            <span class="text-muted small">Grossistes</span>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Graphique & Modules d'Information -->
        <div class="row g-4 mb-5">
            <!-- Graphique des ventes -->
            <div class="col-lg-7">
                <div class="card p-4 h-100">
                    <h5 class="fw-bold mb-4"><i class="bi bi-bar-chart-line me-2"></i>Chiffre d'Affaires (6 derniers mois)</h5>
                    <canvas id="salesChart" height="120"></canvas>
                </div>
            </div>

            <!-- Colonne Droite : Widgets Recommandés -->
            <div class="col-lg-5 d-flex flex-column gap-3">
                
                <!-- WIDGET 1 : MEILLEURES VENTES -->
                <div class="card p-3 flex-grow-1">
                    <h6 class="fw-bold mb-3 text-dark"><i class="bi bi-trophy text-warning me-2"></i>Meilleures ventes (Top 5)</h6>
                    <?php if(empty($best_sellers)): ?>
                        <p class="text-muted small m-0">Aucune donnée de vente enregistrée.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach($best_sellers as $bs): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center border-0 py-1.5">
                                    <span class="text-truncate fw-semibold text-dark" style="max-width: 75%;"><?= htmlspecialchars($bs['nom']) ?></span>
                                    <span class="badge bg-dark rounded-pill"><?= $bs['total_vendu'] ?> vendu(s)</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- WIDGET 2 : RUPTURE DE STOCK -->
                <div class="card p-3 flex-grow-1">
                    <h6 class="fw-bold text-danger mb-3"><i class="bi bi-exclamation-triangle me-2"></i>Rupture de stock</h6>
                    <?php if(empty($produits_rupture)): ?>
                        <p class="text-muted small m-0 text-success"><i class="bi bi-check-circle me-1"></i> Tous les articles ont du stock disponible.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach($produits_rupture as $pr): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center border-0 py-1.5">
                                    <span class="text-truncate" style="max-width: 75%;"><?= htmlspecialchars($pr['nom'] ?? 'Article #'.$pr['id']) ?></span>
                                    <span class="badge bg-danger rounded-pill">0 en stock</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- WIDGET 3 : NOUVEAUX CLIENTS & GROSSISTES -->
                <div class="card p-3 flex-grow-1">
                    <h6 class="fw-bold mb-3 text-dark"><i class="bi bi-person-plus me-2"></i>Dernières inscriptions</h6>
                    <ul class="list-group list-group-flush small">
                        <?php foreach($derniers_clients as $cl): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center border-0 py-1.5">
                                <div>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($cl['nom_complet']) ?></span>
                                    <?php if(($cl['role'] ?? '') === 'grossiste'): ?>
                                        <span class="badge bg-danger text-white ms-1 px-2 py-1" style="font-size: 0.65rem;">Grossiste</span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-muted" style="font-size: 0.75rem;"><?= date('d/m/Y', strtotime($cl['created_at'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

            </div>
        </div>

        <!-- Tableau des Dernières Commandes -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-header bg-white border-bottom p-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h5 class="fw-bold m-0">Les 5 dernières commandes reçues</h5>
                <div class="d-flex gap-2">
                    <input type="text" id="tableSearch" class="form-control form-control-sm" placeholder="Filtrer ce tableau..." style="width: 220px;">
                </div>
            </div>
            
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0" id="ordersTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">N° Commandes</th>
                            <th>Date</th>
                            <th>Client & Profil</th>
                            <th>Wilaya</th>
                            <th>Montant Total</th>
                            <th>Statut</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($commandes as $cmd): 
                            $is_grossiste_order = (isset($cmd['user_role']) && $cmd['user_role'] === 'grossiste');
                        ?>
                            <tr class="order-row">
                                <td class="ps-4 fw-bold text-dark">#<?php echo $cmd['id']; ?></td>
                                <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cmd['nom_complet'] ?? 'Invité'); ?></span>
                                        <?php if ($is_grossiste_order): ?>
                                            <span class="badge bg-danger text-white px-2 py-1" style="font-size: 0.65rem;">Grossiste</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?php echo htmlspecialchars($cmd['telephone'] ?? 'N/A'); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'Non spécifié'); ?></td>
                                <td class="fw-bold text-dark"><?php echo number_format($cmd['prix_total'], 2, ',', ' '); ?> DA</td>
                                <td>
                                    <?php 
                                    $statut = strtolower($cmd['statut']);
                                    if ($statut == 'en_attente') $s_class = 'bg-soft-warning';
                                    elseif ($statut == 'annulé') $s_class = 'bg-soft-danger';
                                    elseif ($statut == 'confirmé') $s_class = 'bg-soft-primary';
                                    else $s_class = 'bg-soft-success';
                                    ?>
                                    <span class="badge-status <?php echo $s_class; ?>">
                                        <?php echo ucfirst($statut); ?>
                                    </span>
                                </td>
                                <td class="pe-4 text-end">
                                    <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3" title="Détails de la commande"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($commandes)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">Aucune commande enregistrée pour le moment.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-center py-3 border-top-0">
                <a href="orders.php" class="btn btn-sm btn-dark px-4 rounded-3 fw-bold">Afficher toutes les commandes</a>
            </div>
        </div>

    </div>
</div>

<!-- Modal Tarifs Livraison -->
<div class="modal fade" id="shippingModal" tabindex="-1" aria-labelledby="shippingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-bottom rounded-top-4 p-4">
                <div>
                    <h5 class="modal-title fw-bold" id="shippingModalLabel"><i class="bi bi-truck text-dark me-2"></i> Grille Tarifaire de Livraison (58 Wilayas)</h5>
                    <small class="text-muted">Modifiez les tarifs à domicile ou en point relais (Stop Desk).</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="p-3 bg-light border-bottom">
                <input type="text" id="wilayaSearchInput" class="form-control" placeholder="🔍 Rechercher une Wilaya par Nom ou Code (ex: Oran, 31, Alger)...">
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive bg-white">
                    <table class="table table-hover align-middle mb-0 table-sm">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-4">Code</th>
                                <th>Wilaya</th>
                                <th>À Domicile (DA)</th>
                                <th>Stop Desk (DA)</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="wilayasTableBody">
                            <?php foreach($wilayas as $w): ?>
                                <tr class="wilaya-row">
                                    <form action="" method="POST">
                                        <input type="hidden" name="wilaya_code" value="<?php echo $w['wilaya_code']; ?>">
                                        <td class="ps-4 font-monospace fw-bold text-muted wilaya-code"><?php echo sprintf("%02d", $w['wilaya_code']); ?></td>
                                        <td class="fw-semibold text-dark wilaya-name"><?php echo htmlspecialchars($w['wilaya_nom']); ?></td>
                                        <td>
                                            <input type="number" step="0.01" name="frais_domicile" value="<?php echo $w['frais_domicile'] ?? 0; ?>" class="form-control form-control-sm text-center fw-bold" style="width: 110px;">
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" name="frais_stop_desk" value="<?php echo $w['frais_stop_desk'] ?? 0; ?>" class="form-control form-control-sm text-center fw-bold" style="width: 110px;">
                                        </td>
                                        <td class="text-end pe-4">
                                            <button type="submit" name="action" value="edit_shipping" class="btn btn-sm btn-dark px-2 py-1 me-1" title="Enregistrer les modifications"><i class="bi bi-check-lg"></i></button>
                                            <button type="submit" name="action" value="reset_shipping" onclick="return confirm('Mettre les prix à zéro pour cette wilaya ?')" class="btn btn-sm btn-outline-danger px-2 py-1" title="Réinitialiser à 0"><i class="bi bi-arrow-counterclockwise"></i></button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // 1. Configuration de Chart.js
    const ctx = document.getElementById('salesChart').getContext('2d');
    const chartLabels = <?php echo json_encode($chart_labels); ?>;
    const chartData = <?php echo json_encode($chart_data); ?>;

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartLabels,
            datasets: [{
                label: 'Chiffre d\'affaires (DA)',
                data: chartData,
                borderColor: '#000000',
                backgroundColor: 'rgba(0, 0, 0, 0.04)',
                borderWidth: 2.5,
                tension: 0.35,
                fill: true,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#000000',
                pointRadius: 5
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { borderDash: [4, 4] }, ticks: { callback: function(v) { return v + ' DA'; } } },
                x: { grid: { display: false } }
            }
        }
    });

    // 2. Recherche dans le tableau des 5 dernières commandes
    document.getElementById('tableSearch').addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase().trim();
        document.querySelectorAll('.order-row').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none';
        });
    });

    // 3. Filtre instantané pour la Modal des 58 Wilayas
    document.getElementById('wilayaSearchInput').addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase().trim();
        document.querySelectorAll('.wilaya-row').forEach(row => {
            const code = row.querySelector('.wilaya-code').textContent.toLowerCase();
            const name = row.querySelector('.wilaya-name').textContent.toLowerCase();
            if (code.includes(searchTerm) || name.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
</script>

</body>
</html>