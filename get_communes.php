<?php
// get_communes.php
require_once 'config/db.php';

if (isset($_GET['wilaya_code']) && !empty($_GET['wilaya_code'])) {
    $wilaya_code = $_GET['wilaya_code'];
    
    try {
        // Récupération des communes triées par ordre alphabétique
        $stmt = $pdo->prepare("SELECT commune_name_ascii FROM algeria_cities WHERE wilaya_code = ? ORDER BY commune_name_ascii ASC");
        $stmt->execute([$wilaya_code]);
        $communes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Envoi des données au format JSON pour le JavaScript
        header('Content-Type: application/json');
        echo json_encode($communes);
        exit;
    } catch (PDOException $e) {
        echo json_encode([]);
        exit;
    }
}