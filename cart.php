<?php
// 1. Connexion à la base de données
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Détection du rôle grossiste
$is_grossiste = false;
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste') {
    $is_grossiste = true;
} elseif (isset($_SESSION['user_id'])) {
    $stmt_r = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt_r->execute([$_SESSION['user_id']]);
    $u_inf = $stmt_r->fetch();
    if ($u_inf && $u_inf['role'] === 'grossiste') {
        $is_grossiste = true;
        $_SESSION['user_role'] = 'grossiste';
    }
}

$action = $_POST['cart_action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';
$id_produit = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
$qty = isset($_POST['qty']) ? (int)$_POST['qty'] : (isset($_GET['qty']) ? (int)$_GET['qty'] : null);
$min_qty_allowed = $is_grossiste ? 5 : 1;
require_once 'includes/cart_helpers.php';

$is_ajax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

// === 1. TRAITEMENT AJAX GLOBAL (Ajout, Update, Remove, Clear) ===
if ($is_ajax) {
    header('Content-Type: application/json');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['status' => 'error', 'message' => 'Méthode non autorisée.']);
        exit;
    }

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        echo json_encode(['status' => 'error', 'message' => 'Erreur de validation CSRF. Veuillez réessayer.']);
        exit;
    }

    if ($action == 'add' && $id_produit > 0) {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id_produit]);
        $produit = $stmt->fetch();

        if ($produit) {
            $prix_a_utiliser = ($is_grossiste && !empty($produit['prix_grossiste']) && $produit['prix_grossiste'] > 0) 
                ? $produit['prix_grossiste'] 
                : $produit['prix'];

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
            $primary_image = isset($images[0]) ? $images[0] : '';
            $qty_to_add = $is_grossiste ? 5 : 1;

            if (isset($_SESSION['cart'][$id_produit])) {
                $_SESSION['cart'][$id_produit]['quantite'] += $qty_to_add;
            } else {
                $_SESSION['cart'][$id_produit] = [
                    'nom' => $produit['nom'],
                    'prix' => $prix_a_utiliser,
                    'image' => $primary_image,
                    'quantite' => $qty_to_add
                ];
            }
        }
    } elseif ($action == 'update' && $id_produit > 0 && $qty !== null) {
        if ($qty >= $min_qty_allowed) {
            if (isset($_SESSION['cart'][$id_produit])) {
                $_SESSION['cart'][$id_produit]['quantite'] = $qty;
            }
        } else {
            if ($is_grossiste) {
                echo json_encode(['status' => 'error', 'message' => 'Pour les clients grossistes, la quantité minimum est de 5 unités par produit.']);
                exit;
            } else {
                unset($_SESSION['cart'][$id_produit]);
            }
        }
    } elseif ($action == 'remove' && $id_produit > 0) {
        if (isset($_SESSION['cart'][$id_produit])) {
            unset($_SESSION['cart'][$id_produit]);
        }
    } elseif ($action == 'clear') {
        $_SESSION['cart'] = [];
    }

    // Calculs globaux : Nombre total de produits (somme des quantités), nombre d'articles distincts et montant total
    $total_panier = 0;
    $cart_count = getCartQuantity();
    $cart_items = function_exists('getCartItemCount') ? getCartItemCount() : count($_SESSION['cart']);
    foreach ($_SESSION['cart'] as $item) {
        $total_panier += $item['prix'] * $item['quantite'];
    }

    $item_total = 0;
    $item_qty = 0;
    if (isset($_SESSION['cart'][$id_produit])) {
        $item_total = $_SESSION['cart'][$id_produit]['prix'] * $_SESSION['cart'][$id_produit]['quantite'];
        $item_qty = $_SESSION['cart'][$id_produit]['quantite'];
    }

    echo json_encode([
        'status' => 'success',
        // 'cart_count' kept for backward compatibility (total quantity)
        'cart_count' => $cart_count,
        // 'cart_items' is the number of distinct products in the cart (badge target)
        'cart_items' => $cart_items,
        'total_panier' => number_format($total_panier, 0, ',', ' '),
        'is_empty' => empty($_SESSION['cart']),
        'item_id' => $id_produit,
        'item_total' => number_format($item_total, 0, ',', ' '),
        'item_qty' => $item_qty,
        'message' => $action == 'add' ? ($is_grossiste ? '✨ Lot de 5 articles grossiste ajouté avec succès !' : '✨ Article ajouté à votre panier avec succès !') : ''
    ]);
    exit;
}

// === 2. TRAITEMENTS CLASSIQUES (Fallback si JS désactivé) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $_SESSION['cart_error'] = "Erreur de validation CSRF. Veuillez réessayer.";
        header('Location: cart.php');
        exit;
    }

    if ($action == 'update' && $id_produit > 0 && $qty !== null) {
        if ($qty >= $min_qty_allowed) {
            if (isset($_SESSION['cart'][$id_produit])) {
                $_SESSION['cart'][$id_produit]['quantite'] = $qty;
            }
        } else {
            if ($is_grossiste) {
                $_SESSION['cart_error'] = "Pour les clients grossistes, la quantité minimum est de 5 unités par produit.";
            } else {
                unset($_SESSION['cart'][$id_produit]);
            }
        }
        header('Location: cart.php');
        exit;
    }

    if ($action == 'remove' && $id_produit > 0) {
        if (isset($_SESSION['cart'][$id_produit])) {
            unset($_SESSION['cart'][$id_produit]);
        }
        header('Location: cart.php');
        exit;
    }

    if ($action == 'clear') {
        $_SESSION['cart'] = [];
        header('Location: cart.php');
        exit;
    }
}

// ===================================================================================

// 3. Inclusion de l'en-tête (Affichage HTML)
include 'includes/header.php';

// Fonction Helper pour formater le bon chemin d'accès d'une image
function getImagePath($img) {
    if (empty($img)) return 'assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0 || strpos($img, 'assets/') === 0) {
        return $img;
    }
    return 'assets/images/products/' . $img;
}

// Affichage d'une erreur éventuelle de quantité grossiste
if (isset($_SESSION['cart_error'])) {
    echo '<div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> ' . htmlspecialchars($_SESSION['cart_error']) . '
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>';
    unset($_SESSION['cart_error']);
}

// Récupération directe de toutes les images de la BD pour les produits du panier
$cart_images_db = [];
if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt_imgs = $pdo->prepare("SELECT id, image_url FROM products WHERE id IN ($placeholders)");
    $stmt_imgs->execute($ids);
    while ($row = $stmt_imgs->fetch()) {
        $raw_images = $row['image_url'] ?? '';
        $images = [];
        if (!empty($raw_images)) {
            $decoded_json = json_decode($raw_images, true);
            if (is_array($decoded_json)) {
                $images = array_values(array_filter($decoded_json));
            } else {
                $images = array_values(array_filter(array_map('trim', explode(',', $raw_images))));
            }
        }
        $cart_images_db[$row['id']] = $images;
    }
}
?>

<div class="row mb-4 mt-3">
    <div class="col-12">
        <h2 class="fw-bold text-dark">🛒 Votre Panier</h2>
        <p class="text-muted">
            <?php echo $is_grossiste ? 'Mode Grossiste actif : Quantité minimum de 5 unités par produit.' : 'Vérifiez vos articles avant de valider votre commande'; ?>
        </p>
    </div>
</div>

<div class="row mb-5">
    <div class="col-12" id="cart-container">
        <?php if (empty($_SESSION['cart'])): ?>
            <div class="text-center p-5 bg-white rounded-4 shadow-sm border">
                <div class="display-4 text-muted mb-3">🛍️</div>
                <h4 class="fw-bold text-dark mb-2">Votre panier est vide</h4>
                <p class="text-muted mb-4">Découvrez nos nouveautés et trouvez la tenue parfaite !</p>
                <a href="shop.php" class="btn btn-lg text-white px-5 rounded-pill shadow-sm" style="background-color: #d63384;">
                    Retourner à la boutique
                </a>
            </div>
        <?php else: ?>

            <?php 
            $total_panier = 0;
            foreach ($_SESSION['cart'] as $article) {
                $total_panier += $article['prix'] * $article['quantite'];
            }
            ?>

            <!-- ================= VUE MOBILE (Cartes empilées tactiles) ================= -->
            <div class="d-md-none" id="mobile-cart-list">
                <?php foreach ($_SESSION['cart'] as $id => $article): 
                    $total_article = $article['prix'] * $article['quantite'];
                    $product_images = $cart_images_db[$id] ?? (!empty($article['image']) ? [$article['image']] : []);
                    $primary_img = $product_images[0] ?? '';
                    $img_path = getImagePath($primary_img);
                ?>
                    <div class="card border-0 shadow-sm rounded-4 mb-3 p-3 bg-white cart-item-row" data-id="<?php echo $id; ?>">
                        <div class="d-flex align-items-center mb-3">
                            <img src="<?php echo htmlspecialchars($img_path); ?>" alt="" class="rounded-3 me-3 flex-shrink-0" style="width: 75px; height: 95px; object-fit: cover; cursor: pointer;" data-bs-toggle="modal" data-bs-target="#imageModal_<?php echo $id; ?>" onerror="this.src='assets/images/products/placeholder.jpg';">
                            
                            <div class="flex-grow-1">
                                <a href="#" data-bs-toggle="modal" data-bs-target="#imageModal_<?php echo $id; ?>" class="text-dark text-decoration-none fw-bold fs-6 d-block mb-1">
                                    <?php echo htmlspecialchars($article['nom']); ?> <i class="bi bi-eye text-muted small ms-1"></i>
                                </a>
                                <div class="text-secondary small">
                                    Prix unitaire : <span class="fw-semibold"><?php echo number_format($article['prix'], 0, ',', ' '); ?> DA</span>
                                    <?php if ($is_grossiste): ?>
                                        <br><span class="badge bg-dark text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ms-2">
                                <form action="cart.php" method="post" class="d-inline">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-circle p-2 btn-remove" data-id="<?php echo $id; ?>" title="Supprimer">
                                        <i class="bi bi-trash fs-5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center border-top pt-3">
                            <div>
                                <span class="text-muted small d-block mb-1">Quantité :</span>
                                <div class="input-group input-group-sm">
                                    <button type="button" class="btn btn-outline-secondary px-3 py-1 fw-bold fs-6 btn-qty-update" data-id="<?php echo $id; ?>" data-action="minus">-</button>
                                    <input type="text" id="qty_mobile_<?php echo $id; ?>" class="form-control text-center bg-white fw-bold px-1 input-qty" value="<?php echo $article['quantite']; ?>" readonly style="max-width: 50px;">
                                    <button type="button" class="btn btn-outline-secondary px-3 py-1 fw-bold fs-6 btn-qty-update" data-id="<?php echo $id; ?>" data-action="plus">+</button>
                                </div>
                                <?php if ($is_grossiste): ?>
                                    <small class="text-muted d-block mt-1" style="font-size: 0.7rem;">Min: 5 unités</small>
                                <?php endif; ?>
                            </div>
                            <div class="text-end">
                                <span class="text-muted small d-block">Total :</span>
                                <span class="fw-bold fs-5 item-total-display" style="color: #d63384;" data-id="<?php echo $id; ?>">
                                    <?php echo number_format($total_article, 0, ',', ' '); ?> DA
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Encadré total mobile -->
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-dark">Total de la commande :</span>
                        <span class="fw-bold fs-4 text-cart-total" style="color: #d63384;">
                            <?php echo number_format($total_panier, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                        </span>
                    </div>
                </div>
            </div>


            <!-- ================= VUE DESKTOP (Tableau large classique) ================= -->
            <div class="d-none d-md-block">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                    <div class="table-responsive">
                        <table class="table align-middle text-center mb-0 bg-white">
                            <thead class="table-light text-uppercase" style="font-size: 0.85rem; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="py-3 text-start ps-4">Produit</th>
                                    <th class="py-3">Prix Unitaire</th>
                                    <th class="py-3" style="width: 170px;">Quantité</th>
                                    <th class="py-3">Total</th>
                                    <th class="py-3">Action</th>
                                </tr>
                            </thead>
                            <tbody id="desktop-cart-tbody">
                                <?php 
                                foreach ($_SESSION['cart'] as $id => $article): 
                                    $total_article = $article['prix'] * $article['quantite'];
                                    $product_images = $cart_images_db[$id] ?? (!empty($article['image']) ? [$article['image']] : []);
                                    $primary_img = $product_images[0] ?? '';
                                    $img_path = getImagePath($primary_img);
                                ?>
                                    <tr class="cart-item-row" data-id="<?php echo $id; ?>">
                                        <td class="text-start ps-4 py-3">
                                            <div class="d-flex align-items-center">
                                                <img src="<?php echo htmlspecialchars($img_path); ?>" alt="" class="rounded-3 me-3" style="width: 60px; height: 75px; object-fit: cover; cursor: pointer;" data-bs-toggle="modal" data-bs-target="#imageModal_<?php echo $id; ?>" onerror="this.src='assets/images/products/placeholder.jpg';">
                                                <div>
                                                    <a href="#" data-bs-toggle="modal" data-bs-target="#imageModal_<?php echo $id; ?>" class="text-dark text-decoration-none fw-bold">
                                                        <?php echo htmlspecialchars($article['nom']); ?> <i class="bi bi-eye text-muted small ms-1"></i>
                                                    </a>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="fw-semibold text-secondary">
                                            <?php echo number_format($article['prix'], 0, ',', ' '); ?> DA
                                            <?php if ($is_grossiste): ?>
                                                <br><span class="badge bg-dark text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm justify-content-center">
                                                <button type="button" class="btn btn-outline-secondary px-2 btn-qty-update" data-id="<?php echo $id; ?>" data-action="minus">-</button>
                                                <input type="text" id="qty_desktop_<?php echo $id; ?>" class="form-control text-center bg-white fw-bold input-qty" value="<?php echo $article['quantite']; ?>" readonly style="max-width: 55px;">
                                                <button type="button" class="btn btn-outline-secondary px-2 btn-qty-update" data-id="<?php echo $id; ?>" data-action="plus">+</button>
                                            </div>
                                            <?php if ($is_grossiste): ?>
                                                <small class="text-muted" style="font-size: 0.7rem;">Min: 5</small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold item-total-display" style="color: #d63384;" data-id="<?php echo $id; ?>">
                                            <?php echo number_format($total_article, 0, ',', ' '); ?> DA
                                        </td>
                                        <td>
                                            <form action="cart.php" method="post" class="d-inline">
                                                <input type="hidden" name="action" value="remove">
                                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                                <button type="submit" class="text-danger text-decoration-none fs-5 btn-remove" data-id="<?php echo $id; ?>" title="Supprimer l'article">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold fs-5 pe-4 py-3">Total de la commande :</td>
                                    <td colspan="2" class="fw-bold fs-4 py-3 text-start text-cart-total" style="color: #d63384;">
                                        <?php echo number_format($total_panier, 0, ',', ' '); ?> <small class="fs-6 fw-semibold">DA</small>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================= FENÊTRES MODALES (Pop-ups d'images) ================= -->
            <?php foreach ($_SESSION['cart'] as $id => $article): 
                $product_images = $cart_images_db[$id] ?? (!empty($article['image']) ? [$article['image']] : []);
            ?>
                <div class="modal fade" id="imageModal_<?php echo $id; ?>" tabindex="-1" aria-labelledby="imageModalLabel_<?php echo $id; ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-lg">
                        <div class="modal-content rounded-4 border-0 shadow">
                            <div class="modal-header border-0 pb-0">
                                <h5 class="modal-title fw-bold text-dark" id="imageModalLabel_<?php echo $id; ?>">
                                    📸 <?php echo htmlspecialchars($article['nom']); ?>
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-4 text-center">
                                <?php if (count($product_images) > 1): ?>
                                    <div id="carouselProduct_<?php echo $id; ?>" class="carousel slide" data-bs-ride="carousel">
                                        <div class="carousel-inner rounded-3 overflow-hidden shadow-sm bg-light">
                                            <?php foreach ($product_images as $index => $img): 
                                                $img_full = getImagePath($img);
                                            ?>
                                                <div class="carousel-item <?php echo $index === 0 ? 'active' : ''; ?>">
                                                    <img src="<?php echo htmlspecialchars($img_full); ?>" class="d-block w-100 mx-auto" style="max-height: 450px; object-fit: contain;" alt="..." onerror="this.src='assets/images/products/placeholder.jpg';">
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button class="carousel-control-prev bg-dark bg-opacity-25 rounded-circle m-auto" style="width: 40px; height: 40px;" type="button" data-bs-target="#carouselProduct_<?php echo $id; ?>" data-bs-slide="prev">
                                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                                        </button>
                                        <button class="carousel-control-next bg-dark bg-opacity-25 rounded-circle m-auto" style="width: 40px; height: 40px;" type="button" data-bs-target="#carouselProduct_<?php echo $id; ?>" data-bs-slide="next">
                                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <img src="<?php echo htmlspecialchars(getImagePath($product_images[0] ?? '')); ?>" class="img-fluid rounded-3 shadow-sm bg-light p-2" style="max-height: 450px; object-fit: contain;" alt="..." onerror="this.src='assets/images/products/placeholder.jpg';">
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <!-- ================= BOUTONS D'ACTIONS ================= -->
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-3">
                <form action="cart.php" method="post" class="m-0">
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                    <button type="submit" class="btn btn-outline-danger rounded-pill px-4 py-3 py-md-2 text-center" id="btn-clear-cart">
                        <i class="bi bi-trash3 me-2"></i> Vider le panier
                    </button>
                </form>
                <div class="d-flex flex-column flex-md-row gap-3">
                    <a href="shop.php" class="btn btn-outline-dark rounded-pill px-4 py-3 py-md-2 fw-semibold text-center">
                        Continuer mes achats
                    </a>
                    <a href="checkout.php" class="btn text-white rounded-pill px-5 py-3 fw-bold shadow-sm text-center" style="background-color: #d63384;">
                        Valider ma commande <i class="bi bi-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
// 4. Inclusion du pied de page
include 'includes/footer.php';
?>