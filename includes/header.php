<?php 
// On démarre la session si elle n'est pas déjà lancée (nécessaire pour panier et connexion)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Générer un token CSRF pour les sessions sans token (invités et connexions)
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        // En cas d'impossibilité, fallback léger
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
        }
    }
}

// Inclure la base de données si ce n'est pas déjà fait (pour récupérer le nombre de favoris)
if (!isset($pdo) && file_exists('config/db.php')) {
    require_once 'config/db.php';
}

// Inclure l'aide pour la gestion du panier
require_once __DIR__ . '/cart_helpers.php';

// Calcul du nombre d'articles distincts dans le panier (nombre de produits ajoutés)
$cart_count = function_exists('getCartItemCount') ? getCartItemCount() : getCartQuantity();

// Calcul du nombre de favoris pour l'utilisateur connecté
$favorites_count = 0;
if (isset($_SESSION['user_id']) && isset($pdo)) {
    try {
        $stmt_fav_count = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
        $stmt_fav_count->execute([$_SESSION['user_id']]);
        $favorites_count = $stmt_fav_count->fetchColumn();
    } catch (PDOException $e) {
        $favorites_count = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
    <title>RAYOUS-CREATIVITY | Mode Femme en Algérie</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <!-- Votre feuille de style personnalisée -->
    <link rel="stylesheet" href="assets/css/style.css">
        <!-- OneSignal Web Push SDK removed to avoid console errors when not configured -->
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm py-3">
        <div class="container">
            
            <!-- ================= PC (ORDINATEUR) ================= -->
            <div class="d-none d-lg-flex justify-content-between align-items-center w-100">
                <a class="navbar-brand fw-bold d-flex align-items-center gap-2 m-0" href="index.php" style="color: #d63384;">
                    <img src="assets/images/logo.jpg" alt="Logo" style="height: 40px; width: auto; object-fit: contain; border-radius: 8px;">
                    <span class="fs-3">RAYOUS-CREATIVITY</span>
                </a>

                <ul class="navbar-nav me-auto mb-0 ms-4 fs-5">
                    <li class="nav-item"><a class="nav-link" href="index.php">Accueil</a></li>
                    <li class="nav-item"><a class="nav-link" href="shop.php">Boutique</a></li>
                </ul>

                <ul class="navbar-nav align-items-center fs-5 mb-0">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li class="nav-item me-3">
                            <a class="nav-link fw-bold text-dark" href="favorites.php">
                                <i class="bi bi-heart text-danger"></i> <span id="nav-favorites-count"><?php echo $favorites_count; ?></span>
                            </a>
                        </li>
                    <?php endif; ?>

                    <!-- Compteur Panier PC (avec id ET classe explicites) -->
                    <li class="nav-item me-3 position-relative">
                        <a class="nav-link fw-bold position-relative" href="cart.php" style="color: #d63384;">
                            <i class="bi bi-cart3"></i>
                            <span id="nav-cart-count" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger cart-count" style="font-size: 0.5rem;"><?php echo $cart_count; ?></span>
                        </a>
                    </li>
                    
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle btn btn-outline-dark btn-sm px-3 ms-2 text-dark fs-6" href="#" id="navbarDropdownPC" role="button" data-bs-toggle="dropdown" style="border-radius: 20px;">
                                <i class="bi bi-person"></i> <?php echo htmlspecialchars($_SESSION['user_nom'] ?? 'Mon Compte'); ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle me-2"></i> Mon Compte</a></li>
                                <li><a class="dropdown-item" href="mes_commandes.php"><i class="bi bi-box-seam me-2"></i> Mes Commandes</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                                    <li><a class="dropdown-item fw-bold text-primary" href="admin/index.php"><i class="bi bi-speedometer2 me-2"></i> Administration</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                <?php endif; ?>
                                <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Déconnexion</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link fs-6" href="login.php">Connexion</a>
                        </li>
                        <li class="nav-item">
                            <a class="btn text-white btn-sm ms-2 px-3 fs-6" href="register.php" style="background-color: #d63384; border-radius: 20px;">S'inscrire</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>


            <!-- ================= MOBILE (SMARTPHONE) ================= -->
            <div class="d-lg-none w-100">
                <div class="d-flex justify-content-between align-items-center w-100">
                    <a class="navbar-brand fw-bold d-flex align-items-center gap-1 m-0" href="index.php" title="Accueil" style="color: #d63384; max-width: 55%;">
                        <img src="assets/images/logo.jpg" alt="Logo" style="height: 28px; width: auto; object-fit: contain; border-radius: 6px;">
                        <span style="font-size: 0.72rem; line-height: 1.1; display: inline-block;">RAYOUS-CREATIVITY</span>
                    </a>

                    <div class="d-flex align-items-center gap-1">
                        <a class="nav-link text-dark p-1" href="index.php" title="Accueil" style="font-size: 1.1rem;">
                            <i class="bi bi-house" style="color: #d63384;"></i>
                        </a>

                        <!-- Compteur Panier Mobile (avec id ET classe explicites) -->
                        <a class="nav-link position-relative text-dark p-1" href="cart.php" title="Panier" style="color: #d63384; font-size: 1.1rem;">
                            <i class="bi bi-cart3" style="color: #d63384;"></i> 
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger cart-count" style="font-size: 0.5rem;" id="mobile-cart-count"><?php echo $cart_count; ?></span>
                        </a>

                        <button class="navbar-toggler p-1 m-0" type="button" data-bs-toggle="collapse" data-bs-target="#menuMobileCollapse" aria-controls="menuMobileCollapse" aria-expanded="false" aria-label="Toggle navigation">
                            <span class="navbar-toggler-icon" style="width: 1rem; height: 1rem;"></span>
                        </button>
                    </div>
                </div>

                <div class="collapse navbar-collapse mt-2 pt-2 border-top" id="menuMobileCollapse">
                    <ul class="navbar-nav fs-5">
                        <li class="nav-item"><a class="nav-link py-2" href="shop.php"><i class="bi bi-shop me-2" style="color: #d63384;"></i> Boutique</a></li>
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <li class="nav-item"><a class="nav-link py-2" href="favorites.php"><i class="bi bi-heart text-danger me-2"></i> Mes Favoris (<?php echo $favorites_count; ?>)</a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <li class="nav-item"><a class="nav-link py-2" href="account.php"><i class="bi bi-person-circle me-2" style="color: #d63384;"></i> Mon Compte</a></li>
                            <li class="nav-item"><a class="nav-link py-2" href="mes_commandes.php"><i class="bi bi-box-seam me-2 text-primary"></i> Mes Commandes</a></li>
                            <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                                <li class="nav-item"><a class="nav-link py-2 text-primary fw-bold" href="admin/index.php"><i class="bi bi-speedometer2 me-2"></i> Administration</a></li>
                            <?php endif; ?>
                            <li class="nav-item"><a class="nav-link py-2 text-danger fw-bold" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Déconnexion (<?php echo htmlspecialchars($_SESSION['user_nom'] ?? ''); ?>)</a></li>
                        <?php else: ?>
                            <li class="nav-item"><a class="nav-link py-2" href="login.php"><i class="bi bi-person me-2"></i> Connexion</a></li>
                            <li class="nav-item py-1">
                                <a class="btn text-white w-100 py-2" href="register.php" style="background-color: #d63384; border-radius: 20px;">S'inscrire</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>

        </div>
    </nav>

    <main class="container mt-5 mb-5">
        <!-- Contenu de la page -->
    </main>

</body>
</html>