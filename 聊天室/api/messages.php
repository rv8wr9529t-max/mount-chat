<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

updateActivity($pdo, $_SESSION['user_id']);

$since = (int)($_GET['since'] ?? 0);
if ($since > 0) {
    $stmt = $pdo->prepare('
        SELECT m.id, m.user_id, m.username, m.message, m.image, m.avatar_color, m.created_at, u.avatar AS user_avatar
        FROM messages m
        LEFT JOIN users u ON u.id = m.user_id
        WHERE m.id > ?
        ORDER BY m.id ASC
    ');
    $stmt->execute([$since]);
} else {
    $stmt = $pdo->prepare('
        SELECT m.id, m.user_id, m.username, m.message, m.image, m.avatar_color, m.created_at, u.avatar AS user_avatar
        FROM messages m
        LEFT JOIN users u ON u.id = m.user_id
        ORDER BY m.id DESC LIMIT 50
    ');
    $stmt->execute();
}
$messages = $stmt->fetchAll();
if (!$since) $messages = array_reverse($messages);

foreach ($messages as &$m) {
    $m['id'] = (int)$m['id'];
    $m['user_id'] = (int)$m['user_id'];
    $m['is_own'] = ((int)$m['user_id'] === (int)$_SESSION['user_id']);
}

echo json_encode([
    'messages' => $messages,
    'online_count' => getOnlineCount($pdo),
]);
