<?php
require_once 'config.php';
if (isLoggedIn()) { header('Location: index.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if ($username === '' || $email === '' || $password === '' || $confirm === '') {
        $error = '请填写所有字段。';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
        $error = '用户名需为 3-20 位字母、数字或下划线。';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '请输入有效的邮箱地址。';
    } elseif (strlen($password) < 6) {
        $error = '密码至少需要 6 个字符。';
    } elseif ($password !== $confirm) {
        $error = '两次密码输入不一致。';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $error = '用户名或邮箱已被使用。';
        } else {
            $colors = getColors();
            $color = $colors[array_rand($colors)];
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $code = generateUserCode($pdo);

            $stmt = $pdo->prepare('INSERT INTO users (username, nickname, email, password, user_code, avatar_color) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$username, $username, $email, $hash, $code, $color]);

            $_SESSION['user_id']  = (int)$pdo->lastInsertId();
            $_SESSION['username'] = $username;
            $_SESSION['nickname'] = $username;
            $_SESSION['user_code'] = $code;
            $_SESSION['avatar_color'] = $color;
            updateActivity($pdo, $_SESSION['user_id']);
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>注册 — ChatRoom</title>
<link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">

<div class="bg-decoration">
    <div class="circle c1"></div>
    <div class="circle c2"></div>
    <div class="circle c3"></div>
    <div class="circle c4"></div>
    <div class="dots"></div>
</div>

<div class="auth-card">
    <div class="auth-header">
        <div class="auth-logo">💬</div>
        <h1>创建账号</h1>
        <p>加入聊天</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" class="auth-form">
        <div class="input-group">
            <label>用户名</label>
            <div class="input-wrap">
                <span class="input-icon">👤</span>
                <input type="text" name="username" placeholder="3-20位字母数字下划线" required autofocus>
            </div>
        </div>
        <div class="input-group">
            <label>邮箱</label>
            <div class="input-wrap">
                <span class="input-icon">✉️</span>
                <input type="email" name="email" placeholder="you@example.com" required>
            </div>
        </div>
        <div class="input-group">
            <label>密码</label>
            <div class="input-wrap">
                <span class="input-icon">🔒</span>
                <input type="password" name="password" placeholder="至少 6 个字符" required>
            </div>
        </div>
        <div class="input-group">
            <label>确认密码</label>
            <div class="input-wrap">
                <span class="input-icon">🔐</span>
                <input type="password" name="confirm" placeholder="再次输入密码" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">注册账号</button>
    </form>

    <div class="auth-footer">
        已有账号？<a href="login.php">去登录</a>
    </div>
</div>

</body>
</html>
