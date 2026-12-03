</main>
<footer class="site-footer">
    <div class="wrap">CIT 384 final project &middot; Campus IT Help Desk</div>
</footer>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/password.js')) ?>"></script>
<?php if (is_logged_in()): ?><script src="<?= e(asset('js/bell.js')) ?>"></script><?php endif; ?>
</body>
</html>
