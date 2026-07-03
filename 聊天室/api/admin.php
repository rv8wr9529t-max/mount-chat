<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

// Auto-migration for banned columns and admins table
try {
    $r = $pdo->query("SHOW COLUMNS FROM users LIKE 'banned'");
    if (!$r->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN banned TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar");
    }
    $r = $pdo->query("SHOW COLUMNS FROM conversations LIKE 'banned'");
    if (!$r->fetch()) {
        $pdo->exec("ALTER TABLE conversations ADD COLUMN banned TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_approve");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $stmt = $pdo->query('SELECT COUNT(*) FROM admins');
    if ((int)$stmt->fetchColumn() === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO admins (username, password) VALUES (?, ?)')->execute(['admin', $hash]);
    }
} catch (Exception $e) {}

// Check admin session
if (!isset($_SESSION['admin_id'])) {
    http_response_code(403);
    echo json_encode(['error' => '未登录']);
    exit;
}
$stmt = $pdo->prepare('SELECT id FROM admins WHERE id = ?');
$stmt->execute([$_SESSION['admin_id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => '管理员不存在']);
    exit;
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'users') {
    $stmt = $pdo->query('SELECT id, username, nickname, email, user_code, bio, avatar_color, avatar, banned, created_at, last_activity FROM users ORDER BY id ASC');
    $users = $stmt->fetchAll();
    foreach ($users as &$u) {
        $u['is_online'] = strtotime($u['last_activity']) > time() - ONLINE_TIMEOUT;
    }
    echo json_encode(['users' => $users]);
    exit;
}

if ($action === 'conversations') {
    $stmt = $pdo->query('
        SELECT c.*,
            (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) AS member_count
        FROM conversations c ORDER BY c.id ASC
    ');
    $convs = $stmt->fetchAll();
    foreach ($convs as &$c) {
        $members = getConversationMembers($pdo, (int)$c['id']);
        $c['members'] = $members;
    }
    echo json_encode(['conversations' => $convs]);
    exit;
}

if ($action === 'friendships') {
    $stmt = $pdo->query('
        SELECT fr.*, u1.username AS from_username, u1.nickname AS from_nickname,
            u2.username AS to_username, u2.nickname AS to_nickname
        FROM friend_requests fr
        JOIN users u1 ON u1.id = fr.from_user_id
        JOIN users u2 ON u2.id = fr.to_user_id
        WHERE fr.status = "approved"
        ORDER BY fr.id ASC
    ');
    echo json_encode(['friendships' => $stmt->fetchAll()]);
    exit;
}

if ($action === 'ban_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) { http_response_code(400); echo json_encode(['error' => '无效用户ID']); exit; }
    $stmt = $pdo->prepare('UPDATE users SET banned = 1 WHERE id = ?');
    $stmt->execute([$userId]);
    echo json_encode(['success' => true, 'message' => '用户已封禁']);
    exit;
}

if ($action === 'unban_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) { http_response_code(400); echo json_encode(['error' => '无效用户ID']); exit; }
    $stmt = $pdo->prepare('UPDATE users SET banned = 0 WHERE id = ?');
    $stmt->execute([$userId]);
    echo json_encode(['success' => true, 'message' => '用户已解封']);
    exit;
}

if ($action === 'ban_conversation') {
    $convId = (int)($_POST['conversation_id'] ?? 0);
    if ($convId <= 0) { http_response_code(400); echo json_encode(['error' => '无效会话ID']); exit; }
    $stmt = $pdo->prepare('UPDATE conversations SET banned = 1 WHERE id = ?');
    $stmt->execute([$convId]);
    echo json_encode(['success' => true, 'message' => '会话已封禁']);
    exit;
}

if ($action === 'unban_conversation') {
    $convId = (int)($_POST['conversation_id'] ?? 0);
    if ($convId <= 0) { http_response_code(400); echo json_encode(['error' => '无效会话ID']); exit; }
    $stmt = $pdo->prepare('UPDATE conversations SET banned = 0 WHERE id = ?');
    $stmt->execute([$convId]);
    echo json_encode(['success' => true, 'message' => '会话已解封']);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
