<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$code = trim($_POST['code'] ?? '');
if ($code === '' || !preg_match('/^\d{9}$/', $code)) {
    http_response_code(400);
    echo json_encode(['error' => '请输入 9 位群号']);
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM conversations WHERE group_code = ? AND type = "group"');
$stmt->execute([$code]);
$conv = $stmt->fetch();

if (!$conv) {
    http_response_code(404);
    echo json_encode(['error' => '群聊不存在']);
    exit;
}

$convId = (int)$conv['id'];

// Already a member?
if (isConversationMember($pdo, $convId, $_SESSION['user_id'])) {
    echo json_encode(['conversation_id' => $convId, 'already_member' => true]);
    exit;
}

// Check if already requested
$stmt = $pdo->prepare("SELECT id, status FROM join_requests WHERE conversation_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$convId, $_SESSION['user_id']]);
$existingRequest = $stmt->fetch();

if ($existingRequest && $existingRequest['status'] === 'pending') {
    http_response_code(400);
    echo json_encode(['error' => '已发送加入申请，请等待审核']);
    exit;
}

if ($conv['auto_approve']) {
    $stmt = $pdo->prepare('INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "member")');
    $stmt->execute([$convId, $_SESSION['user_id']]);
    echo json_encode(['conversation_id' => $convId, 'joined' => true]);
} else {
    // Submit join request
    $stmt = $pdo->prepare('INSERT INTO join_requests (conversation_id, user_id) VALUES (?, ?)');
    $stmt->execute([$convId, $_SESSION['user_id']]);
    echo json_encode(['conversation_id' => $convId, 'requested' => true]);
}
