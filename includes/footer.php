</main>
<footer class="container-lg pb-4 small text-muted">
    AHRMS &middot; Group XI, BSIT &middot; Polytechnic University of the Philippines
</footer>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<?php foreach ($page_scripts ?? [] as $script): ?>
<script src="assets/js/<?= e($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
