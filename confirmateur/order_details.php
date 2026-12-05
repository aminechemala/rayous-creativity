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

// Récupération de l'ID de la commande
$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($order_id <= 0) {
    header('Location: orders.php');
    exit;
}

// --- 2. TRAITEMENT DE LA MISE À JOUR DU STATUT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Token CSRF invalide.');
    }

    $nouveau_statut = trim($_POST['statut']);
    
    // Harmonisation : si le statut choisi correspond à annulé (avec ou sans accent), on enregistre 'annule'
    $nouveau_statut_lower = mb_strtolower($nouveau_statut, 'UTF-8');
    if (in_array($nouveau_statut_lower, ['annule', 'annulé'])) {
        $nouveau_statut = 'annule';
    }
    
    // Récupérer d'abord l'état actuel de la commande pour les vérifications
    $chk_stmt = $pdo->prepare("SELECT statut, confirmateur_id FROM orders WHERE id = ?");
    $chk_stmt->execute([$order_id]);
    $current_order_data = $chk_stmt->fetch();
    
    $old_status = mb_strtolower(trim($current_order_data['statut'] ?? ''), 'UTF-8');
    
    $is_shipped_or_delivered = in_array($nouveau_statut_lower, ['expedie', 'expédié', 'livre', 'livré']) || in_array($old_status, ['expedie', 'expédié', 'livre', 'livré']);
    $is_cancelled = in_array($old_status, ['annule', 'annulé']);
    
    // Sécurité : Interdire si verrouillé (expédié, livré ou annulé) pour le non-admin
    if (!$is_admin && ($is_shipped_or_delivered || $is_cancelled)) {
        $message = "Action non autorisée : Cette commande est verrouillée.";
        $message_type = "danger";
    } else {
        $new_cancelled_by_admin = 0;
        if ($nouveau_statut === 'annule' && $is_admin) {
            $new_cancelled_by_admin = 1;
        }

        // Si la commande n'a pas encore de confirmateur assigné, on y attribue l'utilisateur connecté (confirmateur ou admin)
        $target_confirmateur_id = !empty($current_order_data['confirmateur_id']) ? $current_order_data['confirmateur_id'] : $current_user_id;

        $stmt_update = $pdo->prepare("UPDATE orders SET statut = ?, confirmateur_id = ?, last_role = ?, cancelled_by_admin = ? WHERE id = ?");
        if ($stmt_update->execute([$nouveau_statut, $target_confirmateur_id, $current_user_role, $new_cancelled_by_admin, $order_id])) {
            $message = "Le statut de la commande #$order_id a été mis à jour avec succès.";
            $message_type = "success";
        } else {
            $message = "Erreur lors de la mise à jour du statut.";
            $message_type = "danger";
        }
    }
}

// --- 3. RÉCUPÉRATION DES INFORMATIONS DE LA COMMANDE ET DU CONFIRMATEUR ---
$stmt = $pdo->prepare("
    SELECT orders.*, users.nom_complet, users.email, users.telephone, users.adresse, users.wilaya_code,
    ac.wilaya_name_ascii AS wilaya_nom,
    conf.id AS confirmateur_id_user, conf.nom_complet AS confirmateur_nom
    FROM orders 
    LEFT JOIN users ON orders.user_id = users.id 
    LEFT JOIN algeria_cities ac ON users.wilaya_code = ac.wilaya_code
    LEFT JOIN users conf ON orders.confirmateur_id = conf.id
    WHERE orders.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    header('Location: orders.php');
    exit;
}

// --- FONCTION CORRIGÉE POUR LES CHEMINS D'IMAGES ---
function getConfirmateurImagePath($img) {
    $img = trim($img);
    if (empty($img)) return '../assets/images/products/placeholder.jpg';
    
    if (strpos($img, 'http://') === 0 || strpos($img, 'https://') === 0) return $img;
    
    $img = trim($img, '"\'\/ ');

    if (strpos($img, 'assets/') === 0) return '../' . $img;
    if (strpos($img, 'uploads/') === 0) return '../' . $img;
    if (strpos($img, 'admin/') === 0) return '../' . $img;

    return '../assets/images/products/' . $img;
}

// --- 4. RÉCUPÉRATION DES PRODUITS DE LA COMMANDE ---
$stmt_items = $pdo->prepare("
    SELECT oi.*, p.nom, p.image_url 
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails Commande #<?php echo $order['id']; ?> - Confirmateur | RAYOUS-CREATIVITY</title>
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
        .product-img { width: 50px; height: 50px; object-fit: cover; border-radius: 8px; border: 1px solid var(--card-border); }
        .badge-status { padding: 5px 12px; border-radius: 20px; font-weight: 500; font-size: 0.85rem; display: inline-block; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }
        .bg-soft-info { background-color: #e0f7fa; color: #00838f; }
        .table > :not(caption) > * > * { padding: 0.85rem 1rem; border-bottom-color: var(--card-border); }
        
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
                <h2 class="fw-bold m-0 text-dark">Détails de la commande #<?php echo $order['id']; ?></h2>
                <small class="text-muted">Enregistrée le <?php echo date('d/m/Y à H:i', strtotime($order['created_at'])); ?></small>
            </div>
            <a href="orders.php" class="btn btn-outline-dark btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i> Retour à la liste</a>
        </div>

        <!-- Bouton retour mobile simplifié -->
        <div class="mb-3 d-md-none">
            <a href="orders.php" class="btn btn-outline-dark btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i> Retour aux commandes</a>
        </div>

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-3" role="alert">
                <i class="bi bi-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3 g-md-4">
            <!-- Articles -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white border-bottom p-3 p-md-4">
                        <h5 class="fw-bold m-0"><i class="bi bi-basket me-2"></i>Articles commandés</h5>
                    </div>
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3 ps-md-4" style="width: 60px;">Img</th>
                                    <th>Produit</th>
                                    <th>P.U</th>
                                    <th>Qté</th>
                                    <th class="pe-3 pe-md-4 text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <?php 
                                        $raw_imgs = $item['image_url'] ?? '';
                                        $first_img = '';
                                        if (!empty($raw_imgs)) {
                                            $decoded = json_decode($raw_imgs, true);
                                            if (is_array($decoded) && !empty($decoded)) {
                                                $first_img = $decoded[0];
                                            } else {
                                                $first_img = trim(explode(',', $raw_imgs)[0]);
                                            }
                                        }
                                        $img_src = getConfirmateurImagePath($first_img);
                                        $prix_unitaire = floatval($item['prix_unitaire']);
                                        $quantite = intval($item['quantite']);
                                    ?>
                                    <tr>
                                        <td class="ps-3 ps-md-4">
                                            <img src="<?php echo htmlspecialchars($img_src); ?>" alt="produit" class="product-img" onerror="this.src='../assets/images/products/placeholder.jpg';">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($item['nom'] ?? 'Produit supprimé'); ?></div>
                                            <?php if (!empty($item['taille_choisie']) || !empty($item['couleur_choisie'])): ?>
                                                <div class="small text-muted mt-1">
                                                    <?php if (!empty($item['taille_choisie'])): ?><span class="badge bg-light text-dark border me-1">T: <?php echo htmlspecialchars($item['taille_choisie']); ?></span><?php endif; ?>
                                                    <?php if (!empty($item['couleur_choisie'])): ?><span class="badge bg-light text-dark border">C: <?php echo htmlspecialchars($item['couleur_choisie']); ?></span><?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted small"><?php echo number_format($prix_unitaire, 0, ',', ' '); ?> DA</td>
                                        <td class="fw-bold"><?php echo $quantite; ?></td>
                                        <td class="pe-3 pe-md-4 text-end fw-bold"><?php echo number_format($prix_unitaire * $quantite, 0, ',', ' '); ?> DA</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white p-3 p-md-4 border-top">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted fw-semibold">Montant Total :</span>
                            <h4 class="fw-bold text-dark m-0"><?php echo number_format($order['prix_total'], 0, ',', ' '); ?> DA</h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Colonne Droite -->
            <div class="col-lg-4 d-flex flex-column gap-3 gap-md-4">
                <!-- Statut -->
                <div class="card shadow-sm border-0 p-3 p-md-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-sliders me-2"></i>Statut de la commande</h5>
                    
                    <div class="mb-3">
                        <span class="text-muted small d-block mb-1">Statut actuel :</span>
                        <?php 
                        $statut = mb_strtolower(trim($order['statut']), 'UTF-8');
                        $s_class = match($statut) {
                            'en_attente' => 'bg-soft-warning',
                            'annule', 'annulé' => 'bg-soft-danger',
                            'confirmé' => 'bg-soft-primary',
                            'expédié', 'expedie' => 'bg-soft-info',
                            default => 'bg-soft-success'
                        };
                        ?>
                        <span class="badge-status <?php echo $s_class; ?>"><?php echo ucfirst($statut === 'annule' ? 'annulé' : $statut); ?></span>
                    </div>

                    <?php 
                    $is_shipped_or_delivered = in_array($statut, ['expedie', 'expédié', 'livre', 'livré']);
                    $is_cancelled = in_array($statut, ['annule', 'annulé']);
                    $is_locked = $is_shipped_or_delivered || $is_cancelled;

                    if (!$is_locked): 
                    ?>
                        <form action="" method="POST">
                            <?php csrfInput(); ?>
                            <input type="hidden" name="action" value="update_status">
                            <label for="statut" class="form-label small fw-semibold text-muted">Changer le statut :</label>
                            <div class="input-group mb-2">
                                <select name="statut" id="statut" class="form-select">
                                    <option value="en_attente" <?php if($statut=='en_attente') echo 'selected'; ?>>En attente</option>
                                    <option value="confirmé" <?php if($statut=='confirmé') echo 'selected'; ?>>Confirmé</option>
                                    <option value="annule" <?php if(in_array($statut, ['annule', 'annulé'])) echo 'selected'; ?>>Annulé</option>
                                    <?php if ($is_admin): ?>
                                        <option value="expédié" <?php if(in_array($statut, ['expedie', 'expédié'])) echo 'selected'; ?>>Expédié</option>
                                        <option value="livré" <?php if(in_array($statut, ['livre', 'livré'])) echo 'selected'; ?>>Livré</option>
                                    <?php endif; ?>
                                </select>
                                <button type="submit" class="btn btn-dark">Mettre à jour</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-light border text-muted small mt-2 mb-0">
                            <i class="bi bi-info-circle me-1"></i> 
                            <?php if ($is_shipped_or_delivered): ?>
                                Cette commande a été prise en charge par la logistique. Seul l'administrateur peut modifier ce statut.
                            <?php else: ?>
                                Cette commande a été annulée. Elle ne peut plus être modifiée.
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Affichage du gestionnaire / confirmateur responsable -->
                <div class="card shadow-sm border-0 p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small fw-bold text-uppercase">Géré par :</span>
                        <?php if (!empty($order['confirmateur_nom'])): ?>
                            <span class="fw-bold text-dark"><i class="bi bi-person-badge text-primary me-1"></i> <?php echo htmlspecialchars($order['confirmateur_nom']); ?></span>
                        <?php else: ?>
                            <span class="fst-italic text-warning small"><i class="bi bi-exclamation-circle"></i> Non assigné</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Infos Client -->
                <div class="card shadow-sm border-0 p-3 p-md-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-person me-2"></i>Informations Client</h5>
                    <div class="mb-2"><span class="text-muted small d-block">Nom complet :</span><span class="fw-semibold text-dark"><?php echo htmlspecialchars($order['nom_complet'] ?? 'Invité'); ?></span></div>
                    <div class="mb-2">
                        <span class="text-muted small d-block">Téléphone :</span>
                        <a href="tel:<?php echo htmlspecialchars($order['telephone']); ?>" class="fw-semibold text-primary text-decoration-none">
                            <i class="bi bi-telephone-fill me-1"></i><?php echo htmlspecialchars($order['telephone'] ?? 'N/A'); ?>
                        </a>
                    </div>
                    <div class="mb-2"><span class="text-muted small d-block">Wilaya :</span><span class="fw-semibold text-dark"><?php echo htmlspecialchars($order['wilaya_nom'] ?? 'Non spécifié'); ?></span></div>
                    <div><span class="text-muted small d-block">Adresse complète :</span><span class="fw-semibold text-dark"><?php echo htmlspecialchars($order['adresse'] ?? 'Non renseignée'); ?></span></div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>