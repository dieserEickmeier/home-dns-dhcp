<?php
require_once __DIR__ . '/../src/lib/Auth.php';

Auth::start();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    if (Auth::attempt($user, $pass)) {
        header('Location: /');
        exit;
    }
    $error = 'Benutzername oder Passwort falsch.';
}

if (Auth::isLoggedIn()) {
    header('Location: /');
    exit;
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmelden - Home DNS</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="login-body">
    <form class="login-box" method="post">
        <h1>Home DNS</h1>
        <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <label>Benutzername
            <input type="text" name="username" autofocus required>
        </label>
        <label>Passwort
            <input type="password" name="password" required>
        </label>
        <button type="submit">Anmelden</button>
    </form>
</body>
</html>
