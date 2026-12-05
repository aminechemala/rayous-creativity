<?php
session_start();
require_once 'config/db.php';

// Redirection vers la connexion si non connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Détection du rôle grossiste
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');

// Récupérer les produits favoris de l'utilisateur connecté
try {
    $stmt = $pdo->prepare("SELECT p.*, c.nom AS nom_categorie 
                           FROM favorites f 
                           JOIN products p ON f.product_id = p.id 
                           LEFT JOIN categories c ON p.categorie_id = c.id 
                           WHERE f.user_id = ? 
                           ORDER BY f.id DESC");
    $stmt->execute([$user_id]);
    $produits = $stmt->fetchAll();
} catch (PDOException $e) {
    $produits = [];
}

include 'includes/header.php';
?>

<div class="container py-5">
    <div class="text-center mb-5">
        <h1 class="fw-bold text-dark">❤️ Mes Favoris</h1>
        <p class="text-muted">Retrouvez ici tous les articles que vous avez enregistrés</p>
    </div>

    <div class="row g-3 g-md-4">
        <?php if (!empty($produits)): ?>
            <?php foreach ($produits as $produit): 
                // Gestion multi-images identique à shop.php
                $images = [];
                $raw_images = $produit['image_url'] ?? '';
                if (!empty($raw_images)) {
                    $decoded_json = json_decode($raw_images, true);
                    if (is_array($decoded_json)) {
                        $images = array_values(array_filter($decoded_json));
                    } else {
                        $images = array_values(array_filter(array_map('trim', explode(',', $raw_images))));
                    }
                }

                $primary_image = isset($images[0]) ? (strpos($images[0], 'http') === 0 || strpos($images[0], 'assets/') === 0 ? $images[0] : 'assets/images/products/' . $images[0]) : 'assets/images/products/placeholder.jpg';
            
                // Choix du prix selon le rôle (Public ou Grossiste)
                $prix_effectif = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) 
                    ? (float)$produit['prix_grossiste'] 
                    : (float)$produit['prix'];
            ?>
                <div class="col-6 col-md-3">
                    <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden position-relative">
                        <!-- Bouton pour retirer des favoris (cœur plein) -->
                        <form action="toggle_favorite.php" method="post" class="position-absolute top-0 end-0 m-3 z-3">
                            <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                            <button type="submit" class="bg-white rounded-circle p-2 shadow-sm border-0 text-danger text-decoration-none z-3" title="Retirer des favoris">
                                <i class="bi bi-heart-fill fs-5"></i>
                            </button>
                        </form>

                        <a href="product.php?id=<?php echo $produit['id']; ?>" class="d-block" style="height: 280px; background-color: #f8f9fa;">
                            <img src="<?php echo htmlspecialchars($primary_image); ?>" class="w-100 h-100 object-fit-cover" alt="<?php echo htmlspecialchars($produit['nom']); ?>">
                        </a>
                        
                        <div class="card-body p-3 d-flex flex-column">
                            <h6 class="card-title fw-bold text-dark mb-2 text-truncate">
                                <a href="product.php?id=<?php echo $produit['id']; ?>" class="text-dark text-decoration-none">
                                    <?php echo htmlspecialchars($produit['nom']); ?>
                                </a>
                            </h6>
                            
                            <div class="mb-3 mt-auto">
                                <p class="card-text fw-bold fs-5 mb-0" style="color: #d63384;">
                                    <?php echo number_format($prix_effectif, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                                </p>
                                <?php if ($is_grossiste): ?>
                                    <span class="badge bg-primary text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                                <?php endif; ?>
                            </div>
                            
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="btn btn-sm btn-outline-dark w-100 rounded-pill py-2 fw-semibold">
                                Voir le modèle
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12 text-center py-5 bg-white rounded-4 shadow-sm my-4">
                <div class="text-muted fs-1 mb-2">💔</div>
                <h5 class="fw-bold text-dark">Votre liste de favoris est vide</h5>
                <p class="text-muted">Parcourez notre boutique et cliquez sur l'icône du cœur pour enregistrer vos coups de cœur !</p>
                <a href="shop.php" class="btn btn-dark rounded-pill px-4 mt-2">Découvrir le dressing</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>