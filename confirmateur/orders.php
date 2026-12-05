<?php
session_start();

// 1. Vérification des accès : Seul le Confirmateur ou l'Admin peut accéder à cette page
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

// --- SÉCURITÉ BASE DE DONNÉES : Ajout direct des colonnes de suivi si absentes ---
try {
    $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS confirmateur_id INT DEFAULT NULL");
    $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS cancelled_by_admin TINYINT(1) DEFAULT 0");
    $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS last_role VARCHAR(50) DEFAULT NULL");
} catch (Exception $e) {}

$message = "";
$message_type = "success";
$current_user_id = $_SESSION['user_id'] ?? 0;
$current_user_role = $_SESSION['user_role'];
$is_admin = ($current_user_role === 'admin');

// --- 2. TRAITEMENT DE LA MISE À JOUR DU STATUT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Token CSRF invalide.');
    }

    $order_id = intval($_POST['order_id']);
    $nouveau_statut = trim($_POST['statut']);
    
    // Harmonisation du statut annulé
    $nouveau_statut_lower = mb_strtolower($nouveau_statut, 'UTF-8');
    if (in_array($nouveau_statut_lower, ['annule', 'annulé'])) {
        $nouveau_statut = 'annule';
    }
    
    // Vérification de l'état actuel directement depuis la base
    $stmt_check = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt_check->execute([$order_id]);
    $current_order = $stmt_check->fetch();
    
    if ($current_order) {
        $old_status = mb_strtolower(trim($current_order['statut'] ?? ''), 'UTF-8');
        
        $is_shipped_or_delivered = in_array($nouveau_statut_lower, ['expedie', 'expédié', 'livre', 'livré']) || in_array($old_status, ['expedie', 'expédié', 'livre', 'livré']);
        $is_cancelled = in_array($old_status, ['annule', 'annulé']);

        // Verrouillage appliqué si expédié ou livré (ou annulé pour le non-admin)
        if (!$is_admin && ($is_shipped_or_delivered || $is_cancelled)) {
            $message = "Action non autorisée : Cette commande est verrouillée.";
            $message_type = "danger";
        } else {
            $new_cancelled_by_admin = 0;
            if ($nouveau_statut === 'annule' && $is_admin) {
                $new_cancelled_by_admin = 1;
            }

            // Si c'est l'admin qui modifie, on conserve le confirmateur_id d'origine pour ne pas perdre le lien
            $target_confirmateur_id = $is_admin ? ($current_order['confirmateur_id'] ?? $current_user_id) : $current_user_id;

            $stmt = $pdo->prepare("UPDATE orders SET statut = ?, confirmateur_id = ?, last_role = ?, cancelled_by_admin = ? WHERE id = ?");
            if ($stmt->execute([$nouveau_statut, $target_confirmateur_id, $current_user_role, $new_cancelled_by_admin, $order_id])) {
                $message = "Le statut de la commande #$order_id a été mis à jour avec succès.";
                $message_type = "success";
            } else {
                $message = "Erreur lors de la mise à jour du statut.";
                $message_type = "danger";
            }
        }
    }
}

// --- 3. GESTION DES FILTRES ET DE LA RECHERCHE ---
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Jointure avec 'users' et 'algeria_cities'
$sql = "SELECT orders.*, users.nom_complet, users.telephone, users.adresse, users.wilaya_code, users.role AS user_role,
        ac.wilaya_name_ascii AS wilaya_nom,
        conf.id AS confirmateur_id, conf.nom_complet AS confirmateur_nom
        FROM orders 
        JOIN users ON orders.user_id = users.id 
        LEFT JOIN algeria_cities ac ON users.wilaya_code = ac.wilaya_code
        LEFT JOIN users conf ON orders.confirmateur_id = conf.id
        WHERE 1=1";
$params = [];

if (!$is_admin) {
    // RÈGLE STRICTE : En attente = non assignées OU assignées à ce confirmateur.
    // Tous les autres statuts (confirmé, expédié, annulé, retour, livré) = UNIQUEMENT ses propres commandes.
    $sql .= " AND (
        (orders.statut = 'en_attente' AND (orders.confirmateur_id IS NULL OR orders.confirmateur_id = ?))
        OR 
        (orders.statut != 'en_attente' AND orders.confirmateur_id = ?)
    )";
    $params[] = $current_user_id;
    $params[] = $current_user_id;
}

if (!empty($status_filter)) {
    $status_lower = mb_strtolower($status_filter, 'UTF-8');
    if (in_array($status_lower, ['expedie', 'expédié'])) {
        $sql .= " AND orders.statut IN ('expedie', 'expédié')";
    } elseif (in_array($status_lower, ['livre', 'livré'])) {
        $sql .= " AND orders.statut IN ('livre', 'livré')";
    } elseif (in_array($status_lower, ['annule', 'annulé'])) {
        $sql .= " AND orders.statut IN ('annule', 'annulé')";
    } elseif ($status_lower === 'retour') {
        $sql .= " AND orders.statut = 'retour'";
    } else {
        $sql .= " AND orders.statut = ?";
        $params[] = $status_filter;
    }
}

if (!empty($search_query)) {
    $search_quoted = '%' . $search_query . '%';
    $search_id = is_numeric($search_query) ? (int)$search_query : 0;
    $sql .= " AND (orders.id = ? OR users.nom_complet LIKE ? OR users.telephone LIKE ? OR ac.wilaya_name_ascii LIKE ?)";
    $params[] = $search_id;
    $params[] = $search_quoted;
    $params[] = $search_quoted;
    $params[] = $search_quoted;
}

$sql .= " GROUP BY orders.id ORDER BY orders.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$commandes = $stmt->fetchAll();

// Comptages synchronisés avec la même logique de sécurité
$base_where = "WHERE 1=1";
$base_params = [];
if (!$is_admin) {
    $base_where .= " AND (
        (statut = 'en_attente' AND (confirmateur_id IS NULL OR confirmateur_id = ?))
        OR 
        (statut != 'en_attente' AND confirmateur_id = ?)
    )";
    $base_params = [$current_user_id, $current_user_id];
}

$getCount = function($status = null) use ($pdo, $base_where, $base_params) {
    $q = "SELECT COUNT(*) FROM orders " . $base_where;
    $p = $base_params;
    if ($status !== null) {
        $status_lower = mb_strtolower($status, 'UTF-8');
        if (in_array($status_lower, ['expedie', 'expédié'])) {
            $q .= " AND statut IN ('expedie', 'expédié')";
        } elseif (in_array($status_lower, ['livre', 'livré'])) {
            $q .= " AND statut IN ('livre', 'livré')";
        } elseif (in_array($status_lower, ['annule', 'annulé'])) {
            $q .= " AND statut IN ('annule', 'annulé')";
        } elseif ($status_lower === 'retour') {
            $q .= " AND statut = 'retour'";
        } else {
            $q .= " AND statut = ?";
            $p[] = $status;
        }
    }
    $stmt = $pdo->prepare($q);
    $stmt->execute($p);
    return $stmt->fetchColumn();
};

$count_tous = $getCount();
$count_attente = $getCount('en_attente');
$count_confirme = $getCount('confirmé');
$count_expedie = $getCount('expédié');
$count_livre = $getCount('livré');
$count_retour = $getCount('retour');
$count_annule = $getCount('annule');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Commandes - Confirmateur | RAYOUS-CREATIVITY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --card-border: #dfe3e8; --text-main: #212b36; --text-muted: #637381; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: #000; font-weight: 800; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: #f1f2f4; color: var(--text-main); }
        .sidebar .active { background-color: #f1f2f4; color: #000; font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        .badge-status { padding: 5px 10px; border-radius: 20px; font-weight: 500; font-size: 0.75rem; display: inline-block; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }
        .bg-soft-info { background-color: #e0f7fa; color: #00838f; }
        .bg-soft-secondary { background-color: #eceff1; color: #455a64; }
        .filter-btn { border-radius: 20px; font-size: 0.8rem; font-weight: 500; padding: 5px 12px; white-space: nowrap; }
        .filters-scroll { display: flex; overflow-x: auto; gap: 6px; padding-bottom: 4px; scrollbar-width: none; }
        .filters-scroll::-webkit-scrollbar { display: none; }
        
        @media (max-width: 767.98px) {
            .table-desktop-view { display: none; }
            .mobile-card-view { display: block; }
        }
        @media (min-width: 768px) {
            .table-desktop-view { display: block; }
            .mobile-card-view { display: none; }
            .mobile-header-bar { display: none; }
        }
    </style>
</head>
<body>

<!-- Navbar Mobile / Header -->
<div class="mobile-header-bar bg-white border-bottom p-3 d-flex justify-content-between align-items-center sticky-top">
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
            <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
            <a href="orders.php" class="active"><i class="bi bi-box-seam"></i> Commandes</a>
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
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php" class="active"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="products.php"><i class="bi bi-box"></i> Consulter Stocks</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <div class="col-12 col-md-10 p-3 p-md-5 mx-auto" style="max-width: 1400px;">
        <div class="d-flex justify-content-between align-items-center mb-4 d-none d-md-flex">
            <div>
                <h2 class="fw-bold m-0 text-dark">Mes Commandes</h2>
                <small class="text-muted">Gérez vos commandes confirmées, expédiées, en retour ou annulées</small>
            </div>
            <a href="index.php" class="btn btn-outline-dark btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i> Retour</a>
        </div>

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3" role="alert">
                <i class="bi bi-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Barre de Filtres et Recherche -->
        <div class="card p-3 mb-3">
            <form action="" method="GET" class="row g-2 align-items-center">
                <?php if(!empty($status_filter)): ?><input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>"><?php endif; ?>
                
                <div class="col-12 col-lg-8">
                    <div class="filters-scroll">
                        <a href="orders.php" class="btn filter-btn <?php echo empty($status_filter) ? 'btn-dark' : 'btn-outline-dark'; ?>">Toutes <span class="badge bg-secondary ms-1"><?php echo $count_tous; ?></span></a>
                        <a href="orders.php?status=en_attente" class="btn filter-btn <?php echo $status_filter == 'en_attente' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark'; ?>">En attente <span class="badge bg-warning text-dark ms-1"><?php echo $count_attente; ?></span></a>
                        <a href="orders.php?status=confirmé" class="btn filter-btn <?php echo $status_filter == 'confirmé' ? 'btn-primary' : 'btn-outline-primary'; ?>">Confirmées <span class="badge bg-primary ms-1"><?php echo $count_confirme; ?></span></a>
                        <a href="orders.php?status=expédié" class="btn filter-btn <?php echo in_array(mb_strtolower($status_filter, 'UTF-8'), ['expedie', 'expédié']) ? 'btn-info text-dark' : 'btn-outline-info text-dark'; ?>">Expédiées <span class="badge bg-info text-dark ms-1"><?php echo $count_expedie; ?></span></a>
                        <a href="orders.php?status=livré" class="btn filter-btn <?php echo in_array(mb_strtolower($status_filter, 'UTF-8'), ['livré', 'livre']) ? 'btn-success' : 'btn-outline-success'; ?>">Livrées <span class="badge bg-success ms-1"><?php echo $count_livre; ?></span></a>
                        <a href="orders.php?status=retour" class="btn filter-btn <?php echo mb_strtolower($status_filter, 'UTF-8') === 'retour' ? 'btn-secondary text-white' : 'btn-outline-secondary'; ?>">Retour <span class="badge bg-secondary ms-1"><?php echo $count_retour; ?></span></a>
                        <a href="orders.php?status=annule" class="btn filter-btn <?php echo in_array(mb_strtolower($status_filter, 'UTF-8'), ['annule', 'annulé']) ? 'btn-danger' : 'btn-outline-danger'; ?>">Annulées <span class="badge bg-danger ms-1"><?php echo $count_annule; ?></span></a>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="input-group input-group-sm">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search_query); ?>" class="form-control" placeholder="ID, Nom, Tél...">
                        <button type="submit" class="btn btn-dark px-3"><i class="bi bi-search"></i></button>
                        <?php if(!empty($search_query) || !empty($status_filter)): ?>
                            <a href="orders.php" class="btn btn-outline-secondary" title="Réinitialiser"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- VUE DESKTOP : TABLEAU CLASSIQUE -->
        <div class="card shadow-sm border-0 mb-5 table-desktop-view">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">N° Cmd</th>
                            <th>Date</th>
                            <th>Client & Tél</th>
                            <th>Wilaya / Adresse</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($commandes as $cmd): 
                            $is_grossiste_order = (isset($cmd['user_role']) && $cmd['user_role'] === 'grossiste');
                        ?>
                            <tr>
                                <td class="ps-4 fw-bold">#<?php echo $cmd['id']; ?></td>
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
                                    <div class="fw-semibold"><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'Non spécifié'); ?></div>
                                    <div class="small text-muted text-truncate" style="max-width: 170px;"><?php echo htmlspecialchars($cmd['adresse'] ?? ''); ?></div>
                                </td>
                                <td class="fw-bold"><?php echo number_format($cmd['prix_total'], 0, ',', ' '); ?> DA</td>
                                <td>
                                    <?php 
                                    $statut = mb_strtolower(trim($cmd['statut']), 'UTF-8');
                                    $s_class = match($statut) {
                                        'en_attente' => 'bg-soft-warning',
                                        'annule', 'annulé' => 'bg-soft-danger',
                                        'confirmé', 'confirme' => 'bg-soft-primary',
                                        'expédié', 'expedie' => 'bg-soft-info',
                                        'retour' => 'bg-soft-secondary',
                                        default => 'bg-soft-success'
                                    };
                                    ?>
                                    <span class="badge-status <?php echo $s_class; ?>"><?php echo ucfirst($statut === 'annule' ? 'annulé' : $statut); ?></span>
                                    
                                    <?php if (!empty($cmd['confirmateur_nom'])): ?>
                                        <div class="small mt-1 text-muted">
                                            Par : <span class="fw-bold text-dark"><i class="bi bi-person-badge"></i> <?php echo htmlspecialchars($cmd['confirmateur_nom']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-4 text-end">
                                    <div class="d-flex justify-content-end gap-2 align-items-center">
                                        <?php 
                                        $is_shipped_or_delivered = in_array($statut, ['expedie', 'expédié', 'livre', 'livré']);
                                        $is_cancelled = in_array($statut, ['annule', 'annulé']);
                                        $is_locked = $is_shipped_or_delivered || $is_cancelled;

                                        if (!$is_locked): 
                                        ?>
                                            <form action="" method="POST" class="d-inline-flex">
                                                <?php csrfInput(); ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="order_id" value="<?php echo $cmd['id']; ?>">
                                                <select name="statut" class="form-select form-select-sm" style="width: 130px;" onchange="this.form.submit()">
                                                    <option value="en_attente" <?php if($statut=='en_attente') echo 'selected'; ?>>En attente</option>
                                                    <option value="confirmé" <?php if(in_array($statut, ['confirmé', 'confirme'])) echo 'selected'; ?>>Confirmé</option>
                                                    <option value="retour" <?php if($statut=='retour') echo 'selected'; ?>>Retour</option>
                                                    <option value="annule" <?php if(in_array($statut, ['annule', 'annulé'])) echo 'selected'; ?>>Annulé</option>
                                                    <?php if ($is_admin): ?>
                                                        <option value="expédié" <?php if(in_array($statut, ['expedie', 'expédié'])) echo 'selected'; ?>>Expédié</option>
                                                        <option value="livré" <?php if(in_array($statut, ['livre', 'livré'])) echo 'selected'; ?>>Livré</option>
                                                    <?php endif; ?>
                                                </select>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">Verrouillé</span>
                                        <?php endif; ?>

                                        <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3"><i class="bi bi-eye"></i></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($commandes)): ?>
                            <tr><td colspan="7" class="text-center py-5 text-muted">Aucune commande trouvée.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- VUE MOBILE : LISTE DE CARTES OPTIMISÉES -->
        <div class="mobile-card-view mb-5">
            <div class="d-flex flex-column gap-3">
                <?php foreach ($commandes as $cmd): 
                    $is_grossiste_order = (isset($cmd['user_role']) && $cmd['user_role'] === 'grossiste');
                    $statut = mb_strtolower(trim($cmd['statut']), 'UTF-8');
                    $s_class = match($statut) {
                        'en_attente' => 'bg-soft-warning',
                        'annule', 'annulé' => 'bg-soft-danger',
                        'confirmé', 'confirme' => 'bg-soft-primary',
                        'expédié', 'expedie' => 'bg-soft-info',
                        'retour' => 'bg-soft-secondary',
                        default => 'bg-soft-success'
                    };
                    $is_shipped_or_delivered = in_array($statut, ['expedie', 'expédié', 'livre', 'livré']);
                    $is_cancelled = in_array($statut, ['annule', 'annulé']);
                    $is_locked = $is_shipped_or_delivered || $is_cancelled;
                ?>
                    <div class="card p-3 border shadow-sm rounded-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <span class="fw-bold text-dark fs-6">#<?php echo $cmd['id']; ?></span>
                                <span class="text-muted small ms-1"><?php echo date('d/m/Y H:i', strtotime($cmd['created_at'])); ?></span>
                            </div>
                            <span class="badge-status <?php echo $s_class; ?>"><?php echo ucfirst($statut === 'annule' ? 'annulé' : $statut); ?></span>
                        </div>

                        <div class="mb-2">
                            <div class="d-flex align-items-center gap-1">
                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($cmd['nom_complet'] ?? 'Invité'); ?></span>
                                <?php if ($is_grossiste_order): ?>
                                    <span class="badge bg-danger text-white px-2 py-0" style="font-size: 0.65rem;">Grossiste</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?php echo htmlspecialchars($cmd['wilaya_nom'] ?? 'Non spécifié'); ?> - <?php echo htmlspecialchars($cmd['adresse'] ?? ''); ?></div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-1">
                            <div>
                                <a href="tel:<?php echo htmlspecialchars($cmd['telephone']); ?>" class="btn btn-sm btn-light text-primary border rounded-3 py-1 px-2 fw-semibold me-1">
                                    <i class="bi bi-telephone-fill"></i> <?php echo htmlspecialchars($cmd['telephone'] ?? 'N/A'); ?>
                                </a>
                                <span class="fw-bold text-dark fs-6"><?php echo number_format($cmd['prix_total'], 0, ',', ' '); ?> DA</span>
                            </div>
                        </div>

                        <?php if (!empty($cmd['confirmateur_nom'])): ?>
                            <div class="small text-muted mt-2">
                                Confirmateur : <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cmd['confirmateur_nom']); ?></span>
                            </div>
                        <?php endif; ?>

                        <!-- Actions Mobile -->
                        <div class="d-flex gap-2 mt-3 pt-2 border-top">
                            <?php if (!$is_locked): ?>
                                <form action="" method="POST" class="flex-grow-1">
                                    <?php csrfInput(); ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="order_id" value="<?php echo $cmd['id']; ?>">
                                    <select name="statut" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                                        <option value="en_attente" <?php if($statut=='en_attente') echo 'selected'; ?>>En attente</option>
                                        <option value="confirmé" <?php if(in_array($statut, ['confirmé', 'confirme'])) echo 'selected'; ?>>Confirmé</option>
                                        <option value="retour" <?php if($statut=='retour') echo 'selected'; ?>>Retour</option>
                                        <option value="annule" <?php if(in_array($statut, ['annule', 'annulé'])) echo 'selected'; ?>>Annulé</option>
                                        <?php if ($is_admin): ?>
                                            <option value="expédié" <?php if(in_array($statut, ['expedie', 'expédié'])) echo 'selected'; ?>>Expédié</option>
                                            <option value="livré" <?php if(in_array($statut, ['livre', 'livré'])) echo 'selected'; ?>>Livré</option>
                                        <?php endif; ?>
                                    </select>
                                </form>
                            <?php else: ?>
                                <span class="text-muted small fst-italic flex-grow-1 py-1">Commande verrouillée</span>
                            <?php endif; ?>

                            <a href="order_details.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-3 px-3">
                                <i class="bi bi-eye"></i> Détails
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($commandes)): ?>
                    <div class="text-center py-5 bg-white rounded-3 text-muted">Aucune commande trouvée.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>