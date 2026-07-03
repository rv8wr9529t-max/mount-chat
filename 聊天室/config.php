<?php
session_start();

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'chatroom');
define('DB_USER', 'root');
define('DB_PASS', '');

define('ONLINE_TIMEOUT', 120);

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// ---- Auth ----
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function redirectIfNotLoggedIn(): void {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function updateActivity(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?');
    $stmt->execute([$userId]);
}

// ---- Users ----
function getOnlineUsers(PDO $pdo): array {
    $stmt = $pdo->prepare('SELECT id, username, nickname, user_code, avatar_color, avatar FROM users WHERE last_activity >= DATE_SUB(NOW(), INTERVAL ? SECOND) ORDER BY username');
    $stmt->execute([ONLINE_TIMEOUT]);
    return $stmt->fetchAll();
}

function getOnlineCount(PDO $pdo): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE last_activity >= DATE_SUB(NOW(), INTERVAL ? SECOND)');
    $stmt->execute([ONLINE_TIMEOUT]);
    return (int)$stmt->fetchColumn();
}

function getUserById(PDO $pdo, int $id): ?array {
    $stmt = $pdo->prepare('SELECT id, username, nickname, user_code, bio, avatar_color, avatar, created_at FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function getUserByCode(PDO $pdo, string $code): ?array {
    $stmt = $pdo->prepare('SELECT id, username, nickname, user_code, bio, avatar_color, avatar, created_at FROM users WHERE user_code = ?');
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

function generateUserCode(PDO $pdo): string {
    do {
        $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT id FROM users WHERE user_code = ?');
        $stmt->execute([$code]);
    } while ($stmt->fetch());
    return $code;
}

function generateGroupCode(PDO $pdo): string {
    do {
        $code = (string)random_int(100000000, 999999999);
        $stmt = $pdo->prepare('SELECT id FROM conversations WHERE group_code = ?');
        $stmt->execute([$code]);
    } while ($stmt->fetch());
    return $code;
}

// ---- Conversations ----
function getConversations(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare('
        SELECT c.*, cm.role,
            (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) AS member_count
        FROM conversations c
        JOIN conversation_members cm ON cm.conversation_id = c.id AND cm.user_id = ?
        ORDER BY c.created_at DESC
    ');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function getConversationById(PDO $pdo, int $convId): ?array {
    $stmt = $pdo->prepare('SELECT * FROM conversations WHERE id = ?');
    $stmt->execute([$convId]);
    return $stmt->fetch() ?: null;
}

function getConversationMembers(PDO $pdo, int $convId): array {
    $stmt = $pdo->prepare('
        SELECT cm.*, u.username, u.nickname, u.user_code, u.avatar_color, u.avatar
        FROM conversation_members cm
        JOIN users u ON u.id = cm.user_id
        WHERE cm.conversation_id = ?
        ORDER BY cm.role ASC, cm.joined_at ASC
    ');
    $stmt->execute([$convId]);
    return $stmt->fetchAll();
}

function getPrivateConversation(PDO $pdo, int $user1, int $user2): ?int {
    // Find a private conversation containing exactly these two users
    $stmt = $pdo->prepare('
        SELECT c.id FROM conversations c
        WHERE c.type = "private"
        AND (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) = 2
        AND EXISTS (SELECT 1 FROM conversation_members WHERE conversation_id = c.id AND user_id = ?)
        AND EXISTS (SELECT 1 FROM conversation_members WHERE conversation_id = c.id AND user_id = ?)
        LIMIT 1
    ');
    $stmt->execute([$user1, $user2]);
    $row = $stmt->fetch();
    return $row ? (int)$row['id'] : null;
}

function createPrivateConversation(PDO $pdo, int $user1, int $user2): int {
    $stmt = $pdo->prepare('INSERT INTO conversations (type) VALUES ("private")');
    $stmt->execute();
    $convId = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare('INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "member")');
    $stmt->execute([$convId, $user1]);
    $stmt->execute([$convId, $user2]);
    return $convId;
}

function isConversationMember(PDO $pdo, int $convId, int $userId): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?');
    $stmt->execute([$convId, $userId]);
    return (bool)$stmt->fetch();
}

function getMemberRole(PDO $pdo, int $convId, int $userId): ?string {
    $stmt = $pdo->prepare('SELECT role FROM conversation_members WHERE conversation_id = ? AND user_id = ?');
    $stmt->execute([$convId, $userId]);
    $row = $stmt->fetch();
    return $row ? $row['role'] : null;
}

function getColors(): array {
    return ['#6c5ce7','#fd79a8','#00b894','#0984e3','#e17055','#00cec9','#a29bfe','#fdcb6e','#e84393','#55a3e8','#f8a5c2','#74b9ff'];
}
