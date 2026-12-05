<?php
session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 1. Connexion à la base de données
require_once 'config/db.php';

// 2. Inclusion du menu
include 'includes/header.php';

if (!isset($_GET['id']) || empty($_GET['id'])) { 
    header('Location: shop.php'); 
    exit; 
}
$product_id = (int)$_GET['id'];

// Fonction Helper pour formater le bon chemin d'accès d'une image
function getImagePath($img) {
    if (empty($img)) return 'assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0 || strpos($img, 'assets/') === 0) {
        return $img;
    }
    return 'assets/images/products/' . $img;
}

// 1. Récupération du produit
$sql = "SELECT p.*, c.nom AS nom_categorie FROM products p LEFT JOIN categories c ON p.categorie_id = c.id WHERE p.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$product_id]);
$produit = $stmt->fetch();

if (!$produit) { 
    echo "<div class='container py-5 text-center'><p class='lead'>Modèle indisponible.</p><a href='shop.php' class='btn btn-dark rounded-pill px-4'>Retour à la boutique</a></div>"; 
    include 'includes/footer.php';
    exit; 
}

// 2. Détection du rôle de l'utilisateur connecté (Client vs Grossiste)
$is_grossiste = false;
if (isset($_SESSION['user_id'])) {
    $stmt_role = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt_role->execute([$_SESSION['user_id']]);
    $user_info = $stmt_role->fetch();
    if ($user_info && $user_info['role'] === 'grossiste') {
        $is_grossiste = true;
    }
}

// 3. Détermination du prix applicable (Prix de gros si grossiste et disponible, sinon prix public)
$prix_unitaire = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) 
    ? (float)$produit['prix_grossiste'] 
    : (float)$produit['prix'];

// 4. Traitement sécurisé de la galerie d'images (Support Multi-images JSON ou CSV)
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
if (empty($images)) {
    $images = ['placeholder.jpg'];
}
$main_image = getImagePath($images[0]);

// 5. Extraire les tailles et couleurs du produit
$tailles_disponibles = array_filter(array_map('trim', explode(',', $produit['tailles'] ?? 'Standard')));
$couleurs_produit = array_filter(array_map('trim', explode(',', $produit['couleurs'] ?? 'Standard')));

// 6. Récupérer les codes HEX des couleurs
$couleurs_hex = [];
try {
    $stmt_coul = $pdo->query("SELECT nom, code_hex FROM couleurs");
    while($row = $stmt_coul->fetch(PDO::FETCH_ASSOC)) {
        $couleurs_hex[$row['nom']] = $row['code_hex'];
    }
} catch (PDOException $e) {}

// Vérifier si le produit est dans les favoris de l'utilisateur connecté
$is_favorite = false;
if (isset($_SESSION['user_id'])) {
    $stmt_fav = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ?");
    $stmt_fav->execute([$_SESSION['user_id'], $product_id]);
    $is_favorite = (bool)$stmt_fav->fetch();
}

// 7. Récupération des Wilayas ET de leurs prix de livraison
$wilayas = $pdo->query("
    SELECT wilaya_code, wilaya_name_ascii, MAX(frais_domicile) as frais_domicile, MAX(frais_stop_desk) as frais_stop_desk 
    FROM algeria_cities 
    GROUP BY wilaya_code, wilaya_name_ascii 
    ORDER BY wilaya_code ASC
")->fetchAll();

$success_order = false;
$error_message = '';

// 8. Traitement de la Commande Express (Particulier ou Grossiste)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acheter_express'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error_message = "Erreur de validation CSRF. Veuillez réessayer.";
    } else {
        $client_nom = htmlspecialchars(trim($_POST['client_nom']));
        $client_telephone = htmlspecialchars(trim($_POST['client_telephone']));
        $client_wilaya_code = $_POST['client_wilaya'];
        $client_commune = htmlspecialchars(trim($_POST['client_commune'] ?? ''));
        $client_adresse = htmlspecialchars(trim($_POST['client_adresse'] ?? '')); 
        $taille_choisie = htmlspecialchars(trim($_POST['client_taille'] ?? ''));
        $couleur_choisie = htmlspecialchars(trim($_POST['client_couleur'] ?? ''));
        $type_livraison = htmlspecialchars(trim($_POST['type_livraison'] ?? 'domicile'));
    
    // Validation de la quantité minimum selon le rôle
    $min_qty = $is_grossiste ? 5 : 1;
    $quantite = isset($_POST['client_quantite']) ? max($min_qty, (int)$_POST['client_quantite']) : $min_qty;
    
    if ($is_grossiste && $quantite < 5) {
        $error_message = "Pour les clients grossistes, la quantité minimum requise est de 5 unités par commande.";
    } elseif (!empty($client_nom) && !empty($client_telephone) && !empty($client_wilaya_code) && !empty($client_commune) && !empty($client_adresse) && !empty($taille_choisie) && !empty($couleur_choisie)) {
        try {
            $pdo->beginTransaction();
            
            // Récupération des frais de livraison exacts
            $stmt_ship = $pdo->prepare("SELECT frais_domicile, frais_stop_desk FROM algeria_cities WHERE wilaya_code = ? LIMIT 1");
            $stmt_ship->execute([(int)$client_wilaya_code]);
            $shipping = $stmt_ship->fetch();
            
            if ($type_livraison === 'stop_desk') {
                $frais_livraison = $shipping ? (float)$shipping['frais_stop_desk'] : 400.00;
            } else {
                $frais_livraison = $shipping ? (float)$shipping['frais_domicile'] : 600.00;
            }
            
            $adresse_complete = $client_adresse . ', ' . $client_commune; 
            
            // === GESTION DU CLIENT / GROSSISTE ===
            $user_id = null;

            if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
                $user_id = $_SESSION['user_id'];
            } elseif (isset($_SESSION['client_id']) && !empty($_SESSION['client_id'])) {
                $user_id = $_SESSION['client_id'];
            } elseif (isset($_SESSION['user']['id']) && !empty($_SESSION['user']['id'])) {
                $user_id = $_SESSION['user']['id'];
            }

            if ($user_id) {
                // Utilisateur connecté -> Mise à jour des infos
                $stmt_update_user = $pdo->prepare("UPDATE users SET nom_complet = ?, telephone = ?, adresse = ?, wilaya_code = ? WHERE id = ?");
                $stmt_update_user->execute([$client_nom, $client_telephone, $adresse_complete, (int)$client_wilaya_code, $user_id]);
            } else {
                // Utilisateur non connecté -> Vérification par téléphone
                $stmt_check_tel = $pdo->prepare("SELECT id FROM users WHERE telephone = ? LIMIT 1");
                $stmt_check_tel->execute([$client_telephone]);
                $existing_user = $stmt_check_tel->fetch();

                if ($existing_user) {
                    $user_id = $existing_user['id'];
                } else {
                    $dummy_email = "express_" . time() . "@rayous.com";
                    $sql_user = "INSERT INTO users (nom_complet, email, mot_de_passe, telephone, adresse, wilaya_code, role) VALUES (?, ?, 'express', ?, ?, ?, 'client')";
                    $stmt_user = $pdo->prepare($sql_user);
                    $stmt_user->execute([$client_nom, $dummy_email, $client_telephone, $adresse_complete, (int)$client_wilaya_code]);
                    $user_id = $pdo->lastInsertId();
                }

                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_nom'] = $client_nom;
            }
            
            // Calcul du montant total (Prix unitaire x Quantité + Livraison)
            $prix_total_articles = $prix_unitaire * $quantite;
            $prix_total = $prix_total_articles + $frais_livraison;
            
            // Création de la commande
            $sql_order = "INSERT INTO orders (user_id, prix_total, type_livraison, frais_livraison, statut) VALUES (?, ?, ?, ?, 'en_attente')";
            $stmt_order = $pdo->prepare($sql_order);
            $stmt_order->execute([$user_id, $prix_total, $type_livraison, $frais_livraison]);
            $order_id = $pdo->lastInsertId();
            
            // Enregistrement de l'article avec sa quantité et son tarif spécifique (Gros ou Public)
            $sql_item = "INSERT INTO order_items (order_id, product_id, quantite, prix_unitaire, taille_choisie, couleur_choisie) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt_item = $pdo->prepare($sql_item);
            $stmt_item->execute([$order_id, $product_id, $quantite, $prix_unitaire, $taille_choisie, $couleur_choisie]);
            
            $pdo->commit();
            $success_order = true;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error_message = "Erreur lors de la validation : " . $e->getMessage();
        }
    } else {
        $error_message = "Veuillez remplir tous les champs obligatoires et sélectionner une couleur et une taille.";
    }
    }
}
?>

<style>
    body { background-color: #f7f4ef !important; }
    .product-gallery-container { position: sticky; top: 20px; }
    .main-image-box { background-color: #fff; border: 1px solid #e2ded8; border-radius: 16px; overflow: hidden; }
    .main-image-box img { width: 100%; max-height: 550px; object-fit: cover; transition: opacity 0.2s ease-in-out; }
    .thumb-img { width: 70px; height: 70px; object-fit: cover; border-radius: 10px; cursor: pointer; border: 2px solid #e2ded8; opacity: 0.7; transition: all 0.2s; }
    .thumb-img:hover, .thumb-img.active { opacity: 1; border-color: #d63384; transform: translateY(-2px); }
    .badge-category { font-size: 0.75rem; letter-spacing: 1px; color: #d63384; background-color: #fde6f2; font-weight: 700; padding: 6px 14px; border-radius: 20px; display: inline-block; }
    .price-tag { font-size: 2.2rem; font-weight: 800; color: #d63384; }
    .order-box { background-color: #fff; border: 2px solid #d63384; border-radius: 16px; box-shadow: 0 10px 30px rgba(214, 51, 132, 0.08); }
    .btn-buy-now { background-color: #d63384; color: white !important; font-size: 1.25rem; font-weight: 700; padding: 14px; border-radius: 30px; border: none; width: 100%; transition: all 0.3s; }
    .btn-buy-now:hover { background-color: #b8226b; transform: scale(1.01); box-shadow: 0 8px 20px rgba(214, 51, 132, 0.3); }
    .client-size-radio { display: none; }
    .client-size-label { padding: 8px 18px; border: 1.5px solid #dfe3e8; border-radius: 30px; cursor: pointer; font-weight: 600; color: #212b36; transition: all 0.2s; background: #fff; }
    .client-size-radio:checked + .client-size-label { background: #212b36; color: #fff; border-color: #212b36; }
    .client-color-radio { display: none; }
    .client-color-label { width: 38px; height: 38px; border-radius: 50%; cursor: pointer; border: 2px solid #dfe3e8; display: inline-block; transition: all 0.2s; position: relative; }
    .client-color-radio:checked + .client-color-label { border-color: #212b36; transform: scale(1.15); box-shadow: 0 3px 8px rgba(0,0,0,0.2); }
    .client-color-radio:checked + .client-color-label::after { content: '\F26A'; font-family: 'bootstrap-icons'; color: #fff; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 1.1rem; text-shadow: 0px 0px 3px rgba(0,0,0,0.8); }
    .livraison-option { cursor: pointer; transition: all 0.2s; border: 2px solid transparent; }
    .livraison-option:hover { background-color: #f8f9fa; }
    .livraison-radio:checked + .livraison-option { border-color: #d63384; background-color: #fde6f2; }
    @keyframes pulse { 0% { transform: scale(1); } 50% { transform: scale(1.02); } 100% { transform: scale(1); } }
    .pulse-effect { animation: pulse 2.5s infinite ease-in-out; }

    /* --- EFFET DE CINÉMA / APPARITION EN CASCADE --- */
    @keyframes cinemaFadeIn {
        0% {
            opacity: 0;
            transform: translateY(35px) scale(0.97);
        }
        100% {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .cinema-col-left { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.1s forwards; opacity: 0; }
    .cinema-item-1 { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.15s forwards; opacity: 0; }
    .cinema-item-2 { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.30s forwards; opacity: 0; }
    .cinema-item-3 { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.45s forwards; opacity: 0; }
    .cinema-item-4 { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.60s forwards; opacity: 0; }
    .cinema-item-5 { animation: cinemaFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.75s forwards; opacity: 0; }
</style>

<div class="container py-5">
    
    <?php if ($success_order): ?>
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.6); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 p-4 text-center shadow-lg">
                    <div class="display-1 text-success mb-2"><i class="bi bi-check-circle-fill"></i></div>
                    <h3 class="fw-bold text-dark">Commande Reçue !</h3>
                    <p class="text-muted">Votre commande pour <strong><?php echo htmlspecialchars($produit['nom']); ?></strong> a bien été enregistrée. Notre service client vous contactera très rapidement.</p>
                    <div class="mt-4"><a href="shop.php" class="btn btn-dark rounded-pill px-5 py-2.5 fw-bold">Continuer mes achats</a></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-5">
        <!-- Galerie Photos -->
        <div class="col-12 col-md-6 cinema-col-left">
            <div class="product-gallery-container">
                <div class="main-image-box p-2 shadow-sm mb-3 position-relative">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <form action="toggle_favorite.php" method="post" class="position-absolute top-0 end-0 m-4 z-3">
                            <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                            <button type="submit" class="position-absolute top-0 end-0 m-4 bg-white rounded-circle p-3 shadow-sm border-0 text-decoration-none z-3 btn-favorite <?php echo $is_favorite ? 'text-danger' : 'text-muted'; ?>" 
                                    title="<?php echo $is_favorite ? 'Retirer des favoris' : 'Ajouter aux favoris'; ?>"
                                    style="width: 48px; height: 48px; display: flex; align-items: center; justify-content: center;">
                                <i class="bi <?php echo $is_favorite ? 'bi-heart-fill' : 'bi-heart'; ?> fs-4"></i>
                            </button>
                        </form>
                    <?php endif; ?>
                    <img id="mainProductImage" src="<?php echo htmlspecialchars($main_image); ?>" alt="<?php echo htmlspecialchars($produit['nom']); ?>" class="img-fluid rounded-3">
                </div>
                
                <?php if (count($images) > 1): ?>
                    <div class="d-flex flex-wrap gap-2 justify-content-start">
                        <?php foreach ($images as $index => $img): 
                            $thumb_path = getImagePath($img);
                        ?>
                            <img src="<?php echo htmlspecialchars($thumb_path); ?>" alt="Miniature" class="thumb-img <?php echo $index === 0 ? 'active' : ''; ?>" onclick="switchProductImage(this)">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Fiche Produit & Formulaire -->
        <div class="col-12 col-md-6">
            <div class="cinema-item-1">
                <?php if (!empty($produit['nom_categorie'])): ?>
                    <span class="badge-category text-uppercase mb-2"><?php echo htmlspecialchars($produit['nom_categorie']); ?></span>
                <?php endif; ?>
                
                <h1 class="display-6 fw-bold text-dark mb-2"><?php echo htmlspecialchars($produit['nom']); ?></h1>
                
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="price-tag"><?php echo number_format($prix_unitaire, 0, ',', ' '); ?> DA</div>
                    <?php if ($is_grossiste): ?>
                        <span class="badge bg-dark px-3 py-2 text-uppercase fs-6">Tarif Grossiste Appliqué (Min. 5)</span>
                    <?php endif; ?>
                </div>

                <?php if(!empty($produit['description'])): ?>
                    <p class="text-muted mb-4" style="line-height: 1.6;"><?php echo nl2br(htmlspecialchars($produit['description'])); ?></p>
                <?php endif; ?>
            </div>
            
            <?php if(!empty($error_message)): ?>
                <div class="alert alert-danger rounded-3 shadow-sm mb-4"><i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="order-box p-4 mb-4 cinema-item-2">
                <h5 class="fw-bold mb-3 text-dark">
                    <i class="bi bi-lightning-charge-fill text-warning me-1"></i> 
                    <?php echo $is_grossiste ? 'Commande en Gros' : 'Commande Rapide'; ?>
                </h5>
                <form method="POST" action="product.php?id=<?php echo $product_id; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                    <!-- Choix des Couleurs -->
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-dark text-uppercase mb-2">Couleur disponible *</label>
                        <div class="d-flex flex-wrap gap-3 align-items-center">
                            <?php foreach($couleurs_produit as $index => $c): 
                                $hex = $couleurs_hex[$c] ?? '#cccccc'; 
                            ?>
                                <div class="text-center">
                                    <input type="radio" class="client-color-radio" id="c_<?php echo md5($c); ?>" name="client_couleur" value="<?php echo htmlspecialchars($c); ?>" required <?php echo $index === 0 ? 'checked' : ''; ?>>
                                    <label class="client-color-label" for="c_<?php echo md5($c); ?>" style="background-color: <?php echo $hex; ?>;" title="<?php echo htmlspecialchars($c); ?>"></label>
                                    <div class="small text-muted mt-1" style="font-size: 0.7rem;"><?php echo htmlspecialchars($c); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Choix des Tailles -->
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-dark text-uppercase mb-2">Taille disponible *</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach($tailles_disponibles as $index => $t): ?>
                                <div>
                                    <input type="radio" class="client-size-radio" id="t_<?php echo md5($t); ?>" name="client_taille" value="<?php echo htmlspecialchars($t); ?>" required <?php echo $index === 0 ? 'checked' : ''; ?>>
                                    <label class="client-size-label shadow-sm" for="t_<?php echo md5($t); ?>"><?php echo htmlspecialchars($t); ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Quantité -->
                    <div class="mb-4 pb-3 border-bottom">
                        <label class="form-label small fw-bold text-dark text-uppercase mb-2">Quantité *</label>
                        <input type="number" id="client_quantite" name="client_quantite" class="form-control bg-light py-2.5 fw-bold" value="<?php echo $is_grossiste ? 5 : 1; ?>" min="<?php echo $is_grossiste ? 5 : 1; ?>" required>
                        <?php if ($is_grossiste): ?>
                            <small class="text-danger fw-semibold"><i class="bi bi-info-circle me-1"></i> Mode grossiste : Minimum 5 unités obligatoire.</small>
                        <?php endif; ?>
                    </div>

                    <!-- Coordonnées Client -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Nom et Prénom ou Nom de l'Entreprise *</label>
                        <input type="text" name="client_nom" class="form-control bg-light py-2.5" placeholder="" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Numéro de Téléphone *</label>
                        <input type="tel" name="client_telephone" class="form-control bg-light py-2.5" placeholder="" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-secondary">Wilaya *</label>
                            <select name="client_wilaya" id="client_wilaya" class="form-select bg-light py-2.5" required>
                                <option value="" disabled selected>Sélectionner...</option>
                                <?php foreach ($wilayas as $w): 
                                    $f_dom = $w['frais_domicile'] ?? 600;
                                    $f_stop = $w['frais_stop_desk'] ?? 400;
                                ?>
                                    <option value="<?php echo $w['wilaya_code']; ?>" data-domicile="<?php echo $f_dom; ?>" data-stopdesk="<?php echo $f_stop; ?>">
                                        <?php echo sprintf("%02d", $w['wilaya_code']) . ' - ' . htmlspecialchars($w['wilaya_name_ascii']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-secondary">Commune *</label>
                            <select name="client_commune" id="client_commune" class="form-select bg-light py-2.5" required disabled>
                                <option value="" disabled selected>Choix Wilaya d'abord</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-4 pb-3 border-bottom">
                        <label class="form-label small fw-bold text-secondary">Adresse précise de livraison *</label>
                        <input type="text" name="client_adresse" class="form-control bg-light py-2.5" placeholder="Cité, Rue, Magasin..." required>
                    </div>

                    <!-- Options de Livraison Dynamiques -->
                    <div class="mb-4">
                        <label class="form-label small fw-bold text-dark text-uppercase mb-2">Mode de livraison *</label>
                        <div class="d-flex flex-column gap-2">
                            <label class="d-flex align-items-center p-3 rounded-3 border bg-light position-relative livraison-option mb-0" for="liv_domicile">
                                <input class="form-check-input ms-1 me-3 livraison-radio mt-0" type="radio" name="type_livraison" id="liv_domicile" value="domicile" checked>
                                <div class="w-100 d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold text-dark"><i class="bi bi-house-door me-2"></i> À Domicile</span>
                                    <span class="fw-bold text-muted" id="prix_domicile_text">-- DA</span>
                                </div>
                            </label>

                            <label class="d-flex align-items-center p-3 rounded-3 border bg-light position-relative livraison-option mb-0" for="liv_stopdesk">
                                <input class="form-check-input ms-1 me-3 livraison-radio mt-0" type="radio" name="type_livraison" id="liv_stopdesk" value="stop_desk">
                                <div class="w-100 d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold text-dark"><i class="bi bi-box-seam me-2"></i> Point Relais (Stop Desk)</span>
                                    <span class="fw-bold text-muted" id="prix_stopdesk_text">-- DA</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Total Dynamique (Prix x Quantité + Livraison) -->
                    <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded-3 border mb-4">
                        <span class="fw-bold text-dark text-uppercase">Total à payer :</span>
                        <span class="fs-3 fw-bolder" style="color: #d63384;" id="prix_total_display">
                            <?php echo number_format($prix_unitaire * ($is_grossiste ? 5 : 1), 0, ',', ' '); ?> DA
                        </span>
                    </div>

                    <button type="submit" name="acheter_express" class="btn-buy-now pulse-effect shadow-sm">
                        <i class="bi bi-check2-circle me-2"></i> <?php echo $is_grossiste ? 'VALIDER LA COMMANDE GROS' : 'CONFIRMER LA COMMANDE'; ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Switcher d'image
function switchProductImage(thumbElement) {
    const mainImg = document.getElementById('mainProductImage');
    mainImg.style.opacity = '0.3';
    setTimeout(() => {
        mainImg.src = thumbElement.src;
        mainImg.style.opacity = '1';
    }, 150);
    document.querySelectorAll('.thumb-img').forEach(el => el.classList.remove('active'));
    thumbElement.classList.add('active');
}

// Calcul dynamique du total (Prix unitaire x Quantité + Frais de livraison)
const unitPrice = <?php echo (float)$prix_unitaire; ?>;
const wilayaSelect = document.getElementById('client_wilaya');
const communeSelect = document.getElementById('client_commune');
const qtyInput = document.getElementById('client_quantite');
const livraisonRadios = document.querySelectorAll('.livraison-radio');
const totalPriceDisplay = document.getElementById('prix_total_display');
const textDomicile = document.getElementById('prix_domicile_text');
const textStopdesk = document.getElementById('prix_stopdesk_text');

let currentDomicilePrice = 0;
let currentStopdeskPrice = 0;

function calculateTotal() {
    let minQty = <?php echo $is_grossiste ? 5 : 1; ?>;
    let qty = parseInt(qtyInput.value) || minQty;
    if (qty < minQty) qty = minQty;
    
    let subtotal = unitPrice * qty;

    if (!wilayaSelect.value) {
        totalPriceDisplay.textContent = new Intl.NumberFormat('fr-FR').format(subtotal) + ' DA';
        return;
    }
    
    let deliveryPrice = 0;
    const selectedRadio = document.querySelector('.livraison-radio:checked');
    if (selectedRadio) {
        if (selectedRadio.value === 'domicile') deliveryPrice = currentDomicilePrice;
        if (selectedRadio.value === 'stop_desk') deliveryPrice = currentStopdeskPrice;
    }
    
    const total = subtotal + deliveryPrice;
    totalPriceDisplay.textContent = new Intl.NumberFormat('fr-FR').format(total) + ' DA';
}

wilayaSelect.addEventListener('change', function() {
    const wilayaCode = this.value;
    const selectedOption = this.options[this.selectedIndex];
    
    currentDomicilePrice = parseFloat(selectedOption.getAttribute('data-domicile')) || 0;
    currentStopdeskPrice = parseFloat(selectedOption.getAttribute('data-stopdesk')) || 0;
    
    textDomicile.textContent = '+' + new Intl.NumberFormat('fr-FR').format(currentDomicilePrice) + ' DA';
    textStopdesk.textContent = '+' + new Intl.NumberFormat('fr-FR').format(currentStopdeskPrice) + ' DA';
    
    calculateTotal(); 

    communeSelect.innerHTML = '<option value="" disabled selected>Chargement...</option>';
    communeSelect.disabled = true;
    
    fetch('get_communes.php?wilaya_code=' + wilayaCode)
        .then(response => response.json())
        .then(data => {
            communeSelect.innerHTML = '<option value="" disabled selected>Choisir la Commune...</option>';
            if(data.length > 0) {
                data.forEach(commune => { 
                    communeSelect.innerHTML += `<option value="${commune.commune_name_ascii}">${commune.commune_name_ascii}</option>`; 
                });
                communeSelect.disabled = false;
            } else {
                communeSelect.innerHTML = '<option value="" disabled selected>Aucune commune trouvée</option>';
            }
        })
        .catch(error => { 
            communeSelect.innerHTML = '<option value="" disabled selected>Erreur réseau</option>'; 
        });
});

livraisonRadios.forEach(radio => {
    radio.addEventListener('change', calculateTotal);
});

qtyInput.addEventListener('input', calculateTotal);

</script>

<?php include 'includes/footer.php'; ?>