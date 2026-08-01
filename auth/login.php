<?php
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Sesi telah kedaluwarsa, silakan coba lagi.';
    } else {

        $email = clean($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {

            $errors[] = 'Email dan password wajib diisi.';

        } else {

            try {

                $db = (new Database())->getConnection();

                $stmt = $db->prepare("
                    SELECT
                        id_user,
                        full_name,
                        email,
                        password,
                        role
                    FROM users
                    WHERE email = :email
                    LIMIT 1
                ");

                $stmt->bindValue(':email', $email);
                $stmt->execute();

                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                $isValidPassword = false;

                if ($user) {

                    // Support password hash
                    if (password_verify($password, $user['password'])) {
                        $isValidPassword = true;
                    }

                    // Support plain text password (development/demo)
                    if ($password === $user['password']) {
                        $isValidPassword = true;
                    }

                }

                if ($user && $isValidPassword) {

                    session_regenerate_id(true);

                    $_SESSION['user_id']   = $user['id_user'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email']     = $user['email'];
                    $_SESSION['role']      = $user['role'];

                    redirect('dashboard.php');

                } else {

                    $errors[] = 'Email atau password salah.';

                }

            } catch (PDOException $e) {

                $errors[] = 'Database Error : ' . $e->getMessage();

            }

        }

    }

}

$csrfToken = generateCsrfToken();
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Court Reservation System</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>

<body>

<div class="login-wrapper">

    <div class="login-card">

        <div class="login-logo">
            <div class="logo-icon">CR</div>
        </div>

        <div class="login-title">
            Court Reservation System
        </div>

        <div class="login-subtitle">
            Masuk untuk mengelola reservasi lapangan
        </div>

        <?php if (!empty($errors)): ?>
            <div class="form-error" style="background:#fee2e2;padding:10px 12px;border-radius:8px;margin-bottom:16px;display:block;">
                <?= clean(implode('<br>', $errors)) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $csrfToken ?>">

            <div class="form-group">

                <label class="form-label">
                    Email
                </label>

                <input
                    type="email"
                    name="email"
                    class="form-control"
                    required
                    value="<?= clean($_POST['email'] ?? '') ?>">

            </div>

            <div class="form-group">

                <label class="form-label">
                    Password
                </label>

                <input
                    type="password"
                    name="password"
                    class="form-control"
                    required>

            </div>

            <button
                type="submit"
                class="btn btn-primary btn-block">

                Login

            </button>

        </form>

        <p class="text-muted mt-3" style="text-align:center;font-size:12px;">
            Gunakan akun yang terdapat pada tabel <strong>users</strong>.
        </p>

    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/script.js"></script>

</body>
</html>