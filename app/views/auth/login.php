<?php require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card">
    <p class="eyebrow"><span></span> WELCOME BACK</p>
    <h1>Sign in to Hotel Shift</h1>
    <p class="muted-copy">Sign in with your account, or register if you are new to the team.</p>
    <?php if ($error !== ''): ?><div class="form-errors" role="alert"><p><?= h($error) ?></p></div><?php endif; ?>
    <form class="form-stack" method="post">
        <?php csrf_input(); ?>
        <label>Username or email<input name="identifier" value="<?= h($identifier) ?>" required autocomplete="username" autofocus></label>
        <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="primary-button" type="submit">Sign in</button>
    </form>
    <p class="form-footnote"><a href="<?= h(app_url('forgot_password.php')) ?>">Forgot your password?</a></p>
    <p class="form-footnote">New to the team? <a href="<?= h(app_url('register.php')) ?>">Register a staff account</a>.</p>
    <?php if ($firstManagerNeeded): ?>
        <p class="form-footnote">Setting up for the first time? <a href="<?= h(app_url('setup.php')) ?>">Create the first manager account</a>.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
