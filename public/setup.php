<?php
require __DIR__ . '/../config/bootstrap.php';

$managerCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin', 'manager')")->fetchColumn();
$errors = [];
$old = ['username' => '', 'email' => '', 'full_name' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $managerCount === 0) {
    verify_csrf();

    foreach ($old as $field => $default) {
        $old[$field] = trim((string) ($_POST[$field] ?? $default));
    }
    $password = (string) ($_POST['password'] ?? '');

    if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $old['username'])) {
        $errors[] = 'Username must be 3–100 characters and use letters, numbers, dots, underscores, or hyphens.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($old['full_name'] === '' || strlen($old['full_name']) > 150) {
        $errors[] = 'Enter a name of up to 150 characters.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if (!$errors) {
        $lockAcquired = (int) $pdo->query("SELECT GET_LOCK('hotel_online_shifting_management_setup', 5)")->fetchColumn() === 1;
        if (!$lockAcquired) {
            $errors[] = 'Setup is busy. Please try again.';
        } else {
            try {
                if ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin', 'manager')")->fetchColumn() !== 0) {
                    $errors[] = 'The first manager account has already been created.';
                } else {
                    $pdo->beginTransaction();
                    $statement = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, role) VALUES (:username, :email, :password_hash, :role)'
                    );
                    $statement->execute([
                        'username' => $old['username'],
                        'email' => $old['email'],
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => 'manager',
                    ]);
                    $userId = (int) $pdo->lastInsertId();

                    $statement = $pdo->prepare(
                        'INSERT INTO staff (user_id, full_name, role, phone, email) VALUES (:user_id, :full_name, :role, :phone, :email)'
                    );
                    $statement->execute([
                        'user_id' => $userId,
                        'full_name' => $old['full_name'],
                        'role' => 'Manager',
                        'phone' => $old['phone'] !== '' ? $old['phone'] : null,
                        'email' => $old['email'],
                    ]);
                    $pdo->commit();
                    set_flash('Manager account created. Sign in to begin setting up your team.');
                    redirect_to('login.php');
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Initial manager setup failed: ' . $exception->getMessage());
                $errors[] = 'The account could not be created. Check that the username and email are not already in use.';
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('hotel_online_shifting_management_setup')");
            }
        }
    }
}

$pageTitle = 'First-time setup';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="auth-card">
    <p class="eyebrow"><span></span> FIRST-TIME SETUP</p>
    <h1>Create your manager account</h1>
    <?php if ($managerCount > 0): ?>
        <p class="muted-copy">Setup is locked because a manager account already exists.</p>
        <a class="button-link" href="<?= h(app_url('login.php')) ?>">Go to sign in</a>
    <?php else: ?>
        <p class="muted-copy">Create the first manager account. Public manager setup is disabled automatically after a manager account is created.</p>
        <?php if ($errors): ?>
            <div class="form-errors" role="alert">
                <?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form class="form-stack" method="post">
            <?php csrf_input(); ?>
            <label>Full name<input name="full_name" value="<?= h($old['full_name']) ?>" required maxlength="150" autocomplete="name"></label>
            <label>Username<input name="username" value="<?= h($old['username']) ?>" required minlength="3" maxlength="100" autocomplete="username"></label>
            <label>Email<input type="email" name="email" value="<?= h($old['email']) ?>" required maxlength="150" autocomplete="email"></label>
            <label>Phone <span class="optional-label">Optional</span><input name="phone" value="<?= h($old['phone']) ?>" maxlength="30" autocomplete="tel"></label>
            <label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
            <button class="primary-button" type="submit">Create manager account</button>
        </form>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
