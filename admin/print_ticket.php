<?php
session_start();
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// Récupération des IDs avec suppression automatique des doublons
$order_ids = [];
if (isset($_GET['id']) && intval($_GET['id']) > 0) {
    $order_ids[] = intval($_GET['id']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_ids'])) {
    $order_ids = array_unique(array_map('intval', $_POST['order_ids']));
}

if (empty($order_ids)) {
    die("<div style='text-align:center; margin-top:50px; font-family:sans-serif;'><h3>Aucune commande sélectionnée.</h3><a href='orders.php'>Retour aux commandes</a></div>");
}

$placeholders = implode(',', array_fill(0, count($order_ids), '?'));

// 1. Récupérer les informations des commandes, clients et wilayas
$stmt = $pdo->prepare("
    SELECT orders.*, users.nom_complet, users.telephone, users.email, users.adresse,
    (SELECT wilaya_name_ascii FROM algeria_cities WHERE wilaya_code = users.wilaya_code LIMIT 1) AS wilaya_nom
    FROM orders
    JOIN users ON orders.user_id = users.id
    WHERE orders.id IN ($placeholders)
    GROUP BY orders.id
");
$stmt->execute($order_ids);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($orders)) {
    die("Commandes non trouvées.");
}

// 2. Préparation des requêtes pour récupérer les détails des articles (Panier + Achat Direct)
$sql_items = "SELECT oi.*, p.nom, p.image_url 
              FROM order_items oi 
              JOIN products p ON oi.product_id = p.id 
              WHERE oi.order_id = ?";
$stmt_items = $pdo->prepare($sql_items);

$check_col = $pdo->query("SHOW COLUMNS FROM orders LIKE 'product_id'")->fetch();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Impression Étiquettes Colis</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 13px;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 10px;
        }
        .ticket-container {
            width: 100%;
            max-width: 400px;
            border: 2px solid #000;
            padding: 12px;
            margin: auto auto 40px auto;
            background: #fff;
            page-break-after: always;
            page-break-inside: avoid;
        }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .border-bottom { border-bottom: 1px dashed #000; padding-bottom: 6px; margin-bottom: 6px; }
        .flex-between { display: flex; justify-content: space-between; }
        table { width: 100%; border-collapse: collapse; margin-top: 5px; }
        th, td { padding: 4px; text-align: left; font-size: 11px; border-bottom: 1px solid #ddd; }
        .barcode { text-align: center; font-family: 'Courier New', Courier, monospace; font-size: 22px; letter-spacing: 4px; margin-top: 10px; font-weight: bold; }
        
        @media print {
            body { background: none; padding: 0; }
            .no-print { display: none !important; }
            .ticket-container { border: 2px solid #000 !important; margin: 0 auto 20px auto; }
        }
    </style>
</head>
<body onload="window.print();">

    <div class="no-print text-center" style="margin-bottom: 20px;">
        <button onclick="window.print();" style="padding: 10px 20px; font-weight: bold; cursor: pointer; background: #000; color: #fff; border: none; border-radius: 5px;">Imprimer à nouveau</button>
        <button onclick="window.close();" style="padding: 10px 20px; cursor: pointer; background: #ccc; border: none; border-radius: 5px; margin-left: 10px;">Fermer</button>
    </div>

    <?php foreach ($orders as $order): ?>
        <?php
            $order_id = $order['id'];
            $items = [];

            // Tentative A : Récupération depuis order_items
            $stmt_items->execute([$order_id]);
            $items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

            // Tentative B : Si vide, achat direct depuis orders
            if (empty($items) && $check_col) {
                $sql_direct = "SELECT o.product_id, o.quantite, o.taille_choisie, o.couleur_choisie, o.prix_unitaire, p.nom, p.image_url 
                               FROM orders o 
                               JOIN products p ON o.product_id = p.id 
                               WHERE o.id = ?";
                $stmt_direct = $pdo->prepare($sql_direct);
                $stmt_direct->execute([$order_id]);
                $direct_item = $stmt_direct->fetch(PDO::FETCH_ASSOC);
                
                if ($direct_item) {
                    $items[] = [
                        'nom' => $direct_item['nom'],
                        'quantite' => $direct_item['quantite'] ?? 1,
                        'prix_unitaire' => $direct_item['prix_unitaire'] ?? ($order['prix_total'] - ($order['frais_livraison'] ?? 0)),
                        'taille_choisie' => $direct_item['taille_choisie'] ?? 'Standard',
                        'couleur_choisie' => $direct_item['couleur_choisie'] ?? 'Standard'
                    ];
                }
            }
        ?>
        <div class="ticket-container">
            <!-- En-tête -->
            <div class="text-center border-bottom">
                <h2 style="margin: 0;">RAYOUS.</h2>
                <small>Bon de Livraison / Expédition</small>
            </div>

            <!-- Numéro de commande et Date -->
            <div class="border-bottom flex-between">
                <span><strong>Commande :</strong> #<?php echo $order['id']; ?></span>
                <span><strong>Date :</strong> <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></span>
            </div>

            <!-- Destinataire -->
            <div class="border-bottom">
                <h4 style="margin: 0 0 4px 0; text-decoration: underline; font-size: 12px;">DESTINATAIRE :</h4>
                <p style="margin: 2px 0;"><strong>Nom :</strong> <?php echo htmlspecialchars($order['nom_complet']); ?></p>
                <p style="margin: 2px 0;"><strong>Téléphone :</strong> <span style="font-size: 15px; font-weight: bold;"><?php echo htmlspecialchars($order['telephone']); ?></span></p>
                <p style="margin: 2px 0;"><strong>Wilaya :</strong> <?php echo htmlspecialchars($order['wilaya_nom'] ?? 'Non spécifiée'); ?></p>
                <p style="margin: 2px 0;"><strong>Adresse :</strong> <?php echo htmlspecialchars($order['adresse'] ?? 'Non renseignée'); ?></p>
                <p style="margin: 2px 0;"><strong>Mode :</strong> <?php echo (($order['type_livraison'] ?? '') === 'stop_desk') ? 'Point Relais (Stop Desk)' : 'À Domicile'; ?></p>
            </div>

            <!-- Articles détaillés (Nom, Quantité, Taille, Couleur, Prix) -->
            <div class="border-bottom">
                <h4 style="margin: 0 0 4px 0; font-size: 12px;">ARTICLES :</h4>
                <table>
                    <thead>
                        <tr>
                            <th>Produit & Options</th>
                            <th style="text-align: center;">Qté</th>
                            <th style="text-align: right;">P.U / Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): 
                            $prix = $item['prix_unitaire'] ?? 0;
                            $qte = $item['quantite'] ?? 1;
                            $total_ligne = $prix * $qte;
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($item['nom'] ?? 'Article'); ?></strong>
                                    <div style="font-size: 10px; color: #555;">
                                        Taille: <?php echo htmlspecialchars($item['taille_choisie'] ?? 'Standard'); ?> | 
                                        Couleur: <?php echo htmlspecialchars($item['couleur_choisie'] ?? 'Standard'); ?>
                                    </div>
                                </td>
                                <td style="text-align: center; vertical-align: top;">x<?php echo $qte; ?></td>
                                <td style="text-align: right; vertical-align: top;">
                                    <?php echo number_format($total_ligne, 0, ',', ' '); ?> DA
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Frais de livraison & Montant Total COD -->
            <div style="background: #f9f9f9; padding: 8px; margin-top: 8px; border: 1px solid #000;">
                <div class="flex-between" style="font-size: 12px; margin-bottom: 4px; border-bottom: 1px dashed #ccc; padding-bottom: 4px;">
                    <span>Frais de livraison :</span>
                    <span><strong><?php echo number_format($order['frais_livraison'] ?? 0, 0, ',', ' '); ?> DA</strong></span>
                </div>
                <div class="text-center">
                    <span style="font-size: 11px; display: block;">MONTANT TOTAL (COD) :</span>
                    <span style="font-size: 18px; font-weight: bold;"><?php echo number_format($order['prix_total'], 0, ',', ' '); ?> DA</span>
                </div>
            </div>

            <!-- Code-barres visuel -->
            <div class="barcode">
                *<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?>*
            </div>
        </div>
    <?php endforeach; ?>

</body>
</html>