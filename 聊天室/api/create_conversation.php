<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? '';

// ---- Private chat ----
if ($action === 'private') {
    $targetCode = trim($_POST['code'] ?? '');
    $target = getUserByCode($pdo, $targetCode);
    if (!$target) { http_response_code(404); echo json_encode(['error'=>'用户不存在']); exit; }
    if ((int)$target['id'] === (int)$_SESSION['user_id']) { http_response_code(400); echo json_encode(['error'=>'不能和自己私聊']); exit; }

    // Check friendship
    $stmt = $pdo->prepare("SELECT 1 FROM friend_requests WHERE ((from_user_id=? AND to_user_id=?) OR (from_user_id=? AND to_user_id=?)) AND status='approved'");
    $stmt->execute([$_SESSION['user_id'], $target['id'], $target['id'], $_SESSION['user_id']]);
    if (!$stmt->fetch()) { http_response_code(403); echo json_encode(['error'=>'请先添加对方为好友']); exit; }

    $existing = getPrivateConversation($pdo, $_SESSION['user_id'], (int)$target['id']);
    if ($existing) {
        echo json_encode(['conversation_id' => $existing, 'existing' => true]);
        exit;
    }

    $convId = createPrivateConversation($pdo, $_SESSION['user_id'], (int)$target['id']);
    echo json_encode(['conversation_id' => $convId, 'existing' => false]);
    exit;
}

// ---- Create group ----
if ($action === 'group') {
    $name = trim($_POST['name'] ?? '');
    $memberIds = $_POST['member_ids'] ?? [];

    if ($name === '' || mb_strlen($name) > 30) { http_response_code(400); echo json_encode(['error'=>'群名需为 1-30 个字符']); exit; }
    if (!is_array($memberIds) || count($memberIds) < 1) { http_response_code(400); echo json_encode(['error'=>'请至少选择 1 位好友']); exit; }

    // Verify all member IDs are friends
    $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
    $params = [];
    foreach ($memberIds as $mid) {
        $params[] = $_SESSION['user_id'];
        $params[] = (int)$mid;
        $params[] = (int)$mid;
        $params[] = $_SESSION['user_id'];
    }
    $conditions = [];
    for ($i = 0; $i < count($memberIds); $i++) {
        $conditions[] = "((from_user_id=? AND to_user_id=?) OR (from_user_id=? AND to_user_id=?))";
    }
    $condStr = implode(' OR ', $conditions);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM friend_requests WHERE ($condStr) AND status='approved'");
    $stmt->execute($params);
    $friendCount = (int)$stmt->fetchColumn();
    if ($friendCount !== count($memberIds)) { http_response_code(400); echo json_encode(['error'=>'部分用户不是你的好友']); exit; }

    $code = generateGroupCode($pdo);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO conversations (type, name, group_code) VALUES ("group", ?, ?)');
        $stmt->execute([$name, $code]);
        $convId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare('INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "owner")');
        $stmt->execute([$convId, $_SESSION['user_id']]);

        $stmt = $pdo->prepare('INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "member")');
        foreach ($memberIds as $mid) {
            $stmt->execute([$convId, (int)$mid]);
        }

        $pdo->commit();
        echo json_encode(['conversation_id' => $convId, 'group_code' => $code]);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => '创建失败']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
