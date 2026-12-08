<?php
require __DIR__ . '/../config/bootstrap.php';
require_login();

$user = current_user();
$errors = [];
$uploadLimit = 5 * 1024 * 1024;

$statement = $pdo->prepare(
    'SELECT u.username, u.email, s.staff_id, s.full_name, s.phone, s.profile_image
     FROM users u LEFT JOIN staff s ON s.user_id = u.user_id
     WHERE u.user_id = :user_id'
);
$statement->execute(['user_id' => $user['user_id']]);
$accountDetails = $statement->fetch();
if (!$accountDetails) {
    unset($_SESSION['user']);
    set_flash('This account is no longer available. Please sign in again.', 'error');
    redirect_to('login.php');
}
$accountOld = [
    'full_name' => $accountDetails['full_name'] ?? '',
    'username' => $accountDetails['username'],
    'email' => $accountDetails['email'],
    'phone' => $accountDetails['phone'] ?? '',
];
$profile = $accountDetails['staff_id'] !== null
    ? ['profile_image' => $accountDetails['profile_image']]
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        foreach (['username', 'email'] as $field) {
            $value = $_POST[$field] ?? '';
            $accountOld[$field] = is_string($value) ? trim($value) : '';
        }
        if ($profile !== null) {
            foreach (['full_name', 'phone'] as $field) {
                $value = $_POST[$field] ?? '';
                $accountOld[$field] = is_string($value) ? trim($value) : '';
            }
        }

        if ($profile !== null && ($accountOld['full_name'] === '' || strlen($accountOld['full_name']) > 150)) {
            $errors[] = 'Enter your name using up to 150 characters.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $accountOld['username'])) {
            $errors[] = 'Username must be 3–100 characters and use letters, numbers, dots, underscores, or hyphens.';
        }
        if (!filter_var($accountOld['email'], FILTER_VALIDATE_EMAIL) || strlen($accountOld['email']) > 150) {
            $errors[] = 'Enter a valid email address of up to 150 characters.';
        }
        if ($profile !== null && strlen($accountOld['phone']) > 30) {
            $errors[] = 'Phone number must be 30 characters or fewer.';
        }

        if (!$errors) {
            $statement = $pdo->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM users
                     WHERE user_id <> :user_id AND (username = :username OR email = :email)) +
                    (SELECT COUNT(*) FROM staff
                     WHERE (user_id IS NULL OR user_id <> :staff_user_id) AND email = :staff_email)'
            );
            $statement->execute([
                'user_id' => $user['user_id'],
                'username' => $accountOld['username'],
                'email' => $accountOld['email'],
                'staff_user_id' => $user['user_id'],
                'staff_email' => $accountOld['email'],
            ]);
            if ((int) $statement->fetchColumn() > 0) {
                $errors[] = 'That username or email address is already in use.';
            }
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'UPDATE users SET username = :username, email = :email WHERE user_id = :user_id'
                );
                $statement->execute([
                    'username' => $accountOld['username'],
                    'email' => $accountOld['email'],
                    'user_id' => $user['user_id'],
                ]);
                if ($profile !== null) {
                    $statement = $pdo->prepare(
                        'UPDATE staff SET full_name = :full_name, email = :email, phone = :phone
                         WHERE staff_id = :staff_id AND user_id = :user_id'
                    );
                    $statement->execute([
                        'full_name' => $accountOld['full_name'],
                        'email' => $accountOld['email'],
                        'phone' => $accountOld['phone'] !== '' ? $accountOld['phone'] : null,
                        'staff_id' => $accountDetails['staff_id'],
                        'user_id' => $user['user_id'],
                    ]);
                }
                $pdo->commit();

                $_SESSION['user']['username'] = $accountOld['username'];
                if ($profile !== null) {
                    $_SESSION['user']['full_name'] = $accountOld['full_name'];
                }
                set_flash('Your profile has been updated.');
                redirect_to('account.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Account profile update failed: ' . $exception->getMessage());
                $errors[] = 'Your profile could not be saved. Check that the username and email are unique.';
            }
        }
    } elseif ($action === 'upload_profile_image') {
        $file = $_FILES['profile_image'] ?? null;
        if ($profile === null) {
            $errors[] = 'Your account does not have a staff profile to attach a photo to.';
        } elseif (
            !is_array($file)
            || !isset($file['error'], $file['tmp_name'])
            || !is_int($file['error'])
            || !is_string($file['tmp_name'])
        ) {
            $errors[] = 'Choose a profile image to upload.';
        } elseif ($file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Choose a profile image to upload.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The upload did not complete. Check the file size and try again.';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'The uploaded file could not be verified.';
        } else {
            $actualSize = filesize($file['tmp_name']);
            if ($actualSize === false || $actualSize > $uploadLimit) {
                $errors[] = 'Profile images must be 5 MB or smaller.';
            } else {
                $mimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($file['tmp_name']);
                $imageInfo = getimagesize($file['tmp_name']);

                if (!isset($mimeTypes[$mimeType]) || $imageInfo === false || $imageInfo['mime'] !== $mimeType) {
                    $errors[] = 'Upload a valid JPEG, PNG, or WebP image.';
                } elseif (
                    $imageInfo[0] < 1 || $imageInfo[1] < 1
                    || $imageInfo[0] > 5000 || $imageInfo[1] > 5000
                    || $imageInfo[0] * $imageInfo[1] > 20000000
                ) {
                    $errors[] = 'Image dimensions must be no larger than 5,000 by 5,000 pixels.';
                } else {
                    $uploadDirectory = __DIR__ . '/uploads/profiles';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $errors[] = 'The profile image folder could not be created.';
                    } elseif (!is_writable($uploadDirectory)) {
                        $errors[] = 'The profile image folder is not writable by the web server.';
                    } else {
                        $filename = bin2hex(random_bytes(16)) . '.' . $mimeTypes[$mimeType];
                        $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
                        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                            $errors[] = 'The profile image could not be saved.';
                        } else {
                            $storedPath = 'uploads/profiles/' . $filename;
                            try {
                                $statement = $pdo->prepare(
                                    'UPDATE staff SET profile_image = :profile_image
                                     WHERE staff_id = :staff_id AND user_id = :user_id'
                                );
                                $statement->execute([
                                    'profile_image' => $storedPath,
                                    'staff_id' => $user['staff_id'],
                                    'user_id' => $user['user_id'],
                                ]);

                                if ($statement->rowCount() !== 1) {
                                    remove_profile_image($storedPath);
                                    $errors[] = 'Your profile image could not be attached to your account.';
                                } else {
                                    remove_profile_image($profile['profile_image']);
                                    $_SESSION['user']['profile_image'] = $storedPath;
                                    set_flash('Profile image updated.');
                                    redirect_to('account.php');
                                }
                            } catch (PDOException $exception) {
                                remove_profile_image($storedPath);
                                error_log('Profile image update failed: ' . $exception->getMessage());
                                $errors[] = 'The profile image could not be saved to your account.';
                            }
                        }
                    }
                }
            }
        }
    } elseif ($action === 'remove_profile_image') {
        if ($profile === null || $profile['profile_image'] === null) {
            $errors[] = 'There is no profile image to remove.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'UPDATE staff SET profile_image = NULL
                     WHERE staff_id = :staff_id AND user_id = :user_id'
                );
                $statement->execute([
                    'staff_id' => $user['staff_id'],
                    'user_id' => $user['user_id'],
                ]);
                if ($statement->rowCount() !== 1) {
                    $errors[] = 'The profile image could not be removed.';
                } else {
                    remove_profile_image($profile['profile_image']);
                    $_SESSION['user']['profile_image'] = null;
                    set_flash('Profile image removed.');
                    redirect_to('account.php');
                }
            } catch (PDOException $exception) {
                error_log('Profile image removal failed: ' . $exception->getMessage());
                $errors[] = 'The profile image could not be removed.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $statement = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = :user_id');
        $statement->execute(['user_id' => $user['user_id']]);
        $passwordHash = $statement->fetchColumn();

        if (!$passwordHash || !password_verify($currentPassword, $passwordHash)) {
            $errors[] = 'Your current password is incorrect.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'The new password must be at least 8 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'The new passwords do not match.';
        } else {
            $statement = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id');
            $statement->execute([
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'user_id' => $user['user_id'],
            ]);
            session_regenerate_id(true);
            set_flash('Your password has been updated.');
            redirect_to('account.php');
        }
    } else {
        $errors[] = 'Choose a valid account action.';
    }
}

$profileImage = profile_image_url($profile['profile_image'] ?? null);
$pageTitle = 'Account';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> YOUR ACCOUNT</p>
        <h1>Profile and security</h1>
        <p class="muted-copy">Manage your profile photo and keep your sign-in secure.</p>
    </div>
</section>
<?php if ($errors): ?><div class="form-errors account-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div><?php endif; ?>
<div class="profile-settings-grid">
    <section class="content-panel account-panel profile-details-panel">
        <div class="panel-heading"><div><p class="panel-label">PROFILE DETAILS</p><h2>Edit your profile</h2></div></div>
        <form class="form-stack" method="post">
            <?php csrf_input(); ?>
            <input type="hidden" name="action" value="update_profile">
            <?php if ($profile !== null): ?>
                <label>Full name<input name="full_name" value="<?= h($accountOld['full_name']) ?>" required maxlength="150" autocomplete="name"></label>
            <?php endif; ?>
            <label>Username<input name="username" value="<?= h($accountOld['username']) ?>" required minlength="3" maxlength="100" autocomplete="username"></label>
            <label>Email<input type="email" name="email" value="<?= h($accountOld['email']) ?>" required maxlength="150" autocomplete="email"></label>
            <?php if ($profile !== null): ?>
                <label>Phone <span class="optional-label">Optional</span><input name="phone" value="<?= h($accountOld['phone']) ?>" maxlength="30" autocomplete="tel"></label>
            <?php endif; ?>
            <button class="primary-button" type="submit">Save profile</button>
        </form>
    </section>

    <section class="content-panel account-panel">
        <div class="panel-heading"><div><p class="panel-label">PROFILE PHOTO</p><h2>Your image</h2></div></div>
        <div class="profile-photo-area">
            <?php if ($profileImage !== null): ?>
                <img class="profile-photo-preview" src="<?= h($profileImage) ?>" alt="Your profile photo">
            <?php else: ?>
                <span class="profile-photo-placeholder" aria-hidden="true"><?= h(strtoupper(substr($user['full_name'] ?: $user['username'], 0, 1))) ?></span>
            <?php endif; ?>
            <p class="muted-copy">JPEG, PNG, or WebP. Maximum 5 MB and 5,000 pixels per side.</p>
        </div>
        <?php if ($profile === null): ?>
            <p class="muted-copy">Your account is not linked to a staff profile. Contact your manager to update it.</p>
        <?php else: ?>
            <form class="form-stack" method="post" enctype="multipart/form-data">
                <?php csrf_input(); ?>
                <input type="hidden" name="action" value="upload_profile_image">
                <label>Choose an image<input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp" required></label>
                <button class="primary-button" type="submit">Upload profile photo</button>
            </form>
            <?php if ($profileImage !== null): ?>
                <form class="remove-photo-form" method="post" onsubmit="return confirm('Remove your profile photo?');">
                    <?php csrf_input(); ?>
                    <input type="hidden" name="action" value="remove_profile_image">
                    <button class="small-button danger-button" type="submit">Remove photo</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="content-panel account-panel">
        <div class="panel-heading"><div><p class="panel-label">ACCOUNT SECURITY</p><h2>Change your password</h2></div></div>
        <p class="muted-copy account-intro">Use a unique password with at least 8 characters.</p>
        <form class="form-stack" method="post" data-password-match>
            <?php csrf_input(); ?>
            <input type="hidden" name="action" value="change_password">
            <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>New password<input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
            <label>Confirm new password<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
            <button class="primary-button" type="submit">Update password</button>
        </form>
    </section>
</div>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
