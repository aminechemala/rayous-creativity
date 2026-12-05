<?php
session_start();

// 1. Vérification des accès : Seul le Confirmateur ou l'Admin peut accéder à cette page
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['confirmateur', 'admin'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// --- 2. GESTION DE LA RECHERCHE ET DES FILTRES DE STOCK ---
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$stock_filter = isset($_GET['stock_filter']) ? trim($_GET['stock_filter']) : '';

$sql = "SELECT * FROM products WHERE 1=1";
$params = [];

if (!empty($search_query)) {
    $sql .= " AND (nom LIKE ? OR description LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}

if ($stock_filter === 'rupture') {
    $sql .= " AND stock <= 0";
} elseif ($stock_filter === 'faible') {
    $sql .= " AND stock > 0 AND stock <= 5";
} elseif ($stock_filter === 'disponible') {
    $sql .= " AND stock > 5";
}

$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$produits = $stmt->fetchAll();

// Statistiques rapides pour les filtres
$total_produits = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$total_rupture = $pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 0")->fetchColumn();
$total_faible = $pdo->query("SELECT COUNT(*) FROM products WHERE stock > 0 AND stock <= 5")->fetchColumn();

// Fonction Helper pour récupérer le chemin correct de l'image
function getProductImagePath($img) {
    $img = trim($img);
    if (empty($img)) return '../assets/images/products/placeholder.jpg';
    if (strpos($img, 'http://') === 0 || strpos($img, 'https://') === 0) return $img;
    if (strpos($img, 'assets/') === 0) return '../' . $img;
    if (strpos($img, 'uploads/') === 0) return '../' . $img;
    return '../assets/images/products/' . $img;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultation des Stocks - Confirmateur | RAYOUS-CREATIVITY</title>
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

        .card { 
            border: 1px solid var(--card-border); 
            border-radius: 12px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            background: #fff;
        }

        .fade-in { animation: fadeIn 0.5s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

        .product-img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--card-border);
        }

        .badge-status { padding: 5px 12px; border-radius: 20px; font-weight: 500; font-size: 0.85rem; display: inline-block; }
        .bg-soft-success { background-color: #e8f5e9; color: #2e7d32; }
        .bg-soft-warning { background-color: #fff8e1; color: #f57c00; }
        .bg-soft-danger { background-color: #ffebee; color: #c62828; }

        .table > :not(caption) > * > * { padding: 0.85rem 1rem; border-bottom-color: var(--card-border); }
        .form-control, .form-select { border-color: var(--card-border); border-radius: 8px; box-shadow: none; }
        .filter-btn { border-radius: 20px; font-size: 0.85rem; font-weight: 500; padding: 6px 14px; }

        @media (min-width: 768px) {
            .mobile-header-bar { display: none; }
        }
        @media (max-width: 767.98px) {
            .mobile-header-bar { display: flex; }
        }
    </style>
</head>
<body>

<!-- Navbar Mobile / Header -->
<div class="mobile-header-bar bg-white border-bottom p-3 justify-content-between align-items-center sticky-top">
    <h5 class="m-0 fw-bold">RAYOUS. <span class="fs-6 text-muted fw-normal">Confirmateur</span></h5>
    <button class="btn btn-dark btn-sm rounded-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu">
        <i class="bi bi-list fs-5"></i>
    </button>
</div>

<!-- Offcanvas Sidebar Mobile -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="mobileMenu">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold">RAYOUS. Confirmateur</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-0">
        <div class="sidebar border-0 min-vh-100 pt-2">
            <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
            <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
            <a href="products.php" class="active"><i class="bi bi-box"></i> Consulter Stocks</a>
            <div class="mt-4 pt-4 border-top">
                <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
                <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
            </div>
        </div>
    </div>
</div>

<div class="d-flex">
    <!-- Sidebar Desktop -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS. <span class="fs-6 d-block text-muted fw-normal">Confirmateur</span></h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="products.php" class="active"><i class="bi bi-box"></i> Consulter Stocks</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-3 p-md-5 mx-auto fade-in" style="max-width: 1400px;">
        
        <div class="d-flex justify-content-between align-items-center mb-4 d-none d-md-flex">
            <div>
                <h2 class="fw-bold m-0 text-dark">Consultation des Stocks</h2>
                <small class="text-muted">Vérifiez la disponibilité des articles en temps réel avant de valider les commandes</small>
            </div>
            <a href="index.php" class="btn btn-outline-dark btn-sm rounded-3">
                <i class="bi bi-arrow-left me-1"></i> Retour au tableau de bord
            </a>
        </div>

        <!-- Bouton retour mobile simplifié -->
        <div class="mb-3 d-md-none">
            <a href="index.php" class="btn btn-outline-dark btn-sm rounded-3">
                <i class="bi bi-arrow-left me-1"></i> Retour au tableau de bord
            </a>
        </div>

        <!-- Filtres et Recherche de Stocks -->
        <div class="card p-3 mb-4">
            <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                <div class="d-flex flex-wrap gap-2">
                    <a href="products.php" class="btn filter-btn <?php echo empty($stock_filter) ? 'btn-dark' : 'btn-outline-dark'; ?>">
                        Tous <span class="badge bg-secondary ms-1"><?php echo $total_produits; ?></span>
                    </a>
                    <a href="products.php?stock_filter=rupture" class="btn filter-btn <?php echo $stock_filter == 'rupture' ? 'btn-danger' : 'btn-outline-danger'; ?>">
                        En rupture <span class="badge bg-danger ms-1"><?php echo $total_rupture; ?></span>
                    </a>
                    <a href="products.php?stock_filter=faible" class="btn filter-btn <?php echo $stock_filter == 'faible' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark'; ?>">
                        Stock faible (≤ 5) <span class="badge bg-warning text-dark ms-1"><?php echo $total_faible; ?></span>
                    </a>
                </div>

                <!-- Formulaire de recherche -->
                <form action="" method="GET" class="d-flex gap-2 w-100 w-md-auto">
                    <?php if(!empty($stock_filter)): ?>
                        <input type="hidden" name="stock_filter" value="<?php echo htmlspecialchars($stock_filter); ?>">
                    <?php endif; ?>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search_query); ?>" class="form-control form-control-sm flex-grow-1" placeholder="Rechercher un produit..." style="min-width: 200px;">
                    <button type="submit" class="btn btn-sm btn-dark px-3 rounded-3"><i class="bi bi-search"></i></button>
                    <?php if(!empty($search_query) || !empty($stock_filter)): ?>
                        <a href="products.php" class="btn btn-sm btn-outline-secondary rounded-3" title="Réinitialiser"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Tableau des Produits et Stocks -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 ps-md-4" style="width: 60px;">Img</th>
                            <th>Nom du produit</th>
                            <th>Prix</th>
                            <th>Stock</th>
                            <th class="pe-3 pe-md-4 text-end">Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($produits as $prod): ?>
                            <?php 
                                $raw_imgs = $prod['image_url'] ?? ($prod['image'] ?? '');
                                $first_img = '';
                                if (!empty($raw_imgs)) {
                                    $decoded = json_decode($raw_imgs, true);
                                    if (is_array($decoded) && !empty($decoded)) {
                                        $first_img = $decoded[0];
                                    } else {
                                        $first_img = trim(explode(',', $raw_imgs)[0]);
                                    }
                                }
                                $img_src = getProductImagePath($first_img);
                            ?>
                            <tr>
                                <td class="ps-3 ps-md-4">
                                    <img src="<?php echo htmlspecialchars($img_src); ?>" alt="produit" class="product-img" onerror="this.src='../assets/images/products/placeholder.jpg'">
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?php echo htmlspecialchars($prod['nom']); ?></div>
                                    <div class="small text-muted text-truncate d-none d-sm-block" style="max-width: 350px;"><?php echo htmlspecialchars($prod['description'] ?? ''); ?></div>
                                </td>
                                <td class="fw-bold text-dark text-nowrap"><?php echo number_format($prod['prix'], 0, ',', ' '); ?> DA</td>
                                <td>
                                    <span class="fw-bold fs-6 <?php echo $prod['stock'] <= 0 ? 'text-danger' : ($prod['stock'] <= 5 ? 'text-warning' : 'text-success'); ?>">
                                        <?php echo (int)$prod['stock']; ?>
                                    </span>
                                </td>
                                <td class="pe-3 pe-md-4 text-end">
                                    <?php 
                                    if ($prod['stock'] <= 0) {
                                        echo '<span class="badge-status bg-soft-danger"><i class="bi bi-x-circle me-1"></i> Rupture</span>';
                                    } elseif ($prod['stock'] <= 5) {
                                        echo '<span class="badge-status bg-soft-warning"><i class="bi bi-exclamation-triangle me-1"></i> Faible</span>';
                                    } else {
                                        echo '<span class="badge-status bg-soft-success"><i class="bi bi-check-circle me-1"></i> Dispo</span>';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if(empty($produits)): ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted">Aucun produit trouvé.</td></tr>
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