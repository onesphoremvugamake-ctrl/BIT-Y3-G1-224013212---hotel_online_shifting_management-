<?php require __DIR__ . '/../layouts/header.php'; ?>
<div class="register-page">
    <section class="auth-card register-card">
        <p class="eyebrow"><span></span> JOIN THE TEAM</p>
        <h1>Create your staff account</h1>
        <p class="muted-copy">Register to access your hotel work schedule. This form creates a staff account, not a manager account.</p>
        <?php if ($errors): ?>
            <div class="form-errors" role="alert">
                <?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form class="form-stack" method="post" data-password-match>
            <?php csrf_input(); ?>
            <label>Full name<input name="full_name" value="<?= h($old['full_name']) ?>" required maxlength="150" autocomplete="name"></label>
            <label>Username<input name="username" value="<?= h($old['username']) ?>" required minlength="3" maxlength="100" autocomplete="username"></label>
            <label>Email<input type="email" name="email" value="<?= h($old['email']) ?>" required maxlength="150" autocomplete="email"></label>
            <label>Phone <span class="optional-label">Optional</span><input name="phone" value="<?= h($old['phone']) ?>" maxlength="30" autocomplete="tel"></label>
            <label>Job title<input name="position" value="<?= h($old['position']) ?>" required maxlength="80" placeholder="e.g. Front desk"></label>
            <label>Department
                <select name="department" required>
                    <option value="">Choose a department</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= h($department) ?>" <?= $old['department'] === $department ? 'selected' : '' ?>><?= h($department) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
            <label>Confirm password<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
            <button class="primary-button" type="submit">Register</button>
        </form>
        <p class="form-footnote">Already registered? <a href="<?= h(app_url('login.php')) ?>">Sign in</a>.</p>
    </section>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
