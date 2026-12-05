<?php
session_start();
require_once 'config/db.php';

// Vérifier si le client est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: mes_commandes.php');
    exit;
}

$order_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];

// Détection du rôle grossiste
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');

// 1. Récupérer la commande en vérifiant qu'elle appartient bien au client connecté
$sql_order = "SELECT orders.*, users.nom_complet, users.telephone, users.adresse, 
              (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = users.wilaya_code LIMIT 1) AS wilaya_nom 
              FROM orders 
              JOIN users ON orders.user_id = users.id
              WHERE orders.id = ? AND orders.user_id = ?";
$stmt = $pdo->prepare($sql_order);
$stmt->execute([$order_id, $user_id]);
$commande = $stmt->fetch(PDO::FETCH_ASSOC);

// Si la commande n'existe pas ou n'appartient pas à ce client, redirection
if (!$commande) {
    header('Location: mes_commandes.php');
    exit;
}

// Fonction Helper pour les images côté client
function getClientImagePath($img) {
    if (empty($img)) return 'assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0) return $img;
    if (strpos($img, 'assets/') === 0) return $img;
    return 'assets/images/products/' . $img;
}

// 2. Récupération des produits (Compatible Panier ET Achat Direct)
$items = [];

$sql_items = "SELECT oi.*, p.nom, p.image_url 
              FROM order_items oi 
              JOIN products p ON oi.product_id = p.id 
              WHERE oi.order_id = ?";
$stmt_items = $pdo->prepare($sql_items);
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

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

$subtotal_products = 0;
foreach ($items as $item) {
    $subtotal_products += (float)($item['prix_unitaire'] ?? 0) * (int)($item['quantite'] ?? 1);
}

include 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="mb-4">
            <a href="mes_commandes.php" class="text-decoration-none text-dark fw-bold">
                <i class="bi bi-arrow-left me-2"></i> Retour à mes commandes
            </a>
        </div>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
            <div>
                <h2 class="fw-bold m-0 text-dark">Détails de la commande #<?php echo $commande['id']; ?></h2>
                <p class="text-muted m-0">Passée le <?php echo date('d/m/Y à H:i', strtotime($commande['created_at'])); ?></p>
            </div>
            <div>
                <?php 
                $st = strtolower($commande['statut']);
                $badge_class = 'bg-secondary';
                if ($st == 'en_attente') $badge_class = 'bg-warning text-dark';
                elseif ($st == 'confirmé' || $st == 'confirme') $badge_class = 'bg-primary';
                elseif ($st == 'expédié' || $st == 'expedie') $badge_class = 'bg-info text-dark';
                elseif ($st == 'livré' || $st == 'livre') $badge_class = 'bg-success';
                elseif ($st == 'annulé' || $st == 'annule') $badge_class = 'bg-danger';
                ?>
                <span class="badge <?php echo $badge_class; ?> px-3 py-2 fs-6 rounded-pill"><?php echo ucfirst($commande['statut']); ?></span>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 rounded-4 mb-4">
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
                                    $img_url = getClientImagePath($first_img);
                                ?>
                                    <tr>
                                        <td class="ps-4">
                                            <img src="<?php echo htmlspecialchars($img_url); ?>" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px; border: 1px solid #dfe3e8;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($item['nom']); ?></div>
                                            <div class="text-muted small">
                                                <span>Taille : <strong><?php echo htmlspecialchars($item['taille_choisie'] ?? 'Standard'); ?></strong></span> | 
                                                <span>Couleur : <strong><?php echo htmlspecialchars($item['couleur_choisie'] ?? 'Standard'); ?></strong></span>
                                                <?php if ($is_grossiste): ?>
                                                    <br><span class="badge bg-primary text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                                                <?php endif; ?>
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
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-white py-3 fw-bold border-bottom">Informations de livraison</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Destinataire</div>
                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($commande['nom_complet']); ?></div>
                        </div>
                        <div class="mb-3">
                            <div class="small text-muted text-uppercase fw-bold mb-1">Téléphone</div>
                            <div class="text-dark"><i class="bi bi-telephone me-1 text-muted"></i> <?php echo htmlspecialchars($commande['telephone']); ?></div>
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

<?php include 'includes/footer.php'; ?>