<?php
session_start();
require_once 'config/db.php';

// Vérifier si l'ID de la commande est fourni
$order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($order_id <= 0) {
    header('Location: shop.php');
    exit;
}

// Récupérer les détails de la commande et du client lié
$stmt_order = $pdo->prepare("
    SELECT o.*, u.nom_complet, u.telephone, u.email, u.adresse, u.wilaya_code, 
           COALESCE(ac.wilaya_name_ascii, 'Non spécifié') as wilaya_nom
    FROM orders o
    JOIN users u ON o.user_id = u.id
    LEFT JOIN algeria_cities ac ON u.wilaya_code = ac.wilaya_code
    WHERE o.id = ?
    LIMIT 1
");
$stmt_order->execute([$order_id]);
$order = $stmt_order->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Commande introuvable.");
}

// Récupérer les articles de la commande
$stmt_items = $pdo->prepare("
    SELECT oi.*, p.nom as product_name, p.image_url 
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Calcul du sous-total des produits
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += $item['prix_unitaire'] * $item['quantite'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bon d'achat #<?php echo $order_id; ?> - Rayous Creativity</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background-color: #fff; color: #333; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .invoice-box { max-width: 800px; margin: auto; padding: 30px; border: 1px solid #eee; box-shadow: 0 0 10px rgba(0, 0, 0, 0.15); border-radius: 10px; margin-top: 50px; margin-bottom: 50px; }
        .invoice-header { border-bottom: 2px solid #d63384; padding-bottom: 20px; margin-bottom: 20px; }
        .table th { background-color: #f8f9fa !important; }
        @media print {
            .no-print { display: none !important; }
            .invoice-box { border: none; box-shadow: none; margin-top: 0; padding: 0; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="invoice-box">
        <!-- En-tête de la facture -->
        <div class="row invoice-header align-items-center">
            <div class="col-6">
                <h2 class="fw-bold m-0" style="color: #d63384;">RAYOUS CREATIVITY</h2>
                <p class="text-muted small m-0">Vente de tenues et articles de qualité</p>
            </div>
            <div class="col-6 text-end">
                <h4 class="fw-bold text-dark m-0">BON D'ACHAT</h4>
                <p class="text-muted small m-0">N° de commande : <strong>#<?php echo $order_id; ?></strong></p>
                <p class="text-muted small m-0">Date : <?php echo date('d/m/Y à H:i', strtotime($order['date_creation'] ?? 'now')); ?></p>
            </div>
        </div>

        <!-- Informations Client & Livraison -->
        <div class="row mb-4">
            <div class="col-6">
                <h6 class="fw-bold text-secondary text-uppercase" style="font-size: 0.85rem;">Informations Client :</h6>
                <p class="mb-1"><strong>Nom :</strong> <?php echo htmlspecialchars($order['nom_complet']); ?></p>
                <p class="mb-1"><strong>Téléphone :</strong> <?php echo htmlspecialchars($order['telephone']); ?></p>
            </div>
            <div class="col-6 text-end">
                <h6 class="fw-bold text-secondary text-uppercase" style="font-size: 0.85rem;">Adresse de Livraison :</h6>
                <p class="mb-1"><?php echo htmlspecialchars($order['adresse']); ?></p>
                <p class="mb-1"><strong>Wilaya :</strong> <?php echo htmlspecialchars($order['wilaya_nom']); ?></p>
                <p class="mb-1"><strong>Mode :</strong> <?php echo ($order['type_livraison'] === 'stop_desk') ? 'Point Relais (Stop Desk)' : 'À Domicile'; ?></p>
            </div>
        </div>

        <!-- Tableau des produits -->
        <div class="table-responsive mb-4">
            <table class="table table-bordered align-middle text-center">
                <thead>
                    <tr>
                        <th class="text-start">Produit</th>
                        <th>Prix Unitaire</th>
                        <th>Quantité</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="text-start fw-semibold">
                                <?php echo htmlspecialchars($item['product_name']); ?>
                            </td>
                            <td><?php echo number_format($item['prix_unitaire'], 0, ',', ' '); ?> DA</td>
                            <td><?php echo $item['quantite']; ?></td>
                            <td class="fw-bold" style="color: #d63384;">
                                <?php echo number_format($item['prix_unitaire'] * $item['quantite'], 0, ',', ' '); ?> DA
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="text-end fw-bold">Sous-total produits :</td>
                        <td class="fw-bold"><?php echo number_format($subtotal, 0, ',', ' '); ?> DA</td>
                    </tr>
                    <tr>
                        <td colspan="3" class="text-end fw-bold">Frais de livraison :</td>
                        <td class="fw-bold"><?php echo number_format($order['frais_livraison'], 0, ',', ' '); ?> DA</td>
                    </tr>
                    <tr class="table-light">
                        <td colspan="3" class="text-end fw-bold fs-5">Total Général :</td>
                        <td class="fw-bold fs-4" style="color: #d63384;">
                            <?php echo number_format($order['prix_total'], 0, ',', ' '); ?> DA
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Boutons d'action (masqués lors de l'impression) -->
        <div class="text-center no-print mt-4">
            <button onclick="window.print();" class="btn text-white px-4 py-2 rounded-pill fw-bold shadow-sm" style="background-color: #d63384;">
                <i class="bi bi-printer me-2"></i> Imprimer / Enregistrer en PDF
            </button>
            <a href="shop.php" class="btn btn-outline-secondary px-4 py-2 rounded-pill fw-semibold ms-2">
                Retour à la boutique
            </a>
        </div>
    </div>
</div>

</body>
</html>