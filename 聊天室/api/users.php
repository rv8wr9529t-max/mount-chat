<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

updateActivity($pdo, $_SESSION['user_id']);

$users = getOnlineUsers($pdo);
$count = count($users);

// Enrich with nickname
foreach ($users as &$u) {
    $u['display_name'] = $u['nickname'] ?: $u['username'];
}

echo json_encode([
    'online_count' => $count,
    'users' => $users,
]);
