<?php
declare(strict_types=1);

$admin = current_admin();
$flash = get_flash();
$styleVersion = (string) (filemtime(__DIR__ . '/../assets/css/style.css') ?: time());
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'NKKSmart') ?></title>
    <link rel="icon" type="image/png" href="assets/img/nkk.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="fa/fa/fa/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= urlencode($styleVersion) ?>">
    <script defer src="assets/js/app.js"></script>
</head>
<body>
    <div class="app-shell">
        <?php if ($flash): ?>
            <div class="toast <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
