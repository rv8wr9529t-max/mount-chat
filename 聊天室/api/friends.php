<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');
updateActivity($pdo, $_SESSION['user_id']);

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// ---- List friends (approved) ----
if ($action === 'list') {
    $stmt = $pdo->prepare('
        SELECT u.id, u.username, u.nickname, u.user_code, u.avatar_color, u.avatar
        FROM users u
        WHERE u.id IN (
            SELECT from_user_id FROM friend_requests WHERE to_user_id = ? AND status = "approved"
            UNION
            SELECT to_user_id FROM friend_requests WHERE from_user_id = ? AND status = "approved"
        )
        ORDER BY u.nickname ASC
    ');
    $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
    echo json_encode(['friends' => $stmt->fetchAll()]);
    exit;
}

// ---- Send friend request ----
if ($action === 'send') {
    $targetCode = trim($_POST['code'] ?? '');
    $target = getUserByCode($pdo, $targetCode);
    if (!$target) { http_response_code(404); echo json_encode(['error'=>'用户不存在']); exit; }
    if ((int)$target['id'] === (int)$_SESSION['user_id']) { http_response_code(400); echo json_encode(['error'=>'不能加自己']); exit; }

    // Check existing
    $stmt = $pdo->prepare("SELECT status FROM friend_requests WHERE ((from_user_id=? AND to_user_id=?) OR (from_user_id=? AND to_user_id=?)) AND status != 'rejected' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$_SESSION['user_id'], $target['id'], $target['id'], $_SESSION['user_id']]);
    $existing = $stmt->fetch();
    if ($existing) {
        if ($existing['status'] === 'pending') { http_response_code(400); echo json_encode(['error'=>'已发送好友申请，请等待回应']); exit; }
        if ($existing['status'] === 'approved') { http_response_code(400); echo json_encode(['error'=>'已经是好友了']); exit; }
    }

    $stmt = $pdo->prepare('INSERT INTO friend_requests (from_user_id, to_user_id) VALUES (?, ?)');
    $stmt->execute([$_SESSION['user_id'], $target['id']]);
    echo json_encode(['success'=>true, 'message'=>'好友申请已发送']);
    exit;
}

// ---- Pending requests (received) ----
if ($action === 'pending') {
    $stmt = $pdo->prepare('
        SELECT fr.id, fr.from_user_id, u.username, u.nickname, u.user_code, u.avatar_color, u.avatar, fr.created_at
        FROM friend_requests fr
        JOIN users u ON u.id = fr.from_user_id
        WHERE fr.to_user_id = ? AND fr.status = "pending"
        ORDER BY fr.created_at DESC
    ');
    $stmt->execute([$_SESSION['user_id']]);
    echo json_encode(['requests' => $stmt->fetchAll()]);
    exit;
}

// ---- Handle request (approve/reject) ----
if ($action === 'handle') {
    $reqId = (int)($_POST['request_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    if (!in_array($status, ['approved','rejected'])) { http_response_code(400); echo json_encode(['error'=>'无效操作']); exit; }

    $stmt = $pdo->prepare("SELECT * FROM friend_requests WHERE id = ? AND to_user_id = ? AND status = 'pending'");
    $stmt->execute([$reqId, $_SESSION['user_id']]);
    $req = $stmt->fetch();
    if (!$req) { http_response_code(404); echo json_encode(['error'=>'请求不存在或已处理']); exit; }

    $stmt = $pdo->prepare('UPDATE friend_requests SET status = ? WHERE id = ?');
    $stmt->execute([$status, $reqId]);
    echo json_encode(['success'=>true]);
    exit;
}

// ---- Remove friend ----
if ($action === 'remove') {
    $targetCode = trim($_POST['code'] ?? '');
    $target = getUserByCode($pdo, $targetCode);
    if (!$target) { http_response_code(404); echo json_encode(['error'=>'用户不存在']); exit; }

    $stmt = $pdo->prepare("DELETE FROM friend_requests WHERE ((from_user_id=? AND to_user_id=?) OR (from_user_id=? AND to_user_id=?)) AND status='approved'");
    $stmt->execute([$_SESSION['user_id'], $target['id'], $target['id'], $_SESSION['user_id']]);
    echo json_encode(['success'=>true]);
    exit;
}

http_response_code(400);
echo json_encode(['error'=>'Invalid action']);
