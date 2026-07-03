<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

updateActivity($pdo, $_SESSION['user_id']);

$convId = (int)($_GET['conversation_id'] ?? 0);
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

// ---- List join requests ----
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare('
        SELECT jr.*, u.username, u.nickname, u.user_code, u.avatar_color, u.avatar
        FROM join_requests jr
        JOIN users u ON u.id = jr.user_id
        WHERE jr.conversation_id = ? AND jr.status = "pending"
        ORDER BY jr.created_at ASC
    ');
    $stmt->execute([$convId]);
    echo json_encode(['requests' => $stmt->fetchAll()]);
    exit;
}

// ---- Approve / Reject ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requestId = (int)($_POST['request_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    if (!in_array($status, ['approved', 'rejected'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid status']);
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM join_requests WHERE id = ? AND conversation_id = ? AND status = "pending"');
    $stmt->execute([$requestId, $convId]);
    $req = $stmt->fetch();

    if (!$req) {
        http_response_code(404);
        echo json_encode(['error' => '申请不存在或已处理']);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE join_requests SET status = ? WHERE id = ?');
        $stmt->execute([$status, $requestId]);

        if ($status === 'approved') {
            $stmt = $pdo->prepare('INSERT IGNORE INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "member")');
            $stmt->execute([$convId, (int)$req['user_id']]);
        }

        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => '操作失败']);
    }
    exit;
}
