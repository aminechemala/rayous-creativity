<?php
// Configuration de la connexion à votre base existante
$host     = 'localhost';
$dbname   = 'rayous_creativity';
$username = 'root'; 
$password = ''; 

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    echo "Connexion réussie à la base 'rayous_creativity'... <br>";
    echo "Insertion locale des données en cours... <br>";

    // Préparation des requêtes SQL
    $insertWilaya  = $pdo->prepare("INSERT IGNORE INTO wilayas (id, name, name_ar) VALUES (:id, :name, :name_ar)");
    $insertDaira   = $pdo->prepare("INSERT INTO dairas (wilaya_id, name, name_ar) VALUES (:wilaya_id, :name, :name_ar)");
    $insertCommune = $pdo->prepare("INSERT INTO communes (id, daira_id, name, name_ar) VALUES (:id, :daira_id, :name, :name_ar)");

    $pdo->beginTransaction(); 

    // Échantillon de données locales structurées pour amorcer vos tables de test hors-ligne
    $wilayasData = [
        [
            "code" => 16, "name" => "Alger", "name_ar" => "الجزائر",
            "dairas" => [
                [
                    "name" => "Sidi M'Hamed", "name_ar" => "سيدي امحمد",
                    "communes" => [
                        ["code" => 1601, "name" => "Alger Centre", "name_ar" => "الجزائر الوسطى"],
                        ["code" => 1602, "name" => "Sidi M'Hamed", "name_ar" => "سيدي امحمد"],
                        ["code" => 1603, "name" => "El Biar", "name_ar" => "الأبيار"]
                    ]
                ],
                [
                    "name" => "Bab El Oued", "name_ar" => "باب الوادي",
                    "communes" => [
                        ["code" => 1604, "name" => "Bab El Oued", "name_ar" => "باب الوادي"],
                        ["code" => 1605, "name" => "Oued Koriche", "name_ar" => "وادي قريش"]
                    ]
                ]
            ]
        ],
        [
            "code" => 31, "name" => "Oran", "name_ar" => "وهران",
            "dairas" => [
                [
                    "name" => "Oran", "name_ar" => "وهران",
                    "communes" => [
                        ["code" => 3101, "name" => "Oran", "name_ar" => "وهران"]
                    ]
                ]
            ]
        ],
        [
            "code" => 25, "name" => "Constantine", "name_ar" => "قسنطينة",
            "dairas" => [
                [
                    "name" => "Constantine", "name_ar" => "قسنطينة",
                    "communes" => [
                        ["code" => 2501, "name" => "Constantine", "name_ar" => "قسنطينة"],
                        ["code" => 2502, "name" => "Hamma Bouziane", "name_ar" => "حامة بوزيان"]
                    ]
                ]
            ]
        ]
    ];

    // Traitement et injection en BDD
    foreach ($wilayasData as $w) {
        $wilayaId = (int)$w['code']; 

        $insertWilaya->execute([
            ':id'      => $wilayaId,
            ':name'    => $w['name'],
            ':name_ar' => $w['name_ar']
        ]);

        if (isset($w['dairas'])) {
            foreach ($w['dairas'] as $d) {
                $insertDaira->execute([
                    ':wilaya_id' => $wilayaId,
                    ':name'      => $d['name'],
                    ':name_ar'   => $d['name_ar']
                ]);
                
                $dairaId = $pdo->lastInsertId(); 

                if (isset($d['communes'])) {
                    foreach ($d['communes'] as $c) {
                        $insertCommune->execute([
                            ':id'        => (int)$c['code'],
                            ':daira_id'  => $dairaId,
                            ':name'      => $c['name'],
                            ':name_ar'   => $c['name_ar']
                        ]);
                    }
                }
            }
        }
    }

    $pdo->commit(); 
    echo "<br><strong>Succès !</strong> Vos tables vides viennent d'être alimentées localement.";

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack(); 
    }
    die("Erreur critique durant l'importation : " . $e->getMessage());
}
?>
