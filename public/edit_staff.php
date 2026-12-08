
<?php
require __DIR__ . '/../config/bootstrap.php';
require_manager();

$staffId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!$staffId) {
    http_response_code(400);
    exit('A valid member ID is required.');
}

// Get staff information
$statement = $pdo->prepare(
    'SELECT st.staff_id, st.user_id, st.full_name, st.role,
            st.department, st.email, st.phone, u.username
     FROM staff st
     LEFT JOIN users u ON u.user_id = st.user_id
     WHERE st.staff_id = :staff_id
     AND (u.user_id IS NULL OR u.role = \'staff\')'
);

$statement->execute(['staff_id' => $staffId]);
$member = $statement->fetch();

if (!$member) {
    http_response_code(404);
    exit('Member not found.');
}

// Existing member information
$old = [
    'full_name' => $member['full_name'],
    'role' => $member['role'],
    'department' => $member['department'] ?? '',
    'email' => $member['email'],
    'phone' => $member['phone'] ?? '',
    'username' => $member['username'] ?? ''
];

$errors = [];

$departments = staff_departments();

// Process submitted form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    foreach ($old as $field => $default) {
        if ($field !== 'username' || $member['user_id'] !== null) {
            $old[$field] = trim(
                (string) ($_POST[$field] ?? $default)
            );
        }
    }

    // Validate full name
    if ($old['full_name'] === '' ||
        strlen($old['full_name']) > 150) {
        $errors[] = 'Enter a valid member name.';
    }

    // Validate position
    if ($old['role'] === '' ||
        strlen($old['role']) > 80) {
        $errors[] = 'Enter a valid position.';
    }

    // Validate department
    if (!in_array($old['department'], $departments, true)) {
        $errors[] = 'Choose a department.';
    }

    // Validate email
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    // Validate phone
    if (strlen($old['phone']) > 30) {
        $errors[] = 'Phone number must not exceed 30 characters.';
    }

    // Validate username
    if ($member['user_id'] !== null &&
        !preg_match('/^[A-Za-z0-9._-]{3,100}$/', $old['username'])) {
        $errors[] = 'Enter a valid username.';
    }

    // Check duplicate username and email
    if (!$errors) {

        if ($member['user_id'] !== null) {

            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM users
                 WHERE user_id <> :user_id
                 AND (username = :username OR email = :email)'
            );

            $statement->execute([
                'user_id' => $member['user_id'],
                'username' => $old['username'],
                'email' => $old['email']
            ]);

        } else {

            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM users WHERE email = :email'
            );

            $statement->execute([
                'email' => $old['email']
            ]);
        }

        $userDuplicates = (int) $statement->fetchColumn();

        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM staff
             WHERE staff_id <> :staff_id
             AND email = :email'
        );

        $statement->execute([
            'staff_id' => $staffId,
            'email' => $old['email']
        ]);

        if ($userDuplicates > 0 ||
            (int) $statement->fetchColumn() > 0) {
            $errors[] = 'Username or email is already in use.';
        }
    }

    // Save changes
    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'UPDATE staff
                 SET full_name = :full_name,
                     role = :role,
                     department = :department,
                     email = :email,
                     phone = :phone
                 WHERE staff_id = :staff_id'
            );

            $statement->execute([
                'full_name' => $old['full_name'],
                'role' => $old['role'],
                'department' => $old['department'],
                'email' => $old['email'],
                'phone' => $old['phone'] !== ''
                    ? $old['phone'] : null,
                'staff_id' => $staffId
            ]);

            // Update linked login account
            if ($member['user_id'] !== null) {

                $statement = $pdo->prepare(
                    'UPDATE users
                     SET username = :username,
                         email = :email
                     WHERE user_id = :user_id'
                );

                $statement->execute([
                    'username' => $old['username'],
                    'email' => $old['email'],
                    'user_id' => $member['user_id']
                ]);
            }

            $pdo->commit();

            // Update manager's session if editing their own profile
            if ((int) current_user()['staff_id'] === (int) $staffId) {

                $_SESSION['user']['full_name'] = $old['full_name'];

                if ($member['user_id'] !== null) {
                    $_SESSION['user']['username'] = $old['username'];
                }
            }

            set_flash('Member details updated.');

            redirect_to('staff.php');

        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Member update failed: ' . $exception->getMessage()
            );

            $errors[] = 'Member details could not be saved. Check that the username and email are unique.';
        }
    }
}

$pageTitle = 'Edit member';
$activePage = 'staff';

require __DIR__ . '/../app/views/layouts/header.php';
?>

<section class="app-page-heading">

    <div>
        <p class="eyebrow">
            <span></span> TEAM DIRECTORY
        </p>

        <h1>Edit member</h1>

        <p class="muted-copy">
            Update the member's profile and sign-in details.
        </p>
    </div>

    <a class="button-link secondary-button"
       href="<?= h(app_url('staff.php')) ?>">
        Back to members
    </a>

</section>

<section class="content-panel form-panel account-panel">

    <?php if ($errors): ?>

        <div class="form-errors" role="alert">

            <?php foreach ($errors as $error): ?>

                <p><?= h($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <form class="form-stack" method="post">

        <?php csrf_input(); ?>

        <input type="hidden"
               name="staff_id"
               value="<?= (int) $staffId ?>">

        <!-- Manager types the name directly -->
        <label>
            Full name

            <input type="text"
                   name="full_name"
                   value="<?= h($old['full_name']) ?>"
                   required
                   maxlength="150">
        </label>

        <label>
            Position

            <input type="text"
                   name="role"
                   value="<?= h($old['role']) ?>"
                   required
                   maxlength="80">
        </label>

        <label>
            Department

            <select name="department" required>

                <option value="">
                    Choose a department
                </option>

                <?php foreach ($departments as $department): ?>

                    <option value="<?= h($department) ?>"
                        <?= $old['department'] === $department
                            ? 'selected' : '' ?>>

                        <?= h($department) ?>

                    </option>

                <?php endforeach; ?>

            </select>
        </label>

        <label>
            Email

            <input type="email"
                   name="email"
                   value="<?= h($old['email']) ?>"
                   required
                   maxlength="150">
        </label>

        <label>
            Phone
            <span class="optional-label">Optional</span>

            <input type="text"
                   name="phone"
                   value="<?= h($old['phone']) ?>"
                   maxlength="30">
        </label>

        <?php if ($member['user_id'] !== null): ?>

            <label>
                Username

                <input type="text"
                       name="username"
                       value="<?= h($old['username']) ?>"
                       required
                       minlength="3"
                       maxlength="100">
            </label>

        <?php else: ?>

            <p class="muted-copy">
                This member does not have a linked sign-in account.
                Their profile can still be edited here.
            </p>

        <?php endif; ?>

        <button class="primary-button" type="submit">
            Save changes
        </button>

    </form>

</section>

<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
