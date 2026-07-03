<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

updateActivity($pdo, $_SESSION['user_id']);

$convId = (int)($_GET['conversation_id'] ?? 0);
$since  = (int)($_GET['since'] ?? 0);

if (!$convId || !isConversationMember($pdo, $convId, $_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => '无权查看']);
    exit;
}

if ($since > 0) {
    $stmt = $pdo->prepare('
        SELECT cm.id, cm.user_id, cm.username, cm.message, cm.image, cm.avatar_color, cm.created_at, u.avatar AS user_avatar
        FROM conversation_messages cm
        LEFT JOIN users u ON u.id = cm.user_id
        WHERE cm.conversation_id = ? AND cm.id > ?
        ORDER BY cm.id ASC
    ');
    $stmt->execute([$convId, $since]);
} else {
    $stmt = $pdo->prepare('
        SELECT cm.id, cm.user_id, cm.username, cm.message, cm.image, cm.avatar_color, cm.created_at, u.avatar AS user_avatar
        FROM conversation_messages cm
        LEFT JOIN users u ON u.id = cm.user_id
        WHERE cm.conversation_id = ?
        ORDER BY cm.id DESC LIMIT 50
    ');
    $stmt->execute([$convId]);
}
$messages = $stmt->fetchAll();
if (!$since) $messages = array_reverse($messages);

foreach ($messages as &$m) {
    $m['id'] = (int)$m['id'];
    $m['user_id'] = (int)$m['user_id'];
    $m['is_own'] = ((int)$m['user_id'] === (int)$_SESSION['user_id']);
}

echo json_encode(['messages' => $messages]);
