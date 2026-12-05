<?php
session_start();

// 1. Vérification des accès : Seuls les Administrateurs peuvent ajouter des produits
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

$message = '';
$message_type = '';

// Variables pour conserver les saisies du formulaire en cas d'erreur
$form_data = [
    'nom' => '',
    'categorie_id' => '',
    'description' => '',
    'prix' => '',
    'prix_grossiste' => '', // <-- AJOUTÉ : Prix grossiste
    'stock' => '',
    'tailles' => [],
    'couleurs' => []
];

// 2. Récupération des données dynamiques (Catégories, Tailles, Couleurs)
try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY nom ASC")->fetchAll();
    $tailles_db = $pdo->query("SELECT * FROM tailles ORDER BY id ASC")->fetchAll();
    $couleurs_db = $pdo->query("SELECT * FROM couleurs ORDER BY nom ASC")->fetchAll();
} catch (PDOException $e) {
    die("Erreur de base de données : " . $e->getMessage());
}

// 3. Traitement de la soumission du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sauvegarde temporaire pour la réinjection dans le formulaire
    $form_data['nom'] = htmlspecialchars(trim($_POST['nom'] ?? ''));
    $form_data['categorie_id'] = (int)($_POST['categorie_id'] ?? 0);
    $form_data['description'] = htmlspecialchars(trim($_POST['description'] ?? ''));
    $form_data['prix'] = (float)($_POST['prix'] ?? 0);
    $form_data['prix_grossiste'] = (float)($_POST['prix_grossiste'] ?? 0); // <-- AJOUTÉ : Récupération du prix grossiste
    $form_data['stock'] = (int)($_POST['stock'] ?? 0);
    
    $tailles_selectionnees = isset($_POST['tailles']) && is_array($_POST['tailles']) ? $_POST['tailles'] : [];
    $couleurs_selectionnees = isset($_POST['couleurs']) && is_array($_POST['couleurs']) ? $_POST['couleurs'] : [];

    // GESTION ET PRÉVENTION DES DOUBLONS : NOUVELLE TAILLE
    if (!empty(trim($_POST['nouvelle_taille'] ?? ''))) {
        $nouvelle_taille = htmlspecialchars(trim($_POST['nouvelle_taille']));
        
        // Vérifier si la taille existe déjà
        $stmt_check_t = $pdo->prepare("SELECT nom FROM tailles WHERE LOWER(nom) = LOWER(?)");
        $stmt_check_t->execute([$nouvelle_taille]);
        if (!$stmt_check_t->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO tailles (nom) VALUES (?)");
            $stmt->execute([$nouvelle_taille]);
        }
        
        if (!in_array($nouvelle_taille, $tailles_selectionnees)) {
            $tailles_selectionnees[] = $nouvelle_taille;
        }
    }

    // GESTION ET PRÉVENTION DES DOUBLONS : NOUVELLE COULEUR
    if (!empty(trim($_POST['nouvelle_couleur_nom'] ?? ''))) {
        $nouvelle_couleur_nom = htmlspecialchars(trim($_POST['nouvelle_couleur_nom']));
        $nouvelle_couleur_hex = htmlspecialchars(trim($_POST['nouvelle_couleur_hex'] ?? '#000000'));
        
        // Vérifier si la couleur existe déjà
        $stmt_check_c = $pdo->prepare("SELECT nom FROM couleurs WHERE LOWER(nom) = LOWER(?)");
        $stmt_check_c->execute([$nouvelle_couleur_nom]);
        if (!$stmt_check_c->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO couleurs (nom, code_hex) VALUES (?, ?)");
            $stmt->execute([$nouvelle_couleur_nom, $nouvelle_couleur_hex]);
        }
        
        if (!in_array($nouvelle_couleur_nom, $couleurs_selectionnees)) {
            $couleurs_selectionnees[] = $nouvelle_couleur_nom;
        }
    }

    $form_data['tailles'] = $tailles_selectionnees;
    $form_data['couleurs'] = $couleurs_selectionnees;

    // Validation des sélections obligatoires
    if (empty($form_data['nom']) || $form_data['categorie_id'] <= 0 || $form_data['prix'] <= 0) {
        $message = "Veuillez remplir correctement les champs obligatoires (Nom, Catégorie, Prix public validé).";
        $message_type = "warning";
    } elseif (empty($tailles_selectionnees) || empty($couleurs_selectionnees)) {
        $message = "Veuillez sélectionner au moins une taille et une couleur.";
        $message_type = "warning";
    } else {
        
        $upload_dir = '../assets/images/products/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }

        $liste_images = [];
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];

        // --- A. IMAGE PRINCIPALE ---
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['image']['tmp_name'];
            $file_name = $_FILES['image']['name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            $is_image = (function_exists('getimagesize')) ? (@getimagesize($file_tmp) !== false) : true;
            
            if ($is_image && in_array($file_ext, $allowed_extensions)) {
                $main_image_name = 'rayous_' . time() . '_' . uniqid() . '.' . $file_ext;
                if (move_uploaded_file($file_tmp, $upload_dir . $main_image_name)) {
                    $liste_images[] = $main_image_name;
                }
            } else {
                $message = "La photo principale doit être au format JPG, PNG ou WEBP.";
                $message_type = "danger";
            }
        } else {
            $liste_images[] = 'default-vêtement.jpg';
        }

        // --- B. GALERIE DE PHOTOS DÉTAILLÉES ---
        if (empty($message) && isset($_FILES['galerie']) && !empty($_FILES['galerie']['name'][0])) {
            $total_files = count($_FILES['galerie']['name']);
            
            for ($i = 0; $i < $total_files; $i++) {
                if ($_FILES['galerie']['error'][$i] === UPLOAD_ERR_OK) {
                    $g_tmp = $_FILES['galerie']['tmp_name'][$i];
                    $g_name = $_FILES['galerie']['name'][$i];
                    $g_ext = strtolower(pathinfo($g_name, PATHINFO_EXTENSION));
                    
                    $g_is_image = (function_exists('getimagesize')) ? (@getimagesize($g_tmp) !== false) : true;
                    
                    if ($g_is_image && in_array($g_ext, $allowed_extensions)) {
                        $new_g_filename = 'rayous_galerie_' . time() . '_' . uniqid() . '.' . $g_ext;
                        if (move_uploaded_file($g_tmp, $upload_dir . $new_g_filename)) {
                            $liste_images[] = $new_g_filename;
                        }
                    }
                }
            }
        }

        // Chaînes séparées par des virgules pour la base de données
        $image_url_str = implode(',', $liste_images);
        $tailles_str   = implode(',', array_unique($tailles_selectionnees));
        $couleurs_str  = implode(',', array_unique($couleurs_selectionnees));

        // --- C. INSERTION BASE DE DONNÉES ---
        if (empty($message)) {
            try {
                // Requête mise à jour avec prix_grossiste
                $sql = "INSERT INTO products (categorie_id, nom, description, prix, prix_grossiste, stock, image_url, tailles, couleurs) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $form_data['categorie_id'],
                    $form_data['nom'],
                    $form_data['description'],
                    $form_data['prix'],
                    $form_data['prix_grossiste'], // <-- AJOUTÉ : Variable liée à la requête
                    $form_data['stock'],
                    $image_url_str,
                    $tailles_str,
                    $couleurs_str
                ]);
                
                $message = "Le vêtement <strong>" . $form_data['nom'] . "</strong> a été publié avec succès !";
                $message_type = "success";
                
                // Réinitialiser les champs du formulaire après succès
                $form_data = ['nom' => '', 'categorie_id' => '', 'description' => '', 'prix' => '', 'prix_grossiste' => '', 'stock' => '', 'tailles' => [], 'couleurs' => []];
                
                // Recharger la liste mise à jour des couleurs et tailles
                $tailles_db = $pdo->query("SELECT * FROM tailles ORDER BY id ASC")->fetchAll();
                $couleurs_db = $pdo->query("SELECT * FROM couleurs ORDER BY nom ASC")->fetchAll();

            } catch (PDOException $e) {
                $message = "Erreur technique lors de la sauvegarde : " . $e->getMessage();
                $message_type = "danger";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un Vêtement | RAYOUS Admin</title>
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
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; letter-spacing: -0.5px; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; transition: all 0.2s; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover, .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }

        /* Style Sélecteur de Couleurs */
        .color-checkbox { display: none; }
        .color-label {
            width: 36px; height: 36px;
            border-radius: 50%;
            cursor: pointer;
            border: 2px solid #e2ded8;
            box-shadow: 0 2px 4px rgba(0,0,0,0.06);
            transition: all 0.2s ease;
            display: inline-block;
            position: relative;
        }
        .color-label:hover { transform: scale(1.1); }
        .color-checkbox:checked + .color-label {
            border: 3px solid #000000;
            transform: scale(1.15);
            box-shadow: 0 4px 10px rgba(0,0,0,0.25);
        }
        
        /* Style Sélecteur de Tailles */
        .size-checkbox { display: none; }
        .size-label {
            padding: 7px 18px;
            border: 1px solid #dfe3e8;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.2s ease;
            background: #fff;
            color: #637381;
        }
        .size-label:hover { border-color: #000; color: #000; }
        .size-checkbox:checked + .size-label {
            background: #000;
            color: #fff;
            border-color: #000;
        }

        /* Zones d'aperçu d'images */
        .preview-zone {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        .preview-thumb {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #dfe3e8;
        }
    </style>
</head>
<body>

<div class="d-flex">
    <!-- Sidebar Navigation -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php" class="active"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>

    <!-- Main Content Zone -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1200px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold text-dark m-0">Créer une fiche vêtement</h2>
                <small class="text-muted">Ajoutez un nouvel article à votre catalogue public</small>
            </div>
            <a href="products.php" class="btn btn-outline-secondary btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i> Catalogue</a>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 p-4 p-md-5">
            <form action="add_product.php" method="POST" enctype="multipart/form-data">
                <div class="row g-4">
                    
                    <!-- Colonne Gauche : Détails du Produit -->
                    <div class="col-md-7">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Nom du modèle *</label>
                            <input type="text" class="form-control bg-light" name="nom" placeholder="Ex: T-Shirt Oversize Cotton" value="<?php echo htmlspecialchars($form_data['nom']); ?>" required>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label fw-bold">Description détaillée *</label>
                            <textarea class="form-control bg-light" name="description" rows="5" placeholder="Description du tissu, de la coupe, conseils de lavage..." required><?php echo htmlspecialchars($form_data['description']); ?></textarea>
                        </div>

                        <!-- Sélection des Couleurs -->
                        <div class="mb-4">
                            <label class="form-label fw-bold d-block">Couleurs disponibles *</label>
                            <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
                                <?php foreach($couleurs_db as $c): 
                                    $is_checked = in_array($c['nom'], $form_data['couleurs']) ? 'checked' : '';
                                ?>
                                    <div class="text-center">
                                        <input type="checkbox" class="color-checkbox" id="col_<?php echo $c['id']; ?>" name="couleurs[]" value="<?php echo htmlspecialchars($c['nom']); ?>" <?php echo $is_checked; ?>>
                                        <label class="color-label" for="col_<?php echo $c['id']; ?>" style="background-color: <?php echo htmlspecialchars($c['code_hex']); ?>;" title="<?php echo htmlspecialchars($c['nom']); ?>"></label>
                                        <div class="small text-muted mt-1" style="font-size: 0.72rem;"><?php echo htmlspecialchars($c['nom']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <!-- Accordéon Ajout Couleur -->
                            <div class="accordion accordion-flush border rounded-3 overflow-hidden" id="accordionCouleur">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed py-2 bg-light text-muted small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCouleur">
                                            <i class="bi bi-plus-circle me-2"></i> Ajouter une nouvelle couleur personnalisée
                                        </button>
                                    </h2>
                                    <div id="collapseCouleur" class="accordion-collapse collapse" data-bs-parent="#accordionCouleur">
                                        <div class="accordion-body bg-light row g-2 border-top">
                                            <div class="col-8">
                                                <input type="text" class="form-control form-control-sm" name="nouvelle_couleur_nom" placeholder="Nom (Ex: Bleu Nuit)">
                                            </div>
                                            <div class="col-4">
                                                <input type="color" class="form-control form-control-sm form-control-color w-100" name="nouvelle_couleur_hex" value="#112233">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sélection des Tailles -->
                        <div class="mb-3">
                            <label class="form-label fw-bold d-block">Tailles disponibles *</label>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <?php foreach($tailles_db as $t): 
                                    $is_checked_size = in_array($t['nom'], $form_data['tailles']) ? 'checked' : '';
                                ?>
                                    <div>
                                        <input type="checkbox" class="size-checkbox" id="size_<?php echo $t['id']; ?>" name="tailles[]" value="<?php echo htmlspecialchars($t['nom']); ?>" <?php echo $is_checked_size; ?>>
                                        <label class="size-label" for="size_<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['nom']); ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Accordéon Ajout Taille -->
                            <div class="accordion accordion-flush border rounded-3 overflow-hidden" id="accordionTaille">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed py-2 bg-light text-muted small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTaille">
                                            <i class="bi bi-plus-circle me-2"></i> Créer une taille manquante (Ex: XXL, 44...)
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

                    <!-- Colonne Droite : Prix, Stock & Médias -->
                    <div class="col-md-5 border-start ps-md-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Catégorie *</label>
                            <select class="form-select bg-light" name="categorie_id" required>
                                <option value="" disabled <?php echo empty($form_data['categorie_id']) ? 'selected' : ''; ?>>Sélectionner une catégorie...</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>" <?php echo ($form_data['categorie_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['nom']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Prix Public et Prix Grossiste -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-bold">Prix public (DA) *</label>
                                <input type="number" class="form-control fw-bold bg-light" name="prix" min="0" step="0.01" placeholder="3500" value="<?php echo htmlspecialchars($form_data['prix']); ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-bold text-primary">Prix grossiste (DA)</label>
                                <input type="number" class="form-control fw-bold bg-light border-primary" name="prix_grossiste" min="0" step="0.01" placeholder="2800" value="<?php echo htmlspecialchars($form_data['prix_grossiste']); ?>">
                                <div class="form-text" style="font-size: 0.75rem;">Optionnel</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Stock initial *</label>
                            <input type="number" class="form-control bg-light" name="stock" min="0" placeholder="10" value="<?php echo htmlspecialchars($form_data['stock']); ?>" required>
                        </div>
                        
                        <!-- Téléchargement Photo Principale -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">Photo principale (Couverture) *</label>
                            <input type="file" class="form-control bg-light" id="mainImageInput" name="image" accept="image/*" required>
                            <div id="mainImagePreview" class="preview-zone mt-2"></div>
                        </div>

                        <!-- Téléchargement Galerie -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">Photos secondaires (Galerie)</label>
                            <input type="file" class="form-control bg-light" id="galleryImageInput" name="galerie[]" accept="image/*" multiple>
                            <div class="form-text small text-muted">Sélectionnez plusieurs angles ou vues portées.</div>
                            <div id="galleryImagePreview" class="preview-zone mt-2"></div>
                        </div>
                    </div>
                </div>

                <div class="text-end border-top pt-4 mt-4">
                    <button type="submit" class="btn btn-dark px-5 py-2.5 rounded-3 fw-bold">
                        <i class="bi bi-cloud-arrow-up me-2"></i> Publier l'article
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Script JS : Aperçu instantané des images chargées -->
<script>
// Aperçu Photo Principale
document.getElementById('mainImageInput').addEventListener('change', function(e) {
    const previewContainer = document.getElementById('mainImagePreview');
    previewContainer.innerHTML = '';
    
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(event) {
            const img = document.createElement('img');
            img.src = event.target.result;
            img.className = 'preview-thumb shadow-sm';
            img.style.width = '120px';
            img.style.height = '120px';
            previewContainer.appendChild(img);
        };
        reader.readAsDataURL(this.files[0]);
    }
});

// Aperçu Galerie d'images
document.getElementById('galleryImageInput').addEventListener('change', function(e) {
    const previewContainer = document.getElementById('galleryImagePreview');
    previewContainer.innerHTML = '';
    
    if (this.files) {
        Array.from(this.files).forEach(file => {
            const reader = new FileReader();
            reader.onload = function(event) {
                const img = document.createElement('img');
                img.src = event.target.result;
                img.className = 'preview-thumb shadow-sm';
                previewContainer.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
    }
});
</script>

</body>
</html>