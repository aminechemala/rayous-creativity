<?php
// config/db.php

// Informations de connexion à la base de données locale (XAMPP)
$host     = 'localhost';
$dbname   = 'rayous_creativity';
$username = 'root';
$password = ''; // Par défaut sur XAMPP, le mot de passe est vide

try {
    // Configuration de la connexion avec PDO et encodage utf8mb4
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    
    // Configuration des attributs PDO pour la sécurité et la gestion des erreurs
    // ATTR_ERRMODE => Permet de lancer des exceptions en cas d'erreur SQL
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // ATTR_DEFAULT_FETCH_MODE => Retourne les résultats sous forme de tableau associatif par défaut
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Ligne temporaire pour tester (tu pourras la supprimer ou la commenter plus tard)
    // echo "Connexion réussie à la base de données !";

} catch (PDOException $e) {
    // Si la connexion échoue, on arrête tout et on affiche l'erreur
    die("Erreur critique de connexion à la base de données : " . $e->getMessage());
}
?>