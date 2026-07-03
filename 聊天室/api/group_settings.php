<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$convId = (int)($_POST['conversation_id'] ?? 0);
$action = $_POST['action'] ?? '';

$conv = getConversationById($pdo, $convId);
if (!$conv || $conv['type'] !== 'group') {
    http_response_code(404);
    echo json_encode(['error' => '群聊不存在']);
    exit;
}

$role = getMemberRole($pdo, $convId, $_SESSION['user_id']);
if (!$role || ($role !== 'owner' && $role !== 'admin')) {
    http_response_code(403);
    echo json_encode(['error' => '无权操作']);
    exit;
}

// ---- Update group info ----
if ($action === 'update') {
    $name = trim($_POST['name'] ?? '');
    if ($name !== '') {
        if (mb_strlen($name) > 30) {
            http_response_code(400);
            echo json_encode(['error' => '群名不能超过 30 字']);
            exit;
        }
        $stmt = $pdo->prepare('UPDATE conversations SET name = ? WHERE id = ?');
        $stmt->execute([$name, $convId]);
    }

    $image = $_FILES['avatar'] ?? null;
    if ($image && $image['error'] === UPLOAD_ERR_OK) {
        $allowed = ['image/jpeg','image/pjpeg','image/png','image/x-png','image/gif','image/webp'];
        $allowedExts = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $image['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $mimeOk = $mime && in_array($mime, $allowed);
        $extOk = in_array($ext, $allowedExts);
        if (($mimeOk || $extOk) && $image['size'] <= 2 * 1024 * 1024) {
            $uploadDir = __DIR__ . '/../uploads/avatars';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext = pathinfo($image['name'], PATHINFO_EXTENSION);
            $filename = 'group_' . $convId . '_' . uniqid() . '.' . $ext;
            move_uploaded_file($image['tmp_name'], $uploadDir . '/' . $filename);
            $stmt = $pdo->prepare('UPDATE conversations SET avatar = ? WHERE id = ?');
            $stmt->execute(['uploads/avatars/' . $filename, $convId]);
        }
    }

    if (isset($_POST['auto_approve'])) {
        $approve = (int)$_POST['auto_approve'];
        $stmt = $pdo->prepare('UPDATE conversations SET auto_approve = ? WHERE id = ?');
        $stmt->execute([$approve, $convId]);
    }

    echo json_encode(['success' => true]);
    exit;
}

// ---- Set admin ----
if ($action === 'set_admin') {
    if ($role !== 'owner') {
        http_response_code(403);
        echo json_encode(['error' => '仅群主可设置管理员']);
        exit;
    }
    $targetId = (int)($_POST['user_id'] ?? 0);
    $isAdmin = (int)($_POST['admin'] ?? 0);

    if (!isConversationMember($pdo, $convId, $targetId)) {
        http_response_code(400);
        echo json_encode(['error' => '该用户不在群中']);
        exit;
    }
    if ((int)$targetId === (int)$_SESSION['user_id']) {
        http_response_code(400);
        echo json_encode(['error' => '不能操作自己']);
        exit;
    }

    $newRole = $isAdmin ? 'admin' : 'member';
    $stmt = $pdo->prepare('UPDATE conversation_members SET role = ? WHERE conversation_id = ? AND user_id = ?');
    $stmt->execute([$newRole, $convId, $targetId]);

    echo json_encode(['success' => true]);
    exit;
}

// ---- Dissolve group (owner only) ----
if ($action === 'dissolve') {
    if ($role !== 'owner') {
        http_response_code(403);
        echo json_encode(['error' => '仅群主可解散群聊']);
        exit;
    }
    $stmt = $pdo->prepare('DELETE FROM conversations WHERE id = ?');
    $stmt->execute([$convId]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
