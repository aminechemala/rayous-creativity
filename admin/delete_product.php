<?php
session_start();

// Sécurité : Vérification stricte des accès administrateur
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

$product_id = 0;
if (isset($_GET['id']) && !empty($_GET['id'])) {
    $product_id = (int)$_GET['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product']) && isset($_POST['product_id'])) {
    if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
        header('Location: products.php?error=csrf');
        exit;
    }

    $product_id = (int)$_POST['product_id'];
    if ($product_id <= 0) {
        header('Location: products.php?error=invalid_id');
        exit;
    }

    $stmt_img = $pdo->prepare("SELECT image_url FROM products WHERE id = ?");
    $stmt_img->execute([$product_id]);
    $product = $stmt_img->fetch();

    if ($product) {
        $image_file = '../assets/images/products/' . $product['image_url'];
        if (!empty($product['image_url']) && $product['image_url'] !== 'default-vêtement.jpg' && file_exists($image_file)) {
            @unlink($image_file);
        }

        $stmt_delete = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt_delete->execute([$product_id]);
    }

    header('Location: products.php?success=deleted');
    exit;
}

if ($product_id <= 0) {
    header('Location: products.php');
    exit;
}

$stmt_img = $pdo->prepare("SELECT nom, image_url FROM products WHERE id = ?");
$stmt_img->execute([$product_id]);
$product = $stmt_img->fetch();

if (!$product) {
    header('Location: products.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Confirmer la suppression</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
    <div class="container py-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h1 class="h4 mb-3">Confirmer la suppression</h1>
                <p>Vous êtes sur le point de supprimer définitivement le produit <strong><?php echo htmlspecialchars($product['nom']); ?></strong>.</p>
                <form method="POST" action="delete_product.php">
                    <input type="hidden" name="csrf_token" value="<?php echo isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token']) : ''; ?>">
                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                    <input type="hidden" name="delete_product" value="1">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-danger">Supprimer</button>
                        <a href="products.php" class="btn btn-secondary">Annuler</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
