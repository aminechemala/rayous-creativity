<?php
// 1. Démarrage de session et connexion DB
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once 'config/db.php';
include 'includes/header.php';

// Détection du rôle grossiste
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');

// Vérifier si le panier est vide
if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    header('Location: cart.php');
    exit;
}

// Vérification stricte de la quantité minimum pour les grossistes
if ($is_grossiste) {
    foreach ($_SESSION['cart'] as $product_id => $item) {
        $qty = (int)($item['quantite'] ?? 1);
        if ($qty < 5) {
            $_SESSION['cart_error'] = "Pour les clients grossistes, la quantité minimum est de 5 unités par produit.";
            header('Location: cart.php');
            exit;
        }
    }
}

// Récupérer les informations du client s'il est connecté pour pré-remplir le formulaire
$user_data = [
    'nom_complet' => '',
    'telephone' => '',
    'adresse' => '',
    'wilaya_code' => ''
];
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
    $stmt_u = $pdo->prepare("SELECT nom_complet, telephone, adresse, wilaya_code FROM users WHERE id = ?");
    $stmt_u->execute([$_SESSION['user_id']]);
    $res_u = $stmt_u->fetch(PDO::FETCH_ASSOC);
    if ($res_u) {
        $user_data = $res_u;
    }
}

$posted_variants = $_POST['product_variant'] ?? [];

// Fonction pour envoyer la notification OneSignal lors de la validation
function envoyerPushNotificationOneSignal($nom_client, $montant) {
    $app_id = getenv('ONESIGNAL_APP_ID') ?: '';
    $rest_api_key = getenv('ONESIGNAL_REST_API_KEY') ?: '';

    $content = array(
        "en" => "Nouvelle commande de " . $nom_client . " d'un montant de " . $montant . " DA !"
    );
    $headings = array(
        "en" => "🚨 Nouvelle Commande Rayous!"
    );

    $fields = array(
        'app_id' => $app_id,
        'included_segments' => array('All'),
        'contents' => $content,
        'headings' => $headings
    );

    $fields = json_encode($fields);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://onesignal.com/api/v1/notifications");
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json; charset=utf-8',
        'Authorization: Basic ' . $rest_api_key
    ));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
    curl_setopt($ch, CURLOPT_HEADER, FALSE);
    curl_setopt($ch, CURLOPT_POST, TRUE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);

    $response = curl_exec($ch);
    curl_close($ch);

    return $response;
}

// Fonction Helper pour les images
function getImagePath($img) {
    if (empty($img)) return 'assets/images/products/placeholder.jpg';
    if (strpos($img, 'http') === 0 || strpos($img, 'assets/') === 0) {
        return $img;
    }
    return 'assets/images/products/' . $img;
}

// 2. Récupérer les détails des produits du panier depuis la base de données avec gestion du prix grossiste
$cart_items = [];
$subtotal_products = 0;

foreach ($_SESSION['cart'] as $product_id => $item) {
    $p_id = (int)$product_id;
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$p_id]);
    $prod = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($prod) {
        $qty = (int)($item['quantite'] ?? 1);
        
        // Choix du prix selon le rôle (Public ou Grossiste)
        $prix_effectif = ($is_grossiste && !empty($prod['prix_grossiste']) && (float)$prod['prix_grossiste'] > 0) 
            ? (float)$prod['prix_grossiste'] 
            : (float)$prod['prix'];

        $available_sizes = array_values(array_filter(array_unique(array_map('trim', explode(',', $prod['tailles'] ?? 'Standard')))));
        if (empty($available_sizes)) {
            $available_sizes = ['Standard'];
        }

        $available_colors = array_values(array_filter(array_unique(array_map('trim', explode(',', $prod['couleurs'] ?? 'Standard')))));
        if (empty($available_colors)) {
            $available_colors = ['Standard'];
        }

        $posted_size = isset($posted_variants[$p_id]['taille']) ? trim($posted_variants[$p_id]['taille']) : '';
        $posted_color = isset($posted_variants[$p_id]['couleur']) ? trim($posted_variants[$p_id]['couleur']) : '';

        $selected_size = $posted_size !== '' ? $posted_size : ($item['taille'] ?? $available_sizes[0]);
        $selected_color = $posted_color !== '' ? $posted_color : ($item['couleur'] ?? $available_colors[0]);

        if ($selected_size === '') {
            $selected_size = $available_sizes[0];
        }
        if ($selected_color === '') {
            $selected_color = $available_colors[0];
        }

        $subtotal_products += $prix_effectif * $qty;
        $cart_items[] = [
            'product' => $prod,
            'quantity' => $qty,
            'available_sizes' => $available_sizes,
            'available_colors' => $available_colors,
            'selected_size' => $selected_size,
            'selected_color' => $selected_color,
            'prix_unitaire' => $prix_effectif
        ];
    }
}

if (empty($cart_items)) {
    header('Location: cart.php');
    exit;
}

// 3. Récupération des Wilayas ET de leurs prix de livraison depuis la table algeria_cities
$wilayas = $pdo->query("
    SELECT wilaya_code, wilaya_name_ascii, MAX(frais_domicile) as frais_domicile, MAX(frais_stop_desk) as frais_stop_desk 
    FROM algeria_cities 
    GROUP BY wilaya_code, wilaya_name_ascii 
    ORDER BY wilaya_code ASC
")->fetchAll();

$success_order = false;
$error_message = '';
$order_id = 0;

// 4. Traitement de la commande globale (Gère les connectés et les invités)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['valider_commande_panier'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error_message = "Erreur de validation CSRF. Veuillez réessayer.";
    } else {
        $client_nom = htmlspecialchars(trim($_POST['client_nom']));
        $client_telephone = htmlspecialchars(trim($_POST['client_telephone']));
        $client_wilaya_code = $_POST['client_wilaya'] ?? '';
        $client_commune = htmlspecialchars(trim($_POST['client_commune'] ?? ''));
        $client_adresse = htmlspecialchars(trim($_POST['client_adresse'] ?? '')); 
        $type_livraison = htmlspecialchars(trim($_POST['type_livraison'] ?? 'domicile'));

        if (!empty($client_nom) && !empty($client_telephone) && !empty($client_wilaya_code) && !empty($client_commune) && !empty($client_adresse)) {
            $product_variants = $_POST['product_variant'] ?? [];
            $variant_error = false;
            foreach ($cart_items as &$ci) {
                $pid = (int)$ci['product']['id'];
                $selected_size = isset($product_variants[$pid]['taille']) ? trim($product_variants[$pid]['taille']) : '';
                $selected_color = isset($product_variants[$pid]['couleur']) ? trim($product_variants[$pid]['couleur']) : '';

                if ($selected_size === '') {
                    $selected_size = $ci['available_sizes'][0] ?? 'Standard';
                }
                if ($selected_color === '') {
                    $selected_color = $ci['available_colors'][0] ?? 'Standard';
                }

                if (!in_array($selected_size, $ci['available_sizes'], true) || !in_array($selected_color, $ci['available_colors'], true)) {
                    $variant_error = true;
                    break;
                }

                $ci['selected_size'] = $selected_size;
                $ci['selected_color'] = $selected_color;
            }
            unset($ci);

            if ($variant_error) {
                $error_message = "Veuillez sélectionner des variantes valides pour tous les produits.";
            } else {
                try {
                    $pdo->beginTransaction();

                    // Récupération des frais de livraison exacts pour la wilaya
                    $stmt_ship = $pdo->prepare("SELECT frais_domicile, frais_stop_desk FROM algeria_cities WHERE wilaya_code = ? LIMIT 1");
                    $stmt_ship->execute([(int)$client_wilaya_code]);
                    $shipping = $stmt_ship->fetch();

                    if ($type_livraison === 'stop_desk') {
                        $frais_livraison = $shipping ? (float)$shipping['frais_stop_desk'] : 400.00;
                    } else {
                        $frais_livraison = $shipping ? (float)$shipping['frais_domicile'] : 600.00;
                    }

                    $adresse_complete = $client_adresse . ', ' . $client_commune;

                    // === GESTION INTELLIGENTE DU CLIENT (Connecté ou Invité) ===
                    if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
                        // CAS 1 : Le client est connecté -> On utilise son ID et on met à jour ses infos
                        $user_id = $_SESSION['user_id'];
                        $stmt_update_user = $pdo->prepare("UPDATE users SET nom_complet = ?, telephone = ?, adresse = ?, wilaya_code = ? WHERE id = ?");
                        $stmt_update_user->execute([$client_nom, $client_telephone, $adresse_complete, (int)$client_wilaya_code, $user_id]);
                    } else {
                        // CAS 2 : Le client commande en tant qu'invité (Non connecté)
                        $stmt_check_tel = $pdo->prepare("SELECT id FROM users WHERE telephone = ? LIMIT 1");
                        $stmt_check_tel->execute([$client_telephone]);
                        $existing_user = $stmt_check_tel->fetch();

                        if ($existing_user) {
                            $user_id = $existing_user['id'];
                        } else {
                            $dummy_email = "guest_" . time() . "_" . rand(100,999) . "@rayous.com";
                            $sql_user = "INSERT INTO users (nom_complet, email, mot_de_passe, telephone, adresse, wilaya_code, role) VALUES (?, ?, 'invite', ?, ?, ?, 'client')";
                            $stmt_user = $pdo->prepare($sql_user);
                            $stmt_user->execute([$client_nom, $dummy_email, $client_telephone, $adresse_complete, (int)$client_wilaya_code]);
                            $user_id = $pdo->lastInsertId();
                        }

                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['user_nom'] = $client_nom;
                    }

                    $prix_total = $subtotal_products + $frais_livraison;

                    // Création de la commande principale liée au user_id
                    $sql_order = "INSERT INTO orders (user_id, prix_total, type_livraison, frais_livraison, statut) VALUES (?, ?, ?, ?, 'en_attente')";
                    $stmt_order = $pdo->prepare($sql_order);
                    $stmt_order->execute([$user_id, $prix_total, $type_livraison, $frais_livraison]);
                    $order_id = $pdo->lastInsertId();

                    // Enregistrement de chaque article du panier dans order_items avec le prix effectif (public ou grossiste)
                    foreach ($cart_items as $ci) {
                        $sql_item = "INSERT INTO order_items (order_id, product_id, quantite, prix_unitaire, taille_choisie, couleur_choisie) VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt_item = $pdo->prepare($sql_item);
                        $stmt_item->execute([
                            $order_id,
                            $ci['product']['id'],
                            $ci['quantity'],
                            $ci['prix_unitaire'],
                            $ci['selected_size'],
                            $ci['selected_color']
                        ]);
                    }

                    $pdo->commit();

                    // Envoyer la notification push OneSignal en arrière-plan
                    envoyerPushNotificationOneSignal($client_nom, number_format($prix_total, 0, ',', ' '));

                    // Vider le panier après validation réussie
                    unset($_SESSION['cart']);
                    $success_order = true;

                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error_message = "Erreur lors de la validation : " . $e->getMessage();
                }
            }
        } else {
            $error_message = "Veuillez remplir tous les champs obligatoires du formulaire de livraison.";
        }
    }
}
?>

<style>
    body { background-color: #f7f4ef !important; }
    .order-box { background-color: #fff; border: 2px solid #d63384; border-radius: 16px; box-shadow: 0 10px 30px rgba(214, 51, 132, 0.08); }
    .btn-buy-now { background-color: #d63384; color: white !important; font-size: 1.15rem; font-weight: 700; padding: 14px; border-radius: 30px; border: none; width: 100%; transition: all 0.3s; }
    .btn-buy-now:hover { background-color: #b8226b; transform: scale(1.01); box-shadow: 0 8px 20px rgba(214, 51, 132, 0.3); }
    .livraison-option { cursor: pointer; transition: all 0.2s; border: 2px solid transparent; }
    .livraison-option:hover { background-color: #f8f9fa; }
    .livraison-radio:checked + .livraison-option { border-color: #d63384; background-color: #fde6f2; }
    @keyframes pulse { 0% { transform: scale(1); } 50% { transform: scale(1.02); } 100% { transform: scale(1); } }
    .pulse-effect { animation: pulse 2.5s infinite ease-in-out; }
</style>

<div class="container py-5">
    
    <!-- Modal de Succès avec option d'impression du bon d'achat -->
    <?php if ($success_order && $order_id > 0): ?>
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.6); backdrop-filter: blur(4px);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 p-4 text-center shadow-lg">
                    <div class="display-1 text-success mb-2"><i class="bi bi-check-circle-fill"></i></div>
                    <h3 class="fw-bold text-dark">Commande Validée avec Succès !</h3>
                    <p class="text-muted">Votre commande a bien été enregistrée. Vous pouvez dès à présent télécharger votre bon d'achat ou retourner à la boutique.</p>
                    
                    <div class="d-flex flex-column gap-2 mt-3">
                        <!-- Bouton pour voir/imprimer le bon d'achat -->
                        <a href="invoice.php?id=<?php echo $order_id; ?>" target="_blank" class="btn btn-outline-dark rounded-pill py-2.5 fw-bold shadow-sm">
                            <i class="bi bi-printer me-2"></i> Imprimer / Télécharger le bon d'achat
                        </a>
                        <!-- Bouton retour boutique -->
                        <a href="shop.php" class="btn text-white rounded-pill py-2.5 fw-bold shadow-sm" style="background-color: #d63384;">
                            Retour à la boutique
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <h2 class="fw-bold text-dark mb-4"><i class="bi bi-bag-check me-2" style="color: #d63384;"></i> Finaliser votre commande</h2>

    <div class="row g-5">
        <!-- Colonne de gauche : Récapitulatif du Panier -->
        <div class="col-12 col-lg-5">
            <div class="bg-white p-4 rounded-4 shadow-sm border">
                <h5 class="fw-bold mb-3 text-dark pb-2 border-bottom">Récapitulatif du Panier (<?php echo count($cart_items); ?> articles)</h5>
                
                <div class="d-flex flex-column gap-3 mb-4" style="max-height: 400px; overflow-y: auto;">
                    <?php foreach ($cart_items as $ci): 
                        $prod = $ci['product'];
                        $raw_imgs = $prod['image_url'] ?? '';
                        $first_img = '';
                        if (!empty($raw_imgs)) {
                            $decoded = json_decode($raw_imgs, true);
                            if (is_array($decoded) && !empty($decoded)) {
                                $first_img = $decoded[0];
                            } else {
                                $first_img = trim(explode(',', $raw_imgs)[0]);
                            }
                        }
                        $img_url = getImagePath($first_img);
                    ?>
                        <div class="d-flex align-items-center gap-3 p-2 border rounded-3 bg-light">
                            <img src="<?php echo htmlspecialchars($img_url); ?>" alt="" class="rounded-3" style="width: 60px; height: 60px; object-fit: cover;">
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-1 text-dark" style="font-size: 0.95rem;"><?php echo htmlspecialchars($prod['nom']); ?></h6>
                                <div class="text-muted small">
                                    Quantité : <strong><?php echo $ci['quantity']; ?></strong>
                                    <br>Taille : <strong><?php echo htmlspecialchars($ci['selected_size']); ?></strong>
                                    <br>Couleur : <strong><?php echo htmlspecialchars($ci['selected_color']); ?></strong>
                                    <?php if ($is_grossiste): ?>
                                        <br><span class="badge bg-dark text-white mt-1" style="font-size: 0.65rem;">Prix Grossiste</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="fw-bold text-dark text-end">
                                <?php echo number_format($ci['prix_unitaire'] * $ci['quantity'], 0, ',', ' '); ?> DA
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex justify-content-between mb-2 text-muted">
                    <span>Sous-total produits :</span>
                    <span class="fw-bold text-dark"><?php echo number_format($subtotal_products, 0, ',', ' '); ?> DA</span>
                </div>
                <div class="d-flex justify-content-between mb-3 text-muted">
                    <span>Frais de livraison :</span>
                    <span class="fw-bold text-dark" id="summary_shipping_text">Sélectionner Wilaya</span>
                </div>
                <hr>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark text-uppercase">Total Général :</span>
                    <span class="fs-3 fw-bolder" style="color: #d63384;" id="summary_total_display">
                        <?php echo number_format($subtotal_products, 0, ',', ' '); ?> DA
                    </span>
                </div>
            </div>
        </div>

        <!-- Colonne de droite : Formulaire de Livraison et Validation -->
        <div class="col-12 col-lg-7">
            <div class="order-box p-4">
                <h5 class="fw-bold mb-3 text-dark"><i class="bi bi-truck text-warning me-1"></i> Informations de Livraison</h5>
                
                <?php if(!empty($error_message)): ?>
                    <div class="alert alert-danger rounded-3 shadow-sm mb-4"><i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error_message; ?></div>
                <?php endif; ?>

                <form method="POST" action="checkout.php">
                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                    <!-- Coordonnées Client pré-remplies -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Nom et Prénom *</label>
                        <input type="text" name="client_nom" class="form-control bg-light py-2.5" placeholder="Ex: Mohamed Amine" value="<?php echo htmlspecialchars($user_data['nom_complet']); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">Numéro de Téléphone *</label>
                        <input type="tel" name="client_telephone" class="form-control bg-light py-2.5" placeholder="Ex: 0661 XX XX XX" value="<?php echo htmlspecialchars($user_data['telephone']); ?>" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-secondary">Wilaya *</label>
                            <select name="client_wilaya" id="client_wilaya" class="form-select bg-light py-2.5" required>
                                <option value="" disabled selected>Sélectionner...</option>
                                <?php foreach ($wilayas as $w): 
                                    $f_dom = $w['frais_domicile'] ?? 600;
                                    $f_stop = $w['frais_stop_desk'] ?? 400;
                                    $selected = ($user_data['wilaya_code'] == $w['wilaya_code']) ? 'selected' : '';
                                ?>
                                    <option value="<?php echo $w['wilaya_code']; ?>" 
                                            data-domicile="<?php echo $f_dom; ?>" 
                                            data-stopdesk="<?php echo $f_stop; ?>" 
                                            <?php echo $selected; ?>>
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
                        <input type="text" name="client_adresse" class="form-control bg-light py-2.5" placeholder="Cité, Rue, N° de maison..." value="<?php echo htmlspecialchars($user_data['adresse']); ?>" required>
                    </div>

                    <div class="mb-4">
                        <h5 class="fw-bold mb-3 text-dark">Variantes par produit</h5>
                        <?php foreach ($cart_items as $ci): 
                            $prod = $ci['product'];
                            $product_id = (int)$prod['id'];
                            $selected_size = $ci['selected_size'];
                            $selected_color = $ci['selected_color'];
                        ?>
                            <div class="mb-3 p-3 border rounded-3 bg-light">
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark"><?php echo htmlspecialchars($prod['nom']); ?></h6>
                                        <span class="text-muted small">Quantité : <strong><?php echo $ci['quantity']; ?></strong></span>
                                    </div>
                                    <span class="badge bg-secondary text-white">Produit #<?php echo $product_id; ?></span>
                                </div>
                                <div class="row g-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-secondary">Taille *</label>
                                        <?php if (count($ci['available_sizes']) > 1): ?>
                                            <select name="product_variant[<?php echo $product_id; ?>][taille]" class="form-select bg-white py-2.5" required>
                                                <?php foreach ($ci['available_sizes'] as $size): ?>
                                                    <option value="<?php echo htmlspecialchars($size); ?>" <?php echo $selected_size === $size ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($size); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="hidden" name="product_variant[<?php echo $product_id; ?>][taille]" value="<?php echo htmlspecialchars($selected_size); ?>">
                                            <div class="form-control bg-white py-2.5 text-secondary"><?php echo htmlspecialchars($selected_size); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-secondary">Couleur *</label>
                                        <?php if (count($ci['available_colors']) > 1): ?>
                                            <select name="product_variant[<?php echo $product_id; ?>][couleur]" class="form-select bg-white py-2.5" required>
                                                <?php foreach ($ci['available_colors'] as $color): ?>
                                                    <option value="<?php echo htmlspecialchars($color); ?>" <?php echo $selected_color === $color ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($color); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="hidden" name="product_variant[<?php echo $product_id; ?>][couleur]" value="<?php echo htmlspecialchars($selected_color); ?>">
                                            <div class="form-control bg-white py-2.5 text-secondary"><?php echo htmlspecialchars($selected_color); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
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

                    <button type="submit" name="valider_commande_panier" class="btn-buy-now pulse-effect shadow-sm">
                        <i class="bi bi-check2-circle me-2"></i> VALIDER MA COMMANDE GLOBALEMENT
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const subtotalProducts = Number(<?php echo json_encode($subtotal_products); ?>);

const wilayaSelect = document.getElementById('client_wilaya');
const communeSelect = document.getElementById('client_commune');
const livraisonRadios = document.querySelectorAll('.livraison-radio');
const summaryTotalDisplay = document.getElementById('summary_total_display');
const summaryShippingText = document.getElementById('summary_shipping_text');
const textDomicile = document.getElementById('prix_domicile_text');
const textStopdesk = document.getElementById('prix_stopdesk_text');

let currentDomicilePrice = 0;
let currentStopdeskPrice = 0;

function calculateCartTotal() {
    if (!wilayaSelect.value) {
        summaryTotalDisplay.textContent = new Intl.NumberFormat('fr-FR').format(subtotalProducts) + ' DA';
        summaryShippingText.textContent = 'Sélectionner Wilaya';
        return;
    }
    
    let deliveryPrice = 0;
    const selectedRadio = document.querySelector('.livraison-radio:checked');
    if (selectedRadio) {
        if (selectedRadio.value === 'domicile') deliveryPrice = currentDomicilePrice;
        if (selectedRadio.value === 'stop_desk') deliveryPrice = currentStopdeskPrice;
    }
    
    summaryShippingText.textContent = '+' + new Intl.NumberFormat('fr-FR').format(deliveryPrice) + ' DA';
    const total = subtotalProducts + deliveryPrice;
    summaryTotalDisplay.textContent = new Intl.NumberFormat('fr-FR').format(total) + ' DA';
}

wilayaSelect.addEventListener('change', function() {
    const wilayaCode = this.value;
    const selectedOption = this.options[this.selectedIndex];
    
    currentDomicilePrice = parseFloat(selectedOption.getAttribute('data-domicile')) || 0;
    currentStopdeskPrice = parseFloat(selectedOption.getAttribute('data-stopdesk')) || 0;
    
    textDomicile.textContent = '+' + new Intl.NumberFormat('fr-FR').format(currentDomicilePrice) + ' DA';
    textStopdesk.textContent = '+' + new Intl.NumberFormat('fr-FR').format(currentStopdeskPrice) + ' DA';
    
    calculateCartTotal(); 

    communeSelect.innerHTML = '<option value="" disabled selected>Chargement...</option>';
    communeSelect.disabled = true;
    
    fetch('get_communes.php?wilaya_code=' + wilayaCode)
        .then(response => response.json())
        .then(data => {
            communeSelect.innerHTML = '<option value="" disabled selected>Choisir la Commune...</option>';
            if(Array.isArray(data) && data.length > 0) {
                data.forEach(commune => { 
                    communeSelect.innerHTML += `<option value="${commune.commune_name_ascii}">${commune.commune_name_ascii}</option>`; 
                });
                communeSelect.disabled = false;
            } else {
                communeSelect.innerHTML = '<option value="" disabled selected>Aucune commune trouvée</option>';
                communeSelect.disabled = false;
            }
        })
        .catch(error => { 
            console.error('Erreur Fetch:', error);
            communeSelect.innerHTML = '<option value="" disabled selected>Erreur réseau</option>';
            communeSelect.disabled = false;
        });
});

livraisonRadios.forEach(radio => {
    radio.addEventListener('change', calculateCartTotal);
});

// Auto-déclencher le chargement des communes si une wilaya est déjà sélectionnée (client connecté)
if (wilayaSelect.value) {
    wilayaSelect.dispatchEvent(new Event('change'));
}
</script>

<?php include 'includes/footer.php'; ?>