<?php
session_start();

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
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

$current_user_id = $_SESSION['user_id'] ?? 0;
$current_user_role = $_SESSION['user_role'];
$is_admin = ($current_user_role === 'admin');

// Traitements des actions de groupe (expédier, livrer, annuler, retour, reconfirmer)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['order_ids'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Erreur de validation CSRF.');
    }

    $order_ids = array_map('intval', $_POST['order_ids']);
    if (!empty($order_ids)) {
        $placeholders = implode(',', array_fill(0, count($order_ids), '?'));

        if (isset($_POST['action_expedier'])) {
            $stmt = $pdo->prepare("UPDATE orders SET statut = 'expédié' WHERE id IN ($placeholders)");
            $stmt->execute($order_ids);
            header('Location: orders.php?status=expédié');
            exit;
        }

        if (isset($_POST['action_livrer'])) {
            $stmt = $pdo->prepare("UPDATE orders SET statut = 'livré' WHERE id IN ($placeholders)");
            $stmt->execute($order_ids);
            header('Location: orders.php?status=livré');
            exit;
        } elseif (isset($_POST['action_annuler'])) {
            $stmt = $pdo->prepare("UPDATE orders SET statut = 'annulé' WHERE id IN ($placeholders)");
            $stmt->execute($order_ids);
            header('Location: orders.php?status=annulé');
            exit;
        } elseif (isset($_POST['action_retour'])) {
            $stmt = $pdo->prepare("UPDATE orders SET statut = 'retour' WHERE id IN ($placeholders)");
            $stmt->execute($order_ids);
            header('Location: orders.php?status=retour');
            exit;
        } elseif (isset($_POST['action_reconfirmer'])) {
            $stmt = $pdo->prepare("UPDATE orders SET statut = 'confirmé' WHERE id IN ($placeholders)");
            $stmt->execute($order_ids);
            header('Location: orders.php?status=confirmé');
            exit;
        }
    }
}

// Filtres et recherche
$where_conditions = ["1=1"];
$params = [];
$title_filter = $is_admin ? "Toutes les commandes (Supervision Admin)" : "Mes Commandes";
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$current_status = isset($_GET['status']) ? trim($_GET['status']) : '';
$current_filter = isset($_GET['filter']) ? trim($_GET['filter']) : '';
$current_date = isset($_GET['date']) ? trim($_GET['date']) : ''; 

$is_confirmed_status = (strtolower($current_status) === 'confirmé');
$is_expedie_status = (strtolower($current_status) === 'expedié' || strtolower($current_status) === 'expédié');
$is_retour_status = (strtolower($current_status) === 'retour');

// --- RÈGLE DE SÉCURITÉ ET DE TRANSPARENCE ---
// Si c'est un confirmateur, on applique la règle stricte :
// - En attente : non assignées OU assignées à lui.
// - Autres statuts : uniquement ses propres commandes.
// Si c'est un admin : il voit absolument tout pour assurer le suivi complet.
if (!$is_admin) {
    $where_conditions[] = "(
        (orders.statut = 'en_attente' AND (orders.confirmateur_id IS NULL OR orders.confirmateur_id = ?))
        OR 
        (orders.statut != 'en_attente' AND orders.confirmateur_id = ?)
    )";
    $params[] = $current_user_id;
    $params[] = $current_user_id;
}

if ($current_filter === 'today') {
    $where_conditions[] = "DATE(orders.created_at) = CURDATE()";
    $title_filter = "Commandes d'aujourd'hui";
} elseif ($current_filter === 'month') {
    $where_conditions[] = "MONTH(orders.created_at) = MONTH(CURDATE()) AND YEAR(orders.created_at) = YEAR(CURDATE())";
    $title_filter = "Commandes de ce mois";
} elseif ($current_filter === 'year') {
    $where_conditions[] = "YEAR(orders.created_at) = YEAR(CURDATE())";
    $title_filter = "Commandes de cette année";
}

if (!empty($current_date)) {
    $where_conditions[] = "DATE(orders.created_at) = ?";
    $params[] = $current_date;
    $title_filter = "Commandes du " . date('d/m/Y', strtotime($current_date));
}

if (!empty($current_status)) {
    $status_lower = strtolower($current_status);
    if ($status_lower === 'livre' || $status_lower === 'livré') {
        $where_conditions[] = "orders.statut IN ('livre', 'livré')";
        $title_filter .= " (Statut : Livrées)";
    } elseif ($status_lower === 'expedie' || $status_lower === 'expédié') {
        $where_conditions[] = "orders.statut IN ('expedie', 'expédié')";
        $title_filter .= " (Statut : Expédiées)";
    } elseif ($status_lower === 'retour') {
        $where_conditions[] = "orders.statut = 'retour'";
        $title_filter .= " (Statut : Retour)";
    } elseif ($status_lower === 'annule' || $status_lower === 'annulé') {
        $where_conditions[] = "orders.statut IN ('annule', 'annulé')";
        $title_filter .= " (Statut : Annulées)";
    } else {
        $where_conditions[] = "orders.statut = ?";
        $params[] = $current_status;
        $title_filter .= " (Statut : " . ucfirst($current_status) . ")";
    }
}

if (!empty($search)) {
    $search_quoted = '%' . $search . '%';
    $search_id = is_numeric($search) ? (int)$search : 0;
    $where_conditions[] = "(orders.id = ? OR users.nom_complet LIKE ? OR users.telephone LIKE ? OR ac.wilaya_name_ascii LIKE ?)";
    $params[] = $search_id;
    $params[] = $search_quoted;
    $params[] = $search_quoted;
    $params[] = $search_quoted;
}

$where_clause = implode(" AND ", $where_conditions);

// Requête principale
$sql = "SELECT orders.*, users.nom_complet, users.telephone, users.wilaya_code, users.role AS user_role,
        ac.wilaya_name_ascii AS wilaya_nom,
        conf.id AS confirmateur_id, conf.nom_complet AS confirmateur_nom
        FROM orders 
        JOIN users ON orders.user_id = users.id
        LEFT JOIN algeria_cities ac ON users.wilaya_code = ac.wilaya_code
        LEFT JOIN users conf ON orders.confirmateur_id = conf.id
        WHERE $where_clause
        GROUP BY orders.id
        ORDER BY orders.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$commandes = $stmt->fetchAll();

// Fonction dynamique pour les compteurs selon le rôle (Admin vs Confirmateur)
$base_where = "WHERE 1=1";
$base_params = [];
if (!$is_admin) {
    $base_where .= " AND ((statut = 'en_attente' AND (confirmateur_id IS NULL OR confirmateur_id = ?)) OR (statut != 'en_attente' AND confirmateur_id = ?))";
    $base_params = [$current_user_id, $current_user_id];
}

$getCount = function($status = null) use ($pdo, $base_where, $base_params) {
    $q = "SELECT COUNT(*) FROM orders " . $base_where;
    $p = $base_params;
    if ($status !== null) {
        $status_lower = strtolower($status);
        if ($status_lower === 'expedie' || $status_lower === 'expédié') {
            $q .= " AND statut IN ('expedie', 'expédié')";
        } elseif ($status_lower === 'livre' || $status_lower === 'livré') {
            $q .= " AND statut IN ('livre', 'livré')";
        } elseif ($status_lower === 'annule' || $status_lower === 'annulé') {
            $q .= " AND statut IN ('annule', 'annulé')";
        } else {
            $q .= " AND statut = ?";
            $p[] = $status;
        }
    }
    $stmt = $pdo->prepare($q);
    $stmt->execute($p);
    return $stmt->fetchColumn();
};

$count_all = $getCount();
$count_pending = $getCount('en_attente');
$count_confirmed = $getCount('confirmé');
$count_canceled = $getCount('annulé');
$count_expedie = $getCount('expédié');
$count_retour = $getCount('retour');
$count_livre = $getCount('livré');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Commandes | RAYOUS-CREATIVITY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --sidebar-hover: #f1f2f4; --card-border: #dfe3e8; --text-main: #212b36; --text-muted: #637381; --primary-btn: #000000; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; transition: all 0.2s ease; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }
        .badge-status { padding: 6px 12px; border-radius: 20px; font-weight: 600; font-size: 0.8rem; display: inline-block; }
        .bg-soft-warning { background-color: #fff8e1; color: #b76e00; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }
        .bg-soft-info { background-color: #e0f7fa; color: #006064; }
        .bg-soft-secondary { background-color: #eceff1; color: #455a64; }
        .btn-filter { border-radius: 20px; font-size: 0.85rem; font-weight: 600; padding: 6px 16px; border: 1px solid var(--card-border); background: #fff; color: var(--text-muted); text-decoration: none; }
        .btn-filter:hover, .btn-filter.active { background: #000; color: #fff; border-color: #000; }
    </style>
</head>
<body>
<div class="d-flex">
    <?php if ($is_admin): ?>
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom font-weight-bold" style="color: black; font-weight: 800;">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php" class="active"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="col-12 <?php echo $is_admin ? 'col-md-10' : 'col-md-12'; ?> p-4 p-md-5 mx-auto" style="max-width: 1400px;">
        
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h2 class="fw-bold m-0"><?php echo htmlspecialchars($title_filter); ?></h2>
                <small class="text-muted">
                    <?php echo $is_admin ? "Supervision complète de l'équipe et suivi logistique" : "Gestion de vos commandes assignées"; ?>
                </small>
            </div>

            <form method="GET" class="d-flex gap-2" style="max-width: 420px; width: 100%;">
                <?php if(!empty($current_status)): ?>
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($current_status); ?>">
                <?php endif; ?>
                <?php if(!empty($current_date)): ?>
                    <input type="hidden" name="date" value="<?php echo htmlspecialchars($current_date); ?>">
                <?php endif; ?>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="searchInput" name="search" class="form-control border-start-0 ps-0" placeholder="Rechercher (#N°, Client, Tél, Wilaya)..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <?php if(!empty($search) || !empty($current_status) || !empty($current_filter) || !empty($current_date)): ?>
                    <a href="orders.php" class="btn btn-outline-secondary" title="Réinitialiser"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
                <button type="submit" class="btn btn-dark fw-bold">Chercher</button>
            </form>

            <div class="d-flex align-items-center gap-2">
                <button type="button" id="btnToggleSelection" class="btn btn-outline-dark btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap">
                    <i class="bi bi-check2-square"></i> Tout cocher
                </button>

                <form action="orders.php" method="POST" id="statusForm" class="d-flex align-items-center gap-2 m-0">
                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                    <?php if ($is_confirmed_status): ?>
                        <button type="submit" name="action_expedier" class="btn btn-dark btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap" onclick="return confirm('Voulez-vous vraiment marquer les commandes sélectionnées comme expédiées ?');">
                            <i class="bi bi-truck"></i> Expédier
                        </button>
                    <?php elseif ($is_expedie_status): ?>
                        <button type="submit" name="action_livrer" class="btn btn-success btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap" onclick="return confirm('Voulez-vous vraiment marquer les commandes sélectionnées comme livrées ?');">
                            <i class="bi bi-check-circle-fill"></i> Livré
                        </button>
                        <button type="submit" name="action_retour" class="btn btn-secondary btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap" onclick="return confirm('Voulez-vous vraiment marquer les commandes sélectionnées comme retour ?');">
                            <i class="bi bi-arrow-counterclockwise"></i> Retour
                        </button>
                    <?php elseif ($is_retour_status): ?>
                        <button type="submit" name="action_reconfirmer" class="btn btn-primary btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap" onclick="return confirm('Voulez-vous remettre ces commandes en statut Confirmé pour les réexpédier ?');">
                            <i class="bi bi-arrow-repeat"></i> Remettre en Confirmé
                        </button>
                    <?php endif; ?>

                    <?php if ($is_confirmed_status): ?>
                        <button type="submit" formaction="print_ticket.php" formtarget="_blank" class="btn btn-dark btn-sm fw-bold d-flex align-items-center gap-1 shadow-sm text-nowrap">
                            <i class="bi bi-printer"></i> Imprimer l'étiquette
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <a href="orders.php" class="btn-filter <?php echo (empty($current_status) && empty($current_date)) ? 'active' : ''; ?>">
                Toutes <span class="badge bg-secondary ms-1"><?php echo $count_all; ?></span>
            </a>
            <a href="orders.php?status=en_attente" class="btn-filter <?php echo $current_status === 'en_attente' ? 'active' : ''; ?>">
                ⏳ En attente <span class="badge bg-warning text-dark ms-1"><?php echo $count_pending; ?></span>
            </a>
            <a href="orders.php?status=confirmé" class="btn-filter <?php echo $current_status === 'confirmé' ? 'active' : ''; ?>">
                ✅ Confirmées <span class="badge bg-primary ms-1"><?php echo $count_confirmed; ?></span>
            </a>
            <a href="orders.php?status=annulé" class="btn-filter <?php echo $current_status === 'annulé' ? 'active' : ''; ?>">
                ❌ Annulées <span class="badge bg-danger ms-1"><?php echo $count_canceled; ?></span>
            </a>
            <a href="orders.php?status=expédié" class="btn-filter <?php echo ($current_status === 'expedié' || $current_status === 'expédié') ? 'active' : ''; ?>">
                🚀 Expédiées <span class="badge bg-info text-dark ms-1"><?php echo $count_expedie; ?></span>
            </a>
            <a href="orders.php?status=retour" class="btn-filter <?php echo $current_status === 'retour' ? 'active' : ''; ?>">
                ↩️ Retour <span class="badge bg-secondary ms-1"><?php echo $count_retour; ?></span>
            </a>
            <a href="orders.php?status=livré" class="btn-filter <?php echo ($current_status === 'livre' || $current_status === 'livré') ? 'active' : ''; ?>">
                📦 Livrées <span class="badge bg-success ms-1"><?php echo $count_livre; ?></span>
            </a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0" id="ordersTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 40px;">
                                <input type="checkbox" class="form-check-input" id="selectAll" title="Tout sélectionner">
                            </th>
                            <th>N°</th>
                            <th>Date & Heure</th>
                            <th>Client & Contact</th>
                            <th>Wilaya & Mode</th>
                            <th>Montant Total</th>
                            <th>Statut / Confirmateur</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($commandes as $cmd): 
                            $statut = strtolower($cmd['statut']);
                            $is_grossiste_order = (isset($cmd['user_role']) && $cmd['user_role'] === 'grossiste');
                        ?>
                            <tr class="order-row">
                                <td class="ps-3">
                                    <input type="checkbox" class="form-check-input order-checkbox" name="order_ids[]" value="<?php echo $cmd['id']; ?>">
                                </td>
                                <td class="fw-bold order-id">#<?php echo $cmd['id']; ?></td>
                                <td class="text-muted small">
                                    <i class="bi bi-calendar3 me-1"></i><?php echo date('d/m/Y', strtotime($cmd['created_at'])); ?><br>
                                    <i class="bi bi-clock me-1"></i><?php echo date('H:i', strtotime($cmd['created_at'])); ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="fw-semibold text-dark order-client"><?php echo htmlspecialchars($cmd['nom_complet']); ?></span>
                                        <?php if ($is_grossiste_order): ?>
                                            <span class="badge bg-danger text-white px-2 py-1" style="font-size: 0.7rem;">Grossiste</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted order-phone"><i class="bi bi-telephone me-1"></i><?php echo htmlspecialchars($cmd['telephone']); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark order-wilaya"><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'N/A'); ?></div>
                                    <small class="text-muted">
                                        <?php if(($cmd['type_livraison'] ?? 'domicile') === 'stop_desk'): ?>
                                            <span class="badge bg-light text-dark border"><i class="bi bi-box-seam text-warning me-1"></i>Stop Desk</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark border"><i class="bi bi-house-door text-primary me-1"></i>Domicile</span>
                                        <?php endif; ?>
                                    </small>
                                </td>
                                <td class="fw-bold text-dark">
                                    <?php echo number_format($cmd['prix_total'], 0, ',', ' '); ?> DA
                                </td>
                                <td>
                                    <?php 
                                    if ($statut == 'en_attente') $s_class = 'bg-soft-warning';
                                    elseif ($statut == 'annulé' || $statut == 'annule') $s_class = 'bg-soft-danger';
                                    elseif ($statut == 'confirmé' || $statut == 'confirme') $s_class = 'bg-soft-primary';
                                    elseif ($statut == 'expedié' || $statut == 'expédié') $s_class = 'bg-soft-info';
                                    elseif ($statut == 'retour') $s_class = 'bg-soft-secondary';
                                    else $s_class = 'bg-soft-success';
                                    ?>
                                    <span class="badge-status <?php echo $s_class; ?>"><?php echo ucfirst($statut === 'annule' ? 'annulé' : $statut); ?></span>
                                    
                                    <!-- Transparence Confirmateur pour l'Admin et l'équipe -->
                                    <div class="small mt-1 text-muted">
                                        <?php if (!empty($cmd['confirmateur_nom'])): ?>
                                            Par : <a href="confirmateur_profile.php?id=<?php echo $cmd['confirmateur_id']; ?>" class="text-decoration-none fw-bold text-dark">
                                                <i class="bi bi-person-badge"></i> <?php echo htmlspecialchars($cmd['confirmateur_nom']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="fst-italic text-warning"><i class="bi bi-exclamation-circle"></i> Non assigné</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="d-flex justify-content-end gap-1">
                                        <?php if ($statut === 'confirmé' || $statut === 'confirme'): ?>
                                            <a href="print_ticket.php?id=<?php echo $cmd['id']; ?>" target="_blank" class="btn btn-sm btn-outline-dark rounded-3 px-2 fw-bold" title="Imprimer ce ticket">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        <?php endif; ?>
                                        
                                        <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-dark rounded-3 px-3 fw-bold">
                                            <i class="bi bi-sliders me-1"></i> Gérer
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($commandes)): ?>
                            <tr><td colspan="8" class="text-center py-5 text-muted">Aucune commande ne correspond à votre recherche.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('searchInput').addEventListener('keyup', function() {
    const query = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('.order-row');
    rows.forEach(row => {
        const id = row.querySelector('.order-id').textContent.toLowerCase();
        const client = row.querySelector('.order-client').textContent.toLowerCase();
        const phone = row.querySelector('.order-phone').textContent.toLowerCase();
        const wilaya = row.querySelector('.order-wilaya').textContent.toLowerCase();
        if (id.includes(query) || client.includes(query) || phone.includes(query) || wilaya.includes(query)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

const selectAllCheckbox = document.getElementById('selectAll');
if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.order-checkbox');
        checkboxes.forEach(cb => {
            if (cb.closest('tr').style.display !== 'none') {
                cb.checked = this.checked;
            }
        });
    });
}

const btnToggleSelection = document.getElementById('btnToggleSelection');
if (btnToggleSelection) {
    btnToggleSelection.addEventListener('click', function() {
        const checkboxes = document.querySelectorAll('.order-checkbox');
        let allVisibleChecked = true;
        checkboxes.forEach(cb => {
            if (cb.closest('tr').style.display !== 'none' && !cb.checked) {
                allVisibleChecked = false;
            }
        });

        const newState = !allVisibleChecked;
        checkboxes.forEach(cb => {
            if (cb.closest('tr').style.display !== 'none') {
                cb.checked = newState;
            }
        });
        if (selectAllCheckbox) {
            selectAllCheckbox.checked = newState;
        }
    });
}

document.getElementById('statusForm').addEventListener('submit', function(e) {
    this.querySelectorAll('input[name="order_ids[]"][type="hidden"]').forEach(el => el.remove());
    
    const checkedBoxes = document.querySelectorAll('.order-checkbox:checked');
    if (checkedBoxes.length === 0) {
        alert('Veuillez sélectionner au moins une commande.');
        e.preventDefault();
        return false;
    }
    
    checkedBoxes.forEach(cb => {
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'order_ids[]';
        hiddenInput.value = cb.value;
        this.appendChild(hiddenInput);
    });
});
</script>
</body>
</html>