<?php
require_once 'config.php';
redirectIfNotLoggedIn();

// Ensure session has all required fields (upgrade safeguard)
if (empty($_SESSION['user_code'])) {
    $user = getUserById($pdo, $_SESSION['user_id']);
    if ($user) {
        if (empty($user['user_code'])) {
            $user['user_code'] = generateUserCode($pdo);
            $stmt = $pdo->prepare('UPDATE users SET user_code = ? WHERE id = ?');
            $stmt->execute([$user['user_code'], $_SESSION['user_id']]);
        }
        $_SESSION['user_code'] = $user['user_code'];
        $_SESSION['nickname'] = $user['nickname'] ?? $user['username'];
        $_SESSION['user_avatar'] = $user['avatar'];
    }
}

// Ensure user_avatar is in session
if (!isset($_SESSION['user_avatar'])) {
    $stmt = $pdo->prepare('SELECT avatar FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    $_SESSION['user_avatar'] = $row ? $row['avatar'] : null;
}


updateActivity($pdo, $_SESSION['user_id']);
$onlineCount = getOnlineCount($pdo);
$convs = getConversations($pdo, $_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ChatRoom</title>
<link rel="stylesheet" href="style.css?v=<?= filemtime('style.css') ?>">
</head>
<body>

<div class="app-container">
    <!-- ===== Sidebar ===== -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">💬</div>
            <h2>ChatRoom</h2>
            <p class="brand-subtitle">保持联系</p>
        </div>

        <!-- Search -->
        <div class="sidebar-search">
            <div class="search-wrap">
                <input type="text" id="searchInput" placeholder="搜索昵称/用户码..." maxlength="20">
                <button class="search-btn" id="searchBtn">搜索</button>
            </div>
        </div>

        <!-- Friend requests badge -->
        <div class="friend-request-bar" id="friendReqBar" style="display:none" onclick="document.getElementById('friendReqModal').classList.remove('hidden')">
            <span>👥 好友请求</span>
            <span class="req-badge" id="friendReqBadge">0</span>
        </div>

        <!-- Conversations (friends + groups) -->
        <div class="conv-list" id="convList">
            <div class="conv-section">
                <div class="conv-item active" data-id="0" data-type="public">
                    <div class="conv-avatar" style="background:#6c5ce7">#</div>
                    <div class="conv-info">
                        <div class="conv-name">公共聊天</div>
                        <div class="conv-preview">所有人</div>
                    </div>
                </div>
            </div>
            <div class="conv-section" id="friendSection" style="display:none">
                <div class="conv-section-title">👥 好友</div>
                <div id="friendList"></div>
            </div>
            <div class="conv-section" id="groupSection">
                <div class="conv-section-title">
                    <span>👥 群聊</span>
                    <button class="conv-add-btn" id="createGroupBtn" title="创建群聊">创建群聊</button>
                </div>
                <div id="groupList"></div>
            </div>
        </div>

        <!-- Online Users (compact) -->
        <div class="online-section" id="onlineSection">
            <div class="online-header" id="onlineToggle" style="cursor:pointer">
                <span class="online-dot"></span>
                <span>在线 — <strong id="onlineCount"><?= $onlineCount ?></strong></span>
                <span class="online-arrow" id="onlineArrow">▸</span>
            </div>
            <div class="user-list" id="userList" style="display:none"></div>
        </div>

        <!-- Sidebar footer -->
        <div class="sidebar-footer">
            <div class="current-user" id="currentUserBtn" style="cursor:pointer">
                <div class="user-avatar-sm" style="background:<?= htmlspecialchars($_SESSION['avatar_color']) ?>;overflow:hidden">
                    <?php if (!empty($_SESSION['user_avatar'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['user_avatar']) ?>" style="width:100%;height:100%;object-fit:cover">
                    <?php else: ?>
                        <?= strtoupper(($_SESSION['nickname'] ?? $_SESSION['username'])[0]) ?>
                    <?php endif; ?>
                </div>
                <div class="current-user-info">
                    <span class="current-user-name"><?= htmlspecialchars($_SESSION['nickname'] ?? $_SESSION['username']) ?></span>
                    <span class="current-user-status">#<?= htmlspecialchars($_SESSION['user_code']) ?></span>
                </div>
            </div>
            <a href="logout.php" class="logout-btn" title="退出登录">🚪</a>
        </div>
    </aside>

    <!-- ===== Main ===== -->
    <div class="main-content">
        <!-- Chat Header -->
        <header class="chat-header">
            <button class="menu-toggle" id="menuToggle">☰</button>
            <div class="chat-header-info" id="chatHeaderInfo">
                <h3 id="activeConvName">公共聊天</h3>
                <span class="chat-header-meta" id="activeConvMeta">所有人</span>
            </div>
            <div class="chat-header-actions" id="headerActions">
                <div class="header-online" id="headerOnlineToggle">
                    <span class="online-dot-sm"></span>
                    <span id="headerOnlineCount"><?= $onlineCount ?></span>
                    <span class="online-label">在线</span>
                </div>
                <div class="header-online-list" id="headerOnlineList" style="display:none"></div>
                <span class="status-indicator" style="margin-left:10px"></span>
            </div>
        </header>

        <!-- Messages -->
        <div class="messages-container" id="messagesContainer">
            <div class="loading-msg">加载中...</div>
        </div>

        <!-- Image preview -->
        <div class="image-preview" id="imagePreview" style="display:none">
            <img id="previewImg" src="" alt="preview">
            <button type="button" class="preview-close" id="previewClose">✕</button>
        </div>

        <!-- Input -->
        <div class="input-area">
            <div class="input-wrapper">
                <button type="button" class="tool-btn emoji-btn" id="emojiBtn" title="表情">😊</button>
                <button type="button" class="tool-btn image-btn" id="imageBtn" title="图片">🖼️</button>
                <input type="file" id="fileInput" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                <textarea id="msgInput" rows="1" placeholder="输入消息..." maxlength="500"></textarea>
                <div class="input-actions">
                    <span class="char-count" id="charCount">0</span>
                    <button class="send-btn" id="sendBtn" disabled>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===== Modals ===== -->

<!-- Search result modal -->
<div class="modal-overlay hidden" id="searchModal">
    <div class="modal-box sm">
        <div class="modal-header">
            <h3>搜索结果</h3>
            <button class="modal-close" id="searchClose">✕</button>
        </div>
        <div class="modal-body" id="searchResult">
            <p class="modal-empty">输入昵称、用户码或群聊码搜索</p>
        </div>
    </div>
</div>

<!-- Profile modal -->
<div class="modal-overlay hidden" id="profileModal">
    <div class="modal-box sm">
        <div class="modal-header">
            <h3 id="profileTitle">个人资料</h3>
            <button class="modal-close" id="profileClose">✕</button>
        </div>
        <div class="modal-body" id="profileBody"></div>
    </div>
</div>

<!-- My Profile / Edit -->
<div class="modal-overlay hidden" id="myProfileModal">
    <div class="modal-box sm">
        <div class="modal-header">
            <h3>我的资料</h3>
            <button class="modal-close" id="myProfileClose">✕</button>
        </div>
        <div class="modal-body" id="myProfileBody">
            <form id="profileForm">
                <div class="form-group">
                    <label>用户名</label>
                    <input type="text" id="profUsername" disabled style="background:var(--surface-2)">
                </div>
                <div class="form-group">
                    <label>用户码</label>
                    <input type="text" id="profCode" disabled style="background:var(--surface-2)">
                </div>
                <div class="form-group">
                    <label>昵称</label>
                    <input type="text" id="profNickname" maxlength="20" required>
                </div>
                <div class="form-group">
                    <label>签名</label>
                    <textarea id="profBio" maxlength="200" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label>头像颜色</label>
                    <div class="color-picker" id="colorPicker"></div>
                </div>
                <div class="form-group">
                    <label>上传头像</label>
                    <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/gif,image/webp">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">保存</button>
            </form>
        </div>
    </div>
</div>

<!-- Friend Request Modal -->
<div class="modal-overlay hidden" id="friendReqModal">
    <div class="modal-box sm">
        <div class="modal-header">
            <h3>好友请求</h3>
            <button class="modal-close" id="friendReqClose">✕</button>
        </div>
        <div class="modal-body" id="friendReqBody">
            <p class="modal-empty">暂无好友请求</p>
        </div>
    </div>
</div>

<!-- Create group modal -->
<div class="modal-overlay hidden" id="groupModal">
    <div class="modal-box md">
        <div class="modal-header">
            <h3>创建群聊</h3>
            <button class="modal-close" id="groupClose">✕</button>
        </div>
        <div class="modal-body">
            <form id="groupForm">
                <div class="form-group">
                    <label>群名称</label>
                    <input type="text" id="groupName" maxlength="30" placeholder="输入群名称" required>
                </div>
                <div class="form-group">
                    <label>选择好友（至少 1 位）<span id="selectedCount">已选 0 人</span></label>
                    <div class="friend-picker" id="friendPicker">
                        <p class="modal-empty" style="padding:12px 0;font-size:13px">加载好友列表...</p>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">创建群聊</button>
            </form>
        </div>
    </div>
</div>

<!-- Group settings modal -->
<div class="modal-overlay hidden" id="groupSettingsModal">
    <div class="modal-box sm">
        <div class="modal-header">
            <h3 id="gsTitle">群设置</h3>
            <button class="modal-close" id="gsClose">✕</button>
        </div>
        <div class="modal-body" id="gsBody"></div>
    </div>
</div>

<!-- ===== Emoji picker ===== -->
<div class="emoji-picker" id="emojiPicker">
    <div class="emoji-grid" id="emojiGrid"></div>
</div>

<!-- ===== Templates ===== -->
<template id="msgTemplate">
    <div class="msg">
        <div class="msg-avatar"></div>
        <div class="msg-body">
            <div class="msg-head">
                <span class="msg-name"></span>
                <span class="msg-time"></span>
            </div>
            <div class="msg-bubble">
                <div class="msg-text"></div>
                <div class="msg-image"></div>
            </div>
        </div>
    </div>
</template>

<template id="systemTemplate">
    <div class="system-msg"></div>
</template>

<template id="convItemTemplate">
    <div class="conv-item" data-id="" data-type="">
        <div class="conv-avatar"></div>
        <div class="conv-info">
            <div class="conv-name"></div>
            <div class="conv-preview"></div>
        </div>
    </div>
</template>

<script>
// Pass PHP session data to JS
const SESSION = {
    userId: <?= $_SESSION['user_id'] ?>,
    username: '<?= htmlspecialchars($_SESSION['username'], ENT_QUOTES) ?>',
    nickname: '<?= htmlspecialchars($_SESSION['nickname'] ?? $_SESSION['username'], ENT_QUOTES) ?>',
    userCode: '<?= htmlspecialchars($_SESSION['user_code'] ?? '', ENT_QUOTES) ?>',
    userAvatar: '<?= htmlspecialchars($_SESSION['user_avatar'] ?? '', ENT_QUOTES) ?>',
    avatarColor: '<?= htmlspecialchars($_SESSION['avatar_color'] ?? '#6c5ce7', ENT_QUOTES) ?>'
};
</script>
<script src="script.js?v=<?= filemtime('script.js') ?>"></script>
</body>
</html>
