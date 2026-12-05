<?php
session_start();
require_once 'config/db.php';

// Vérifier si le client est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Détection du rôle grossiste
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');

// Récupérer toutes les commandes de ce client avec leurs articles associés
$stmt = $pdo->prepare("
    SELECT o.*, 
           GROUP_CONCAT(CONCAT(p.nom, ' (x', oi.quantite, ')') SEPARATOR ', ') as articles_resumes
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE o.user_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$user_id]);
$commandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<style>
    body { background-color: #f7f4ef !important; }
    .table-card { background: #fff; border-radius: 16px; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 10px 30px rgba(0,0,0,0.03); }
</style>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="d-flex align-items-center justify-content-between mb-4">
                <h2 class="fw-bold text-dark mb-0">
                    <i class="bi bi-box-seam me-2" style="color: #d63384;"></i> Mon Historique de Commandes
                </h2>
                <a href="shop.php" class="btn btn-outline-dark rounded-pill px-4 fw-semibold btn-sm">
                    <i class="bi bi-shop me-1"></i> Continuer mon shopping
                </a>
            </div>

            <?php if (empty($commandes)): ?>
                <div class="alert alert-info text-center py-5 rounded-4 shadow-sm bg-white border-0 mb-4">
                    <div class="display-4 text-muted mb-3"><i class="bi bi-cart-x"></i></div>
                    <h4 class="fw-bold text-dark">Aucune commande pour le moment</h4>
                    <p class="text-muted mb-4">Vous n'avez pas encore passé de commande sur notre site.</p>
                    <a href="shop.php" class="btn text-white rounded-pill px-5 py-2.5 fw-bold shadow-sm" style="background-color: #d63384;">
                        Découvrir la boutique
                    </a>
                </div>
            <?php else: ?>
                <div class="table-card overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light text-uppercase fs-7 text-secondary">
                                <tr>
                                    <th class="ps-4 py-3">N° Commande</th>
                                    <th class="py-3">Date</th>
                                    <th class="py-3">Articles</th>
                                    <th class="py-3">Montant Total</th>
                                    <th class="py-3">Livraison</th>
                                    <th class="py-3">Statut</th>
                                    <th class="text-end pe-4 py-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($commandes as $cmd): 
                                    $st = strtolower($cmd['statut']);
                                    $badge_class = 'bg-secondary';
                                    if ($st == 'en_attente') $badge_class = 'bg-warning text-dark';
                                    elseif ($st == 'confirmé' || $st == 'confirme') $badge_class = 'bg-primary';
                                    elseif ($st == 'expédié' || $st == 'expedie') $badge_class = 'bg-info text-dark';
                                    elseif ($st == 'livré' || $st == 'livre') $badge_class = 'bg-success';
                                    elseif ($st == 'annulé' || $st == 'annule') $badge_class = 'bg-danger';
                                ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-dark">#<?php echo $cmd['id']; ?></td>
                                        <td class="text-muted small"><?php echo date('d/m/Y à H:i', strtotime($cmd['created_at'])); ?></td>
                                        <td class="text-muted text-truncate" style="max-width: 220px;" title="<?php echo htmlspecialchars($cmd['articles_resumes']); ?>">
                                            <?php echo htmlspecialchars($cmd['articles_resumes']); ?>
                                        </td>
                                        <td class="fw-bold text-dark"><?php echo number_format($cmd['prix_total'], 0, ',', ' '); ?> DA</td>
                                        <td>
                                            <span class="badge bg-light text-dark border fw-normal">
                                                <?php echo ($cmd['type_livraison'] === 'stop_desk') ? '<i class="bi bi-box-seam me-1"></i>Stop Desk' : '<i class="bi bi-house-door me-1"></i>Domicile'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $badge_class; ?> px-3 py-1.5 rounded-pill fw-semibold">
                                                <?php echo ucfirst($cmd['statut']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-4">
                                            <!-- Remarque : Assurez-vous que le nom de votre page de détails est bien "commande_detail.php" ou "order_details.php" selon vos fichiers -->
                                            <a href="commande_detail.php?id=<?php echo $cmd['id']; ?>" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold shadow-sm">
                                                <i class="bi bi-eye me-1"></i> Détails
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php 
include 'includes/footer.php';
?>