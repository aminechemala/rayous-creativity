<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// Récupération des produits avec le nom de leur catégorie
$sql = "SELECT p.*, c.nom as categorie_nom 
        FROM products p 
        LEFT JOIN categories c ON p.categorie_id = c.id 
        ORDER BY p.id DESC";
$produits = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Liste des Produits | RAYOUS-CREATIVITY</title>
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

        /* Cards */
        .card { 
            border: 1px solid var(--card-border); 
            border-radius: 12px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            background: #fff;
        }

        /* Table */
        .table > :not(caption) > * > * { padding: 1rem 1rem; border-bottom-color: var(--card-border); }
        .table-hover tbody tr:hover { background-color: #f9fafb; }
        
        /* Image Preview & Galerie */
        .img-container {
            position: relative;
            width: 55px;
            height: 55px;
        }
        .product-img {
            width: 55px;
            height: 55px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--card-border);
        }
        .gallery-badge {
            position: absolute;
            bottom: -4px;
            right: -4px;
            background: rgba(0,0,0,0.75);
            color: #fff;
            font-size: 0.65rem;
            padding: 1px 5px;
            border-radius: 6px;
            font-weight: 600;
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
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1400px;">
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold m-0 text-dark">Gestion du Catalogue</h2>
            <a href="add_product.php" class="btn btn-dark rounded-3 fw-bold"><i class="bi bi-plus-lg me-2"></i>Ajouter un Produit</a>
        </div>

        <div class="card shadow-sm border-0 mb-5">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4" style="width: 80px;">Visuel</th>
                            <th>Modèle / Nom</th>
                            <th>Catégorie</th>
                            <th>Tarifs (Public / Grossiste)</th>
                            <th>Stock</th>
                            <th class="pe-4 text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($produits as $p): 
                            // Traitement de l'image (extraction de la 1ère image)
                            $images = !empty($p['image_url']) ? explode(',', $p['image_url']) : ['default-vêtement.jpg'];
                            $main_image = trim($images[0]);
                            if (empty($main_image)) {
                                $main_image = 'default-vêtement.jpg';
                            }
                            $nombre_images = count($images);
                        ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="img-container">
                                        <img src="../assets/images/products/<?php echo htmlspecialchars($main_image); ?>" 
                                             alt="Aperçu" class="product-img">
                                        <?php if ($nombre_images > 1): ?>
                                            <span class="gallery-badge" title="<?php echo $nombre_images; ?> photos au total">
                                                +<?php echo $nombre_images - 1; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars($p['nom']); ?></div>
                                    <div class="small text-muted text-truncate mb-1" style="max-width: 350px;">
                                        <?php echo htmlspecialchars($p['description']); ?>
                                    </div>
                                    <div class="small text-muted" style="font-size: 0.75rem;">
                                        <?php if (!empty($p['tailles'])): ?>
                                            <span class="me-2"><i class="bi bi-ruler me-1"></i><strong>Tailles:</strong> <?php echo htmlspecialchars($p['tailles']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($p['couleurs'])): ?>
                                            <span><i class="bi bi-palette me-1"></i><strong>Couleurs:</strong> <?php echo htmlspecialchars($p['couleurs']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <?php echo htmlspecialchars($p['categorie_nom'] ?? 'Non classé'); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">
                                        <?php echo number_format($p['prix'], 0, ',', ' '); ?> DA 
                                        <span class="badge bg-secondary text-white fw-normal" style="font-size: 0.6rem;">Public</span>
                                    </div>
                                    <?php if (!empty($p['prix_grossiste']) && $p['prix_grossiste'] > 0): ?>
                                        <div class="text-primary fw-semibold mt-1">
                                            <?php echo number_format($p['prix_grossiste'], 0, ',', ' '); ?> DA 
                                            <span class="badge bg-primary text-white fw-normal" style="font-size: 0.6rem;">Grossiste</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-muted small mt-1" style="font-size: 0.7rem;">Pas de tarif grossiste</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($p['stock'] <= 0): ?>
                                        <span class="badge bg-danger-subtle text-danger px-2.5 py-1.5 rounded-pill">Rupture de stock</span>
                                    <?php elseif ($p['stock'] <= 5): ?>
                                        <span class="badge bg-warning-subtle text-warning px-2.5 py-1.5 rounded-pill">Critique (<?php echo $p['stock']; ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success px-2.5 py-1.5 rounded-pill"><?php echo $p['stock']; ?> dispo(s)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-4 text-end">
                                    <div class="btn-group">
                                        <a href="edit_product.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-light border me-1" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <a href="delete_product.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-outline-danger" 
                                           onclick="return confirm('Êtes-vous sûr de vouloir retirer ce produit du catalogue ?');" title="Supprimer">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        
                        <?php if(empty($produits)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-box fs-2 d-block mb-2"></i>
                                    Aucun vêtement présent dans votre catalogue pour le moment.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>