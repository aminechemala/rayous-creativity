<?php
session_start();

// 1. Vérification des accès : Seul le Confirmateur (ou l'Admin) peut accéder à cette page
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['confirmateur', 'admin'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfInput() {
    echo '<input type="hidden" name="csrf_token" value="' . (isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : '') . '">';
}

// SÉCURITÉ : Définition des variables de l'utilisateur connecté
$current_user_id = $_SESSION['user_id'] ?? 0;
$is_admin = ($_SESSION['user_role'] === 'admin');

// Condition de filtrage de base (L'admin voit tout, le confirmateur ne voit que ses attributions + en attente non assignées)
$base_where = "WHERE 1=1";
$base_params = [];
if (!$is_admin) {
    $base_where .= " AND (confirmateur_id = ? OR (statut = 'en_attente' AND (confirmateur_id IS NULL OR confirmateur_id = ?)))";
    $base_params = [$current_user_id, $current_user_id];
}

// === POINT D'ENTRÉE AJAX POUR LA MISE À JOUR EN TEMPS RÉEL ===
if (isset($_GET['ajax_stats'])) {
    header('Content-Type: application/json');
    $aujourdhui = date('Y-m-d');
    
    $getAjaxCount = function($extra_sql = "", $extra_params = []) use ($pdo, $base_where, $base_params) {
        $q = "SELECT COUNT(*) FROM orders " . $base_where;
        if (!empty($extra_sql)) {
            $q .= " " . $extra_sql;
        }
        $p = array_merge($base_params, $extra_params);
        $stmt = $pdo->prepare($q);
        $stmt->execute($p);
        return (int)$stmt->fetchColumn();
    };

    echo json_encode([
        'commandes_en_attente' => $getAjaxCount("AND statut = 'en_attente'"),
        'commandes_confirmees_jour' => $getAjaxCount("AND statut = 'confirmé' AND DATE(created_at) = ?", [$aujourdhui]),
        'commandes_annulees' => $getAjaxCount("AND statut = 'annulé'"),
        'total_orders' => $getAjaxCount()
    ]);
    exit;
}
// =========================================================================

$message = "";
$message_type = "success";

// --- 2. TRAITEMENT RAPIDE DU CHANGEMENT DE STATUT (Attribution au confirmateur actuel) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_update_status') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Token CSRF invalide.');
    }

    $order_id = intval($_POST['order_id']);
    $nouveau_statut = htmlspecialchars($_POST['statut']);
    
    // On met à jour le statut ET on enregistre l'ID du confirmateur
    $stmt = $pdo->prepare("UPDATE orders SET statut = ?, confirmateur_id = ? WHERE id = ?");
    if ($stmt->execute([$nouveau_statut, $current_user_id, $order_id])) {
        $message = "Le statut de la commande #$order_id a été mis à jour avec succès (" . ucfirst($nouveau_statut) . ").";
        $message_type = "success";
    } else {
        $message = "Erreur lors de la mise à jour du statut.";
        $message_type = "danger";
    }
}

// --- 3. STATISTIQUES POUR LE CONFIRMATEUR ---
$aujourdhui = date('Y-m-d');

$getStatCount = function($extra_sql = "", $extra_params = []) use ($pdo, $base_where, $base_params) {
    $q = "SELECT COUNT(*) FROM orders " . $base_where;
    if (!empty($extra_sql)) {
        $q .= " " . $extra_sql;
    }
    $p = array_merge($base_params, $extra_params);
    $stmt = $pdo->prepare($q);
    $stmt->execute($p);
    return (int)$stmt->fetchColumn();
};

$commandes_en_attente = $getStatCount("AND statut = 'en_attente'");
$commandes_confirmees_jour = $getStatCount("AND statut = 'confirmé' AND DATE(created_at) = ?", [$aujourdhui]);
$commandes_annulees = $getStatCount("AND statut = 'annulé'");
$total_orders = $getStatCount();

// --- 4. PRODUITS EN RUPTURE (Utile pour vérifier avant de confirmer) ---
$produits_rupture = [];
try {
    $produits_rupture = $pdo->query("SELECT id, nom, stock FROM products WHERE stock <= 0 LIMIT 5")->fetchAll();
} catch (Exception $e) { }

// --- 5. LISTE DES COMMANDES EN ATTENTE (Filtrées explicitement) ---
$sql_cmds = "SELECT orders.*, users.nom_complet, users.telephone, users.adresse, users.wilaya_code, users.role AS user_role, 
            (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = users.wilaya_code LIMIT 1) AS wilaya_nom 
        FROM orders 
        LEFT JOIN users ON orders.user_id = users.id 
        " . $base_where . " AND orders.statut = 'en_attente'
        ORDER BY orders.created_at DESC LIMIT 15";
$stmt_cmds = $pdo->prepare($sql_cmds);
$stmt_cmds->execute($base_params);
$commandes = $stmt_cmds->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espace Confirmateur - Tableau de Bord | RAYOUS-CREATIVITY</title>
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
        .sidebar a { 
            color: var(--text-muted); 
            text-decoration: none; 
            display: flex; 
            align-items: center;
            padding: 10px 15px; 
            margin: 4px 12px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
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

        .badge-status { padding: 6px 12px; border-radius: 20px; font-weight: 500; font-size: 0.85rem; display: inline-block; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }

        .table > :not(caption) > * > * { padding: 0.85rem 1rem; border-bottom-color: var(--card-border); }
        .form-control, .form-select { border-color: var(--card-border); border-radius: 8px; box-shadow: none; }

        @keyframes pulseUpdate {
            0% { color: inherit; transform: scale(1); }
            50% { color: #f57c00; transform: scale(1.1); }
            100% { color: inherit; transform: scale(1); }
        }
        .stat-updated { animation: pulseUpdate 0.5s ease; }

        @media (min-width: 768px) {
            .mobile-header-bar { display: none; }
        }
        @media (max-width: 767.98px) {
            .mobile-header-bar { display: flex; }
        }
    </style>
</head>
<body>

<!-- Navbar Mobile / Header -->
<div class="mobile-header-bar bg-white border-bottom p-3 justify-content-between align-items-center sticky-top">
    <h5 class="m-0 fw-bold">RAYOUS. <span class="fs-6 text-muted fw-normal">Confirmateur</span></h5>
    <button class="btn btn-dark btn-sm rounded-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu">
        <i class="bi bi-list fs-5"></i>
    </button>
</div>

<!-- Offcanvas Sidebar Mobile -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="mobileMenu">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold">RAYOUS. Confirmateur</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-0">
        <div class="sidebar border-0 min-vh-100 pt-2">
            <a href="index.php" class="active"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
            <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
            <a href="products.php"><i class="bi bi-box"></i> Consulter Stocks</a>
            <div class="mt-4 pt-4 border-top">
                <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
                <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
            </div>
        </div>
    </div>
</div>

<div class="d-flex">
    <!-- Sidebar Desktop -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS. <span class="fs-6 d-block text-muted fw-normal">Confirmateur</span></h4>
        <a href="index.php" class="active"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="products.php"><i class="bi bi-box"></i> Consulter Stocks</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-3 p-md-5 mx-auto fade-in" style="max-width: 1400px;">
        
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div>
                <h2 class="fw-bold m-0 text-dark fs-3 fs-md-2">Espace de Confirmation</h2>
                <small class="text-muted">Gérez et validez rapidement vos commandes</small>
            </div>
            <div class="badge bg-dark text-white px-3 py-2 rounded-pill">
                <i class="bi bi-person-badge me-1"></i> Confirmateur
            </div>
        </div>

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
                <i class="bi bi-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!-- Cartes Statistiques -->
        <div class="row g-3 g-md-4 mb-4">
            <div class="col-6 col-lg-3">
                <a href="orders.php?status=en_attente" class="card p-3 p-md-4 hover-card h-100 border-warning border-opacity-50">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">En attente</p>
                            <h3 class="fw-bold mb-0 text-warning fs-4 fs-md-3" id="stat-pending-orders"><?php echo $commandes_en_attente; ?></h3>
                        </div>
                        <div class="stat-icon bg-soft-warning"><i class="bi bi-hourglass-split"></i></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="orders.php?status=confirmé" class="card p-3 p-md-4 hover-card h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Confirmées (Jour)</p>
                            <h3 class="fw-bold mb-0 text-dark fs-4 fs-md-3" id="stat-confirmed-today"><?php echo $commandes_confirmees_jour; ?></h3>
                        </div>
                        <div class="stat-icon bg-soft-success"><i class="bi bi-check2-circle"></i></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="orders.php?status=annulé" class="card p-3 p-md-4 hover-card h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Annulées</p>
                            <h3 class="fw-bold mb-0 text-danger fs-4 fs-md-3" id="stat-cancelled-orders"><?php echo $commandes_annulees; ?></h3>
                        </div>
                        <div class="stat-icon bg-soft-danger"><i class="bi bi-x-circle"></i></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="orders.php" class="card p-3 p-md-4 hover-card h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 fw-semibold small text-uppercase">Total travail</p>
                            <h3 class="fw-bold mb-0 text-dark fs-4 fs-md-3" id="stat-total-orders"><?php echo $total_orders; ?></h3>
                        </div>
                        <div class="stat-icon bg-soft-primary"><i class="bi bi-bag-check"></i></div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Alerte Stock -->
        <?php if(!empty($produits_rupture)): ?>
        <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                <strong>Attention !</strong> Articles en rupture de stock : 
                <?php 
                $noms = array_map(function($p) { return htmlspecialchars($p['nom']); }, $produits_rupture);
                echo implode(', ', $noms);
                ?>
            </div>
            <a href="products.php" class="btn btn-sm btn-danger fw-bold text-nowrap">Vérifier les stocks</a>
        </div>
        <?php endif; ?>

        <!-- Tableau Principal (Commandes en attente uniquement) -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-header bg-white border-bottom p-3 p-md-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h5 class="fw-bold m-0 fs-5"><i class="bi bi-hourglass-split me-2 text-warning"></i>Commandes en attente à traiter</h5>
                <div class="w-100 w-md-auto">
                    <input type="text" id="tableSearch" class="form-control form-control-sm w-100" placeholder="Rechercher (Client, Wilaya)..." style="min-width: 250px;">
                </div>
            </div>
            
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0" id="ordersTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 ps-md-4">N° Cmd</th>
                            <th>Date</th>
                            <th>Client & Téléphone</th>
                            <th>Wilaya / Adresse</th>
                            <th>Montant</th>
                            <th>Statut Actuel</th>
                            <th class="pe-3 pe-md-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($commandes as $cmd): 
                            $is_grossiste_order = (isset($cmd['user_role']) && $cmd['user_role'] === 'grossiste');
                        ?>
                            <tr class="order-row">
                                <td class="ps-3 ps-md-4 fw-bold text-dark">#<?php echo $cmd['id']; ?></td>
                                <td class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cmd['nom_complet'] ?? 'Invité'); ?></span>
                                        <?php if ($is_grossiste_order): ?>
                                            <span class="badge bg-danger text-white px-2 py-1" style="font-size: 0.7rem;">Grossiste</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?php echo htmlspecialchars($cmd['telephone'] ?? 'N/A'); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'Inconnue'); ?></div>
                                    <div class="small text-muted text-truncate" style="max-width: 150px;"><?php echo htmlspecialchars($cmd['adresse'] ?? ''); ?></div>
                                </td>
                                <td class="fw-bold text-dark text-nowrap"><?php echo number_format($cmd['prix_total'], 2, ',', ' '); ?> DA</td>
                                <td>
                                    <span class="badge-status text-nowrap bg-soft-warning">En attente</span>
                                </td>
                                <td class="pe-3 pe-md-4 text-end">
                                    <div class="d-flex justify-content-end gap-1 align-items-center">
                                        <!-- Formulaire rapide pour changer le statut -->
                                        <form action="" method="POST" class="d-inline-flex gap-1 align-items-center">
                                            <?php csrfInput(); ?>
                                            <input type="hidden" name="action" value="quick_update_status">
                                            <input type="hidden" name="order_id" value="<?php echo $cmd['id']; ?>">
                                            <select name="statut" class="form-select form-select-sm" style="width: 120px;" onchange="this.form.submit()">
                                                <option value="en_attente" selected>En attente</option>
                                                <option value="confirmé">Confirmé</option>
                                                <option value="annulé">Annulé</option>
                                            </select>
                                        </form>
                                        <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3" title="Voir les détails complets"><i class="bi bi-eye"></i></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($commandes)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">Aucune commande en attente pour le moment.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-center py-3 border-top-0">
                <a href="orders.php" class="btn btn-sm btn-dark px-4 rounded-3 fw-bold">Voir toutes vos commandes en détail</a>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // 1. Recherche instantanée dans le tableau
    document.getElementById('tableSearch').addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase().trim();
        document.querySelectorAll('.order-row').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none';
        });
    });

    // 2. SCRIPT AJAX : MISE À JOUR EN TEMPS RÉEL DES STATISTIQUES (Toutes les 10 secondes)
    function updateDashboardStats() {
        fetch('index.php?ajax_stats=1')
            .then(response => response.json())
            .then(data => {
                const updateElement = (id, newValue) => {
                    const el = document.getElementById(id);
                    if (el && el.textContent != newValue) {
                        el.textContent = newValue;
                        el.classList.remove('stat-updated');
                        void el.offsetWidth; // Force reflow pour relancer l'animation
                        el.classList.add('stat-updated');
                    }
                };

                updateElement('stat-pending-orders', data.commandes_en_attente);
                updateElement('stat-confirmed-today', data.commandes_confirmees_jour);
                updateElement('stat-cancelled-orders', data.commandes_annulees);
                updateElement('stat-total-orders', data.total_orders);
            })
            .catch(error => console.error('Erreur lors de la mise à jour AJAX:', error));
    }

    setInterval(updateDashboardStats, 10000);
</script>

</body>
</html>