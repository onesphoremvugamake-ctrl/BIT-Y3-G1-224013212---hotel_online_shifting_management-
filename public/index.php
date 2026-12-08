<?php
header('Content-Type: text/html; charset=UTF-8');

$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$scriptDirectory = rtrim($scriptDirectory, '/');
if (basename($scriptDirectory) === 'public') {
    $publicBaseUrl = $scriptDirectory;
} else {
    $publicBaseUrl = $scriptDirectory . '/public';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0d9c7d">
    <title>Welcome to Light House Hotel</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($publicBaseUrl . '/assets/css/style.css?v=' . filemtime(__DIR__ . '/assets/css/style.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="home-page">
    <header class="home-header">
        <a class="home-brand" href="<?= htmlspecialchars($publicBaseUrl . '/index.php', ENT_QUOTES, 'UTF-8') ?>" aria-label="Light House Hotel home">
            <span class="home-brand-mark" aria-hidden="true">L</span>
            <span class="home-brand-name">LIGHT HOUSE <span>HOTEL</span></span>
        </a>
        <nav class="home-nav" aria-label="Main navigation">
            <a href="<?= htmlspecialchars($publicBaseUrl . '/register.php', ENT_QUOTES, 'UTF-8') ?>">Create account</a>
            <a class="home-nav-signin" href="<?= htmlspecialchars($publicBaseUrl . '/login.php', ENT_QUOTES, 'UTF-8') ?>">Sign in</a>
        </nav>
    </header>
    <main class="home-main">
        <div class="home-copy">
            <p class="home-eyebrow"><span aria-hidden="true"></span> HOTEL TEAM PORTAL</p>
            <h1>Every shift,<br><em>beautifully</em> in sync.</h1>
            <p class="home-description">A calmer way to manage hotel schedules, coordinate your team, and keep every shift running smoothly.</p>
            <div class="home-actions">
                <a class="home-button home-button-primary" href="<?= htmlspecialchars($publicBaseUrl . '/register.php', ENT_QUOTES, 'UTF-8') ?>">Get started <span aria-hidden="true">&rarr;</span></a>
                <a class="home-button home-button-secondary" href="<?= htmlspecialchars($publicBaseUrl . '/login.php', ENT_QUOTES, 'UTF-8') ?>">Sign in to your account</a>
            </div>
            <p class="home-note"><span aria-hidden="true">✦</span> Better-planned shifts. Happier teams.</p>
        </div>
    </main>
</body>
</html>
