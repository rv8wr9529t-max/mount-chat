<?php
require_once __DIR__ . '/../config.php';
redirectIfNotLoggedIn();
header('Content-Type: application/json');

updateActivity($pdo, $_SESSION['user_id']);

$convs = getConversations($pdo, $_SESSION['user_id']);

// Enrich with display info
foreach ($convs as &$c) {
    if ($c['type'] === 'private') {
        $members = getConversationMembers($pdo, (int)$c['id']);
        foreach ($members as $m) {
            if ((int)$m['user_id'] !== (int)$_SESSION['user_id']) {
                $c['display_name'] = $m['nickname'] ?: $m['username'];
                $c['display_avatar'] = $m['avatar'] ?? null;
                $c['display_color'] = $m['avatar_color'];
                $c['other_user_code'] = $m['user_code'];
                $c['other_user_id'] = (int)$m['user_id'];
                break;
            }
        }
        $c['section'] = 'friend';
    } else {
        $c['display_name'] = $c['name'] ?: '未命名群聊';
        $c['display_avatar'] = $c['avatar'] ?? null;
        $c['display_color'] = '#6c5ce7';
        $c['section'] = 'group';

        // Count online members in group
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM conversation_members cm
            JOIN users u ON u.id = cm.user_id
            WHERE cm.conversation_id = ? AND u.last_activity >= DATE_SUB(NOW(), INTERVAL ? SECOND)
        ');
        $stmt->execute([(int)$c['id'], ONLINE_TIMEOUT]);
        $c['online_members'] = (int)$stmt->fetchColumn();
    }

    $stmt = $pdo->prepare('SELECT username, message, image, created_at FROM conversation_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([(int)$c['id']]);
    $last = $stmt->fetch();
    if ($last) {
        $c['last_msg'] = $last['image'] ? '[图片]' : $last['message'];
        $c['last_user'] = $last['username'];
        $c['last_time'] = $last['created_at'];
    } else {
        $c['last_msg'] = null;
    }
}

echo json_encode(['conversations' => $convs]);
