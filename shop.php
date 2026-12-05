<?php
// 1. Connexion à la base de données (démarre aussi la session généralement via db.php)
require_once 'config/db.php';

// S'assurer que la session est active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Inclusion du menu
include 'includes/header.php';

// Fonction Helper pour formater le bon chemin d'accès d'une image
function getImagePath($img) {
    if (empty($img)) return 'assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0 || strpos($img, 'assets/') === 0) {
        return $img;
    }
    return 'assets/images/products/' . $img;
}

// Récupérer les favoris de l'utilisateur connecté (si connecté)
$user_favorites = [];
$is_grossiste = false;

if (isset($_SESSION['user_id'])) {
    // Récupération des favoris
    $stmt_favs = $pdo->prepare("SELECT product_id FROM favorites WHERE user_id = ?");
    $stmt_favs->execute([$_SESSION['user_id']]);
    $user_favorites = $stmt_favs->fetchAll(PDO::FETCH_COLUMN);

    // Vérification du rôle (Client vs Grossiste)
    $stmt_role = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt_role->execute([$_SESSION['user_id']]);
    $user_info = $stmt_role->fetch();
    if ($user_info && $user_info['role'] === 'grossiste') {
        $is_grossiste = true;
    }
}

// 3. Récupération de la catégorie, du terme de recherche et du mode tri (top ventes)
$categorie_selectionnee = 0;
if (isset($_GET['cat'])) {
    $categorie_selectionnee = (int)$_GET['cat'];
} elseif (isset($_GET['category'])) {
    $categorie_selectionnee = (int)$_GET['category'];
}

$search_query = isset($_GET['q']) ? trim($_GET['q']) : '';
$is_top_ventes = (isset($_GET['tri']) && $_GET['tri'] === 'top_ventes');

// 4. Récupération de TOUTES les catégories
try {
    $stmt_cats = $pdo->query("SELECT * FROM categories ORDER BY nom ASC");
    $categories = $stmt_cats->fetchAll();
} catch (PDOException $e) {
    die("Erreur : " . $e->getMessage());
}

// 5. Préparation de la requête dynamique des produits
$params = [];
$conditions = [];

if ($categorie_selectionnee > 0) {
    $conditions[] = "p.categorie_id = ?";
    $params[] = $categorie_selectionnee;
}

if (!empty($search_query)) {
    $conditions[] = "(p.nom LIKE ? OR p.description LIKE ?)";
    $params[] = '%' . $search_query . '%';
    $params[] = '%' . $search_query . '%';
}

$sql_produits = "SELECT p.*, c.nom AS nom_categorie";
if ($is_top_ventes) {
    $sql_produits .= ", COALESCE(SUM(oi.quantite), 0) AS total_vendu";
}
$sql_produits .= " FROM products p LEFT JOIN categories c ON p.categorie_id = c.id";
if ($is_top_ventes) {
    $sql_produits .= " LEFT JOIN order_items oi ON p.id = oi.product_id";
}

if (!empty($conditions)) {
    $sql_produits .= " WHERE " . implode(" AND ", $conditions);
}

if ($is_top_ventes) {
    $sql_produits .= " GROUP BY p.id HAVING total_vendu > 0 ORDER BY total_vendu DESC, p.created_at DESC";
} else {
    $sql_produits .= " ORDER BY p.id DESC";
}

$stmt_prod = $pdo->prepare($sql_produits);
$stmt_prod->execute($params);
$produits = $stmt_prod->fetchAll();
?>

<!-- Styles spécifiques à la boutique -->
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
    
    /* --- STYLE LIGNE HORIZONTALE GLISSABLE DES CATÉGORIES (SANS FLÈCHES) --- */
    .categories-section-wrapper {
        position: relative;
        margin-bottom: 2.5rem;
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
    .category-filter-btn {
        flex: 0 0 auto;
        background-color: #ffffff;
        color: #212b36;
        border: 1px solid #e2ded8;
        padding: 8px 20px;
        border-radius: 30px;
        font-weight: 500;
        text-decoration: none;
        display: inline-block;
        transition: all 0.2s ease;
        font-size: 0.95rem;
        white-space: nowrap;
    }
    /* Harmonisation visuelle : hover et état actif doivent correspondre au style PC (rose) */
    .category-filter-btn:hover {
        background-color: #d63384;
        color: #ffffff;
        border-color: #d63384;
    }
    .category-filter-btn.active {
        background-color: #d63384;
        color: #ffffff;
        border-color: #d63384;
    }

    /* Recherche : override minimal pour que le bouton utilise la couleur PC (#d63384)
       sans toucher au HTML (btn btn-dark). Positionné ici (inline CSS) pour gagner la cascade. */
    .search-bar-shop .btn,
    .search-bar-shop .btn.btn-dark {
        background-color: #d63384 !important;
        color: #ffffff !important;
        border: none !important;
        border-radius: 50px !important;
        padding: 0.4rem 1rem !important;
        font-weight: 600 !important;
        box-shadow: 0 5px 15px rgba(214,51,132,0.12) !important;
    }
    .search-bar-shop .btn:hover,
    .search-bar-shop .btn.btn-dark:hover {
        background-color: #b8226b !important;
        color: #ffffff !important;
        transform: translateY(-1px) !important;
    }
    
    .product-card {
        transition: all 0.3s ease;
        border: 1px solid #e2ded8 !important;
        background-color: #ffffff;
    }
    .product-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 12px 24px rgba(0,0,0,0.08) !important;
    }
    .product-img-wrapper {
        position: relative;
        height: 280px;
        overflow: hidden;
        background-color: #f8f9fa;
        border-top-left-radius: inherit;
        border-top-right-radius: inherit;
    }
    .product-img {
        height: 100%;
        width: 100%;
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
    .search-bar-shop {
        max-width: 500px;
        margin: 0 auto;
    }
    
    /* --- BOUTON TOGGLE FLOTTANT (BAS DE LA PAGE) --- */
    .floating-bottom-btn {
        position: fixed;
        right: 25px;
        bottom: 25px;
        z-index: 1020;
        border: none;
        padding: 12px 22px;
        border-radius: 50px;
        font-weight: bold;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: transform 0.3s ease, box-shadow 0.3s ease, background 0.3s ease;
    }
    
    /* État 1 (OFF) : Gris foncé / Noir */
    .floating-bottom-btn.floating-off {
        background: #212529;
        color: #ffffff;
                animation: gradientAnimation 5s ease infinite, pulseGlowBottom 2s infinite, floatMotion 3s ease-in-out infinite;

        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
    }
    .floating-bottom-btn.floating-off:hover {
        transform: scale(1.08);
        background: #000000;
        color: #ffffff;
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
    }

    /* État 2 (ON) : Dégradé lumineux, animation pulse / glow / flottement */
    .floating-bottom-btn.floating-on {
        background: linear-gradient(135deg, #ff4b2b, #ff416c, #d63384);
        background-size: 200% 200%;
        animation: gradientAnimation 5s ease infinite, pulseGlowBottom 2s infinite, floatMotion 3s ease-in-out infinite;
        color: #ffffff;
        box-shadow: 0 6px 20px rgba(214, 51, 132, 0.4);
    }
    .floating-bottom-btn.floating-on:hover {
        transform: scale(1.08);
        box-shadow: 0 10px 30px rgba(214, 51, 132, 0.6);
        color: #ffffff;
    }

    @keyframes gradientAnimation {
        0% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }
    @keyframes pulseGlowBottom {
        0% { box-shadow: 0 0 0 0 rgba(255, 75, 43, 0.6); }
        70% { box-shadow: 0 0 0 14px rgba(255, 75, 43, 0); }
        100% { box-shadow: 0 0 0 0 rgba(255, 75, 43, 0); }
    }
    @keyframes floatMotion {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-5px); }
    }

    /* Indicateur visuel pour l'État ON (Badge ON avec point vert animé) */
    .floating-on-indicator {
        position: absolute;
        top: -10px;
        left: 50%;
        transform: translateX(-50%);
        background-color: #198754;
        color: #ffffff;
        font-size: 0.65rem;
        padding: 3px 9px;
        border-radius: 50px;
        border: 1px solid #ffffff;
        box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        animation: badgeBounce 1.5s infinite ease-in-out;
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .green-dot {
        width: 6px;
        height: 6px;
        background-color: #ffffff;
        border-radius: 50%;
        display: inline-block;
        animation: pulseDot 1s infinite;
    }
    @keyframes pulseDot {
        0% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.4); opacity: 0.5; }
        100% { transform: scale(1); opacity: 1; }
    }

    /* Indicateur visuel pour l'État OFF (Badge OFF avec point gris) */
    .floating-off-indicator {
        position: absolute;
        top: -10px;
        left: 50%;
        transform: translateX(-50%);
        background-color: #495057;
        color: #ffffff;
        font-size: 0.65rem;
        padding: 3px 9px;
        border-radius: 50px;
        border: 1px solid #ffffff;
        box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .grey-dot {
        width: 6px;
        height: 6px;
        background-color: #adb5bd;
        border-radius: 50%;
        display: inline-block;
    }

    @keyframes badgeBounce {
        0%, 100% { transform: translateX(-50%) scale(1); }
        50% { transform: translateX(-50%) scale(1.15); }
    }

    /* Ajustement mobile */
    @media (max-width: 768px) {
        .floating-bottom-btn {
            right: 15px;
            bottom: 20px;
            padding: 8px 14px;
            font-size: 0.8rem;
        }
        .floating-on-indicator, .floating-off-indicator {
            font-size: 0.55rem;
            padding: 2px 6px;
            top: -8px;
        }
    }

    @media (max-width: 576px) {
        .product-img-wrapper {
            height: 210px;
        }
    }
</style>

<!-- BOUTON TOGGLE INTELLIGENT FIXÉ EN BAS DE LA PAGE -->
<?php if ($is_top_ventes): ?>
    <!-- ÉTAT 2 : ON (Actif) -->
    <a href="shop.php<?php echo $categorie_selectionnee > 0 ? '?cat='.$categorie_selectionnee : ''; ?>" class="floating-bottom-btn floating-on" title="Désactiver le filtre Top Ventes">
        <span class="floating-on-indicator"><span class="green-dot"></span> ON</span>
        <span class="fs-5">🔥</span>
        <span>Les plus Ventes </span>
    </a>
<?php else: ?>
    <!-- ÉTAT 1 : OFF (Inactif / Noir) -->
    <?php 
        $off_params = ['tri' => 'top_ventes'];
        if ($categorie_selectionnee > 0) $off_params['cat'] = $categorie_selectionnee;
        if (!empty($search_query)) $off_params['q'] = $search_query;
    ?>
    <a href="shop.php?<?php echo http_build_query($off_params); ?>" class="floating-bottom-btn floating-off" title="Activer le filtre Top Ventes">
        <span class="floating-off-indicator"><span class="grey-dot"></span> Push</span>
        <span class="fs-5">🔥</span>
        <span>Les plus Ventes</span>
    </a>
<?php endif; ?>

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

<div class="container py-5">
    
    <!-- En-tête de la page -->
    <div class="text-center mb-4 scroll-animate">
        <h1 class="fw-bold text-dark"><?php echo $is_top_ventes ? '🔥 Nos Top Ventes' : 'Notre Dressing'; ?></h1>
        <p class="text-muted">
            <?php echo $is_top_ventes ? 'Découvrez les articles les plus plébiscités par nos clientes' : 'Trouvez la tenue parfaite parmi nos créations exclusives'; ?>
        </p>

        <!-- BARRE DE RECHERCHE TEXTUELLE -->
        <form action="shop.php" method="GET" class="search-bar-shop mt-3 mb-4 scroll-animate">
            <?php if ($categorie_selectionnee > 0): ?>
                <input type="hidden" name="cat" value="<?php echo $categorie_selectionnee; ?>">
            <?php endif; ?>
            <?php if ($is_top_ventes): ?>
                <input type="hidden" name="tri" value="top_ventes">
            <?php endif; ?>
            
            <div class="input-group shadow-sm rounded-pill overflow-hidden bg-white border">
                <span class="input-group-text bg-white border-0 ps-3 text-muted"><i class="bi bi-search"></i></span>
                <input type="text" name="q" class="form-control border-0 shadow-none py-2" placeholder="Rechercher une robe, une couleur, un modèle..." value="<?php echo htmlspecialchars($search_query); ?>">
                
                <?php if(!empty($search_query)): ?>
                    <?php 
                        $reset_params = [];
                        if ($is_top_ventes) $reset_params['tri'] = 'top_ventes';
                        if ($categorie_selectionnee > 0) $reset_params['cat'] = $categorie_selectionnee;
                        $reset_url = "shop.php" . (!empty($reset_params) ? "?" . http_build_query($reset_params) : "");
                    ?>
                    <a href="<?php echo $reset_url; ?>" class="btn btn-white border-0 text-muted align-self-center"><i class="bi bi-x-circle-fill"></i></a>
                <?php endif; ?>
                
                <button class="btn btn-dark px-4 fw-semibold" type="submit">Rechercher</button>
            </div>
        </form>
    </div>

    <!-- BARRE DES CATÉGORIES GLISSABLE (TACTILE & SOURIS) -->
    <div class="categories-section-wrapper scroll-animate">
        <div class="categories-scroll-container py-2 px-1">
            <!-- Bouton "Tout voir" -->
            <?php 
                $params_tout_voir = [];
                if ($is_top_ventes) $params_tout_voir['tri'] = 'top_ventes';
                if (!empty($search_query)) $params_tout_voir['q'] = $search_query;
                $url_tout_voir = "shop.php" . (!empty($params_tout_voir) ? "?" . http_build_query($params_tout_voir) : "");
            ?>
            <a href="<?php echo $url_tout_voir; ?>" 
               class="category-filter-btn shadow-sm <?php echo ($categorie_selectionnee === 0) ? 'active' : ''; ?>">
                ✨ Tout voir
            </a>

            <!-- Boucle pour afficher chaque catégorie -->
            <?php foreach ($categories as $cat): ?>
                <?php 
                    $params_cat = ['cat' => $cat['id']];
                    if ($is_top_ventes) $params_cat['tri'] = 'top_ventes';
                    if (!empty($search_query)) $params_cat['q'] = $search_query;
                    $url_cat = "shop.php?" . http_build_query($params_cat);
                ?>
                <a href="<?php echo $url_cat; ?>" 
                   class="category-filter-btn shadow-sm <?php echo ($categorie_selectionnee === $cat['id']) ? 'active' : ''; ?>">
                    🛍️ <?php echo htmlspecialchars($cat['nom']); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- GRILLE DES PRODUITS -->
    <div class="row g-3 g-md-4">
        <?php foreach ($produits as $index => $produit): 
            // --- GESTION SIMPLE ET SÉCURISÉE DU MULTI-IMAGES ---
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

            $primary_image = isset($images[0]) ? getImagePath($images[0]) : 'assets/images/products/placeholder.jpg';
            $secondary_image = isset($images[1]) ? getImagePath($images[1]) : null;

            // Vérifier si ce produit est dans les favoris de l'utilisateur connecté
            $is_favorite = in_array($produit['id'], $user_favorites);

            // Vérifier si ce produit est déjà dans le panier
            $in_cart = isset($_SESSION['cart'][$produit['id']]);

            // Détermination du prix à afficher
            $prix_affiche = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) 
                ? (float)$produit['prix_grossiste'] 
                : (float)$produit['prix'];

            // Calcul du délai progressif (stagger) pour les cartes produits
            $stagger_delay = min(($index % 4) * 0.08, 0.32);
        ?>
            <div class="col-6 col-md-3 scroll-animate" style="transition-delay: <?php echo $stagger_delay; ?>s;">
                <div class="card h-100 product-card border-0 shadow-sm rounded-3 overflow-hidden position-relative">
                    
                    <!-- BOUTONS FLOTTANTS (FAVORI + PANIER) EMPILÉS EN HAUT À DROITE -->
                    <div class="position-absolute top-0 end-0 m-3 d-flex flex-column gap-2 z-3">
                        <!-- Bouton Favori (Cœur) -->
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <form action="toggle_favorite.php" method="post" class="m-0">
                                <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-favorite <?php echo $is_favorite ? 'text-danger' : 'text-muted'; ?>" 
                                        title="<?php echo $is_favorite ? 'Retirer des favoris' : 'Ajouter aux favoris'; ?>"
                                        style="width: 38px; height: 38px; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi <?php echo $is_favorite ? 'bi-heart-fill' : 'bi-heart'; ?> fs-5"></i>
                                </button>
                            </form>
                        <?php endif; ?>

                        <!-- Bouton Ajouter au Panier (Sac) -->
                        <form action="cart.php" method="post" class="m-0">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="cart_action" value="add">
                            <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                            <button type="submit" class="bg-white rounded-circle shadow-sm border-0 text-decoration-none btn-add-cart <?php echo $in_cart ? 'text-danger' : 'text-muted'; ?>" 
                                    title="<?php echo $in_cart ? 'Dans le panier' : 'Ajouter au panier'; ?>"
                                    style="width: 38px; height: 38px; display: flex; align-items: center; justify-content: center;">
                                <i class="bi <?php echo $in_cart ? 'bi-bag-fill' : 'bi-bag'; ?> fs-5"></i>
                            </button>
                        </form>
                    </div>

                    <!-- Images du produit -->
                    <a href="product.php?id=<?php echo $produit['id']; ?>" class="product-img-wrapper d-block">
                        <?php if ($is_top_ventes): ?>
                            <span class="position-absolute top-0 start-0 m-3 z-3 badge bg-danger text-white shadow-sm py-2 px-3 rounded-pill fw-bold" style="background: linear-gradient(135deg, #ff4b2b, #ff416c); font-size: 0.75rem;">
                                🔥 Top Vente
                            </span>
                        <?php endif; ?>

                        <img src="<?php echo htmlspecialchars($primary_image); ?>" 
                             class="product-img" 
                             alt="<?php echo htmlspecialchars($produit['nom']); ?>"
                             loading="lazy"
                             onerror="this.onerror=null; this.src='https://via.placeholder.com/300x400?text=Image+non+disponible';">

                        <?php if ($secondary_image): ?>
                            <img src="<?php echo htmlspecialchars($secondary_image); ?>" 
                                 class="product-img product-img-hover" 
                                 alt="<?php echo htmlspecialchars($produit['nom']); ?>"
                                 loading="lazy">
                        <?php endif; ?>
                    </a>
                    
                    <div class="card-body p-3 d-flex flex-column">
                        <?php if(!empty($produit['nom_categorie'])): ?>
                            <span class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                <?php echo htmlspecialchars($produit['nom_categorie']); ?>
                            </span>
                        <?php endif; ?>

                        <!-- Titre cliquable -->
                        <h6 class="card-title fw-bold text-dark mb-2 text-truncate">
                            <a href="product.php?id=<?php echo $produit['id']; ?>" class="text-dark text-decoration-none">
                                <?php echo htmlspecialchars($produit['nom']); ?>
                            </a>
                        </h6>
                        
                        <p class="card-text fw-bold fs-5 mb-3 mt-auto" style="color: #d63384;">
                            <?php echo number_format($prix_affiche, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                            <?php if ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0): ?>
                                <br><span class="badge bg-dark text-white fw-normal" style="font-size: 0.65rem;">Tarif Gros</span>
                            <?php endif; ?>
                        </p>
                        
                        <a href="product.php?id=<?php echo $produit['id']; ?>" class="btn btn-sm btn-outline-dark w-100 rounded-pill py-2 fw-semibold">
                            Voir le modèle
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Message si aucun produit -->
        <?php if (empty($produits)): ?>
            <div class="col-12 text-center py-5 bg-white rounded-4 shadow-sm my-4 scroll-animate">
                <div class="text-muted fs-1 mb-2">🌸</div>
                <h5 class="fw-bold text-dark">Aucun modèle trouvé</h5>
                <p class="text-muted">Aucun vêtement ne correspond à votre recherche pour le moment.</p>
                <a href="shop.php<?php echo $is_top_ventes ? '?tri=top_ventes' : ''; ?>" class="btn btn-dark rounded-pill px-4 mt-2">Réinitialiser les filtres</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php 
// 6. Inclusion du pied de page
include 'includes/footer.php'; 
?>