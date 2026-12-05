<?php
// On démarre la session si ce n'est pas déjà fait
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db.php';

$message = '';

// Récupération dynamique des wilayas depuis la table algeria_cities
try {
    $stmt_wilayas = $pdo->query("SELECT DISTINCT wilaya_code, wilaya_name_ascii FROM algeria_cities ORDER BY wilaya_code ASC");
    $wilayas = $stmt_wilayas->fetchAll();
} catch (PDOException $e) {
    $wilayas = []; // Tableau vide si la table rencontre un souci
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom_complet']);
    $email = trim($_POST['email']);
    $password = $_POST['mot_de_passe']; 
    $telephone = trim($_POST['telephone']);
    $adresse = trim($_POST['adresse']);
    $wilaya = (int)$_POST['wilaya_code'];
    
    // Récupération sécurisée du rôle (par défaut 'client' si manipulation du formulaire)
    $role = (isset($_POST['role']) && $_POST['role'] === 'grossiste') ? 'grossiste' : 'client';
    
    // Vérifier si l'email existe déjà
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->fetch()) {
        $message = '<div class="alert alert-danger rounded-3">Cet email est déjà utilisé.</div>';
    } else {
        // Hachage sécurisé du mot de passe
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insertion en incluant le rôle choisi
        $sql = "INSERT INTO users (nom_complet, email, mot_de_passe, telephone, adresse, wilaya_code, role) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$nom, $email, $hashed_password, $telephone, $adresse, $wilaya, $role])) {
            $user_id = $pdo->lastInsertId();
            
            // Connexion automatique de l'utilisateur après son inscription
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_nom'] = $nom;
            $_SESSION['user_role'] = $role;
            
            // Redirection vers la boutique avec un message de bienvenue adapté
            header('Location: shop.php?welcome=1');
            exit;
        } else {
            $message = '<div class="alert alert-danger rounded-3">Erreur lors de l\'inscription.</div>';
        }
    }
}

include 'includes/header.php';
?>

<!-- Style spécifique pour uniformiser le bouton rose -->
<style>
    .btn-pink {
        background-color: #d63384;
        color: white !important;
        transition: all 0.3s ease;
    }
    .btn-pink:hover {
        background-color: #b8226b;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(214, 51, 132, 0.3);
    }
</style>

<div class="row justify-content-center my-4">
    <div class="col-md-8">
        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="badge bg-light text-dark border px-3 py-2 rounded-pill mb-2"> Inscription</span>
                    <h3 class="fw-bold text-dark">Créer votre compte</h3>
                    <p class="text-muted small">Rejoignez RAYOUS-CREATIVITY (Particuliers & Professionnels en Algérie)</p>
                </div>

                <?php echo $message; ?>
                
                <form action="register.php" method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Nom Complet / Nom de l'entreprise</label>
                        <input type="text" name="nom_complet" class="form-control py-2" placeholder="" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Email</label>
                            <input type="email" name="email" class="form-control py-2" placeholder="votre@email.com" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Téléphone</label>
                            <input type="text" name="telephone" class="form-control py-2" placeholder="" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Adresse de livraison / Siège</label>
                        <textarea name="adresse" class="form-control" rows="2" placeholder="Rue, Quartier, Bâtiment..." required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Wilaya</label>
                        <select name="wilaya_code" class="form-select py-2" required>
                            <option value="">-- Sélectionnez votre Wilaya --</option>
                            <?php if (!empty($wilayas)): ?>
                                <?php foreach ($wilayas as $w): ?>
                                    <option value="<?php echo $w['wilaya_code']; ?>">
                                        <?php echo sprintf('%02d', $w['wilaya_code']) . ' - ' . htmlspecialchars($w['wilaya_name_ascii']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="" disabled>Aucune wilaya trouvée dans la base de données</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Type de compte</label>
                        <select name="role" class="form-select py-2" required>
                            <option value="client">Client / Particulier (Achat au détail)</option>
                            <option value="grossiste">Grossiste / Professionnel (Accès aux tarifs de gros)</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold">Mot de passe</label>
                        <input type="password" name="mot_de_passe" class="form-control py-2" placeholder="••••••••" required>
                    </div>

                    <button type="submit" class="btn btn-pink w-100 btn-lg rounded-pill fw-bold shadow-sm py-3">S'inscrire</button>
                </form>

                <div class="text-center mt-4">
                    <p class="text-muted small mb-0">Déjà un compte ? <a href="login.php" class="text-decoration-none fw-bold" style="color: #d63384;">Connectez-vous</a></p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>