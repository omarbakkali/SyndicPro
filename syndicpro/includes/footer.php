        <footer class="pied-app">
            <span>© <?php echo date('Y'); ?> <?php echo e(APP_NAME); ?></span>
            <span>Données confidentielles — <a href="<?php echo cheminRelatifVersRacine(); ?>logout.php" onclick="return confirm('Se déconnecter ?');">Se déconnecter</a></span>
        </footer>
    </main>
</div>
<script src="<?php echo cheminRelatifVersRacine(); ?>assets/js/app.js?v=<?php echo (int) @filemtime(dirname(__FILE__) . '/../assets/js/app.js'); ?>"></script>
</body>
</html>
