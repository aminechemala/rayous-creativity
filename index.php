<?php
// 1. Connexion à la base de données
require_once 'config/db.php';

// Détection du rôle grossiste
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');

// 2. Inclusion de l'en-tête (menu)
include 'includes/header.php';

// Récupération des favoris de l'utilisateur connecté s'il y en a
$user_favorites = [];
if (isset($_SESSION['user_id'])) {
    $stmt_favs = $pdo->prepare("SELECT product_id FROM favorites WHERE user_id = ?");
    $stmt_favs->execute([$_SESSION['user_id']]);
    $user_favorites = $stmt_favs->fetchAll(PDO::FETCH_COLUMN);
}

// 3. Récupération de TOUTES les catégories (sans limite)
$categories_stmt = $pdo->query("SELECT * FROM categories ORDER BY nom ASC");
$categories = $categories_stmt->fetchAll();

// ==========================================
// GESTION DE LA RECHERCHE SUR LA MÊME PAGE (PRODUIT OU CATÉGORIE)
// ==========================================
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$is_search = !empty($search_query);

if ($is_search) {
    // Recherche étendue : Nom du produit, description OU nom de la catégorie
    $sql_search = "SELECT p.*, c.nom AS nom_categorie 
                   FROM products p 
                   LEFT JOIN categories c ON p.categorie_id = c.id 
                   WHERE p.nom LIKE ? OR p.description LIKE ? OR c.nom LIKE ? 
                   ORDER BY p.created_at DESC";
    $stmt_search = $pdo->prepare($sql_search);
    $stmt_search->execute([
        '%' . $search_query . '%', 
        '%' . $search_query . '%', 
        '%' . $search_query . '%'
    ]);
    $resultats_recherche = $stmt_search->fetchAll();
} else {
    // 4. Récupération des 8 derniers produits (Page d'accueil normale)
    $sql = "SELECT p.*, c.nom AS nom_categorie 
            FROM products p 
            LEFT JOIN categories c ON p.categorie_id = c.id 
            ORDER BY p.created_at DESC LIMIT 8";
    $stmt = $pdo->query($sql);
    $derniers_produits = $stmt->fetchAll();

    // 5. Récupération des 8 produits les plus vendus (Top Ventes)
    try {
        $sql_populaires = "SELECT p.*, c.nom AS nom_categorie, COALESCE(SUM(oi.quantity), 0) AS total_vendu 
                           FROM products p 
                           LEFT JOIN categories c ON p.categorie_id = c.id 
                           LEFT JOIN order_items oi ON p.id = oi.product_id 
                           GROUP BY p.id 
                           ORDER BY total_vendu DESC, p.created_at DESC 
                           LIMIT 8";
        $stmt_pop = $pdo->query($sql_populaires);
        $produits_populaires = $stmt_pop->fetchAll();
    } catch (PDOException $e) {
        $stmt_pop = $pdo->query("SELECT p.*, c.nom AS nom_categorie FROM products p LEFT JOIN categories c ON p.categorie_id = c.id ORDER BY p.id ASC LIMIT 8");
        $produits_populaires = $stmt_pop->fetchAll();
    }
}
?>

<!-- Styles personnalisés pour la boutique -->
<style>
    body {
        background-color: #f7f4ef !important; 
    }
    
    /* --- ANIMATIONS MODERNES AU DÉFILEMENT (INTERSECTION OBSERVER) --- */
    .scroll-animate {
        opacity: 0;
        transform: translateY(30px) scale(0.95);
        transition: opacity 0.6s cubic-bezier(0.16, 1, 0.3, 1), transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        will-change: opacity, transform;
    }
    .scroll-animate.is-visible {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    .btn-pink {
        background-color: #d63384;
        color: #ffffff !important;
        transition: all 0.3s ease;
    }
    .btn-pink:hover {
        background-color: #b8226b;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(214, 51, 132, 0.3);
        color: #ffffff !important;
    }
    .product-card {
        transition: all 0.3s ease;
        border: 1px solid #e2ded8 !important;
        background-color: #ffffff;
    }
    .product-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 12px 25px rgba(0,0,0,0.08) !important;
    }
    .product-img-container {
        height: 280px;
        overflow: hidden;
        position: relative;
        background-color: #f8f9fa;
    }
    .product-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: opacity 0.4s ease, transform 0.5s ease;
    }
    .product-img-hover {
        position: absolute;
        top: 0;
        left: 0;
        opacity: 0;
    }
    .product-card:hover .product-img {
        transform: scale(1.05);
    }
    .product-card:hover .product-img-hover {
        opacity: 1;
    }
    .badge-pink {
        background-color: #fde6f2;
        color: #d63384;
        font-weight: 600;
        padding: 6px 16px;
        border-radius: 20px;
    }
    .feature-icon {
        font-size: 1.8rem;
        color: #d63384;
        margin-bottom: 8px;
    }

    /* --- STYLE LIGNE HORIZONTALE GLISSABLE (TACTILE PUR SANS FLÈCHES) --- */
    .categories-section-wrapper {
        position: relative;
    }
    .categories-scroll-container {
        display: flex;
        overflow-x: auto;
        gap: 10px;
        padding-bottom: 8px;
        scroll-behavior: smooth;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        -ms-overflow-style: none;
    }
    .categories-scroll-container::-webkit-scrollbar {
        display: none;
    }
    .category-badge-pill {
        flex: 0 0 auto;
        background: #ffffff;
        border: 1px solid #e2ded8;
        color: #212529;
        transition: all 0.2s ease;
        text-decoration: none;
        white-space: nowrap;
    }
    .category-badge-pill:hover {
        background-color: #d63384;
        color: #ffffff !important;
        border-color: #d63384;
    }
    .category-badge-pill:hover i {
        color: #ffffff !important;
    }

    /* --- BARRE DE RECHERCHE MOBILE & DESKTOP --- */
    .search-box-container {
        background: #ffffff;
        border: 1px solid #e2ded8;
        transition: all 0.3s ease;
    }
    .search-box-container:focus-within {
        border-color: #d63384;
        box-shadow: 0 8px 25px rgba(214, 51, 132, 0.12) !important;
    }
    .search-input::placeholder {
        color: #adb5bd;
        font-size: 0.95rem;
    }

    @media (max-width: 576px) {
        .product-img-container {
            height: 210px;
        }
        .search-box-container {
            padding: 4px !important;
        }
    }
</style>

<!-- NOTIFICATION TOAST FLOTTANTE -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1100">
    <div id="toast-notification" class="toast align-items-center text-white bg-dark border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body fw-semibold" id="toast-message">
                Article ajouté au panier !
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<?php if (!$is_search): ?>
    <!-- SECTION HERO (Affichée uniquement s'il n'y a pas de recherche) -->
    <div class="row align-items-center my-4 my-md-5 py-2 scroll-animate">
        <div class="col-md-6">
            <span class="badge badge-pink mb-3">✨ Nouvelle Collection</span>
            <h1 class="display-4 fw-bold text-dark" style="letter-spacing: -1px; line-height: 1.2;">Soyez Unique,<br>Soyez Vous.</h1>
            <p class="lead text-muted my-4" style="font-size: 1.15rem;">
                Découvrez notre sélection exclusive de robes, caftans et ensembles conçus pour sublimer votre quotidien. 
                L'élégance et le confort livrés directement chez vous, partout en Algérie.
            </p>
            <div class="d-flex flex-wrap gap-3">
                <a href="shop.php" class="btn btn-lg btn-pink px-4 py-3 rounded-pill fw-bold shadow-sm">
                    Découvrir la collection <i class="bi bi-arrow-right ms-2"></i>
                </a>
            </div>
        </div>
        <div class="col-md-6 text-center mt-5 mt-md-0">
            <div class="rounded-4 d-flex align-items-center justify-content-center shadow-sm p-3" style="height: 420px; background-color: #fff5f9;">
                <img src="assets/images/hijab.png" 
                     alt="Collection RAYOUS" 
                     class="img-fluid h-100" 
                     style="object-fit: contain; filter: drop-shadow(0px 10px 15px rgba(0,0,0,0.05));"
                     onerror="this.onerror=null; this.src='https://via.placeholder.com/400x420?text=RAYOUS+Collection';">
            </div>
        </div>
    </div>

    <!-- SECTION REASSURANCE -->
    <div class="row g-4 my-4 text-center bg-white py-4 rounded-4 shadow-sm border mx-0 scroll-animate">
        <div class="col-md-4 border-end-md">
            <div class="feature-icon"><i class="bi bi-truck"></i></div>
            <h5 class="fw-bold mb-1">Livraison 58 Wilayas</h5>
            <p class="text-muted small mb-0">À domicile ou en point relais rapidement</p>
        </div>
        <div class="col-md-4 border-end-md">
            <div class="feature-icon"><i class="bi bi-cash-coin"></i></div>
            <h5 class="fw-bold mb-1">Paiement à la Livraison</h5>
            <p class="text-muted small mb-0">Payez en toute sécurité à la réception</p>
        </div>
        <div class="col-md-4">
            <div class="feature-icon"><i class="bi bi-heart-fill"></i></div>
            <h5 class="fw-bold mb-1">Qualité Garantie</h5>
            <p class="text-muted small mb-0">Des tissus sélectionnés avec le plus grand soin</p>
        </div>
    </div>
<?php endif; ?>

<!-- ========================================================= -->
<!-- BARRE DE RECHERCHE GLOBALE OPTIMISÉE (MOBILE & DESKTOP)    -->
<!-- ========================================================= -->
<div class="row my-4 scroll-animate">
    <div class="col-12">
        <form action="" method="GET" class="search-box-container rounded-pill p-2 shadow-sm d-flex align-items-center">
            <div class="ps-3 text-muted d-flex align-items-center">
                <i class="bi bi-search fs-5" style="color: #d63384;"></i>
            </div>
            <input type="text" 
                   name="search" 
                   class="form-control border-0 shadow-none bg-transparent px-3 py-2 search-input" 
                   placeholder="Rechercher un produit, un style, une référence..." 
                   value="<?php echo htmlspecialchars($search_query); ?>"
                   autocomplete="off"
                   required>
            
            <?php if ($is_search): ?>
                <a href="?" class="btn btn-white border-0 text-muted align-self-center mx-2" title="Effacer la recherche">
                    <i class="bi bi-x-circle-fill"></i>
                </a>
            <?php endif; ?>

            <button type="submit" class="btn btn-pink px-4 py-2 rounded-pill fw-bold text-nowrap shadow-sm">
                Rechercher
            </button>
        </form>
    </div>
</div>

<!-- SECTION CATEGORIES -->
<?php if (!empty($categories) && !$is_search): ?>
<div class="row mb-4 scroll-animate">
    <div class="col-12">
        <h4 class="fw-bold text-dark mb-3">Parcourir par Catégorie</h4>
        <div class="categories-section-wrapper">
            <div class="categories-scroll-container pt-1" id="categoriesScroll">
                <?php foreach ($categories as $cat): ?>
                    <a href="shop.php?category=<?php echo $cat['id']; ?>" class="category-badge-pill px-3 py-2 rounded-pill fw-semibold small shadow-sm">
                        <i class="bi bi-tag me-1 text-muted"></i><?php echo htmlspecialchars($cat['nom']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ========================================================= -->
<!-- AFFICHAGE CONDITIONNEL : RECHERCHE OU ACCUEIL NORMAL      -->
<!-- ========================================================= -->

<?php if ($is_search): ?>
    
    <!-- RESULTATS DE LA RECHERCHE -->
    <div class="row mb-4 align-items-center pt-2 scroll-animate">
        <div class="col-12">
            <h3 class="fw-bold text-dark mb-1">Résultats pour "<?php echo htmlspecialchars($search_query); ?>"</h3>
            <p class="text-muted small mb-0"><?php echo count($resultats_recherche); ?> modèle(s) trouvé(s)</p>
        </div>
    </div>

    <div class="row g-3 g-md-4 mb-5">
        <?php foreach($resultats_recherche as $index => $produit): ?>
            <?php 
                $images = [];
                $raw_images = $produit['image_url'] ?? '';
                if (!empty($raw_images)) {
                    $decoded_json = json_decode($raw_images, true);
                    if (is_array($decoded_json)) {
                        $images = array_filter($decoded_json);
                    } else {
                        $images = array_filter(array_map('trim', explode(',', $raw_images)));
                    }
                }
                $primary_image = !empty($images[0]) ? "assets/images/products/" . $images[0] : "assets/images/products/placeholder.jpg";
                if (!file_exists($primary_image) && !empty($images[0])) {
                    if (file_exists($images[0])) $primary_image = $images[0];
                }
                $secondary_image = !empty($images[1]) ? "assets/images/products/" . $images[1] : null;
                if ($secondary_image && !file_exists($secondary_image)) {
                    $secondary_image = file_exists($images[1]) ? $images[1] : null;
                }
                $in_cart = isset($_SESSION['cart'][$produit['id']]);
                $prix_effectif = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) ? (float)$produit['prix_grossiste'] : (float)$produit['prix'];
                $stagger_delay = min(($index % 4) * 0.08, 0.32);
            ?>
            <div class="col-6 col-md-3 scroll-animate" style="transition-delay: <?php echo $stagger_delay; ?>s;">
                <div class="card h-100 product-card rounded-3 overflow-hidden">
                    <div class="product-img-container">
                        <a href="product.php?id=<?php echo $produit['id']; ?>">
                            <img src="<?php echo htmlspecialchars($primary_image); ?>" class="product-img" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php if ($secondary_image): ?>
                                <img src="<?php echo htmlspecialchars($secondary_image); ?>" class="product-img product-img-hover" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php endif; ?>
                        </a>
                        <div class="position-absolute top-0 end-0 m-2 d-flex flex-column gap-2 z-3">
                            <?php if (isset($_SESSION['user_id'])): 
                                $is_fav = in_array($produit['id'], $user_favorites);
                            ?>
                                <form action="toggle_favorite.php" method="post" class="m-0">
                                    <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                    <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-favorite <?php echo $is_fav ? 'text-danger' : 'text-muted'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                        <i class="bi <?php echo $is_fav ? 'bi-heart-fill' : 'bi-heart'; ?>"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <form action="cart.php" method="post" class="m-0">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="cart_action" value="add">
                                <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-add-cart <?php echo $in_cart ? 'text-danger' : 'text-muted'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi <?php echo $in_cart ? 'bi-bag-fill' : 'bi-bag'; ?>"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-3 d-flex flex-column">
                        <?php if(!empty($produit['nom_categorie'])): ?>
                            <span class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;"><?php echo htmlspecialchars($produit['nom_categorie']); ?></span>
                        <?php endif; ?>
                        <h6 class="card-title fw-bold text-dark mb-2 text-truncate">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="text-decoration-none text-dark"><?php echo htmlspecialchars($produit['nom']); ?></a>
                        </h6>
                        <div class="mb-3">
                            <p class="card-text fw-bold fs-5 mb-0" style="color: #d63384;">
                                <?php echo number_format($prix_effectif, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                            </p>
                        </div>
                        <div class="mt-auto">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="btn btn-sm btn-outline-secondary w-100 rounded-pill py-1 fw-semibold" style="font-size: 0.8rem;">Voir les détails</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if(empty($resultats_recherche)): ?>
            <div class="col-12 text-center py-5 bg-white rounded-4 shadow-sm scroll-animate">
                <i class="bi bi-search display-4 text-muted mb-3 d-block"></i>
                <p class="text-muted fw-medium mb-0">Aucun produit ne correspond à votre recherche.</p>
                <a href="?" class="btn btn-outline-dark mt-3 rounded-pill px-4">Retour à l'accueil</a>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>

    <!-- SECTION NOUVEAUTÉS -->
    <div class="row mb-4 align-items-center pt-2 scroll-animate">
        <div class="col-12 d-flex justify-content-between align-items-center">
            <div>
                <h3 class="fw-bold text-dark mb-1">Nos Nouveautés</h3>
                <p class="text-muted small mb-0">Les derniers modèles ajoutés à la boutique</p>
            </div>
            <a href="shop.php" class="text-decoration-none fw-bold small" style="color: #d63384;">
                Tout voir <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- GRILLE PRODUITS -->
    <div class="row g-3 g-md-4 mb-5">
        <?php foreach($derniers_produits as $index => $produit): ?>
            <?php 
                $images = [];
                $raw_images = $produit['image_url'] ?? '';
                if (!empty($raw_images)) {
                    $decoded_json = json_decode($raw_images, true);
                    if (is_array($decoded_json)) {
                        $images = array_filter($decoded_json);
                    } else {
                        $images = array_filter(array_map('trim', explode(',', $raw_images)));
                    }
                }
                $primary_image = !empty($images[0]) ? "assets/images/products/" . $images[0] : "assets/images/products/placeholder.jpg";
                if (!file_exists($primary_image) && !empty($images[0])) {
                    if (file_exists($images[0])) {
                        $primary_image = $images[0];
                    }
                }
                $secondary_image = !empty($images[1]) ? "assets/images/products/" . $images[1] : null;
                if ($secondary_image && !file_exists($secondary_image)) {
                    $secondary_image = file_exists($images[1]) ? $images[1] : null;
                }
                $in_cart = isset($_SESSION['cart'][$produit['id']]);
                $prix_effectif = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) ? (float)$produit['prix_grossiste'] : (float)$produit['prix'];
                $stagger_delay = min(($index % 4) * 0.08, 0.32);
            ?>
            <div class="col-6 col-md-3 scroll-animate" style="transition-delay: <?php echo $stagger_delay; ?>s;">
                <div class="card h-100 product-card rounded-3 overflow-hidden">
                    <div class="product-img-container">
                        <a href="product.php?id=<?php echo $produit['id']; ?>">
                            <img src="<?php echo htmlspecialchars($primary_image); ?>" class="product-img" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php if ($secondary_image): ?>
                                <img src="<?php echo htmlspecialchars($secondary_image); ?>" class="product-img product-img-hover" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php endif; ?>
                        </a>
                        <span class="position-absolute top-0 start-0 m-2 badge bg-dark fw-normal rounded-2" style="font-size: 0.7rem; z-index: 2;">Nouveau</span>
                        <div class="position-absolute top-0 end-0 m-2 d-flex flex-column gap-2 z-3">
                            <?php if (isset($_SESSION['user_id'])): 
                                $is_fav = in_array($produit['id'], $user_favorites);
                            ?>
                                <form action="toggle_favorite.php" method="post" class="m-0">
                                    <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                    <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-favorite <?php echo $is_fav ? 'text-danger' : 'text-muted'; ?>" title="<?php echo $is_fav ? 'Retirer des favoris' : 'Ajouter aux favoris'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                        <i class="bi <?php echo $is_fav ? 'bi-heart-fill' : 'bi-heart'; ?>"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <form action="cart.php" method="post" class="m-0">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="cart_action" value="add">
                                <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-add-cart <?php echo $in_cart ? 'text-danger' : 'text-muted'; ?>" title="<?php echo $in_cart ? 'Dans le panier' : 'Ajouter au panier'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi <?php echo $in_cart ? 'bi-bag-fill' : 'bi-bag'; ?>"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-3 d-flex flex-column">
                        <?php if(!empty($produit['nom_categorie'])): ?>
                            <span class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;"><?php echo htmlspecialchars($produit['nom_categorie']); ?></span>
                        <?php endif; ?>
                        <h6 class="card-title fw-bold text-dark mb-2 text-truncate">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="text-decoration-none text-dark"><?php echo htmlspecialchars($produit['nom']); ?></a>
                        </h6>
                        <div class="mb-3">
                            <p class="card-text fw-bold fs-5 mb-0" style="color: #d63384;">
                                <?php echo number_format($prix_effectif, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                            </p>
                            <?php if ($is_grossiste): ?>
                                <span class="badge bg-primary text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-auto">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="btn btn-sm btn-outline-secondary w-100 rounded-pill py-1 fw-semibold" style="font-size: 0.8rem;">Voir les détails</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if(empty($derniers_produits)): ?>
            <div class="col-12 text-center py-5 bg-white rounded-4 shadow-sm scroll-animate">
                <i class="bi bi-bag-x display-4 text-muted mb-3 d-block"></i>
                <p class="text-muted fw-medium mb-0">Aucun produit n'est disponible pour le moment.</p>
            </div>
        <?php endif; ?>
    </div>


    <!-- ========================================== -->
    <!-- SECTION TOP VENTES -->
    <!-- ========================================== -->
    <div class="row mb-4 align-items-center pt-4 scroll-animate">
        <div class="col-12 d-flex justify-content-between align-items-center">
            <div>
                <h3 class="fw-bold text-dark mb-1">🔥 Nos Top Ventes</h3>
                <p class="text-muted small mb-0">Les articles les plus plébiscités par nos clientes</p>
            </div>
            <a href="shop.php?tri=top_ventes" class="text-decoration-none fw-bold small" style="color: #d63384;">
                Tout voir <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- GRILLE PRODUITS TOP VENTES -->
    <div class="row g-3 g-md-4 mb-5">
        <?php foreach($produits_populaires as $index => $produit): ?>
            <?php 
                $images = [];
                $raw_images = $produit['image_url'] ?? '';
                if (!empty($raw_images)) {
                    $decoded_json = json_decode($raw_images, true);
                    if (is_array($decoded_json)) {
                        $images = array_filter($decoded_json);
                    } else {
                        $images = array_filter(array_map('trim', explode(',', $raw_images)));
                    }
                }
                $primary_image = !empty($images[0]) ? "assets/images/products/" . $images[0] : "assets/images/products/placeholder.jpg";
                if (!file_exists($primary_image) && !empty($images[0])) {
                    if (file_exists($images[0])) $primary_image = $images[0];
                }
                $secondary_image = !empty($images[1]) ? "assets/images/products/" . $images[1] : null;
                if ($secondary_image && !file_exists($secondary_image)) {
                    $secondary_image = file_exists($images[1]) ? $images[1] : null;
                }
                $in_cart = isset($_SESSION['cart'][$produit['id']]);
                $prix_effectif = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) ? (float)$produit['prix_grossiste'] : (float)$produit['prix'];
                $stagger_delay_pop = min(($index % 4) * 0.08, 0.32);
            ?>
            <div class="col-6 col-md-3 scroll-animate" style="transition-delay: <?php echo $stagger_delay_pop; ?>s;">
                <div class="card h-100 product-card rounded-3 overflow-hidden">
                    <div class="product-img-container">
                        <a href="product.php?id=<?php echo $produit['id']; ?>">
                            <img src="<?php echo htmlspecialchars($primary_image); ?>" class="product-img" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php if ($secondary_image): ?>
                                <img src="<?php echo htmlspecialchars($secondary_image); ?>" class="product-img product-img-hover" alt="<?php echo htmlspecialchars($produit['nom']); ?>" loading="lazy">
                            <?php endif; ?>
                        </a>
                        <span class="position-absolute top-0 start-0 m-2 badge bg-danger fw-normal rounded-2" style="font-size: 0.7rem; z-index: 2;">🔥 Top Vente</span>
                        <div class="position-absolute top-0 end-0 m-2 d-flex flex-column gap-2 z-3">
                            <?php if (isset($_SESSION['user_id'])): 
                                $is_fav = in_array($produit['id'], $user_favorites);
                            ?>
                                <form action="toggle_favorite.php" method="post" class="m-0">
                                    <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                    <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-favorite <?php echo $is_fav ? 'text-danger' : 'text-muted'; ?>" title="<?php echo $is_fav ? 'Retirer des favoris' : 'Ajouter aux favoris'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                        <i class="bi <?php echo $is_fav ? 'bi-heart-fill' : 'bi-heart'; ?>"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <form action="cart.php" method="post" class="m-0">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="cart_action" value="add">
                                <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-add-cart <?php echo $in_cart ? 'text-danger' : 'text-muted'; ?>" title="<?php echo $in_cart ? 'Dans le panier' : 'Ajouter au panier'; ?>" style="width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi <?php echo $in_cart ? 'bi-bag-fill' : 'bi-bag'; ?>"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-3 d-flex flex-column">
                        <?php if(!empty($produit['nom_categorie'])): ?>
                            <span class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;"><?php echo htmlspecialchars($produit['nom_categorie']); ?></span>
                        <?php endif; ?>
                        <h6 class="card-title fw-bold text-dark mb-2 text-truncate">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="text-decoration-none text-dark"><?php echo htmlspecialchars($produit['nom']); ?></a>
                        </h6>
                        <div class="mb-3">
                            <p class="card-text fw-bold fs-5 mb-0" style="color: #d63384;">
                                <?php echo number_format($prix_effectif, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                            </p>
                            <?php if ($is_grossiste): ?>
                                <span class="badge bg-primary text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-auto">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="btn btn-sm btn-outline-secondary w-100 rounded-pill py-1 fw-semibold" style="font-size: 0.8rem;">Voir les détails</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if(empty($produits_populaires)): ?>
            <div class="col-12 text-center py-5 bg-white rounded-4 shadow-sm scroll-animate">
                <i class="bi bi-fire display-4 text-muted mb-3 d-block"></i>
                <p class="text-muted fw-medium mb-0">Aucun produit populaire pour le moment.</p>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>


<?php
include 'includes/footer.php';
?>