<?php
// Valeurs par défaut (vos valeurs actuelles)
$adresse = "Cité Ben Rahmoune, Corso, Boumerdès";
$telephone = "+213 XX XX XX XX";
$facebook = "https://web.facebook.com/mohamed.amine.chemala";
$instagram = "https://instagram.com/votre-compte";
$tiktok = "https://tiktok.com/@votre-compte";

// Tentative de récupération depuis la base de données si $pdo existe
if (isset($pdo)) {
    try {
        $stmt_settings = $pdo->query("SELECT * FROM site_settings WHERE id = 1");
        $row_settings = $stmt_settings->fetch();
        if ($row_settings) {
            if (!empty($row_settings['adresse'])) $adresse = $row_settings['adresse'];
            if (!empty($row_settings['telephone'])) $telephone = $row_settings['telephone'];
            if (!empty($row_settings['facebook'])) $facebook = $row_settings['facebook'];
            if (!empty($row_settings['instagram'])) $instagram = $row_settings['instagram'];
            if (!empty($row_settings['tiktok'])) $tiktok = $row_settings['tiktok'];
        }
    } catch (Exception $e) {
        // Garde les valeurs par défaut en cas d'erreur ou si la table n'existe pas encore
    }
}
?>
</main> <!-- Fin du conteneur principal -->

    <!-- Pied de page -->
    <footer class="bg-white text-muted py-5 mt-5 border-top">
        <div class="container">
            <div class="row g-4 mb-4 text-center text-md-start">
                
                <!-- Colonne 1 : À propos / Description -->
                <div class="col-md-4">
                    <h5 class="fw-bold mb-3" style="color: #d63384;">RAYOUS-CREATIVITY</h5>
                    <p class="small text-secondary mb-0">
                        Livraison rapide à domicile et en point relais dans les 58 wilayas d'Algérie.
                    </p>
                </div>

                <!-- Colonne 2 : Coordonnées (Adresse & Téléphone) -->
                <div class="col-md-4">
                    <h6 class="fw-bold text-dark mb-3">Contactez-nous</h6>
                    <p class="small mb-2">
                        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($adresse); ?>" target="_blank" rel="noopener noreferrer" class="text-secondary text-decoration-none" style="transition: color 0.3s;" onmouseover="this.style.color='#d63384'" onmouseout="this.style.color=''">
                            <i class="bi bi-geo-alt-fill me-2" style="color: #d63384;"></i> <?php echo htmlspecialchars($adresse); ?>
                        </a>
                    </p>
                    <p class="small mb-0 text-secondary">
                        <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $telephone); ?>" target="_blank" rel="noopener noreferrer" class="text-secondary text-decoration-none" style="transition: color 0.3s;" onmouseover="this.style.color='#d63384'" onmouseout="this.style.color=''">
        <i class="bi bi-telephone-fill me-2" style="color: #d63384;"></i> <?php echo htmlspecialchars($telephone); ?>
    </a>
                    </p>
                </div>

                <!-- Colonne 3 : Réseaux Sociaux -->
                <div class="col-md-4">
                    <h6 class="fw-bold text-dark mb-3">Suivez-nous</h6>
                    <div class="d-flex justify-content-center justify-content-md-start gap-3 fs-4">
                        <!-- Facebook -->
                        <a href="<?php echo htmlspecialchars($facebook); ?>" target="_blank" class="text-secondary text-decoration-none" title="Facebook">
                            <i class="bi bi-facebook" style="transition: color 0.3s;" onmouseover="this.style.color='#d63384'" onmouseout="this.style.color=''"></i>
                        </a>
                        <!-- Instagram -->
                        <a href="<?php echo htmlspecialchars($instagram); ?>" target="_blank" class="text-secondary text-decoration-none" title="Instagram">
                            <i class="bi bi-instagram" style="transition: color 0.3s;" onmouseover="this.style.color='#d63384'" onmouseout="this.style.color=''"></i>
                        </a>
                        <!-- TikTok -->
                        <a href="<?php echo htmlspecialchars($tiktok); ?>" target="_blank" class="text-secondary text-decoration-none" title="TikTok">
                            <i class="bi bi-tiktok" style="transition: color 0.3s;" onmouseover="this.style.color='#d63384'" onmouseout="this.style.color=''"></i>
                        </a>
                    </div>
                </div>

            </div>

            <hr class="text-muted opacity-25 my-4">

            <!-- Copyright -->
            <div class="text-center">
                <p class="mb-1">&copy; <?php echo date('Y'); ?> <strong style="color: #d63384;">RAYOUS-CREATIVITY</strong>. Tous droits réservés.</p>
            </div>
        </div>
    </footer>

    <!-- Scripts Bootstrap (Nécessaire pour le menu déroulant et les composants interactifs sur mobile et desktop) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Script global de gestion du panier et du menu mobile (cache-busted) -->
    <script src="assets/js/cart.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/cart.js'); ?>"></script>
    
</body>
</html>