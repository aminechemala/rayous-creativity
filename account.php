<?php
/**
 * Page Mon Compte - RAYOUS-CREATIVITY
 * -------------------------------------------------------------------------
 * Conforme au design de la boutique, responsive et connecté à la base de données.
 * Utilise la structure exacte de la table 'users'.
 */

session_start();
require_once 'config/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Redirection vers la page de connexion si l'utilisateur n'est pas connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$is_grossiste = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'grossiste');
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

// 1. Récupération des informations de l'utilisateur connecté
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// 2. Récupération des favoris et produits favoris
$user_favorites = [];
$favorites_products = [];
try {
    $stmt_favs = $pdo->prepare("SELECT product_id FROM favorites WHERE user_id = ?");
    $stmt_favs->execute([$user_id]);
    $user_favorites = $stmt_favs->fetchAll(PDO::FETCH_COLUMN);

    $stmt_fav_prod = $pdo->prepare("SELECT p.*, c.nom AS nom_categorie FROM favorites f JOIN products p ON f.product_id = p.id LEFT JOIN categories c ON p.categorie_id = c.id WHERE f.user_id = ?");
    $stmt_fav_prod->execute([$user_id]);
    $favorites_products = $stmt_fav_prod->fetchAll();
} catch (PDOException $e) {
    // Table favorites absente ou structure différente
}

// 3. Récupération des commandes et calculs statistiques (Tableau de bord)
$orders = [];
$total_spent = 0;
$total_products_purchased = 0;
try {
    $stmt_orders = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
    $stmt_orders->execute([$user_id]);
    $orders = $stmt_orders->fetchAll();

    foreach ($orders as $ord) {
        $total_spent += (float)($ord['total_amount'] ?? $ord['total'] ?? 0);
    }

    $stmt_items = $pdo->prepare("SELECT SUM(oi.quantity) as total_qty FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE o.user_id = ?");
    $stmt_items->execute([$user_id]);
    $qty_res = $stmt_items->fetch();
    $total_products_purchased = (int)($qty_res['total_qty'] ?? 0);
} catch (PDOException $e) {
    // Table orders / order_items absente ou structure différente
}

// Inclusion de l'en-tête de la boutique
include 'includes/header.php';
?>

<!-- Styles personnalisés pour la page Mon Compte -->
<style>
    body {
        background-color: #f7f4ef !important; 
    }
    
    .scroll-animate {
        opacity: 0;
        transform: translateY(20px);
        transition: opacity 0.5s ease, transform 0.5s ease;
    }
    .scroll-animate.is-visible {
        opacity: 1;
        transform: translateY(0);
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

    .account-card {
        border: 1px solid #e2ded8 !important;
        background-color: #ffffff;
        border-radius: 1rem;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    }

    .account-sidebar {
        position: sticky;
        top: 90px;
    }
    .account-nav-link {
        color: #495057;
        font-weight: 500;
        padding: 12px 18px;
        border-radius: 0.75rem;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
        text-decoration: none;
        margin-bottom: 6px;
    }
    .account-nav-link:hover, .account-nav-link.active {
        background-color: #fde6f2;
        color: #d63384;
    }
    .account-nav-link i {
        font-size: 1.2rem;
        margin-right: 12px;
    }
    .account-nav-link.text-danger:hover {
        background-color: #f8d7da;
        color: #dc3545 !important;
    }

    .kpi-card {
        border: 1px solid #e2ded8;
        border-radius: 1rem;
        background: #ffffff;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    .kpi-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 20px rgba(0,0,0,0.05);
    }
    .kpi-icon {
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        background-color: #fde6f2;
        color: #d63384;
        font-size: 1.5rem;
    }

    .account-section {
        display: none;
    }
    .account-section.active-section {
        display: block;
    }
</style>

<!-- NOTIFICATION TOAST FLOTTANTE -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1100">
    <div id="toast-notification" class="toast align-items-center text-white bg-dark border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body fw-semibold" id="toast-message">
                Action effectuée avec succès !
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<div class="container py-4 py-md-5">
    
    <!-- EN-TÊTE : CARTE DE BIENVENUE -->
    <div class="row mb-4 scroll-animate">
        <div class="col-12">
            <div class="account-card p-4 p-md-4 d-flex flex-column flex-md-row align-items-center justify-content-between gap-4">
                <div class="d-flex align-items-center gap-4 text-center text-md-start flex-column flex-md-row">
                    <div class="position-relative">
                        <img src="assets/images/default-avatar.png" 
                             alt="Avatar" 
                             class="rounded-circle shadow-sm" 
                             style="width: 90px; height: 90px; object-fit: cover; border: 3px solid #fde6f2;"
                             onerror="this.onerror=null; this.src='https://via.placeholder.com/90?text=👤';">
                        <span class="position-absolute bottom-0 end-0 bg-success border border-white rounded-circle p-1" title="En ligne" style="width: 14px; height: 14px;"></span>
                    </div>
                    <div>
                        <h3 class="fw-bold text-dark mb-1">
                            <?php echo htmlspecialchars($user['nom_complet'] ?? 'Client'); ?>
                        </h3>
                        <p class="text-muted mb-2 small"><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($user['email']); ?></p>
                        <div class="d-flex flex-wrap gap-2 justify-content-center justify-content-md-start">
                            <?php if ($is_admin): ?>
                                <span class="badge bg-dark px-3 py-1 rounded-pill">Administrateur</span>
                            <?php endif; ?>
                            <span class="badge <?php echo $is_grossiste ? 'bg-primary' : 'bg-secondary'; ?> px-3 py-1 rounded-pill">
                                <?php echo $is_grossiste ? 'Compte Grossiste' : 'Compte Client'; ?>
                            </span>
                            <?php if (!empty($user['created_at'])): ?>
                                <span class="badge bg-light text-muted border px-3 py-1 rounded-pill">
                                    Inscrit le <?php echo date('d/m/Y', strtotime($user['created_at'])); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 justify-content-center">
                    <?php if ($is_admin): ?>
                        <a href="admin/index.php" class="btn btn-dark rounded-pill px-4 py-2 fw-semibold shadow-sm text-decoration-none">
                            <i class="bi bi-speedometer2 me-2"></i> Administration
                        </a>
                    <?php endif; ?>
                    <button class="btn btn-pink rounded-pill px-4 py-2 fw-semibold shadow-sm" onclick="switchSection('profil', document.getElementById('nav-profil'))">
                        <i class="bi bi-pencil-square me-2"></i> Modifier mon profil
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- CORPS DE LA PAGE : MENU LATÉRAL ET CONTENU -->
    <div class="row g-4">
        
        <!-- MENU LATÉRAL -->
        <div class="col-lg-3 scroll-animate">
            <div class="account-card p-3 account-sidebar">
                <nav class="nav flex-column">
                    <a href="#dashboard" class="account-nav-link active" id="nav-dashboard" onclick="switchSection('dashboard', this); return false;">
                        <i class="bi bi-speedometer2"></i> Tableau de bord
                    </a>
                    <a href="#profil" class="account-nav-link" id="nav-profil" onclick="switchSection('profil', this); return false;">
                        <i class="bi bi-person"></i> Mon profil
                    </a>
                    <a href="#commandes" class="account-nav-link" id="nav-commandes" onclick="switchSection('commandes', this); return false;">
                        <i class="bi bi-box-seam"></i> Mes commandes
                        <?php if(count($orders) > 0): ?>
                            <span class="badge bg-secondary ms-auto rounded-pill"><?php echo count($orders); ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="#favoris" class="account-nav-link" id="nav-favoris" onclick="switchSection('favoris', this); return false;">
                        <i class="bi bi-heart"></i> Mes favoris
                        <?php if(count($user_favorites) > 0): ?>
                            <span class="badge bg-danger ms-auto rounded-pill"><?php echo count($user_favorites); ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="#securite" class="account-nav-link" id="nav-securite" onclick="switchSection('securite', this); return false;">
                        <i class="bi bi-shield-lock"></i> Sécurité
                    </a>

                    <?php if ($is_admin): ?>
                        <hr class="text-muted my-2">
                        <a href="admin/index.php" class="account-nav-link text-dark fw-bold" style="background-color: #f1f2f4;">
                            <i class="bi bi-gear-fill me-2" style="color: #d63384;"></i> Panneau Admin
                        </a>
                    <?php endif; ?>

                    <hr class="text-muted my-2">
                    <a href="logout.php" class="account-nav-link text-danger">
                        <i class="bi bi-box-arrow-right"></i> Déconnexion
                    </a>
                </nav>
            </div>
        </div>

        <!-- CONTENU PRINCIPAL -->
        <div class="col-lg-9">

            <!-- 1. TABLEAU DE BORD -->
            <div id="section-dashboard" class="account-section active-section scroll-animate">
                <h4 class="fw-bold text-dark mb-3">Tableau de bord</h4>
                <p class="text-muted mb-4">Bienvenue dans votre espace client RAYOUS-CREATIVITY.</p>
                
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-4">
                        <div class="kpi-card p-3 h-100 d-flex align-items-center gap-3">
                            <div class="kpi-icon"><i class="bi bi-bag-check"></i></div>
                            <div>
                                <h6 class="text-muted small mb-1">Commandes</h6>
                                <h4 class="fw-bold text-dark mb-0"><?php echo count($orders); ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="kpi-card p-3 h-100 d-flex align-items-center gap-3">
                            <div class="kpi-icon"><i class="bi bi-heart-fill"></i></div>
                            <div>
                                <h6 class="text-muted small mb-1">Favoris</h6>
                                <h4 class="fw-bold text-dark mb-0"><?php echo count($user_favorites); ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="kpi-card p-3 h-100 d-flex align-items-center gap-3">
                            <div class="kpi-icon"><i class="bi bi-basket"></i></div>
                            <div>
                                <h6 class="text-muted small mb-1">Articles achetés</h6>
                                <h4 class="fw-bold text-dark mb-0"><?php echo $total_products_purchased; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-6">
                        <div class="kpi-card p-3 h-100 d-flex align-items-center gap-3">
                            <div class="kpi-icon"><i class="bi bi-cash-stack"></i></div>
                            <div>
                                <h6 class="text-muted small mb-1">Total dépensé</h6>
                                <h4 class="fw-bold text-dark mb-0"><?php echo number_format($total_spent, 0, ',', ' '); ?> DA</h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="kpi-card p-3 h-100 d-flex align-items-center gap-3">
                            <div class="kpi-icon"><i class="bi bi-clock-history"></i></div>
                            <div>
                                <h6 class="text-muted small mb-1">Dernière commande</h6>
                                <h6 class="fw-bold text-dark mb-0">
                                    <?php if (!empty($orders)): ?>
                                        #<?php echo $orders[0]['id']; ?> (<?php echo date('d/m/Y', strtotime($orders[0]['created_at'])); ?>)
                                    <?php else: ?>
                                        Aucune commande passée
                                    <?php endif; ?>
                                </h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. MON PROFIL -->
            <div id="section-profil" class="account-section scroll-animate">
                <div class="account-card p-4">
                    <h4 class="fw-bold text-dark mb-3">Mon Profil</h4>
                    <p class="text-muted mb-4">Mettez à jour vos informations personnelles.</p>
                    
                    <form action="update_profile.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Nom complet</label>
                                <input type="text" name="nom_complet" class="form-control" value="<?php echo htmlspecialchars($user['nom_complet'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Adresse e-mail</label>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Téléphone</label>
                                <input type="text" name="telephone" class="form-control" value="<?php echo htmlspecialchars($user['telephone'] ?? ''); ?>" placeholder="Ex: 0550000000">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Adresse</label>
                                <textarea name="adresse" class="form-control" rows="2" placeholder="Votre adresse"><?php echo htmlspecialchars($user['adresse'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-12 mt-4">
                                <button type="submit" class="btn btn-pink rounded-pill px-4 py-2 fw-semibold">Enregistrer les modifications</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- 3. MES COMMANDES -->
            <div id="section-commandes" class="account-section scroll-animate">
                <div class="account-card p-4">
                    <h4 class="fw-bold text-dark mb-3">Mes Commandes</h4>
                    <?php if (!empty($orders)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Commande</th>
                                        <th>Date</th>
                                        <th>Montant</th>
                                        <th>Statut</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($orders as $ord): ?>
                                        <tr>
                                            <td class="fw-bold text-dark">#<?php echo $ord['id']; ?></td>
                                            <td><?php echo date('d/m/Y H:i', strtotime($ord['created_at'])); ?></td>
                                            <td class="fw-bold" style="color: #d63384;"><?php echo number_format($ord['total_amount'] ?? $ord['total'] ?? 0, 0, ',', ' '); ?> DA</td>
                                            <td>
                                                <?php 
                                                    $status = $ord['status'] ?? 'En attente';
                                                    $badge_bg = 'bg-warning text-dark';
                                                    if (in_array(strtolower($status), ['validée', 'payée', 'livrée'])) $badge_bg = 'bg-success';
                                                    if (in_array(strtolower($status), ['annulée'])) $badge_bg = 'bg-danger';
                                                ?>
                                                <span class="badge <?php echo $badge_bg; ?>"><?php echo ucfirst($status); ?></span>
                                            </td>
                                            <td class="text-end">
                                                <a href="order_details.php?id=<?php echo $ord['id']; ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                                                    <i class="bi bi-eye me-1"></i> Détails
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted py-3">Vous n'avez passé aucune commande pour le moment.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4. MES FAVORIS -->
            <div id="section-favoris" class="account-section scroll-animate">
                <div class="account-card p-4">
                    <h4 class="fw-bold text-dark mb-3">Mes Favoris</h4>
                    <?php if (!empty($favorites_products)): ?>
                        <div class="row g-3">
                            <?php foreach($favorites_products as $produit): ?>
                                <?php 
                                    $images = [];
                                    $raw_images = $produit['image_url'] ?? '';
                                    if (!empty($raw_images)) {
                                        $decoded_json = json_decode($raw_images, true);
                                        $images = is_array($decoded_json) ? array_filter($decoded_json) : array_filter(array_map('trim', explode(',', $raw_images)));
                                    }
                                    $img_url = !empty($images[0]) ? "assets/images/products/" . $images[0] : "assets/images/products/placeholder.jpg";
                                    $prix_eff = ($is_grossiste && !empty($produit['prix_grossiste']) && (float)$produit['prix_grossiste'] > 0) ? (float)$produit['prix_grossiste'] : (float)$produit['prix'];
                                ?>
                                <div class="col-md-4">
                                    <div class="card h-100 border rounded-3 overflow-hidden shadow-sm">
                                        <div style="height: 180px; background: #f8f9fa;">
                                            <img src="<?php echo htmlspecialchars($img_url); ?>" alt="" class="w-100 h-100 object-fit-cover" onerror="this.src='https://via.placeholder.com/200?text=Produit';">
                                        </div>
                                        <div class="card-body p-3 d-flex flex-column">
                                            <h6 class="fw-bold text-dark text-truncate mb-1"><?php echo htmlspecialchars($produit['nom']); ?></h6>
                                            <p class="fw-bold mb-2" style="color: #d63384;"><?php echo number_format($prix_eff, 0, ',', ' '); ?> DA</p>
                                            <div class="mt-auto d-flex gap-2">
                                                <form action="cart.php" method="post" class="m-0 flex-grow-1">
                                                    <input type="hidden" name="action" value="add">
                                                    <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                                    <button type="submit" class="btn btn-sm btn-pink w-100 rounded-pill">Ajouter</button>
                                                </form>
                                                <form action="toggle_favorite.php" method="post" class="m-0">
                                                    <input type="hidden" name="id" value="<?php echo $produit['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted py-3">Votre liste de favoris est vide.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 5. SÉCURITÉ -->
            <div id="section-securite" class="account-section scroll-animate">
                <div class="account-card p-4">
                    <h4 class="fw-bold text-dark mb-3">Sécurité</h4>
                    <p class="text-muted mb-4">Modifiez votre mot de passe.</p>
                    
                    <form action="update_password.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Ancien mot de passe</label>
                                <input type="password" name="old_password" class="form-control" required>
                                <div class="mt-1">
                                    <a href="forgot-password.php" class="text-muted small text-decoration-underline">Vous avez oublié votre ancien mot de passe ?</a>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nouveau mot de passe</label>
                                <input type="password" name="new_password" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Confirmer le nouveau mot de passe</label>
                                <input type="password" name="confirm_password" class="form-control" required>
                            </div>
                            <div class="col-12 mt-4">
                                <button type="submit" class="btn btn-pink rounded-pill px-4 py-2 fw-semibold">Mettre à jour le mot de passe</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Script de bascule des sections et gestion des ancres -->
<script>
    function switchSection(sectionId, element) {
        document.querySelectorAll('.account-section').forEach(sec => sec.classList.remove('active-section'));
        document.querySelectorAll('.account-nav-link').forEach(link => link.classList.remove('active'));

        const target = document.getElementById('section-' + sectionId);
        if (target) {
            target.classList.add('active-section');
        }
        if (element) {
            element.classList.add('active');
        }
        window.history.pushState(null, null, '#' + sectionId);
    }

    window.addEventListener('DOMContentLoaded', () => {
        const hash = window.location.hash.substring(1);
        if (hash) {
            const link = document.getElementById('nav-' + hash);
            if (link) {
                switchSection(hash, link);
            }
        }

        // Animation d'apparition
        document.querySelectorAll('.scroll-animate').forEach(el => el.classList.add('is-visible'));

        // Gestion des messages de session (Toast)
        <?php if (isset($_SESSION['success_message'])): ?>
            document.getElementById('toast-message').innerText = "<?php echo addslashes($_SESSION['success_message']); ?>";
            document.getElementById('toast-notification').classList.replace('bg-dark', 'bg-success');
            new bootstrap.Toast(document.getElementById('toast-notification')).show();
            <?php unset($_SESSION['success_message']); ?>
        <?php elseif (isset($_SESSION['error_message'])): ?>
            document.getElementById('toast-message').innerText = "<?php echo addslashes($_SESSION['error_message']); ?>";
            document.getElementById('toast-notification').classList.replace('bg-dark', 'bg-danger');
            new bootstrap.Toast(document.getElementById('toast-notification')).show();
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>
    });
</script>

<?php include 'includes/footer.php'; ?>