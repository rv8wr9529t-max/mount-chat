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

$convId = (int)($_POST['conversation_id'] ?? 0);
$message = trim($_POST['message'] ?? '');
$image   = $_FILES['image'] ?? null;

if (!$convId || !isConversationMember($pdo, $convId, $_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => '无权发言']);
    exit;
}

// Check if conversation is banned
$conv = getConversationById($pdo, $convId);
if ($conv && $conv['banned']) {
    http_response_code(403);
    echo json_encode(['error' => '该会话已被封禁']);
    exit;
}

if ($message === '' && !$image) {
    http_response_code(400);
    echo json_encode(['error' => '请输入消息或选择图片']);
    exit;
}
if (mb_strlen($message) > 500) {
    http_response_code(400);
    echo json_encode(['error' => '消息过长']);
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
        echo json_encode(['error' => '图片格式不支持']);
        exit;
    }
    if ($image['size'] > 5 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['error' => '图片不能超过 5MB']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $ext = pathinfo($image['name'], PATHINFO_EXTENSION);
    $filename = uniqid('img_') . '.' . $ext;
    move_uploaded_file($image['tmp_name'], $uploadDir . '/' . $filename);
    $imagePath = 'uploads/' . $filename;
}

$stmt = $pdo->prepare('INSERT INTO conversation_messages (conversation_id, user_id, username, message, image, avatar_color) VALUES (?, ?, ?, ?, ?, ?)');
$stmt->execute([
    $convId,
    $_SESSION['user_id'],
    $_SESSION['nickname'] ?: $_SESSION['username'],
    $message ?: null,
    $imagePath,
    $_SESSION['avatar_color'],
]);

updateActivity($pdo, $_SESSION['user_id']);

echo json_encode([
    'success' => true,
    'id' => (int)$pdo->lastInsertId(),
]);
