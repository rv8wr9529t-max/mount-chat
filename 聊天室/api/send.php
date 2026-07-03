<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Check if user is banned
$stmt = $pdo->prepare('SELECT banned FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if ($user && $user['banned']) {
    http_response_code(403);
    echo json_encode(['error' => '你的账号已被封禁，无法发言']);
    exit;
}

$message = trim($_POST['message'] ?? '');
$image   = $_FILES['image'] ?? null;

if ($message === '' && !$image) {
    http_response_code(400);
    echo json_encode(['error' => 'Message or image required']);
    exit;
}
if (mb_strlen($message) > 500) {
    http_response_code(400);
    echo json_encode(['error' => 'Message too long']);
    exit;
}

$imagePath = null;

if ($image && $image['error'] === UPLOAD_ERR_OK) {
    $allowed = ['image/jpeg','image/pjpeg','image/png','image/x-png','image/gif','image/webp'];
    $allowedExts = ['jpg','jpeg','png','gif','webp'];
    $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $image['tmp_name']) : '';
    if ($finfo) finfo_close($finfo);
    $mimeOk = $mime && in_array($mime, $allowed);
    $extOk = in_array($ext, $allowedExts);
    if (!$mimeOk && !$extOk) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid image type. Allowed: jpg, png, gif, webp']);
        exit;
    }

    if ($image['size'] > 5 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['error' => 'Image too large. Max 5MB']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $ext = pathinfo($image['name'], PATHINFO_EXTENSION);
    $filename = uniqid('img_') . '.' . $ext;
    $dest = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($image['tmp_name'], $dest)) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save image']);
        exit;
    }

    $imagePath = 'uploads/' . $filename;
}

$displayName = $_SESSION['nickname'] ?: $_SESSION['username'];
$stmt = $pdo->prepare('INSERT INTO messages (user_id, username, message, image, avatar_color) VALUES (?, ?, ?, ?, ?)');
$stmt->execute([
    $_SESSION['user_id'],
    $displayName,
    $message ?: null,
    $imagePath,
    $_SESSION['avatar_color'],
]);

updateActivity($pdo, $_SESSION['user_id']);

echo json_encode([
    'success' => true,
    'id' => (int)$pdo->lastInsertId(),
]);
