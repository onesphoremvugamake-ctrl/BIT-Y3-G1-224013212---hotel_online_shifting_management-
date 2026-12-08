<?php
require __DIR__ . '/../config/bootstrap.php';
require_manager();

$errors = [];
$departments = staff_departments();
$old = ['full_name' => '', 'username' => '', 'email' => '', 'phone' => '', 'role' => 'Staff', 'department' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach ($old as $field => $default) {
        $value = $_POST[$field] ?? $default;
        $old[$field] = is_string($value) ? trim($value) : $default;
    }
    $password = $_POST['password'] ?? '';
    $password = is_string($password) ? $password : '';

    if ($old['full_name'] === '' || strlen($old['full_name']) > 150) {
        $errors[] = 'Enter a staff name of up to 150 characters.';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $old['username'])) {
        $errors[] = 'Username must be 3–100 characters and use letters, numbers, dots, underscores, or hyphens.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($old['role'] === '' || strlen($old['role']) > 80) {
        $errors[] = 'Enter a position of up to 80 characters.';
    }
    if (!in_array($old['department'], $departments, true)) {
        $errors[] = 'Choose a department.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Temporary password must be at least 8 characters.';
    }

    if (!$errors) {
        $statement = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM users WHERE username = :username OR email = :email) +
                (SELECT COUNT(*) FROM staff WHERE email = :staff_email)'
        );
        $statement->execute([
            'username' => $old['username'],
            'email' => $old['email'],
            'staff_email' => $old['email'],
        ]);
        if ((int) $statement->fetchColumn() > 0) {
            $errors[] = 'That username or email address is already in use.';
        } else {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash, role) VALUES (:username, :email, :password_hash, :role)'
                );
                $statement->execute([
                    'username' => $old['username'],
                    'email' => $old['email'],
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'staff',
                ]);
                $userId = (int) $pdo->lastInsertId();

                $statement = $pdo->prepare(
                    'INSERT INTO staff (user_id, full_name, role, department, phone, email)
                     VALUES (:user_id, :full_name, :role, :department, :phone, :email)'
                );
                $statement->execute([
                    'user_id' => $userId,
                    'full_name' => $old['full_name'],
                    'role' => $old['role'],
                    'department' => $old['department'],
                    'phone' => $old['phone'] !== '' ? $old['phone'] : null,
                    'email' => $old['email'],
                ]);
                $pdo->commit();
                set_flash('Member account created. Share the username and temporary password with the employee.');
                redirect_to('staff.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Staff account creation failed: ' . $exception->getMessage());
                $errors[] = 'The staff account could not be saved. Check that the username and email are unique.';
            }
        }
    }
}

$pageTitle = 'Add member';
$activePage = 'staff';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> NEW MEMBER</p>
        <h1>Add member</h1>
    </div>
    <a class="quiet-link" href="<?= h(app_url('staff.php')) ?>">Back to staff</a>
</section>

<section class="content-panel form-panel">
    <?php if ($errors): ?>
        <div class="form-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div>
    <?php endif; ?>
    <form class="form-stack" method="post">
        <?php csrf_input(); ?>
        <label>Full name<input name="full_name" value="<?= h($old['full_name']) ?>" required maxlength="150"></label>
        <label>Position<input name="role" value="<?= h($old['role']) ?>" required maxlength="80" placeholder="e.g. Receptionist"></label>
        <label>Department
            <select name="department" required>
                <option value="">Choose a department</option>
                <?php foreach ($departments as $department): ?>
                    <option value="<?= h($department) ?>" <?= $old['department'] === $department ? 'selected' : '' ?>><?= h($department) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Email<input type="email" name="email" value="<?= h($old['email']) ?>" required maxlength="150"></label>
        <label>Phone <span class="optional-label">Optional</span><input name="phone" value="<?= h($old['phone']) ?>" maxlength="30"></label>
        <label>Username<input name="username" value="<?= h($old['username']) ?>" required minlength="3" maxlength="100"></label>
        <label>Temporary password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <button class="primary-button" type="submit">Add member</button>
    </form>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
