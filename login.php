<?php
session_start();
require_once 'config/db.php';

// Si l'utilisateur est déjà connecté, on le redirige
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$message = '';

// On vérifie que le formulaire a bien été envoyé
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Vérification de sécurité : est-ce que les champs existent ?
    if (isset($_POST['email']) && isset($_POST['mot_de_passe'])) {
        
        $email = trim($_POST['email']);
        $password = $_POST['mot_de_passe'];
        
        // On cherche l'utilisateur
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        // On vérifie si l'utilisateur existe ET si le mot de passe correspond
        if ($user && password_verify($password, $user['mot_de_passe'])) {
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_nom'] = $user['nom_complet'];
            $_SESSION['user_role'] = $user['role'];
            
            // Redirection selon le rôle
            if ($user['role'] === 'admin') {
                header('Location: admin/index.php');
            } elseif ($user['role'] === 'confirmateur') {
                header('Location: confirmateur/index.php');
            } else {
                header('Location: shop.php');
            }
            exit;
            
        } else {
            $message = '<div class="alert alert-danger">Email ou mot de passe incorrect.</div>';
        }
    }
}

include 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-sm border-0 mt-5">
            <div class="card-body p-4">
                <h3 class="fw-bold text-center mb-4">Connexion</h3>
                <?php echo $message; ?>
                
                <form action="login.php" method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Adresse Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-bold">Mot de passe</label>
                        <input type="password" name="mot_de_passe" class="form-control" required>
                    </div>
                    <button type="submit" class="btn w-100 btn-lg text-white" style="background-color: #d63384;">Se connecter</button>
                </form>
                <div class="text-center mt-3">
                    <a href="register.php" class="text-muted">Pas encore de compte ? Inscrivez-vous</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>