<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$userId = (int)($_GET['user_id'] ?? $_SESSION['user_id']);

// ---- Get profile ----
if ($action === 'get') {
    $user = getUserById($pdo, $userId);
    if (!$user) {
        http_response_code(404);
        echo json_encode(['error' => '用户不存在']);
        exit;
    }
    echo json_encode(['user' => $user]);
    exit;
}

// ---- Update profile ----
if ($action === 'update') {
    if ((int)$userId !== (int)$_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => '无权修改']);
        exit;
    }

    $nickname = trim($_POST['nickname'] ?? '');
    $bio      = trim($_POST['bio'] ?? '');

    if ($nickname === '' || mb_strlen($nickname) > 20) {
        http_response_code(400);
        echo json_encode(['error' => '昵称需为 1-20 个字符']);
        exit;
    }
    if (mb_strlen($bio) > 200) {
        http_response_code(400);
        echo json_encode(['error' => '签名不能超过 200 字']);
        exit;
    }

    $avatarPath = null;
    $image = $_FILES['avatar'] ?? null;
    if ($image && $image['error'] === UPLOAD_ERR_OK) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $image['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $allowedMimes = ['image/jpeg','image/pjpeg','image/png','image/x-png','image/gif','image/webp'];
        $allowedExts = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
        $mimeOk = $mime && in_array($mime, $allowedMimes);
        $extOk = in_array($ext, $allowedExts);
        if (!$mimeOk && !$extOk) {
            http_response_code(400);
            echo json_encode(['error' => '头像格式不支持']);
            exit;
        }
        if ($image['size'] > 2 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['error' => '头像不能超过 2MB']);
            exit;
        }

        $uploadDir = __DIR__ . '/../uploads/avatars';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filename = 'avatar_' . $_SESSION['user_id'] . '_' . uniqid() . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($image['tmp_name'], $dest)) {
            http_response_code(500);
            echo json_encode(['error' => '头像上传失败，请检查目录权限']);
            exit;
        }
        $avatarPath = 'uploads/avatars/' . $filename;
    }

    if ($avatarPath) {
        $stmt = $pdo->prepare('UPDATE users SET nickname = ?, bio = ?, avatar = ? WHERE id = ?');
        $stmt->execute([$nickname, $bio, $avatarPath, $_SESSION['user_id']]);
    } else {
        $stmt = $pdo->prepare('UPDATE users SET nickname = ?, bio = ? WHERE id = ?');
        $stmt->execute([$nickname, $bio, $_SESSION['user_id']]);
    }

    $_SESSION['nickname'] = $nickname;

    echo json_encode(['success' => true]);
    exit;
}

// ---- Update avatar color ----
if ($action === 'color') {
    if ((int)$userId !== (int)$_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => '无权修改']);
        exit;
    }

    $color = trim($_POST['color'] ?? '');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        http_response_code(400);
        echo json_encode(['error' => '颜色格式错误']);
        exit;
    }

    $stmt = $pdo->prepare('UPDATE users SET avatar_color = ? WHERE id = ?');
    $stmt->execute([$color, $_SESSION['user_id']]);
    $_SESSION['avatar_color'] = $color;

    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
