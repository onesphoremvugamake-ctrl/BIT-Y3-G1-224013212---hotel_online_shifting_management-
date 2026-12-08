<?php
$pageTitle = $pageTitle ?? 'Hotel Shift';
$activePage = $activePage ?? '';
$user = current_user();
$profileImage = $user !== null ? profile_image_url($user['profile_image'] ?? null) : null;
$flashMessage = take_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f5f4ef">
    <title><?= h($pageTitle) ?> | Hotel Shift</title>
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css') . '?v=' . filemtime(__DIR__ . '/../../../public/assets/css/style.css')) ?>">
</head>
<body<?= isset($bodyClass) && $bodyClass !== '' ? ' class="' . h($bodyClass) . '"' : '' ?>>
<header class="app-header<?= $user !== null ? ' app-header-authenticated' : '' ?>">
    <?php if ($user !== null): ?>
        <div class="app-user">
            <?php if ($profileImage !== null): ?>
                <img class="app-user-photo" src="<?= h($profileImage) ?>" alt="Profile photo">
            <?php else: ?>
                <span class="app-user-placeholder" aria-hidden="true"><?= h(strtoupper(substr($user['username'], 0, 1))) ?></span>
            <?php endif; ?>
            <span class="app-user-name"><?= h($user['username']) ?></span>
            <span class="app-user-role"><?= is_manager() ? 'Admin Staff' : 'Staff' ?></span>
        </div>
        <nav class="app-nav" aria-label="Main navigation">
            <a href="<?= h(app_url('index.php')) ?>">Home</a>
            <a class="<?= $activePage === 'dashboard' ? 'is-active' : '' ?>" href="<?= h(app_url('dashboard.php')) ?>">Dashboard</a>
            <?php if (is_manager()): ?>
                <a class="<?= $activePage === 'staff' ? 'is-active' : '' ?>" href="<?= h(app_url('staff.php')) ?>">Staff</a>
                <a class="<?= $activePage === 'shifts' ? 'is-active' : '' ?>" href="<?= h(app_url('shifts.php')) ?>">Create Shift</a>
                <a class="<?= $activePage === 'requests' ? 'is-active' : '' ?>" href="<?= h(app_url('requests.php')) ?>">Requests</a>
            <?php else: ?>
                <a class="<?= $activePage === 'schedule' ? 'is-active' : '' ?>" href="<?= h(app_url('schedule.php')) ?>">My schedule</a>
            <?php endif; ?>
        </nav>
        <div class="app-header-actions">
            <?php if (is_manager()): ?>
                <a class="account-link" href="<?= h(app_url('add_member.php')) ?>">Add member</a>
            <?php endif; ?>
            <a class="account-link" href="<?= h(app_url('account.php')) ?>">Account</a>
            <?php if (!is_manager()): ?>
                <a class="account-link" href="<?= h(app_url('requests.php')) ?>">Request shift change</a>
            <?php endif; ?>
            <form action="<?= h(app_url('logout.php')) ?>" method="post">
                <?php csrf_input(); ?>
                <button class="text-button" type="submit">Sign out</button>
            </form>
        </div>
    <?php else: ?>
        <nav class="app-nav" aria-label="Main navigation">
            <a href="<?= h(app_url('index.php')) ?>">Home</a>
            <a href="<?= h(app_url('register.php')) ?>">Register</a>
        </nav>
        <div class="app-header-actions">
            <a class="database-status is-connected" href="<?= h(app_url('login.php')) ?>">Sign in</a>
        </div>
    <?php endif; ?>
</header>
<main class="app-main">
    <?php if ($flashMessage !== null): ?>
        <div class="flash-message flash-<?= h($flashMessage['type']) ?>" role="status"><?= h($flashMessage['message']) ?></div>
    <?php endif; ?>
