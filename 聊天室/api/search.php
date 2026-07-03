<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');

if ($q === '') {
    http_response_code(400);
    echo json_encode(['error' => '请输入搜索内容']);
    exit;
}

$users = [];
$groups = [];

// Search by user code (6 digits)
if (preg_match('/^\d{6}$/', $q)) {
    $user = getUserByCode($pdo, $q);
    if ($user) $users[] = $user;
}

// Search by group code (9 uppercase chars)
if (preg_match('/^[A-Z0-9]{9}$/', $q)) {
    $stmt = $pdo->prepare("
        SELECT c.id, c.name, c.avatar, c.group_code, c.auto_approve, c.type,
               (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) AS member_count
        FROM conversations c
        WHERE c.group_code = ? AND c.type = 'group'
        LIMIT 1
    ");
    $stmt->execute([$q]);
    $g = $stmt->fetch();
    if ($g) $groups[] = $g;
}

// Search users by nickname (partial match)
$stmt = $pdo->prepare('SELECT id, username, nickname, user_code, bio, avatar_color, avatar, created_at FROM users WHERE nickname LIKE ? OR username LIKE ? ORDER BY username LIMIT 20');
$like = '%' . $q . '%';
$stmt->execute([$like, $like]);
$users = array_merge($users, $stmt->fetchAll());

// Search groups (conversations) the user belongs to by name
$stmt = $pdo->prepare("
    SELECT DISTINCT c.id, c.name, c.avatar, c.group_code, c.type,
           (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) AS member_count
    FROM conversations c
    JOIN conversation_members cm ON cm.conversation_id = c.id
    WHERE cm.user_id = ? AND c.type = 'group' AND c.name LIKE ?
    ORDER BY c.name LIMIT 20
");
$stmt->execute([$_SESSION['user_id'], $like]);
$groups = array_merge($groups, $stmt->fetchAll());

// Deduplicate groups by id
$seen = [];
$groups = array_filter($groups, function ($g) use (&$seen) {
    $ok = !isset($seen[$g['id']]);
    $seen[$g['id']] = true;
    return $ok;
});
$groups = array_values($groups);

$result = ['users' => $users];
if (!empty($groups)) $result['groups'] = $groups;

if (empty($users) && empty($groups)) {
    http_response_code(404);
    echo json_encode(['error' => '未找到匹配的用户或群聊']);
    exit;
}

echo json_encode($result);
