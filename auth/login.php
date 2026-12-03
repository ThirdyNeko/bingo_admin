<?php

session_name('Bingo');
session_start();

date_default_timezone_set('Asia/Manila');

require_once '../config/db.php';

$error = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $password = trim($_POST['password'] ?? '');


    if (empty($name) || empty($password)) {

        $error = "Please enter your name and password.";

    } else {

        /*
         * Find user by name
         */
        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE name = ?
        ");

        $stmt->execute([$name]);

        $user = $stmt->fetch();


        /*
         * Only Admin and Game Master
         */
        if (
            !$user ||
            !in_array(
                strtolower($user['role']),
                ['admin', 'gamemaster'],
                true
            )
        ) {

            $error = "Access denied. Admins only.";

        } else {

            /*
             * Verify password
             */
            if (
                empty($user['password']) ||
                !password_verify(
                    $password,
                    $user['password']
                )
            ) {

                $error = "Incorrect password.";

            } else {

                /*
                 * Login successful
                 */
                $_SESSION['admin_logged_in'] = true;

                /*
                 * Use database ID internally.
                 * No id_number required.
                 */
                $_SESSION['user_id'] = $user['id'];

                $_SESSION['name'] = $user['name'];

                $_SESSION['role'] = $user['role'];


                header("Location: ../index.php");
                exit;
            }
        }
    }
}

?>


<!DOCTYPE html>
<html>

<head>

    <title>Admin Login</title>

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <link
        href="../css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../bootstrap-icons/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link
        href="../css/login.css"
        rel="stylesheet"
    >

</head>


<body class="login-page">

<div class="container">

    <div class="row justify-content-center">

        <div class="col-xl-4 col-lg-5 col-md-7">

            <div class="login-card">

                <div class="login-icon">
                    <i class="bi bi-shield-lock"></i>
                </div>

                <span class="login-eyebrow">ADMIN ACCESS</span>
                <h2>Sign in</h2>
                <p class="login-subtitle">
                    Manage your Bingo games and winners.
                </p>


                <?php if ($error): ?>

                    <div class="login-alert">
                        <i class="bi bi-exclamation-circle"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>

                <?php endif; ?>


                <form method="POST">

                    <div class="mb-3">

                        <label class="form-label" for="name">
                            Admin name
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            class="form-control"
                            placeholder="Enter admin name"
                            autocomplete="username"
                            required
                        >

                    </div>


                    <div class="mb-4">

                        <label class="form-label" for="password">
                            Password
                        </label>

                        <div class="input-group">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control"
                                placeholder="Enter password"
                                autocomplete="current-password"
                                required
                            >

                            <span
                                class="input-group-text toggle-password"
                                id="togglePassword"
                            >
                                <i class="bi bi-eye-slash"></i>
                            </span>

                        </div>

                    </div>


                    <button type="submit" class="login-btn">
                        Sign in
                    </button>

                </form>

            </div>


            <p class="login-footnote">
                Authorized administrators only
            </p>

        </div>

    </div>

</div>


<script src="../js/admin/admin_login.js"></script>

</body>
</html>