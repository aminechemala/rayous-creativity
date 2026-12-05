<?php
session_start();
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'confirmateur'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/db.php';

if (isset($_POST['expedier_livreur'])) {
    $company = $_POST['shipping_company'] ?? '';

    if (empty($company)) {
        header('Location: orders.php?error=choix_livreur');
        exit;
    }

    // 1. Récupérer toutes les commandes confirmées
    $stmt = $pdo->prepare("
        SELECT orders.*, users.nom_complet, users.telephone, users.wilaya_code, 
        ac.wilaya_name_ascii AS wilaya_nom
        FROM orders 
        JOIN users ON orders.user_id = users.id
        LEFT JOIN algeria_cities ac ON users.wilaya_code = ac.wilaya_code
        WHERE orders.statut = 'confirmé'
        GROUP BY orders.id
    ");
    $stmt->execute();
    $commandes_a_expedier = $stmt->fetchAll();

    if (empty($commandes_a_expedier)) {
        header('Location: orders.php?error=aucune_commande');
        exit;
    }

    // 2. Configuration selon la société de livraison choisie
    $api_url = "";
    $headers = [];
    $payload = [];

    switch ($company) {
        case 'yalidine':
            $api_url = "https://api.yalidine.com/v1/parcels/"; // URL officielle Yalidine
            $headers = [
                'Content-Type: application/json',
                'X-API-ID: VOTRE_ID_YALIDINE',
                'X-API-TOKEN: VOTRE_TOKEN_YALIDINE'
            ];
            // Formatage spécifique Yalidine (Exemple)
            foreach ($commandes_a_expedier as $cmd) {
                $payload[] = [
                    'order_id' => $cmd['id'],
                    'firstname' => $cmd['nom_complet'],
                    'phone' => $cmd['telephone'],
                    'to_wilaya' => $cmd['wilaya_nom'],
                    'address' => $cmd['adresse'] ?? 'N/A',
                    'amount' => (int)$cmd['prix_total'],
                    'is_stop_desk' => (($cmd['type_livraison'] ?? 'domicile') === 'stop_desk') ? 1 : 0
                ];
            }
            break;

        case 'zr_express':
            $api_url = "https://api.zrexpress.dz/v1/orders"; // Exemple ZR Express
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer VOTRE_TOKEN_ZR'
            ];
            foreach ($commandes_a_expedier as $cmd) {
                $payload[] = [
                    'reference' => $cmd['id'],
                    'client_name' => $cmd['nom_complet'],
                    'phone' => $cmd['telephone'],
                    'wilaya' => $cmd['wilaya_nom'],
                    'total_price' => $cmd['prix_total']
                ];
            }
            break;

        case 'maystro':
        case 'guiddini':
            // Vous pourrez ajouter d'autres structures ici facilement
            break;
    }

    if (empty($api_url)) {
        $_SESSION['api_error'] = "L'API pour cette société de livraison n'est pas encore configurée.";
        header('Location: orders.php');
        exit;
    }

    // 3. Envoi de la requête cURL à l'API de la société choisie
    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $result = json_decode($response, true);

    // 4. Si l'API répond avec succès, on met à jour le statut interne des commandes à "expédié"
    if ($http_code == 200 || $http_code == 201) {
        $update = $pdo->prepare("UPDATE orders SET statut = 'expédié' WHERE statut = 'confirmé'");
        $update->execute();

        header('Location: orders.php?success=expedie_livreur');
        exit;
    } else {
        $_SESSION['api_error'] = "Erreur de transmission vers " . ucfirst($company) . " : " . ($result['message'] ?? 'Erreur inconnue');
        header('Location: orders.php');
        exit;
    }
}