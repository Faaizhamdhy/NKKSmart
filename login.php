<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

if (current_admin()) {
    redirect('index.php');
}

$error = null;
if (is_post()) {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (login($username, $password)) {
        redirect('index.php');
    }
    $error = 'Username atau password salah.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin - NKKSmart</title>
    <link rel="icon" type="image/png" href="assets/img/nkk.png">
    <link rel="stylesheet" href="fa/fa/fa/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-body">
    <main class="login-wrapper">
        <section class="login-card">
            <img src="assets/img/nkk.png" alt="Logo NKK" class="login-logo">
            <h1>NKKSmart</h1>
            <p>Absensi Ekstrakurikuler Bahasa Jepang</p>
            <?php if ($error): ?>
                <div class="alert danger"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" class="grid-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label>Username
                    <input type="text" name="username" required autocomplete="username">
                </label>
                <label>Password
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <div class="login-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-right-to-bracket"></i>&nbsp;Login Admin</button>
                    <a href="scan.php" class="btn"><i class="fa-solid fa-camera"></i>&nbsp;Buka Halaman Scan</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
