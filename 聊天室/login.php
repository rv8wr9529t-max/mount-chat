<?php
require_once 'config.php';
if (isLoggedIn()) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = '请填写所有字段。';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Assign user_code if missing (upgrade from old version)
            if (empty($user['user_code'])) {
                $code = generateUserCode($pdo);
                $stmt = $pdo->prepare('UPDATE users SET user_code = ? WHERE id = ?');
                $stmt->execute([$code, $user['id']]);
                $user['user_code'] = $code;
            }
            $_SESSION['user_id']  = (int)$user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['nickname'] = $user['nickname'] ?? $user['username'];
            $_SESSION['user_code'] = $user['user_code'];
            $_SESSION['avatar_color'] = $user['avatar_color'];
            updateActivity($pdo, $user['id']);
            header('Location: index.php');
            exit;
        } else {
            $error = '用户名或密码错误。';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>登录 — ChatRoom</title>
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
        <h1>欢迎回来</h1>
        <p>登录后开始聊天</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" class="auth-form">
        <div class="input-group">
            <label>用户名</label>
            <div class="input-wrap">
                <span class="input-icon">👤</span>
                <input type="text" name="username" placeholder="输入用户名" required autofocus>
            </div>
        </div>
        <div class="input-group">
            <label>密码</label>
            <div class="input-wrap">
                <span class="input-icon">🔒</span>
                <input type="password" name="password" placeholder="输入密码" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">登录</button>
    </form>

    <div class="auth-footer">
        没有账号？<a href="register.php">注册一个</a>
    </div>
</div>

</body>
</html>
