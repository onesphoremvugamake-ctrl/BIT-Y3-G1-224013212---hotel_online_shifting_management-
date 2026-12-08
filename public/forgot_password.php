<?php
require __DIR__ . '/../config/bootstrap.php';

if (current_user() !== null) {
    redirect_to('account.php');
}

$email = '';
$message = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = 'Enter a valid email address.';
    } else {
        $message = 'If an account exists for that email, password reset instructions will be sent. If you do not receive an email, contact your manager.';

        try {
            $statement = $pdo->prepare('SELECT user_id, email FROM users WHERE email = :email');
            $statement->execute(['email' => $email]);
            $account = $statement->fetch();

            if ($account) {
                $mailConfig = require __DIR__ . '/../config/mail.php';
                $appConfig = require __DIR__ . '/../config/database.php';
                $fromAddress = $mailConfig['from_address'];
                $appUrl = $appConfig['app']['url'] ?? '';
                $urlParts = is_string($appUrl) ? parse_url($appUrl) : false;

                if (
                    !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)
                    || $urlParts === false
                    || !in_array($urlParts['scheme'] ?? '', ['http', 'https'], true)
                    || empty($urlParts['host'])
                ) {
                    error_log('Password reset email is not configured with a valid sender address and application URL.');
                } else {
                    $pdo->beginTransaction();
                    $pdo->exec('DELETE FROM password_reset_tokens WHERE expires_at <= CURRENT_TIMESTAMP');
                    $statement = $pdo->prepare(
                        'SELECT user_id FROM password_reset_tokens
                         WHERE user_id = :user_id
                           AND created_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 MINUTE)
                         FOR UPDATE'
                    );
                    $statement->execute(['user_id' => $account['user_id']]);
                    $recentRequest = $statement->fetchColumn() !== false;
                    $token = null;

                    if (!$recentRequest) {
                        $token = bin2hex(random_bytes(32));
                        $statement = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
                        $statement->execute(['user_id' => $account['user_id']]);
                        $statement = $pdo->prepare(
                            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                             VALUES (:user_id, :token_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 HOUR))'
                        );
                        $statement->execute([
                            'user_id' => $account['user_id'],
                            'token_hash' => hash('sha256', $token),
                        ]);
                    }
                    $pdo->commit();

                    if ($token !== null) {
                        $resetUrl = rtrim($appUrl, '/') . '/reset_password.php?token=' . rawurlencode($token);
                        $subject = 'Reset your Hotel Shift password';
                        $body = "A password reset was requested for your Hotel Shift account.\n\n"
                            . "Use this link within one hour to choose a new password:\n"
                            . $resetUrl
                            . "\n\nIf you did not request this, you can ignore this email.";
                        $headers = [
                            'From: Hotel Shift <' . $fromAddress . '>',
                            'Content-Type: text/plain; charset=UTF-8',
                        ];

                        if (!@mail($account['email'], $subject, $body, implode("\r\n", $headers))) {
                            $statement = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
                            $statement->execute(['user_id' => $account['user_id']]);
                            error_log('Password reset email could not be sent by PHP mail().');
                        }
                    }
                }
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request failed: ' . $exception->getMessage());
        }
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="auth-card">
    <p class="eyebrow"><span></span> ACCOUNT RECOVERY</p>
    <h1>Forgot your password?</h1>
    <p class="muted-copy">Enter the email address linked to your account and we will send a secure reset link.</p>
    <?php if ($message !== ''): ?><div class="flash-message flash-success" role="status"><?= h($message) ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="form-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div><?php endif; ?>
    <form class="form-stack" method="post">
        <?php csrf_input(); ?>
        <label>Email address<input type="email" name="email" value="<?= h($email) ?>" required maxlength="150" autocomplete="email"></label>
        <button class="primary-button" type="submit">Send reset link</button>
    </form>
    <p class="form-footnote"><a href="<?= h(app_url('login.php')) ?>">Back to sign in</a></p>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
