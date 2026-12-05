<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

// Génération du token CSRF pour sécuriser les actions
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "";

// 1. Logique pour AJOUTER une catégorie
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Erreur de validation du formulaire (CSRF invalid).");
    }

    $nom = trim($_POST['nom']);
    if (!empty($nom)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO categories (nom) VALUES (?)");
            if ($stmt->execute([$nom])) {
                $_SESSION['flash_message'] = "La catégorie a été ajoutée avec succès.";
                $_SESSION['flash_type'] = "success";
                header('Location: categories.php');
                exit;
            }
        } catch (PDOException $e) {
            $message = "Cette catégorie existe déjà ou une erreur s'est produite.";
            $message_type = "danger";
        }
    } else {
        $message = "Le nom de la catégorie ne peut pas être vide.";
        $message_type = "warning";
    }
}

// 2. Logique pour MODIFIER / ÉDITER une catégorie
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'modifier') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Erreur de validation du formulaire (CSRF invalid).");
    }

    $id = (int)$_POST['id'];
    $nom = trim($_POST['nom']);

    if ($id > 0 && !empty($nom)) {
        try {
            $stmt = $pdo->prepare("UPDATE categories SET nom = ? WHERE id = ?");
            if ($stmt->execute([$nom, $id])) {
                $_SESSION['flash_message'] = "La catégorie a été modifiée avec succès.";
                $_SESSION['flash_type'] = "success";
                header('Location: categories.php');
                exit;
            }
        } catch (PDOException $e) {
            $message = "Une erreur s'est produite lors de la modification.";
            $message_type = "danger";
        }
    } else {
        $message = "Veuillez indiquer un nom valide.";
        $message_type = "warning";
    }
}

// 3. Logique pour SUPPRIMER une catégorie
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'supprimer') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Erreur de validation du formulaire (CSRF invalid).");
    }

    $id = (int)$_POST['id'];
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        
        $_SESSION['flash_message'] = "Catégorie supprimée avec succès.";
        $_SESSION['flash_type'] = "success";
        header('Location: categories.php');
        exit;
    }
}

// Récupération des messages flash (après redirection)
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    $message_type = $_SESSION['flash_type'];
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// 4. Récupération des catégories
$categories = $pdo->query("SELECT * FROM categories ORDER BY nom ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Gestion des Catégories | RAYOUS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --sidebar-hover: #f1f2f4; --card-border: #dfe3e8; --text-main: #212b36; --text-muted: #637381; --primary-btn: #000000; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: var(--primary-btn); font-weight: 800; }
        .sidebar a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover { background-color: var(--sidebar-hover); color: var(--text-main); }
        .sidebar .active { background-color: var(--sidebar-hover); color: var(--primary-btn); font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; }
        .table > :not(caption) > * > * { padding: 1rem 1rem; border-bottom-color: var(--card-border); }
        .search-input-group { max-width: 300px; }
    </style>
</head>
<body>

<div class="d-flex">
    <!-- Sidebar -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php" class="active"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="add_product.php"><i class="bi bi-plus-square-dotted"></i> Ajouter Produit</a>
        <a href="manage_users.php"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1300px;">
        <h2 class="fw-bold text-dark mb-4">Gestion des Catégories</h2>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> rounded-3 shadow-sm mb-4 alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Formulaire d'ajout -->
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 p-4">
                    <h5 class="fw-bold mb-3 text-dark">Nouvelle catégorie</h5>
                    <form action="categories.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label small text-muted">Nom de la catégorie</label>
                            <input type="text" name="nom" class="form-control rounded-3" placeholder="Ex: Robes de soirée" required>
                        </div>
                        <button type="submit" name="ajouter" class="btn btn-dark w-100 rounded-3 fw-bold">Créer la catégorie</button>
                    </form>
                </div>
            </div>

            <!-- Liste des catégories avec barre de recherche -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white border-bottom-0 pt-3 px-4 pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="fw-bold text-dark mb-0">Toutes les catégories</h5>
                        
                        <!-- Barre de Recherche Directe -->
                        <div class="input-group search-input-group">
                            <span class="input-group-text bg-light border-end-0 rounded-start-3 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="searchInput" class="form-control bg-light border-start-0 rounded-end-3" placeholder="Rechercher une catégorie...">
                        </div>
                    </div>

                    <div class="card-body p-0 table-responsive mt-3">
                        <table class="table align-middle mb-0" id="categoriesTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">ID</th>
                                    <th>Nom de la catégorie</th>
                                    <th class="pe-4 text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $cat): ?>
                                    <tr class="category-row">
                                        <td class="ps-4 text-muted">#<?php echo $cat['id']; ?></td>
                                        <td class="fw-semibold text-dark category-name"><?php echo htmlspecialchars($cat['nom']); ?></td>
                                        <td class="pe-4 text-end">
                                            <!-- Bouton Éditer (Ouvre Modal) -->
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-dark rounded-3 me-1 edit-btn" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#editModal"
                                                    data-id="<?php echo $cat['id']; ?>"
                                                    data-nom="<?php echo htmlspecialchars($cat['nom'], ENT_QUOTES); ?>">
                                                <i class="bi bi-pencil me-1"></i> Modifier
                                            </button>

                                            <!-- Formulaire de Suppression -->
                                            <form action="categories.php" method="POST" class="d-inline" onsubmit="return confirm('Supprimer cette catégorie ? Cela n\'effacera pas les produits associés.');">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <input type="hidden" name="action" value="supprimer">
                                                <input type="hidden" name="id" value="<?php echo $cat['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3">
                                                    <i class="bi bi-trash me-1"></i> Supprimer
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <!-- Message si la recherche ne trouve rien -->
                                <tr id="noResultsRow" style="display: none;">
                                    <td colspan="3" class="text-center py-4 text-muted">Aucune catégorie trouvée.</td>
                                </tr>

                                <?php if(empty($categories)): ?>
                                    <tr><td colspan="3" class="text-center py-5 text-muted">Aucune catégorie existante.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal d'édition de catégorie -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pt-4 px-4 pb-0">
                <h5 class="modal-title fw-bold" id="editModalLabel">Modifier la catégorie</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="categories.php" method="POST">
                <div class="modal-body p-4">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="modifier">
                    <input type="hidden" name="id" id="edit-id">

                    <div class="mb-3">
                        <label class="form-label small text-muted">Nom de la catégorie</label>
                        <input type="text" name="nom" id="edit-nom" class="form-control rounded-3" required>
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-dark rounded-3 fw-bold px-4">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // 1. Remplissage dynamique du modal d'édition
    document.querySelectorAll('.edit-btn').forEach(button => {
        button.addEventListener('click', function() {
            const id = this.getAttribute('data-id');
            const nom = this.getAttribute('data-nom');

            document.getElementById('edit-id').value = id;
            document.getElementById('edit-nom').value = nom;
        });
    });

    // 2. Recherche dynamique en temps réel
    document.getElementById('searchInput').addEventListener('keyup', function() {
        const filter = this.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.category-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const name = row.querySelector('.category-name').textContent.toLowerCase();
            if (name.includes(filter)) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        // Afficher/Masquer le message "Aucune catégorie trouvée"
        const noResultsRow = document.getElementById('noResultsRow');
        if (noResultsRow) {
            noResultsRow.style.display = (visibleCount === 0 && rows.length > 0) ? '' : 'none';
        }
    });
</script>
</body>
</html>