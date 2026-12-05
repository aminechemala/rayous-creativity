<?php
session_start();

// Vérification des accès : SEUL L'ADMIN peut gérer l'équipe et les utilisateurs
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

require_once '../config/db.php';

$message = "";
$message_type = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfInput() {
    echo '<input type="hidden" name="csrf_token" value="' . (isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : '') . '">';
}

// --- GESTION DES ACTIONS (AJOUTER, MODIFIER, SUPPRIMER) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        die('Token CSRF invalide.');
    }
    
    // --- ACTIONS POUR L'ÉQUIPE ---
    if ($_POST['action'] === 'add_staff') {
        $nom = htmlspecialchars($_POST['nom_complet']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $telephone = htmlspecialchars($_POST['telephone']);
        $role = $_POST['role']; 
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT); 

        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        
        if ($check->rowCount() > 0) {
            $message = "Cet email est déjà utilisé !";
            $message_type = "danger";
        } else {
            $stmt = $pdo->prepare("INSERT INTO users (nom_complet, email, telephone, mot_de_passe, role, adresse, wilaya_code) VALUES (?, ?, ?, ?, ?, '', 0)");
            $stmt->execute([$nom, $email, $telephone, $password, $role]);
            $message = "Le membre a été ajouté avec succès !";
            $message_type = "success";
        }
    }

    if ($_POST['action'] === 'edit_staff') {
        $id = $_POST['user_id'];
        $nom = htmlspecialchars($_POST['nom_complet']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $telephone = htmlspecialchars($_POST['telephone']);
        $role = $_POST['role'];
        
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET nom_complet = ?, email = ?, telephone = ?, role = ?, mot_de_passe = ? WHERE id = ?");
            $stmt->execute([$nom, $email, $telephone, $role, $password, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nom_complet = ?, email = ?, telephone = ?, role = ? WHERE id = ?");
            $stmt->execute([$nom, $email, $telephone, $role, $id]);
        }
        $message = "Les informations du membre ont été mises à jour.";
        $message_type = "success";
    }

    if ($_POST['action'] === 'delete_staff') {
        $id = $_POST['user_id'];
        if ($id == $_SESSION['user_id']) {
            $message = "Vous ne pouvez pas supprimer votre propre compte !";
            $message_type = "danger";
        } else {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $message = "Le membre a été supprimé de l'équipe.";
            $message_type = "success";
        }
    }

    // --- ACTIONS POUR LES CLIENTS ---
    if ($_POST['action'] === 'add_client') {
        $nom = htmlspecialchars($_POST['nom_complet']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $telephone = htmlspecialchars($_POST['telephone']);
        $adresse = htmlspecialchars($_POST['adresse'] ?? '');
        $wilaya_code = intval($_POST['wilaya_code'] ?? 0);
        $role = ($_POST['role'] === 'grossiste') ? 'grossiste' : 'client';
        
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        } else {
            $password = password_hash('12345678', PASSWORD_DEFAULT);
        }

        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        
        if ($check->rowCount() > 0) {
            $message = "Cet email est déjà utilisé par un autre compte !";
            $message_type = "danger";
        } else {
            $stmt = $pdo->prepare("INSERT INTO users (nom_complet, email, telephone, mot_de_passe, role, adresse, wilaya_code) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$nom, $email, $telephone, $password, $role, $adresse, $wilaya_code]);
            $message = "Le client a été ajouté avec succès !";
            $message_type = "success";
        }
    }

    if ($_POST['action'] === 'edit_client') {
        $id = $_POST['client_id'];
        $nom = htmlspecialchars($_POST['nom_complet']);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $telephone = htmlspecialchars($_POST['telephone']);
        $role = $_POST['role'] ?? 'client';
        
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET nom_complet = ?, email = ?, telephone = ?, role = ?, mot_de_passe = ? WHERE id = ?");
            $stmt->execute([$nom, $email, $telephone, $role, $password, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET nom_complet = ?, email = ?, telephone = ?, role = ? WHERE id = ?");
            $stmt->execute([$nom, $email, $telephone, $role, $id]);
        }
        $message = "Les détails du client ont été mis à jour.";
        $message_type = "success";
    }

    if ($_POST['action'] === 'delete_client') {
        $id = $_POST['client_id'];
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Le client a été supprimé avec succès.";
        $message_type = "success";
    }
}

// --- RÉCUPÉRATION DES DONNÉES ---
$administrateurs = $pdo->query("SELECT * FROM users WHERE role = 'admin' ORDER BY created_at DESC")->fetchAll();
$confirmateurs = $pdo->query("SELECT * FROM users WHERE role = 'confirmateur' ORDER BY created_at DESC")->fetchAll();

// 1. Récupération des Clients Grossistes
$raw_grossistes = $pdo->query("SELECT * FROM users WHERE role = 'grossiste' ORDER BY created_at DESC")->fetchAll();

// 2. Récupération des Clients Publics / Standard / Express
$raw_clients = $pdo->query("SELECT * FROM users WHERE (role NOT IN ('admin', 'confirmateur', 'grossiste') OR role IS NULL) ORDER BY created_at DESC")->fetchAll();

// Fonction de filtrage anti-doublon pour les listes de clients
function filterDuplicateClients($raw_data) {
    $cleaned = [];
    $seen_emails = [];
    foreach ($raw_data as $client) {
        $email = $client['email'];
        if (strpos($email, 'express_') !== false && strpos($email, '@rayous.com') !== false) {
            $cleaned[] = $client;
        } else {
            if (!isset($seen_emails[$email])) {
                $seen_emails[$email] = true;
                $cleaned[] = $client;
            }
        }
    }
    return $cleaned;
}

$clients = filterDuplicateClients($raw_clients);
$grossistes = filterDuplicateClients($raw_grossistes);

// Fonction globale pour afficher le formulaire modal d'un membre du staff
function renderStaffModal($membre) {
    ?>
    <div class="modal fade" id="editStaffModal<?php echo $membre['id']; ?>" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold">Modifier le membre</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <div class="modal-body">
                        <?php csrfInput(); ?>
                        <input type="hidden" name="action" value="edit_staff">
                        <input type="hidden" name="user_id" value="<?php echo $membre['id']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Nom complet</label>
                            <input type="text" name="nom_complet" class="form-control" value="<?php echo htmlspecialchars($membre['nom_complet']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Adresse Email</label>
                            <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($membre['email']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Téléphone</label>
                            <input type="text" name="telephone" class="form-control" value="<?php echo htmlspecialchars($membre['telephone']); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Rôle</label>
                            <select name="role" class="form-select">
                                <option value="confirmateur" <?php echo ($membre['role'] == 'confirmateur') ? 'selected' : ''; ?>>Confirmateur</option>
                                <option value="admin" <?php echo ($membre['role'] == 'admin') ? 'selected' : ''; ?>>Administrateur</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nouveau mot de passe <small class="text-muted">(Laissez vide pour ignorer)</small></label>
                            <input type="password" name="password" class="form-control">
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-dark">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion des utilisateurs | RAYOUS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --bg-color: #f4f6f8; --sidebar-bg: #ffffff; --sidebar-hover: #f1f2f4; --card-border: #dfe3e8; --text-main: #212b36; }
        body { background-color: var(--bg-color); color: var(--text-main); font-family: -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; background-color: var(--sidebar-bg); border-right: 1px solid var(--card-border); position: sticky; top: 0; }
        .sidebar-brand { color: #000; font-weight: 800; letter-spacing: -0.5px; }
        .sidebar a { color: #637381; text-decoration: none; display: flex; align-items: center; padding: 10px 15px; margin: 4px 12px; border-radius: 8px; font-weight: 500; transition: all 0.2s; }
        .sidebar a i { margin-right: 10px; font-size: 1.2rem; }
        .sidebar a:hover, .sidebar .active { background-color: var(--sidebar-hover); color: #000; }
        .sidebar .active { font-weight: 600; }
        .card { border: 1px solid var(--card-border); border-radius: 12px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        .nav-pills .nav-link { color: var(--text-main); font-weight: 500; border-radius: 8px; margin-right: 10px; cursor: pointer; }
        .nav-pills .nav-link.active { background-color: #000; color: #fff; }
    </style>
</head>
<body>

<div class="d-flex">
    <!-- Sidebar -->
    <div class="sidebar col-md-2 d-none d-md-block pt-3">
        <h4 class="text-center pb-3 mb-3 border-bottom sidebar-brand">RAYOUS.</h4>
        <a href="index.php"><i class="bi bi-grid-1x2-fill"></i> Tableau de bord</a>
        <a href="orders.php"><i class="bi bi-box-seam"></i> Commandes</a>
        <a href="categories.php"><i class="bi bi-tags"></i> Catégories</a>
        <a href="products.php"><i class="bi bi-box"></i> Produits</a>
        <a href="manage_users.php" class="active"><i class="bi bi-people"></i> Utilisateurs</a>
        <div class="mt-4 pt-4 border-top">
            <a href="../index.php" target="_blank"><i class="bi bi-shop"></i> Voir la boutique</a>
            <a href="../logout.php" class="text-danger"><i class="bi bi-box-arrow-left"></i> Déconnexion</a>
        </div>
    </div>
    
    <!-- Contenu Principal -->
    <div class="col-12 col-md-10 p-4 p-md-5 mx-auto" style="max-width: 1400px;">
        
        <h2 class="fw-bold mb-4">Gestion des utilisateurs</h2>

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show rounded-3" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Onglets -->
        <ul class="nav nav-pills mb-4" id="pills-tab" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" id="pills-clients-tab" data-bs-toggle="pill" data-bs-target="#pills-clients" type="button">Clients Publics</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="pills-grossistes-tab" data-bs-toggle="pill" data-bs-target="#pills-grossistes" type="button">Clients Grossistes</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="pills-admins-tab" data-bs-toggle="pill" data-bs-target="#pills-admins" type="button">Administrateurs</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="pills-confirmateurs-tab" data-bs-toggle="pill" data-bs-target="#pills-confirmateurs" type="button">Confirmateurs</button>
            </li>
        </ul>

        <div class="tab-content" id="pills-tabContent">
            
            <!-- ================= ONGLET 1 : CLIENTS PUBLICS ================= -->
            <div class="tab-pane fade show active" id="pills-clients" role="tabpanel">
                
                <!-- Filtres pour les clients publics -->
                <div class="mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex gap-2">
                        <button class="btn btn-dark btn-sm filter-btn" data-filter="all">Tous les clients publics</button>
                        <button class="btn btn-outline-success btn-sm filter-btn" data-filter="inscrit"><i class="bi bi-check-circle"></i> Inscrits</button>
                        <button class="btn btn-outline-secondary btn-sm filter-btn" data-filter="non_inscrit"><i class="bi bi-person-x"></i> Non inscrits (Achat Express)</button>
                    </div>
                    <button type="button" class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addClientModal">
                        <i class="bi bi-person-plus me-1"></i> Ajouter un client
                    </button>
                </div>

                <div class="card p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0" id="clientsTable">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">ID</th>
                                <th>Nom Complet</th>
                                <th>Statut</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th>Date d'ajout</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clients as $client): 
                                $isInscrit = !(strpos($client['email'], 'express_') !== false && strpos($client['email'], '@rayous.com') !== false);
                                $statusClass = $isInscrit ? 'inscrit' : 'non_inscrit';
                            ?>
                                <tr class="client-row" data-status="<?php echo $statusClass; ?>">
                                    <td class="ps-4 fw-bold text-muted">#<?php echo $client['id']; ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($client['nom_complet']); ?></td>
                                    <td>
                                        <?php if($isInscrit): ?>
                                            <span class="badge bg-success bg-opacity-10 text-success border border-success">Inscrit</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary">Non inscrit (Express)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($client['email']); ?></td>
                                    <td><?php echo htmlspecialchars($client['telephone'] ?? '--'); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($client['created_at'])); ?></td>
                                    <td class="text-end pe-4">
                                        <!-- Bouton Profil / Stats Client -->
                                        <a href="client_profile.php?id=<?php echo $client['id']; ?>" class="btn btn-sm btn-outline-dark me-1" title="Voir profil et statistiques">
                                            <i class="bi bi-person-lines-fill"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editClientModal<?php echo $client['id']; ?>" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form action="" method="POST" class="d-inline" onsubmit="return confirm('Attention : La suppression de ce client est définitive. Voulez-vous continuer ?');">
                                            <?php csrfInput(); ?>
                                            <input type="hidden" name="action" value="delete_client">
                                            <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>

                                <!-- Modale Modification Client -->
                                <div class="modal fade" id="editClientModal<?php echo $client['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content border-0 shadow">
                                            <div class="modal-header bg-light">
                                                <h5 class="modal-title fw-bold">Modifier le client (ID #<?php echo $client['id']; ?>)</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <form action="" method="POST">
                                                <div class="modal-body">
                                                    <?php csrfInput(); ?>
                                                    <input type="hidden" name="action" value="edit_client">
                                                    <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                                    
                                                    <div class="mb-3">
                                                        <label class="form-label">Nom complet</label>
                                                        <input type="text" name="nom_complet" class="form-control" value="<?php echo htmlspecialchars($client['nom_complet']); ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Adresse Email</label>
                                                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($client['email']); ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Téléphone</label>
                                                        <input type="text" name="telephone" class="form-control" value="<?php echo htmlspecialchars($client['telephone']); ?>">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Type / Rôle</label>
                                                        <select name="role" class="form-select">
                                                            <option value="client" selected>Client Public / Standard</option>
                                                            <option value="grossiste">Client Grossiste</option>
                                                        </select>
                                                    </div>
                                                    <hr>
                                                    <div class="mb-3">
                                                        <label class="form-label">Changer le mot de passe <small class="text-muted">(Optionnel)</small></label>
                                                        <input type="password" name="password" class="form-control" placeholder="Nouveau mot de passe">
                                                    </div>
                                                </div>
                                                <div class="modal-footer border-0">
                                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                                                    <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ================= ONGLET 2 : CLIENTS GROSSISTES ================= -->
            <div class="tab-pane fade" id="pills-grossistes" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="fw-bold mb-0">Liste des Clients Grossistes</h5>
                        <p class="text-muted small mb-0">Ces utilisateurs bénéficient des tarifs grossistes sur la boutique.</p>
                    </div>
                    <button type="button" class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addClientModal">
                        <i class="bi bi-person-plus me-1"></i> Ajouter un client
                    </button>
                </div>

                <div class="card p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">ID</th>
                                <th>Nom Complet</th>
                                <th>Type</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th>Date d'ajout</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($grossistes as $client): ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-muted">#<?php echo $client['id']; ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($client['nom_complet']); ?></td>
                                    <td>
                                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary">Grossiste</span>
                                    </td>
                                    <td><?php echo htmlspecialchars($client['email']); ?></td>
                                    <td><?php echo htmlspecialchars($client['telephone'] ?? '--'); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($client['created_at'])); ?></td>
                                    <td class="text-end pe-4">
                                        <!-- Bouton Profil / Stats Grossiste -->
                                        <a href="client_profile.php?id=<?php echo $client['id']; ?>" class="btn btn-sm btn-outline-dark me-1" title="Voir profil et statistiques">
                                            <i class="bi bi-person-lines-fill"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editGrossisteModal<?php echo $client['id']; ?>" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form action="" method="POST" class="d-inline" onsubmit="return confirm('Attention : La suppression de ce client grossiste est définitive. Voulez-vous continuer ?');">
                                            <?php csrfInput(); ?>
                                            <input type="hidden" name="action" value="delete_client">
                                            <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>

                                <!-- Modale Modification Grossiste -->
                                <div class="modal fade" id="editGrossisteModal<?php echo $client['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content border-0 shadow">
                                            <div class="modal-header bg-light">
                                                <h5 class="modal-title fw-bold">Modifier le client grossiste (ID #<?php echo $client['id']; ?>)</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <form action="" method="POST">
                                                <div class="modal-body">
                                                    <?php csrfInput(); ?>
                                                    <input type="hidden" name="action" value="edit_client">
                                                    <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                                    
                                                    <div class="mb-3">
                                                        <label class="form-label">Nom complet</label>
                                                        <input type="text" name="nom_complet" class="form-control" value="<?php echo htmlspecialchars($client['nom_complet']); ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Adresse Email</label>
                                                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($client['email']); ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Téléphone</label>
                                                        <input type="text" name="telephone" class="form-control" value="<?php echo htmlspecialchars($client['telephone']); ?>">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Type / Rôle</label>
                                                        <select name="role" class="form-select">
                                                            <option value="client">Client Public / Standard</option>
                                                            <option value="grossiste" selected>Client Grossiste</option>
                                                        </select>
                                                    </div>
                                                    <hr>
                                                    <div class="mb-3">
                                                        <label class="form-label">Changer le mot de passe <small class="text-muted">(Optionnel)</small></label>
                                                        <input type="password" name="password" class="form-control" placeholder="Nouveau mot de passe">
                                                    </div>
                                                </div>
                                                <div class="modal-footer border-0">
                                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                                                    <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if(empty($grossistes)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Aucun client grossiste enregistré pour le moment.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ================= ONGLET 3 : ADMINISTRATEURS ================= -->
            <div class="tab-pane fade" id="pills-admins" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="m-0 fw-bold">Liste des Administrateurs</h5>
                    <button type="button" class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                        <i class="bi bi-person-plus me-1"></i> Ajouter un membre
                    </button>
                </div>

                <div class="card p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Nom Complet</th>
                                <th>Rôle</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($administrateurs as $membre): ?>
                                <tr>
                                    <td class="ps-4 fw-bold"><?php echo htmlspecialchars($membre['nom_complet']); ?></td>
                                    <td><span class="badge bg-danger">Administrateur</span></td>
                                    <td><?php echo htmlspecialchars($membre['email']); ?></td>
                                    <td><?php echo htmlspecialchars($membre['telephone'] ?? '--'); ?></td>
                                    <td class="text-end pe-4">
                                        <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#editStaffModal<?php echo $membre['id']; ?>" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php if($membre['id'] != $_SESSION['user_id']): ?>
                                            <form action="" method="POST" class="d-inline" onsubmit="return confirm('Voulez-vous vraiment supprimer cet utilisateur ?');">
                                                <?php csrfInput(); ?>
                                                <input type="hidden" name="action" value="delete_staff">
                                                <input type="hidden" name="user_id" value="<?php echo $membre['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php renderStaffModal($membre); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ================= ONGLET 4 : CONFIRMATEURS ================= -->
            <div class="tab-pane fade" id="pills-confirmateurs" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="m-0 fw-bold">Liste des Confirmateurs</h5>
                    <button type="button" class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                        <i class="bi bi-person-plus me-1"></i> Ajouter un membre
                    </button>
                </div>

                <div class="card p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Nom Complet</th>
                                <th>Rôle</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($confirmateurs as $membre): ?>
                                <tr>
                                    <td class="ps-4 fw-bold"><?php echo htmlspecialchars($membre['nom_complet']); ?></td>
                                    <td><span class="badge bg-warning text-dark">Confirmateur</span></td>
                                    <td><?php echo htmlspecialchars($membre['email']); ?></td>
                                    <td><?php echo htmlspecialchars($membre['telephone'] ?? '--'); ?></td>
                                    <td class="text-end pe-4">
                                        <a href="confirmateur_profile.php?id=<?php echo $membre['id']; ?>" class="btn btn-sm btn-outline-dark me-1" title="Voir profil et statistiques">
                                            <i class="bi bi-person-lines-fill"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#editStaffModal<?php echo $membre['id']; ?>" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form action="" method="POST" class="d-inline" onsubmit="return confirm('Voulez-vous vraiment supprimer ce confirmateur ?');">
                                            <?php csrfInput(); ?>
                                            <input type="hidden" name="action" value="delete_staff">
                                            <input type="hidden" name="user_id" value="<?php echo $membre['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php renderStaffModal($membre); ?>
                            <?php endforeach; ?>
                            <?php if(empty($confirmateurs)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">Aucun confirmateur enregistré.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- ================= MODALE : AJOUTER UN CLIENT (addClientModal) ================= -->
<div class="modal fade" id="addClientModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold">Ajouter un nouveau client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="" method="POST">
                <div class="modal-body">
                    <?php csrfInput(); ?>
                    <input type="hidden" name="action" value="add_client">
                    
                    <div class="mb-3">
                        <label class="form-label">Nom complet</label>
                        <input type="text" name="nom_complet" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Adresse Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="telephone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Adresse</label>
                        <input type="text" name="adresse" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Wilaya</label>
                        <select name="wilaya_code" class="form-select">
                            <option value="0" selected disabled>Sélectionner une wilaya</option>
                            <option value="1">01 - Adrar</option>
                            <option value="2">02 - Chlef</option>
                            <option value="3">03 - Laghouat</option>
                            <option value="4">04 - Oum El Bouaghi</option>
                            <option value="5">05 - Batna</option>
                            <option value="6">06 - Béjaïa</option>
                            <option value="7">07 - Biskra</option>
                            <option value="8">08 - Béchar</option>
                            <option value="9">09 - Blida</option>
                            <option value="10">10 - Bouira</option>
                            <option value="11">11 - Tamanrasset</option>
                            <option value="12">12 - Tébessa</option>
                            <option value="13">13 - Tlemcen</option>
                            <option value="14">14 - Tiaret</option>
                            <option value="15">15 - Tizi Ouzou</option>
                            <option value="16">16 - Alger</option>
                            <option value="17">17 - Djelfa</option>
                            <option value="18">18 - Jijel</option>
                            <option value="19">19 - Sétif</option>
                            <option value="20">20 - Saïda</option>
                            <option value="21">21 - Skikda</option>
                            <option value="22">22 - Sidi Bel Abbès</option>
                            <option value="23">23 - Annaba</option>
                            <option value="24">24 - Guelma</option>
                            <option value="25">25 - Constantine</option>
                            <option value="26">26 - Médéa</option>
                            <option value="27">27 - Mostaganem</option>
                            <option value="28">28 - M'Sila</option>
                            <option value="29">29 - Mascara</option>
                            <option value="30">30 - Ouargla</option>
                            <option value="31">31 - Oran</option>
                            <option value="32">32 - El Bayadh</option>
                            <option value="33">33 - Illizi</option>
                            <option value="34">34 - Bordj Bou Arréridj</option>
                            <option value="35">35 - Boumerdès</option>
                            <option value="36">36 - El Tarf</option>
                            <option value="37">37 - Tindouf</option>
                            <option value="38">38 - Tissemsilt</option>
                            <option value="39">39 - El Oued</option>
                            <option value="40">40 - Khenchela</option>
                            <option value="41">41 - Souk Ahras</option>
                            <option value="42">42 - Tipaza</option>
                            <option value="43">43 - Mila</option>
                            <option value="44">44 - Aïn Defla</option>
                            <option value="45">45 - Naâma</option>
                            <option value="46">46 - Aïn Témouchent</option>
                            <option value="47">47 - Ghardaïa</option>
                            <option value="48">48 - Relizane</option>
                            <option value="49">49 - Timimoun</option>
                            <option value="50">50 - Bordj Badji Mokhtar</option>
                            <option value="51">51 - Ouled Djellal</option>
                            <option value="52">52 - Béni Abbès</option>
                            <option value="53">53 - In Salah</option>
                            <option value="54">54 - In Guezzam</option>
                            <option value="55">55 - Touggourt</option>
                            <option value="56">56 - Djanet</option>
                            <option value="57">57 - El M'Ghair</option>
                            <option value="58">58 - El Meniaa</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Type de client</label>
                        <select name="role" class="form-select" required>
                            <option value="client" selected>Client Public</option>
                            <option value="grossiste">Client Grossiste</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mot de passe</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-dark">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ================= MODALE : AJOUTER UN MEMBRE DU STAFF ================= -->
<div class="modal fade" id="addStaffModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold">Ajouter un membre à l'équipe</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="" method="POST">
                <div class="modal-body">
                    <?php csrfInput(); ?>
                    <input type="hidden" name="action" value="add_staff">
                    
                    <div class="mb-3">
                        <label class="form-label">Nom complet</label>
                        <input type="text" name="nom_complet" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Adresse Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="telephone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Rôle</label>
                        <select name="role" class="form-select" required>
                            <option value="confirmateur">Confirmateur</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mot de passe provisoire</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-dark">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Gestion des filtres clients publics
    document.querySelectorAll('.filter-btn').forEach(button => {
        button.addEventListener('click', function() {
            const filter = this.getAttribute('data-filter');
            
            document.querySelectorAll('.filter-btn').forEach(btn => {
                btn.classList.remove('btn-dark', 'btn-success', 'btn-secondary');
                if(btn.dataset.filter === 'all') btn.classList.add('btn-outline-dark');
                if(btn.dataset.filter === 'inscrit') btn.classList.add('btn-outline-success');
                if(btn.dataset.filter === 'non_inscrit') btn.classList.add('btn-outline-secondary');
            });

            this.classList.remove('btn-outline-dark', 'btn-outline-success', 'btn-outline-secondary');
            if(filter === 'all') this.classList.add('btn-dark');
            if(filter === 'inscrit') this.classList.add('btn-success');
            if(filter === 'non_inscrit') this.classList.add('btn-secondary');

            document.querySelectorAll('.client-row').forEach(row => {
                if (filter === 'all' || row.dataset.status === filter) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    });

    // Activation automatique de l'onglet selon le paramètre URL ?role=
    const urlParams = new URLSearchParams(window.location.search);
    const roleParam = urlParams.get('role');
    if (roleParam) {
        let tabId = '';
        if (roleParam === 'client') tabId = '#pills-clients-tab';
        else if (roleParam === 'grossiste') tabId = '#pills-grossistes-tab';
        else if (roleParam === 'admin') tabId = '#pills-admins-tab';
        else if (roleParam === 'confirmateur') tabId = '#pills-confirmateurs-tab';

        if (tabId) {
            const tabTrigger = document.querySelector(tabId);
            if (tabTrigger) {
                const tab = new bootstrap.Tab(tabTrigger);
                tab.show();
            }
        }
    }
</script>

</body>
</html>