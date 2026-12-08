<?php
require __DIR__ . '/../config/bootstrap.php';

if (current_user() !== null) {
    redirect_to('account.php');
}

$token = is_string($_POST['token'] ?? null)
    ? $_POST['token']
    : (is_string($_GET['token'] ?? null) ? $_GET['token'] : '');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    if (strlen($newPassword) < 8) {
        $errors[] = 'The new password must be at least 8 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $errors[] = 'The new passwords do not match.';
    } elseif (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        $errors[] = 'This reset link is invalid or has expired. Request a new one.';
    } else {
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT user_id FROM password_reset_tokens
                 WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP
                 FOR UPDATE'
            );
            $statement->execute(['token_hash' => hash('sha256', $token)]);
            $userId = $statement->fetchColumn();

            if ($userId === false) {
                $pdo->rollBack();
                $errors[] = 'This reset link is invalid or has expired. Request a new one.';
            } else {
                $statement = $pdo->prepare(
                    'UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id'
                );
                $statement->execute([
                    'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    'user_id' => $userId,
                ]);
                $statement = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
                $statement->execute(['user_id' => $userId]);
                $pdo->commit();

                set_flash('Your password has been reset. Sign in with your new password.');
                redirect_to('login.php');
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset failed: ' . $exception->getMessage());
            $errors[] = 'Your password could not be reset. Please try again.';
        }
    }
}

$tokenAvailable = false;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $statement = $pdo->prepare(
        'SELECT user_id FROM password_reset_tokens
         WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP'
    );
    $statement->execute(['token_hash' => hash('sha256', $token)]);
    $tokenAvailable = $statement->fetchColumn() !== false;
}

$pageTitle = 'Reset password';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="auth-card">
    <p class="eyebrow"><span></span> ACCOUNT RECOVERY</p>
    <h1>Set a new password</h1>
    <?php if ($errors): ?><div class="form-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div><?php endif; ?>
    <?php if ($tokenAvailable): ?>
        <p class="muted-copy">Choose a new password with at least 8 characters.</p>
        <form class="form-stack" method="post" data-password-match>
            <?php csrf_input(); ?>
            <input type="hidden" name="token" value="<?= h($token) ?>">
            <label>New password<input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
            <label>Confirm new password<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
            <button class="primary-button" type="submit">Reset password</button>
        </form>
    <?php else: ?>
        <?php if (!$errors): ?><p class="muted-copy">This reset link is invalid or has expired. Request a new one to continue.</p><?php endif; ?>
        <a class="primary-button" href="<?= h(app_url('forgot_password.php')) ?>">Request a new reset link</a>
    <?php endif; ?>
    <p class="form-footnote"><a href="<?= h(app_url('login.php')) ?>">Back to sign in</a></p>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
