<?php
require_once 'config.php';

// ---- Auto-migration for admins table + banned columns ----
try {
    $r = $pdo->query("SHOW COLUMNS FROM users LIKE 'banned'");
    if (!$r->fetch()) {
        $pdo->exec("ALTER TABLE users ADD COLUMN banned TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar");
    }
    $r = $pdo->query("SHOW COLUMNS FROM conversations LIKE 'banned'");
    if (!$r->fetch()) {
        $pdo->exec("ALTER TABLE conversations ADD COLUMN banned TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_approve");
    }
    // Create admins table if not exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Seed default admin if table is empty
    $stmt = $pdo->query('SELECT COUNT(*) FROM admins');
    if ((int)$stmt->fetchColumn() === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO admins (username, password) VALUES (?, ?)')->execute(['admin', $hash]);
    }
} catch (Exception $e) {}

// ---- Admin login ----
$adminError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $adminError = '请填写用户名和密码。';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        if ($admin && password_verify($password, $admin['password'])) {
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            header('Location: admin.php');
            exit;
        } else {
            $adminError = '用户名或密码错误。';
        }
    }
}

// ---- Admin logout ----
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_id'], $_SESSION['admin_username']);
    header('Location: admin.php');
    exit;
}

// ---- Check admin auth ----
$isAdmin = isset($_SESSION['admin_id']);

// ---- Change password ----
$pwMsg = '';
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_pw'])) {
    $old = $_POST['old_pw'] ?? '';
    $new = $_POST['new_pw'] ?? '';
    $confirm = $_POST['confirm_pw'] ?? '';
    if ($old === '' || $new === '' || $confirm === '') {
        $pwMsg = '请填写所有字段。';
    } elseif ($new !== $confirm) {
        $pwMsg = '两次密码不一致。';
    } elseif (strlen($new) < 6) {
        $pwMsg = '密码至少6位。';
    } else {
        $stmt = $pdo->prepare('SELECT password FROM admins WHERE id = ?');
        $stmt->execute([$_SESSION['admin_id']]);
        $admin = $stmt->fetch();
        if ($admin && password_verify($old, $admin['password'])) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
            $stmt->execute([$hash, $_SESSION['admin_id']]);
            $pwMsg = 'success';
        } else {
            $pwMsg = '原密码错误。';
        }
    }
}

if (!$isAdmin):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>管理员登录 — ChatRoom</title>
<link rel="stylesheet" href="style.css">
<style>
body {
    display: flex; align-items: center; justify-content: center;
    min-height: 100vh; background: #1a1d29; font-family: var(--font);
}
.login-card {
    background: #fff; border-radius: 16px; padding: 44px 40px 36px;
    width: 400px; max-width: 92vw; box-shadow: 0 12px 48px rgba(0,0,0,.3);
    animation: cardIn .5s ease;
}
@keyframes cardIn {
    from { opacity:0; transform:translateY(24px) scale(.97); }
    to { opacity:1; transform:translateY(0) scale(1); }
}
.login-header { text-align: center; margin-bottom: 28px; }
.login-header .icon {
    width: 60px; height: 60px; margin: 0 auto 14px;
    background: linear-gradient(135deg, #6c5ce7, #fd79a8);
    border-radius: 16px; display: flex; align-items: center; justify-content: center;
    font-size: 26px; box-shadow: 0 6px 24px rgba(108,92,231,.25);
}
.login-header h1 { font-size: 22px; font-weight: 700; color: var(--text); margin-bottom: 4px; }
.login-header p { color: var(--text-2); font-size: 14px; }
.alert { padding: 12px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 18px; border: 1px solid; }
.alert-error { background: #fff0f0; color: #e74c3c; border-color: #ffd5d5; }
.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 13px; font-weight: 600; color: var(--text); margin-bottom: 6px; }
.form-group input {
    width: 100%; padding: 12px 14px; border: 2px solid var(--border); border-radius: 10px;
    font-size: 14px; font-family: var(--font); color: var(--text); outline: none;
    transition: border-color .25s, box-shadow .25s;
}
.form-group input:focus { border-color: #6c5ce7; box-shadow: 0 0 0 4px rgba(108,92,231,.1); }
.btn {
    display: inline-flex; align-items: center; justify-content: center;
    padding: 13px 24px; border: none; border-radius: 10px; font-size: 15px;
    font-weight: 600; font-family: var(--font); cursor: pointer;
    transition: transform .2s, box-shadow .2s; width: 100%;
}
.btn-primary { background: linear-gradient(135deg, #6c5ce7, #5a4bd1); color: #fff; box-shadow: 0 4px 14px rgba(108,92,231,.3); }
.btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(108,92,231,.35); }
.login-footer { text-align: center; margin-top: 20px; font-size: 13px; color: var(--text-3); }
.login-footer a { color: #6c5ce7; text-decoration: none; font-weight: 600; }
.login-footer a:hover { text-decoration: underline; }
</style>
</head>
<body>
<div class="login-card">
    <div class="login-header">
        <div class="icon">⚙</div>
        <h1>管理后台</h1>
        <p>ChatRoom 管理员登录</p>
    </div>
    <?php if ($adminError): ?>
        <div class="alert alert-error"><?= htmlspecialchars($adminError) ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="form-group">
            <label>管理员用户名</label>
            <input type="text" name="username" placeholder="admin" required autofocus>
        </div>
        <div class="form-group">
            <label>密码</label>
            <input type="password" name="password" placeholder="密码" required>
        </div>
        <button type="submit" name="admin_login" class="btn btn-primary">登录</button>
    </form>
    <div class="login-footer">
        默认账号: admin / 密码: admin123<br>
        <a href="index.php">← 返回聊天室</a>
    </div>
</div>
</body>
</html>
<?php exit; endif; ?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>管理后台 — ChatRoom</title>
<link rel="stylesheet" href="style.css">
<style>
:root {
    --admin-bg: #f0f2f7;
    --admin-sidebar: #1a1d29;
    --admin-sidebar-text: #c4c9d4;
    --admin-sidebar-active: #6c5ce7;
    --admin-card: #fff;
    --admin-danger: #e74c3c;
    --admin-success: #00b894;
    --admin-warning: #f39c12;
}
.admin-layout { display: flex; height: 100vh; }
.admin-sidebar { width: 220px; min-width: 220px; background: var(--admin-sidebar); display: flex; flex-direction: column; color: var(--admin-sidebar-text); }
.admin-sidebar-header { padding: 24px 20px; border-bottom: 1px solid rgba(255,255,255,.08); }
.admin-sidebar-header h2 { font-size: 18px; font-weight: 700; color: #fff; }
.admin-sidebar-header p { font-size: 12px; color: var(--admin-sidebar-text); margin-top: 2px; }
.admin-nav { flex: 1; padding: 12px 0; }
.admin-nav-item { display: flex; align-items: center; gap: 10px; padding: 12px 20px; font-size: 14px; font-weight: 500; color: var(--admin-sidebar-text); cursor: pointer; transition: background .2s, color .2s; border-left: 3px solid transparent; }
.admin-nav-item:hover { background: rgba(255,255,255,.06); color: #fff; }
.admin-nav-item.active { background: rgba(108,92,231,.15); color: #fff; border-left-color: var(--admin-sidebar-active); }
.admin-nav-item .icon { font-size: 16px; width: 22px; text-align: center; }
.admin-sidebar-footer { padding: 16px 20px; border-top: 1px solid rgba(255,255,255,.08); display: flex; flex-direction: column; gap: 8px; }
.admin-sidebar-footer a { color: var(--admin-sidebar-text); text-decoration: none; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 8px; transition: color .2s; }
.admin-sidebar-footer a:hover { color: #fff; }
.admin-main { flex: 1; display: flex; flex-direction: column; min-width: 0; overflow: hidden; }
.admin-header { padding: 16px 24px; background: var(--admin-card); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.admin-header h1 { font-size: 20px; font-weight: 700; color: var(--text); }
.admin-content { flex: 1; padding: 20px 24px; overflow-y: auto; background: var(--admin-bg); }
.tab-content { display: none; }
.tab-content.active { display: block; animation: fadeIn .3s ease; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
.stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px; }
.stat-card { background: var(--admin-card); border-radius: var(--radius-md); padding: 18px 20px; box-shadow: var(--shadow-sm); }
.stat-card .stat-value { font-size: 28px; font-weight: 700; color: var(--text); }
.stat-card .stat-label { font-size: 13px; color: var(--text-3); margin-top: 4px; }
.admin-table-wrap { background: var(--admin-card); border-radius: var(--radius-md); box-shadow: var(--shadow-sm); overflow: hidden; margin-bottom: 20px; }
.admin-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.admin-table th { background: var(--surface-2); color: var(--text-2); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--border); }
.admin-table td { padding: 11px 16px; border-bottom: 1px solid var(--border-light); color: var(--text); }
.admin-table tr:hover td { background: var(--surface-2); }
.admin-table tr:last-child td { border-bottom: none; }
.badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
.badge-banned { background: rgba(231,76,60,.12); color: var(--admin-danger); }
.badge-normal { background: var(--surface-2); color: var(--text-3); }
.badge-online { background: rgba(0,184,148,.12); color: var(--admin-success); }
.badge-offline { background: var(--surface-2); color: var(--text-3); }
.badge-group { background: rgba(0,132,227,.12); color: #0984e3; }
.badge-private { background: rgba(253,121,168,.12); color: #e84393; }
.btn-sm { padding: 5px 12px; border: none; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; transition: background .2s, transform .1s; font-family: var(--font); }
.btn-sm:active { transform: scale(.96); }
.btn-sm-ban { background: rgba(231,76,60,.12); color: var(--admin-danger); }
.btn-sm-ban:hover { background: rgba(231,76,60,.25); }
.btn-sm-unban { background: rgba(0,184,148,.12); color: var(--admin-success); }
.btn-sm-unban:hover { background: rgba(0,184,148,.25); }
.btn-sm-danger { background: rgba(231,76,60,.12); color: var(--admin-danger); }
.btn-sm-danger:hover { background: rgba(231,76,60,.25); }
.admin-toast { position: fixed; top: 20px; right: 20px; padding: 12px 20px; border-radius: var(--radius-sm); font-size: 14px; font-weight: 500; z-index: 999; animation: toastIn .3s ease; box-shadow: var(--shadow-md); }
.admin-toast.success { background: #d4edda; color: #155724; border: 1px solid #b8f0c8; }
.admin-toast.error { background: #fff0f0; color: #c0392b; border: 1px solid #ffd5d5; }
@keyframes toastIn { from { opacity: 0; transform: translateX(40px); } to { opacity: 1; transform: translateX(0); } }
.section-header { font-size: 16px; font-weight: 700; color: var(--text); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 2px solid var(--border); }
.empty-state { text-align: center; padding: 40px 0; color: var(--text-3); font-size: 14px; }
@media (max-width: 768px) {
    .admin-sidebar { width: 56px; min-width: 56px; }
    .admin-sidebar .admin-nav-item span:not(.icon), .admin-sidebar-header p, .admin-sidebar-header h2 { display: none; }
    .admin-sidebar-footer a span:not(.icon) { display: none; }
    .admin-sidebar-footer a { justify-content: center; }
    .admin-nav-item { justify-content: center; padding: 14px; }
    .stat-cards { grid-template-columns: 1fr 1fr; }
    .admin-table { font-size: 12px; }
    .admin-table th, .admin-table td { padding: 8px 10px; }
}
</style>
</head>
<body>

<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="admin-sidebar-header">
            <h2>⚙ 管理</h2>
            <p>ChatRoom 后台</p>
        </div>
        <nav class="admin-nav">
            <div class="admin-nav-item active" data-tab="dashboard"><span class="icon">📊</span><span>概览</span></div>
            <div class="admin-nav-item" data-tab="users"><span class="icon">👥</span><span>用户管理</span></div>
            <div class="admin-nav-item" data-tab="conversations"><span class="icon">💬</span><span>会话管理</span></div>
            <div class="admin-nav-item" data-tab="friendships"><span class="icon">🤝</span><span>好友关系</span></div>
            <div class="admin-nav-item" data-tab="settings"><span class="icon">🔑</span><span>修改密码</span></div>
        </nav>
        <div class="admin-sidebar-footer">
            <a href="index.php">← 返回聊天室</a>
            <a href="?logout=1">🚪 退出登录</a>
        </div>
    </aside>
    <div class="admin-main">
        <header class="admin-header">
            <h1 id="pageTitle">概览</h1>
            <span style="font-size:13px;color:var(--text-3)">管理员: <?= htmlspecialchars($_SESSION['admin_username']) ?></span>
        </header>
        <div class="admin-content" id="adminContent"></div>
    </div>
</div>

<script>
let currentTab = 'dashboard';

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = 'admin-toast ' + type;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 2500);
}

document.querySelectorAll('.admin-nav-item').forEach(el => {
    el.addEventListener('click', function() {
        document.querySelectorAll('.admin-nav-item').forEach(x => x.classList.remove('active'));
        this.classList.add('active');
        currentTab = this.dataset.tab;
        document.getElementById('pageTitle').textContent = this.querySelector('span:last-child').textContent;
        loadTab(currentTab);
    });
});

function loadTab(tab) {
    switch (tab) {
        case 'dashboard': loadDashboard(); break;
        case 'users': loadUsers(); break;
        case 'conversations': loadConversations(); break;
        case 'friendships': loadFriendships(); break;
        case 'settings': loadSettings(); break;
    }
}

async function api(method, data) {
    const opts = { method };
    if (method === 'GET') {
        const params = new URLSearchParams(data);
        const res = await fetch('api/admin.php?' + params.toString());
        return res.json();
    } else {
        const fd = new FormData();
        for (const k in data) fd.append(k, data[k]);
        const res = await fetch('api/admin.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (!res.ok && json.error) throw new Error(json.error);
        return json;
    }
}

async function loadDashboard() {
    const [usersData, convsData] = await Promise.all([
        api('GET', { action: 'users' }),
        api('GET', { action: 'conversations' })
    ]);
    const users = usersData.users || [];
    const convs = convsData.conversations || [];
    document.getElementById('adminContent').innerHTML = `
        <div class="stat-cards">
            <div class="stat-card"><div class="stat-value">${users.length}</div><div class="stat-label">👥 注册用户</div></div>
            <div class="stat-card"><div class="stat-value">${users.filter(u => u.is_online).length}</div><div class="stat-label">🟢 在线用户</div></div>
            <div class="stat-card"><div class="stat-value">${users.filter(u => u.banned == 1).length}</div><div class="stat-label">🚫 已封禁用户</div></div>
            <div class="stat-card"><div class="stat-value">${convs.length}</div><div class="stat-label">💬 总会话数</div></div>
            <div class="stat-card"><div class="stat-value">${convs.filter(c => c.type === 'group').length}</div><div class="stat-label">👥 群聊数</div></div>
            <div class="stat-card"><div class="stat-value">${convs.filter(c => c.banned == 1).length}</div><div class="stat-label">🚫 已封禁会话</div></div>
        </div>
        <p style="font-size:13px;color:var(--text-3)">💡 使用左侧导航管理用户、会话和好友关系。</p>
    `;
}

async function loadUsers() {
    const data = await api('GET', { action: 'users' });
    const users = data.users || [];
    let html = '<div class="section-header">👥 用户列表 (' + users.length + ')</div>';
    html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>ID</th><th>用户名</th><th>昵称</th><th>邮箱</th><th>用户码</th><th>状态</th><th>注册时间</th><th>操作</th></tr></thead><tbody>';
    for (const u of users) {
        const banBadge = u.banned == 1 ? '<span class="badge badge-banned">已封禁</span>' : '';
        const onlineBadge = u.is_online ? '<span class="badge badge-online">在线</span>' : '<span class="badge badge-offline">离线</span>';
        const banBtn = u.banned == 1
            ? `<button class="btn-sm btn-sm-unban" onclick="unbanUser(${u.id})">解封</button>`
            : `<button class="btn-sm btn-sm-ban" onclick="banUser(${u.id})">封禁</button>`;
        html += `<tr><td>${u.id}</td><td><strong>${esc(u.username)}</strong></td><td>${esc(u.nickname || '-')}</td><td>${esc(u.email)}</td><td>${esc(u.user_code)}</td><td>${onlineBadge} ${banBadge}</td><td style="font-size:12px;color:var(--text-3)">${u.created_at}</td><td>${banBtn}</td></tr>`;
    }
    html += '</tbody></table></div>';
    document.getElementById('adminContent').innerHTML = html;
}

async function banUser(id) {
    if (!confirm('确认封禁该用户？')) return;
    try { await api('POST', { action: 'ban_user', user_id: id }); showToast('已封禁用户', 'success'); loadUsers(); }
    catch (e) { showToast(e.message, 'error'); }
}

async function unbanUser(id) {
    try { await api('POST', { action: 'unban_user', user_id: id }); showToast('已解封用户', 'success'); loadUsers(); }
    catch (e) { showToast(e.message, 'error'); }
}

async function loadConversations() {
    const data = await api('GET', { action: 'conversations' });
    const convs = data.conversations || [];
    let html = '<div class="section-header">💬 会话列表 (' + convs.length + ')</div>';
    html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>ID</th><th>类型</th><th>名称</th><th>群码</th><th>成员数</th><th>状态</th><th>创建时间</th><th>操作</th></tr></thead><tbody>';
    for (const c of convs) {
        const typeBadge = c.type === 'group' ? '<span class="badge badge-group">群聊</span>' : '<span class="badge badge-private">私聊</span>';
        const banBtn = c.banned == 1
            ? `<button class="btn-sm btn-sm-unban" onclick="unbanConv(${c.id})">解封</button>`
            : `<button class="btn-sm btn-sm-ban" onclick="banConv(${c.id})">封禁</button>`;
        const displayName = c.type === 'group' ? esc(c.name || '未命名群聊') : '私聊会话';
        const memberNames = (c.members || []).map(m => esc(m.nickname || m.username)).join(', ');
        html += `<tr><td>${c.id}</td><td>${typeBadge}</td><td>${displayName}</td><td style="font-size:12px;color:var(--text-3)">${esc(c.group_code || '-')}</td><td>${c.member_count}</td><td>${c.banned == 1 ? '<span class="badge badge-banned">已封禁</span>' : '<span class="badge badge-normal">正常</span>'}</td><td style="font-size:12px;color:var(--text-3)">${c.created_at}</td><td>${banBtn} <button class="btn-sm btn-sm-ban" onclick="alert('成员: ${esc(memberNames)}')">成员</button></td></tr>`;
    }
    html += '</tbody></table></div>';
    document.getElementById('adminContent').innerHTML = html;
}

async function banConv(id) {
    if (!confirm('确认封禁该会话？')) return;
    try { await api('POST', { action: 'ban_conversation', conversation_id: id }); showToast('已封禁会话', 'success'); loadConversations(); }
    catch (e) { showToast(e.message, 'error'); }
}

async function unbanConv(id) {
    try { await api('POST', { action: 'unban_conversation', conversation_id: id }); showToast('已解封会话', 'success'); loadConversations(); }
    catch (e) { showToast(e.message, 'error'); }
}

async function loadFriendships() {
    const data = await api('GET', { action: 'friendships' });
    const friendships = data.friendships || [];
    let html = '<div class="section-header">🤝 好友关系 (' + friendships.length + ')</div>';
    if (friendships.length === 0) {
        html += '<div class="empty-state">暂无好友关系</div>';
    } else {
        html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>ID</th><th>发起方</th><th>接收方</th><th>建立时间</th></tr></thead><tbody>';
        for (const f of friendships) {
            html += `<tr><td>${f.id}</td><td>${esc(f.from_nickname || f.from_username)} <span style="color:var(--text-3);font-size:12px">(#${f.from_user_id})</span></td><td>${esc(f.to_nickname || f.to_username)} <span style="color:var(--text-3);font-size:12px">(#${f.to_user_id})</span></td><td style="font-size:12px;color:var(--text-3)">${f.created_at}</td></tr>`;
        }
        html += '</tbody></table></div>';
    }
    document.getElementById('adminContent').innerHTML = html;
}

function loadSettings() {
    const msg = <?= json_encode($pwMsg) ?>;
    document.getElementById('adminContent').innerHTML = `
        <div class="section-header">🔑 修改密码</div>
        <div class="admin-table-wrap" style="max-width:480px;padding:24px">
            ${msg === 'success' ? '<div style="padding:12px 16px;border-radius:8px;background:#d4edda;color:#155724;margin-bottom:16px;font-size:14px;font-weight:500">✅ 密码修改成功！</div>' : (msg ? '<div style="padding:12px 16px;border-radius:8px;background:#fff0f0;color:#e74c3c;margin-bottom:16px;font-size:14px;font-weight:500">' + esc(msg) + '</div>' : '')}
            <form method="post" id="pwForm">
                <div class="form-group" style="margin-bottom:14px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:5px">原密码</label>
                    <input type="password" name="old_pw" required style="width:100%;padding:10px 12px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:var(--font);outline:none">
                </div>
                <div class="form-group" style="margin-bottom:14px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:5px">新密码</label>
                    <input type="password" name="new_pw" required minlength="6" style="width:100%;padding:10px 12px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:var(--font);outline:none">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:5px">确认新密码</label>
                    <input type="password" name="confirm_pw" required minlength="6" style="width:100%;padding:10px 12px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:var(--font);outline:none">
                </div>
                <button type="submit" name="change_pw" class="btn-sm" style="padding:10px 24px;background:linear-gradient(135deg,#6c5ce7,#5a4bd1);color:#fff;font-size:14px;border-radius:8px">保存密码</button>
            </form>
        </div>
    `;
}

function esc(s) {
    if (!s) return '';
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

loadDashboard();
</script>
</body>
</html>
