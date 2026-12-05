<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

$message = '';
$message_type = '';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: products.php');
    exit;
}

$product_id = (int)$_GET['id'];

// 1. Récupération des données globales
try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY nom ASC")->fetchAll();
    $tailles_db = $pdo->query("SELECT * FROM tailles ORDER BY id ASC")->fetchAll();
    $couleurs_db = $pdo->query("SELECT * FROM couleurs ORDER BY nom ASC")->fetchAll();
} catch (PDOException $e) {
    die("Erreur de base de données : " . $e->getMessage());
}

// 2. Traitement de la modification (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = htmlspecialchars(trim($_POST['nom']));
    $categorie_id = (int)$_POST['categorie_id'];
    $description = htmlspecialchars(trim($_POST['description']));
    $prix = (float)$_POST['prix'];
    $prix_grossiste = (float)$_POST['prix_grossiste']; // <-- AJOUTÉ : Récupération du prix grossiste
    $stock = (int)$_POST['stock'];
    
    // Récupération des choix
    $tailles_selectionnees = isset($_POST['tailles']) ? $_POST['tailles'] : [];
    $couleurs_selectionnees = isset($_POST['couleurs']) ? $_POST['couleurs'] : [];

    // Ajout d'une nouvelle taille
    if (!empty(trim($_POST['nouvelle_taille']))) {
        $nouvelle_taille = htmlspecialchars(trim($_POST['nouvelle_taille']));
        $stmt = $pdo->prepare("INSERT INTO tailles (nom) VALUES (?)");
        $stmt->execute([$nouvelle_taille]);
        $tailles_selectionnees[] = $nouvelle_taille;
    }

    // Ajout d'une nouvelle couleur
    if (!empty(trim($_POST['nouvelle_couleur_nom']))) {
        $nouvelle_couleur_nom = htmlspecialchars(trim($_POST['nouvelle_couleur_nom']));
        $nouvelle_couleur_hex = htmlspecialchars(trim($_POST['nouvelle_couleur_hex']));
        $stmt = $pdo->prepare("INSERT INTO couleurs (nom, code_hex) VALUES (?, ?)");
        $stmt->execute([$nouvelle_couleur_nom, $nouvelle_couleur_hex]);
        $couleurs_selectionnees[] = $nouvelle_couleur_nom;
    }

    $tailles_str = implode(',', array_unique($tailles_selectionnees));
    $couleurs_str = implode(',', array_unique($couleurs_selectionnees));
    
    // Récupération de l'ancienne image / galerie
    $stmt_img = $pdo->prepare("SELECT image_url FROM products WHERE id = ?");
    $stmt_img->execute([$product_id]);
    $current_product = $stmt_img->fetch();
    $image_name = $current_product ? $current_product['image_url'] : 'default-vêtement.jpg';

    // Gestion de l'upload de nouvelles images (Multi-images)
    if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
        $upload_dir = '../assets/images/products/';
        if (!is_dir($upload_dir)) @mkdir($upload_dir, 0777, true);
        
        $uploaded_images = [];
        $total_files = count($_FILES['images']['name']);

        for ($i = 0; $i < $total_files; $i++) {
            if ($_FILES['images']['error'][$i] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['images']['tmp_name'][$i];
                $file_ext = strtolower(pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION));
                
                $is_image = false;
                if (function_exists('getimagesize')) { 
                    $is_image = (@getimagesize($file_tmp) !== false); 
                } else { 
                    $is_image = (strpos($_FILES['images']['type'][$i], 'image/') === 0); 
                }
                
                if ($is_image && $_FILES['images']['size'][$i] <= 20 * 1024 * 1024) {
                    $new_filename = 'rayous_' . time() . '_' . uniqid() . '_' . $i . '.' . $file_ext;
                    if (move_uploaded_file($file_tmp, $upload_dir . $new_filename)) {
                        $uploaded_images[] = $new_filename;
                    }
                }
            }
        }

        // Si au moins une nouvelle image a été uploadée avec succès
        if (!empty($uploaded_images)) {
            // Suppression des anciennes images sur le disque (sauf l'image par défaut)
            $old_images = explode(',', $image_name);
            foreach ($old_images as $old_img) {
                $old_img = trim($old_img);
                if ($old_img !== 'default-vêtement.jpg' && file_exists($upload_dir . $old_img)) {
                    @unlink($upload_dir . $old_img);
                }
            }
            $image_name = implode(',', $uploaded_images);
        }
    }

    if (empty($message)) {
        if (empty($tailles_str) || empty($couleurs_str)) {
            $message = "Veuillez sélectionner au moins une taille et une couleur.";
            $message_type = "warning";
        } else {
            // Requête SQL mise à jour avec prix_grossiste
            $sql = "UPDATE products SET nom=?, categorie_id=?, description=?, prix=?, prix_grossiste=?, stock=?, image_url=?, tailles=?, couleurs=? WHERE id=?";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$nom, $categorie_id, $description, $prix, $prix_grossiste, $stock, $image_name, $tailles_str, $couleurs_str, $product_id])) {
                $message = "Fiche article mise à jour avec succès !";
                $message_type = "success";
                
                // Recharger les tables auxiliaires
                $tailles_db = $pdo->query("SELECT * FROM tailles ORDER BY id ASC")->fetchAll();
                $couleurs_db = $pdo->query("SELECT * FROM couleurs ORDER BY nom ASC")->fetchAll();
            } else {
                $message = "Une erreur est survenue lors de la mise à jour.";
                $message_type = "danger";
            }
        }
    }
}

// 3. Récupération des données fraîches du produit pour le formulaire
$stmt_prod = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt_prod->execute([$product_id]);
$product = $stmt_prod->fetch();

if (!$product) {
    header('Location: products.php');
    exit;
}

// Transformation des chaînes en tableaux pour cocher les bonnes cases
$current_tailles = array_filter(array_map('trim', explode(',', $product['tailles'] ?? '')));
$current_couleurs = array_filter(array_map('trim', explode(',', $product['couleurs'] ?? '')));
$current_images = array_filter(array_map('trim', explode(',', $product['image_url'] ?? 'default-vêtement.jpg')));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier Vêtement | RAYOUS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    
    <style>
        :root { 
            --bg-color: #f4f6f8; 
            --sidebar-bg: #ffffff; 
            --sidebar-hover: #f1f2f4; 
            --card-border: #dfe3e8; 
            --text-main: #212b36; 
            --text-muted: #637381; 
            --primary-btn: #000000; 
        }
        body { 
            background-color: var(--bg-color); 
            color: var(--text-main); 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; 
        }
        
        /* Sidebar */
        .sidebar { 
            min-height: 100vh; 
            background-color: var(--sidebar-bg); 
            border-right: 1px solid var(--card-border); 
            position: sticky; 
            top: 0; 
        }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; letter-spacing: -0.5px; }
        .sidebar a { 
            color: var(--text-muted); 
            text-decoration: none; 
            display: flex; 
            align-items: center; 
            padding: 10px 15px; 
            margin: 4px 12px; 
            border-radius: 8px; 
            font-weight: 500; 
            transition: all 0.2s ease;
        }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        
        /* Form & Cards */
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }
        
        /* Checkboxes Couleurs/Tailles */
        .color-checkbox { display: none; }
        .color-label { 
            width: 35px; 
            height: 35px; 
            border-radius: 50%; 
            cursor: pointer; 
            border: 2px solid #e2ded8; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.05); 
            transition: all 0.2s; 
            display: inline-block; 
        }
        .color-checkbox:checked + .color-label { 
            border: 3px solid #000; 
            transform: scale(1.15); 
            box-shadow: 0 4px 10px rgba(0,0,0,0.2); 
        }
        .size-checkbox { display: none; }
        .size-label { 
            padding: 6px 16px; 
            border: 1px solid #dfe3e8; 
            border-radius: 8px; 
            cursor: pointer; 
            font-weight: 500; 
            transition: all 0.2s; 
            background: #fff; 
            color: #637381; 
        }
        .size-checkbox:checked + .size-label { 
            background: #000; 
            color: #fff; 
            border-color: #000; 
        }

        /* Galerie d'aperçu */
        .thumb-preview {
            width: 75px;
            height: 75px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--card-border);
        }
    </style>
</head>
<body>

<div class="d-flex">
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php" class="active"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>

    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1200px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold text-dark m-0">Modifier la fiche article</h2>
            <a href="products.php" class="btn btn-outline-secondary btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i> Annuler</a>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> rounded-3 shadow-sm mb-4 alert-dismissible fade show">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 p-4 p-md-5">
            <form method="POST" enctype="multipart/form-data">
                <div class="row g-4">
                    <div class="col-md-7">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Nom du modèle *</label>
                            <input type="text" class="form-control bg-light" name="nom" required value="<?php echo htmlspecialchars($product['nom']); ?>">
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-bold">Description détaillée *</label>
                            <textarea class="form-control bg-light" name="description" rows="5" required><?php echo htmlspecialchars($product['description']); ?></textarea>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold d-block">Couleurs disponibles *</label>
                            <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
                                <?php foreach($couleurs_db as $c): ?>
                                    <div class="text-center">
                                        <input type="checkbox" class="color-checkbox" id="col_<?php echo $c['id']; ?>" name="couleurs[]" value="<?php echo htmlspecialchars($c['nom']); ?>" <?php if(in_array($c['nom'], $current_couleurs)) echo 'checked'; ?>>
                                        <label class="color-label" for="col_<?php echo $c['id']; ?>" style="background-color: <?php echo htmlspecialchars($c['code_hex']); ?>;" title="<?php echo htmlspecialchars($c['nom']); ?>"></label>
                                        <div class="small text-muted mt-1" style="font-size: 0.7rem;"><?php echo htmlspecialchars($c['nom']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="accordion accordion-flush border rounded-3 overflow-hidden" id="accordionCouleur">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed py-2 bg-light text-muted small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCouleur">
                                            <i class="bi bi-plus-circle me-2"></i> Créer une nouvelle couleur
                                        </button>
                                    </h2>
                                    <div id="collapseCouleur" class="accordion-collapse collapse" data-bs-parent="#accordionCouleur">
                                        <div class="accordion-body bg-light row g-2 border-top">
                                            <div class="col-8"><input type="text" class="form-control form-control-sm" name="nouvelle_couleur_nom" placeholder="Nom (Ex: Vert Olive)"></div>
                                            <div class="col-4"><input type="color" class="form-control form-control-sm form-control-color w-100" name="nouvelle_couleur_hex" value="#556b2f"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold d-block">Tailles disponibles *</label>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <?php foreach($tailles_db as $t): ?>
                                    <div>
                                        <input type="checkbox" class="size-checkbox" id="size_<?php echo $t['id']; ?>" name="tailles[]" value="<?php echo htmlspecialchars($t['nom']); ?>" <?php if(in_array($t['nom'], $current_tailles)) echo 'checked'; ?>>
                                        <label class="size-label" for="size_<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['nom']); ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="accordion accordion-flush border rounded-3 overflow-hidden" id="accordionTaille">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed py-2 bg-light text-muted small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTaille">
                                            <i class="bi bi-plus-circle me-2"></i> Créer une nouvelle taille
                                        </button>
                                    </h2>
                                    <div id="collapseTaille" class="accordion-collapse collapse" data-bs-parent="#accordionTaille">
                                        <div class="accordion-body bg-light border-top p-2">
                                            <input type="text" class="form-control form-control-sm" name="nouvelle_taille" placeholder="Nom de la taille">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-5 border-start ps-md-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Catégorie *</label>
                            <select class="form-select bg-light" name="categorie_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php if($cat['id'] == $product['categorie_id']) echo 'selected'; ?>><?php echo htmlspecialchars($cat['nom']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Prix Public et Prix Grossiste -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-bold">Prix public (DA) *</label>
                                <input type="number" class="form-control fw-bold bg-light" name="prix" min="0" step="0.01" required value="<?php echo $product['prix']; ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-bold text-primary">Prix grossiste (DA)</label>
                                <input type="number" class="form-control fw-bold bg-light border-primary" name="prix_grossiste" min="0" step="0.01" value="<?php echo $product['prix_grossiste']; ?>">
                                <div class="form-text" style="font-size: 0.75rem;">Optionnel</div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">Quantité en stock *</label>
                            <input type="number" class="form-control bg-light" name="stock" min="0" required value="<?php echo $product['stock']; ?>">
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label fw-bold d-block">Visuels actuels</label>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <?php foreach ($current_images as $img): ?>
                                    <img src="../assets/images/products/<?php echo htmlspecialchars($img); ?>" 
                                         alt="Visuel produit" class="thumb-preview">
                                <?php endforeach; ?>
                            </div>
                            
                            <label class="form-label small text-muted d-block fw-semibold">Remplacer les photos (Optionnel)</label>
                            <input type="file" class="form-control bg-light" name="images[]" multiple accept="image/*">
                            <div class="form-text text-muted" style="font-size: 0.75rem;">
                                Vous pouvez sélectionner plusieurs nouvelles images simultanément. Elles remplaceront la galerie actuelle.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-end border-top pt-4 mt-4">
                    <button type="submit" class="btn btn-dark px-5 py-2.5 rounded-3 fw-bold">
                        <i class="bi bi-check2-circle me-1"></i> Sauvegarder les modifications
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>