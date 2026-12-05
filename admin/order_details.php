<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: orders.php');
    exit;
}

$order_id = (int)$_GET['id'];
$current_user_id = $_SESSION['user_id'] ?? 0;
$message = "";
$message_type = "";

// Traitement de la mise à jour du statut avec attribution automatique si non assigné
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Token CSRF invalide.');
    }

    $nouveau_statut = htmlspecialchars($_POST['statut']);
    
    // Récupérer le confirmateur actuel de la commande
    $chk = $pdo->prepare("SELECT confirmateur_id FROM orders WHERE id = ?");
    $chk->execute([$order_id]);
    $current_cmd = $chk->fetch();
    
    // Si la commande n'a pas encore de confirmateur, l'administrateur connecté s'y assigne automatiquement
    $target_confirmateur_id = (!empty($current_cmd['confirmateur_id'])) ? $current_cmd['confirmateur_id'] : $current_user_id;

    $stmt = $pdo->prepare("UPDATE orders SET statut = ?, confirmateur_id = ? WHERE id = ?");
    if ($stmt->execute([$nouveau_statut, $target_confirmateur_id, $order_id])) {
        $message = "Le statut de la commande a été mis à jour avec succès.";
        $message_type = "success";
    } else {
        $message = "Une erreur est survenue lors de la mise à jour.";
        $message_type = "danger";
    }
}

// Fonction Helper pour les images dans l'admin
function getAdminImagePath($img) {
    if (empty($img)) return '../assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0) return $img;
    if (strpos($img, 'assets/') === 0) return '../' . $img;
    return '../assets/images/products/' . $img;
}

// 1. Récupération des informations de la commande, du client ET du confirmateur/admin assigné
$sql_order = "SELECT orders.*, users.nom_complet, users.telephone, users.adresse, 
              (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = users.wilaya_code LIMIT 1) AS wilaya_nom,
              conf.id AS confirmateur_id, conf.nom_complet AS confirmateur_nom
              FROM orders 
              JOIN users ON orders.user_id = users.id
              LEFT JOIN users conf ON orders.confirmateur_id = conf.id
              WHERE orders.id = ?";
$stmt = $pdo->prepare($sql_order);
$stmt->execute([$order_id]);
$commande = $stmt->fetch();

if (!$commande) {
    header('Location: orders.php');
    exit;
}

// 2. Récupération des produits (Compatible Panier ET Achat Direct)
$items = [];

// Tentative A : Récupérer depuis order_items (Commandes par Panier)
$sql_items = "SELECT oi.*, p.nom, p.image_url 
              FROM order_items oi 
              JOIN products p ON oi.product_id = p.id 
              WHERE oi.order_id = ?";
$stmt_items = $pdo->prepare($sql_items);
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Tentative B : Si vide, vérifier si c'est une commande directe stockée dans la table orders
if (empty($items)) {
    $check_col = $pdo->query("SHOW COLUMNS FROM orders LIKE 'product_id'")->fetch();
    if ($check_col) {
        $sql_direct = "SELECT o.product_id, o.quantite, o.taille_choisie, o.couleur_choisie, o.prix_unitaire, p.nom, p.image_url 
                       FROM orders o 
                       JOIN products p ON o.product_id = p.id 
                       WHERE o.id = ?";
        $stmt_direct = $pdo->prepare($sql_direct);
        $stmt_direct->execute([$order_id]);
        $direct_item = $stmt_direct->fetch(PDO::FETCH_ASSOC);
        
        if ($direct_item) {
            $items[] = [
                'product_id' => $direct_item['product_id'],
                'nom' => $direct_item['nom'],
                'image_url' => $direct_item['image_url'],
                'quantite' => $direct_item['quantite'] ?? 1,
                'prix_unitaire' => $direct_item['prix_unitaire'] ?? ($commande['prix_total'] - ($commande['frais_livraison'] ?? 0)),
                'taille_choisie' => $direct_item['taille_choisie'] ?? 'Standard',
                'couleur_choisie' => $direct_item['couleur_choisie'] ?? 'Standard'
            ];
        }
    }
}

// Calcul du sous-total des produits
$subtotal_products = 0;
foreach ($items as $item) {
    $subtotal_products += (float)($item['prix_unitaire'] ?? 0) * (int)($item['quantite'] ?? 1);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails Commande #<?php echo $commande['id']; ?> | Admin</title>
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
        .badge-status { padding: 6px 12px; border-radius: 20px; font-weight: 600; font-size: 0.85rem; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-primary { background-color: #e3f2fd; color: #1565c0; }
        .back-link { cursor: pointer; }
    </style>
</head>
<body>
<div class="d-flex">
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php" class="active"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Boutique</a>
        </div>
    </div>

    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1200px;">
        <div class="mb-4">
            <a onclick="goBack()" class="text-decoration-none text-dark fw-bold back-link">
                <i class="bi bi-arrow-left me-2"></i> Retour
            </a>
        </div>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
            <div>
                <h2 class="fw-bold m-0 text-dark">Commande #<?php echo $commande['id']; ?></h2>
                <p class="text-muted m-0">Passée le <?php echo date('d/m/Y à H:i', strtotime($commande['created_at'])); ?></p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php 
                $st = strtolower($commande['statut']);
                $class = ($st == 'en_attente') ? 'bg-soft-warning' : (($st == 'annulé' || $st == 'annule') ? 'bg-soft-danger' : (($st == 'confirme' || $st == 'confirmé') ? 'bg-soft-primary' : 'bg-soft-success'));
                ?>
                <span class="badge-status <?php echo $class; ?>"><?php echo ucfirst($commande['statut']); ?></span>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show rounded-3" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-3 fw-bold border-bottom">Articles commandés (<?php echo count($items); ?>)</div>
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Visuel</th>
                                    <th>Article & Options</th>
                                    <th>Prix unitaire</th>
                                    <th>Quantité</th>
                                    <th class="pe-4 text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): 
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
                                    $img_url = getAdminImagePath($first_img);
                                ?>
                                    <tr>
                                        <td class="ps-4">
                                            <img src="<?php echo htmlspecialchars($img_url); ?>" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px; border: 1px solid var(--card-border);">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($item['nom']); ?></div>
                                            <div class="text-muted small">
                                                <span>Taille : <strong><?php echo htmlspecialchars($item['taille_choisie'] ?? 'Standard'); ?></strong></span> | 
                                                <span>Couleur : <strong><?php echo htmlspecialchars($item['couleur_choisie'] ?? 'Standard'); ?></strong></span>
                                            </div>
                                        </td>
                                        <td><?php echo number_format($item['prix_unitaire'], 0, ',', ' '); ?> DA</td>
                                        <td>x<?php echo $item['quantite']; ?></td>
                                        <td class="pe-4 text-end fw-bold"><?php echo number_format($item['prix_unitaire'] * $item['quantite'], 0, ',', ' '); ?> DA</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white p-4 border-top">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Sous-total produits :</span>
                            <span class="fw-semibold"><?php echo number_format($subtotal_products, 0, ',', ' '); ?> DA</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">
                                Frais de livraison (<?php echo ($commande['type_livraison'] === 'stop_desk') ? 'Point Relais / Stop Desk' : 'À Domicile'; ?>) :
                            </span>
                            <span class="fw-semibold">+<?php echo number_format($commande['frais_livraison'], 0, ',', ' '); ?> DA</span>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-3 fw-bold fs-5 text-dark">
                            <span>Montant Total :</span>
                            <span style="color: #d63384;"><?php echo number_format($commande['prix_total'], 0, ',', ' '); ?> DA</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-3 fw-bold border-bottom">Gérer l'avancement</div>
                    <div class="card-body">
                        <form method="POST">
                            <?php csrfInput(); ?>
                            <div class="mb-3">
                                <label for="statut" class="form-label small fw-bold text-muted text-uppercase">Statut actuel</label>
                                <select name="statut" id="statut" class="form-select rounded-3">
                                    <option value="en_attente" <?php if($st == 'en_attente') echo 'selected'; ?>>En attente</option>
                                    <option value="confirmé" <?php if($st == 'confirmé' || $st == 'confirme') echo 'selected'; ?>>Confirmé</option>
                                    <option value="expédié" <?php if($st == 'expédié' || $st == 'expedie') echo 'selected'; ?>>Expédié</option>
                                    <option value="livré" <?php if($st == 'livré' || $st == 'livre') echo 'selected'; ?>>Livré</option>
                                    <option value="annulé" <?php if($st == 'annulé' || $st == 'annule') echo 'selected'; ?>>Annulé</option>
                                    <option value="retour" <?php if($st == 'retour') echo 'selected'; ?>>Retour</option>
                                </select>
                            </div>
                            <button type="submit" name="update_status" class="btn btn-dark w-100 rounded-3 fw-bold">Enregistrer les modifications</button>
                        </form>
                    </div>
                </div>

                <!-- Affichage du gestionnaire / confirmateur responsable -->
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-body py-3 d-flex align-items-center justify-content-between">
                        <span class="text-muted small fw-bold text-uppercase">Géré par :</span>
                        <?php if (!empty($commande['confirmateur_nom'])): ?>
                            <span class="fw-bold text-dark"><i class="bi bi-person-badge text-primary"></i> <?php echo htmlspecialchars($commande['confirmateur_nom']); ?></span>
                        <?php else: ?>
                            <span class="fst-italic text-warning small"><i class="bi bi-exclamation-circle"></i> Non assigné</span>
                        <?php endif; ?>
                    </div>
                </div>

                 <!-- Bouton d'impression de l'étiquette colis -->
                <a href="print_ticket.php?id=<?php echo $commande['id']; ?>" target="_blank" class="btn btn-dark w-100 rounded-3 fw-bold mb-4">
                    <i class="bi bi-printer"></i> Imprimer l'étiquette
                </a>

                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3 fw-bold border-bottom">Informations de livraison</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Destinataire</div>
                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($commande['nom_complet']); ?></div>
                        </div>
                        <div class="mb-3">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Téléphone</div>
                            <div class="text-dark"><i class="bi bi-telephone me-1 text-muted"></i> <a href="tel:<?php echo htmlspecialchars($commande['telephone']); ?>" class="text-decoration-none text-dark fw-semibold"><?php echo htmlspecialchars($commande['telephone']); ?></a></div>
                        </div>
                        <div class="mb-3">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Mode de livraison</div>
                            <div class="text-dark">
                                <span class="badge bg-light text-dark border px-2 py-1">
                                    <i class="bi <?php echo ($commande['type_livraison'] === 'stop_desk') ? 'bi-box-seam' : 'bi-house-door'; ?> me-1"></i>
                                    <?php echo ($commande['type_livraison'] === 'stop_desk') ? 'Point Relais (Stop Desk)' : 'À Domicile'; ?>
                                </span>
                            </div>
                        </div>
                        <div class="mb-0">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Adresse complète</div>
                            <div class="text-dark bg-light p-2 rounded border small">
                                <?php echo nl2br(htmlspecialchars($commande['adresse'])); ?><br>
                                <br><strong>Wilaya :</strong> <?php echo htmlspecialchars($commande['wilaya_nom'] ?? 'Non spécifiée'); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function goBack() {
        if (document.referrer && document.referrer !== window.location.href) {
            window.history.back();
        } else {
            window.location.href = 'orders.php';
        }
    }
</script>
</body>
</html>