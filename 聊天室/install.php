<?php
session_start();

$step = 'start';
$error = '';
$success = '';

define('CONFIG_FILE', __DIR__ . '/config.php');
define('SCHEMA_FILE', __DIR__ . '/schema.sql');

// ---- Detect current state ----
$alreadyInstalled = file_exists(CONFIG_FILE) && filesize(CONFIG_FILE) > 50;
$canWrite = is_writable(__DIR__) && (!file_exists(CONFIG_FILE) || is_writable(CONFIG_FILE));
$schemaExists = file_exists(SCHEMA_FILE);

// ---- Navigation (GET overrides default) ----
$navStep = $_GET['step'] ?? '';
$userNav = $navStep === 'db';

// ---- Handle form ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'test_db') {
        $host     = trim($_POST['db_host'] ?? 'localhost');
        $port     = trim($_POST['db_port'] ?? '3306');
        $dbName   = trim($_POST['db_name'] ?? 'chatroom');
        $dbUser   = trim($_POST['db_user'] ?? 'root');
        $dbPass   = $_POST['db_pass'] ?? '';

        try {
            $dsn = "mysql:host=$host;port=$port;charset=utf8mb4";
            $testPdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);

            // Try creating database if not exists
            $testPdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $testPdo->exec("USE `$dbName`");

            // Run schema
            if ($schemaExists) {
                $sql = file_get_contents(SCHEMA_FILE);
                // Remove CREATE DATABASE / USE lines since we already handled that
                $lines = explode("\n", $sql);
                $filtered = [];
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if (preg_match('/^(CREATE\s+DATABASE|USE\s+|DROP\s+DATABASE)/i', $trimmed)) {
                        continue;
                    }
                    $filtered[] = $line;
                }
                $sql = implode("\n", $filtered);
                $testPdo->exec($sql);
            }

            // Auto-migration: add missing columns/tables (upgrade from old version)
            try {
                // messages.image
                $r = $testPdo->query("SHOW COLUMNS FROM messages LIKE 'image'");
                if (!$r->fetch()) {
                    $testPdo->exec("ALTER TABLE messages ADD COLUMN image VARCHAR(255) DEFAULT NULL AFTER message");
                    $testPdo->exec("ALTER TABLE messages MODIFY COLUMN message TEXT DEFAULT NULL");
                }
                // users.nickname
                $r = $testPdo->query("SHOW COLUMNS FROM users LIKE 'nickname'");
                if (!$r->fetch()) {
                    $testPdo->exec("ALTER TABLE users ADD COLUMN nickname VARCHAR(50) DEFAULT NULL AFTER username");
                }
                // users.user_code
                $r = $testPdo->query("SHOW COLUMNS FROM users LIKE 'user_code'");
                if (!$r->fetch()) {
                    $testPdo->exec("ALTER TABLE users ADD COLUMN user_code CHAR(6) NOT NULL AFTER email");
                    // Assign codes to existing users
                    $stmt = $testPdo->query("SELECT id FROM users WHERE user_code IS NULL OR user_code = ''");
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        do {
                            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
                            $check = $testPdo->prepare("SELECT id FROM users WHERE user_code = ?");
                            $check->execute([$code]);
                        } while ($check->fetch());
                        $upd = $testPdo->prepare("UPDATE users SET user_code = ? WHERE id = ?");
                        $upd->execute([$code, $row['id']]);
                    }
                    $testPdo->exec("ALTER TABLE users MODIFY user_code CHAR(6) NOT NULL");
                }
                // users.bio
                $r = $testPdo->query("SHOW COLUMNS FROM users LIKE 'bio'");
                if (!$r->fetch()) {
                    $testPdo->exec("ALTER TABLE users ADD COLUMN bio VARCHAR(200) DEFAULT '这个人很懒，什么都没写。' AFTER user_code");
                }
                // users.avatar
                $r = $testPdo->query("SHOW COLUMNS FROM users LIKE 'avatar'");
                if (!$r->fetch()) {
                    $testPdo->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) DEFAULT NULL AFTER avatar_color");
                }
                // Ensure upload directories exist
                $uploadBase = __DIR__ . '/uploads';
                $uploadAvatar = $uploadBase . '/avatars';
                if (!is_dir($uploadBase)) @mkdir($uploadBase, 0755, true);
                if (!is_dir($uploadAvatar)) @mkdir($uploadAvatar, 0755, true);

                // New tables
                $testPdo->exec("CREATE TABLE IF NOT EXISTS conversations (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    type ENUM('private','group') NOT NULL,
                    name VARCHAR(100) DEFAULT NULL,
                    avatar VARCHAR(255) DEFAULT NULL,
                    group_code CHAR(9) DEFAULT NULL UNIQUE,
                    auto_approve TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_group_code (group_code),
                    INDEX idx_type (type)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $testPdo->exec("CREATE TABLE IF NOT EXISTS conversation_members (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    conversation_id INT NOT NULL,
                    user_id INT NOT NULL,
                    role ENUM('owner','admin','member') NOT NULL DEFAULT 'member',
                    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uk_member (conversation_id, user_id),
                    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $testPdo->exec("CREATE TABLE IF NOT EXISTS conversation_messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    conversation_id INT NOT NULL,
                    user_id INT NOT NULL,
                    username VARCHAR(50) NOT NULL,
                    message TEXT,
                    image VARCHAR(255) DEFAULT NULL,
                    avatar_color VARCHAR(7) NOT NULL DEFAULT '#6c5ce7',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_conv_created (conversation_id, created_at),
                    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $testPdo->exec("CREATE TABLE IF NOT EXISTS join_requests (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    conversation_id INT NOT NULL,
                    user_id INT NOT NULL,
                    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_conv_status (conversation_id, status),
                    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Exception $e) {
                // Tables might not exist yet on fresh install, that's fine
            }

            // Write config
            $configContent = <<<PHP
<?php
session_start();

define('DB_HOST', '$host');
define('DB_PORT', '$port');
define('DB_NAME', '$dbName');
define('DB_USER', '$dbUser');
define('DB_PASS', '$dbPass');

define('ONLINE_TIMEOUT', 120);

try {
    \$pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException \$e) {
    die('Database connection failed: ' . \$e->getMessage());
}

// ---- Auth ----
function isLoggedIn(): bool {
    return isset(\$_SESSION['user_id']);
}

function redirectIfNotLoggedIn(): void {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function updateActivity(PDO \$pdo, int \$userId): void {
    \$stmt = \$pdo->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?');
    \$stmt->execute([\$userId]);
}

// ---- Users ----
function getOnlineUsers(PDO \$pdo): array {
    \$stmt = \$pdo->prepare('SELECT id, username, nickname, user_code, avatar_color, avatar FROM users WHERE last_activity >= DATE_SUB(NOW(), INTERVAL ? SECOND) ORDER BY username');
    \$stmt->execute([ONLINE_TIMEOUT]);
    return \$stmt->fetchAll();
}

function getOnlineCount(PDO \$pdo): int {
    \$stmt = \$pdo->prepare('SELECT COUNT(*) FROM users WHERE last_activity >= DATE_SUB(NOW(), INTERVAL ? SECOND)');
    \$stmt->execute([ONLINE_TIMEOUT]);
    return (int)\$stmt->fetchColumn();
}

function getUserById(PDO \$pdo, int \$id): ?array {
    \$stmt = \$pdo->prepare('SELECT id, username, nickname, user_code, bio, avatar_color, avatar, created_at FROM users WHERE id = ?');
    \$stmt->execute([\$id]);
    return \$stmt->fetch() ?: null;
}

function getUserByCode(PDO \$pdo, string \$code): ?array {
    \$stmt = \$pdo->prepare('SELECT id, username, nickname, user_code, bio, avatar_color, avatar, created_at FROM users WHERE user_code = ?');
    \$stmt->execute([\$code]);
    return \$stmt->fetch() ?: null;
}

function generateUserCode(PDO \$pdo): string {
    do {
        \$code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        \$stmt = \$pdo->prepare('SELECT id FROM users WHERE user_code = ?');
        \$stmt->execute([\$code]);
    } while (\$stmt->fetch());
    return \$code;
}

function generateGroupCode(PDO \$pdo): string {
    do {
        \$code = (string)random_int(100000000, 999999999);
        \$stmt = \$pdo->prepare('SELECT id FROM conversations WHERE group_code = ?');
        \$stmt->execute([\$code]);
    } while (\$stmt->fetch());
    return \$code;
}

// ---- Conversations ----
function getConversations(PDO \$pdo, int \$userId): array {
    \$stmt = \$pdo->prepare('
        SELECT c.*, cm.role,
            (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) AS member_count
        FROM conversations c
        JOIN conversation_members cm ON cm.conversation_id = c.id AND cm.user_id = ?
        ORDER BY c.created_at DESC
    ');
    \$stmt->execute([\$userId]);
    return \$stmt->fetchAll();
}

function getConversationById(PDO \$pdo, int \$convId): ?array {
    \$stmt = \$pdo->prepare('SELECT * FROM conversations WHERE id = ?');
    \$stmt->execute([\$convId]);
    return \$stmt->fetch() ?: null;
}

function getConversationMembers(PDO \$pdo, int \$convId): array {
    \$stmt = \$pdo->prepare('
        SELECT cm.*, u.username, u.nickname, u.user_code, u.avatar_color, u.avatar
        FROM conversation_members cm
        JOIN users u ON u.id = cm.user_id
        WHERE cm.conversation_id = ?
        ORDER BY cm.role ASC, cm.joined_at ASC
    ');
    \$stmt->execute([\$convId]);
    return \$stmt->fetchAll();
}

function getPrivateConversation(PDO \$pdo, int \$user1, int \$user2): ?int {
    \$stmt = \$pdo->prepare('
        SELECT c.id FROM conversations c
        WHERE c.type = "private"
        AND (SELECT COUNT(*) FROM conversation_members WHERE conversation_id = c.id) = 2
        AND EXISTS (SELECT 1 FROM conversation_members WHERE conversation_id = c.id AND user_id = ?)
        AND EXISTS (SELECT 1 FROM conversation_members WHERE conversation_id = c.id AND user_id = ?)
        LIMIT 1
    ');
    \$stmt->execute([\$user1, \$user2]);
    \$row = \$stmt->fetch();
    return \$row ? (int)\$row['id'] : null;
}

function createPrivateConversation(PDO \$pdo, int \$user1, int \$user2): int {
    \$stmt = \$pdo->prepare('INSERT INTO conversations (type) VALUES ("private")');
    \$stmt->execute();
    \$convId = (int)\$pdo->lastInsertId();
    \$stmt = \$pdo->prepare('INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, "member")');
    \$stmt->execute([\$convId, \$user1]);
    \$stmt->execute([\$convId, \$user2]);
    return \$convId;
}

function isConversationMember(PDO \$pdo, int \$convId, int \$userId): bool {
    \$stmt = \$pdo->prepare('SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ?');
    \$stmt->execute([\$convId, \$userId]);
    return (bool)\$stmt->fetch();
}

function getMemberRole(PDO \$pdo, int \$convId, int \$userId): ?string {
    \$stmt = \$pdo->prepare('SELECT role FROM conversation_members WHERE conversation_id = ? AND user_id = ?');
    \$stmt->execute([\$convId, \$userId]);
    \$row = \$stmt->fetch();
    return \$row ? \$row['role'] : null;
}

function getColors(): array {
    return ['#6c5ce7','#fd79a8','#00b894','#0984e3','#e17055','#00cec9','#a29bfe','#fdcb6e','#e84393','#55a3e8','#f8a5c2','#74b9ff'];
}
PHP;

            $written = file_put_contents(CONFIG_FILE, $configContent);
            if ($written === false) {
                throw new Exception('Failed to write config.php. Please check directory permissions.');
            }

            $step = 'done';
            $success = 'ChatRoom has been successfully installed! 🎉';
        } catch (Exception $e) {
            $error = 'Installation failed: ' . $e->getMessage();
            $step = 'db_form';
        }
    }
} elseif ($userNav) {
    $step = 'db_form';
} else {
    if ($alreadyInstalled && $canWrite) {
        $step = 'already';
    } elseif (!$canWrite) {
        $step = 'permission_error';
    } else {
        $step = 'start';
    }
}

// ---- Requirements check ----
$requirements = [
    'PHP 版本 >= 7.4'   => version_compare(PHP_VERSION, '7.4', '>='),
    'PDO 扩展' => extension_loaded('pdo'),
    'PDO MySQL 驱动'     => extension_loaded('pdo_mysql'),
    'MySQL 支持'  => extension_loaded('pdo_mysql'),
    'JSON 扩展' => extension_loaded('json'),
    'Session 支持'        => extension_loaded('session'),
    'mbstring 扩展'       => extension_loaded('mbstring'),
];
$allGood = !in_array(false, $requirements, true);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>安装 — ChatRoom</title>
<style>
  *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
  @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

  :root {
    --bg: #f8f9fc;
    --surface: #fff;
    --surface-2: #f1f3f8;
    --border: #e8ecf3;
    --text: #1a1d29;
    --text-2: #6b7280;
    --text-3: #9ca3af;
    --primary: #6c5ce7;
    --primary-dark: #5a4bd1;
    --accent: #fd79a8;
    --green: #00b894;
    --red: #e74c3c;
    --orange: #f39c12;
    --shadow-sm: 0 1px 3px rgba(0,0,0,.04);
    --shadow-md: 0 4px 20px rgba(0,0,0,.07);
    --shadow-lg: 0 12px 48px rgba(0,0,0,.1);
    --radius: 12px;
    --radius-sm: 8px;
    --radius-lg: 20px;
    --font: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
  }

  body {
    font-family: var(--font);
    background: linear-gradient(135deg, #f8f9fc 0%, #eef1f8 40%, #f5f0ff 100%);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    position: relative;
    overflow-x: hidden;
  }

  /* Decorations */
  .bg-deco {
    position: fixed; inset: 0; pointer-events: none; overflow: hidden; z-index: 0;
  }
  .bg-deco .blob {
    position: absolute; border-radius: 50%; opacity: .2;
  }
  .bg-deco .b1 {
    width: 500px; height: 500px;
    background: radial-gradient(circle, var(--primary), transparent 70%);
    top: -200px; right: -150px; animation: floatA 14s ease-in-out infinite;
  }
  .bg-deco .b2 {
    width: 400px; height: 400px;
    background: radial-gradient(circle, var(--accent), transparent 70%);
    bottom: -180px; left: -120px; animation: floatB 16s ease-in-out infinite;
  }
  .bg-deco .b3 {
    width: 200px; height: 200px;
    background: radial-gradient(circle, #74b9ff, transparent 70%);
    top: 30%; right: 5%; animation: floatA 10s ease-in-out infinite reverse;
  }
  .bg-deco .dots {
    position: absolute; inset: 0;
    background-image: radial-gradient(var(--primary) 1px, transparent 1px);
    background-size: 36px 36px; opacity: .04;
  }
  @keyframes floatA {
    0%, 100% { transform: translate(0,0) scale(1); }
    50% { transform: translate(35px,-35px) scale(1.06); }
  }
  @keyframes floatB {
    0%, 100% { transform: translate(0,0) scale(1); }
    50% { transform: translate(-30px,30px) scale(1.08); }
  }

  .install-card {
    position: relative; z-index: 1;
    background: var(--surface);
    border-radius: var(--radius-lg);
    padding: 48px 44px 44px;
    width: 640px;
    max-width: 100%;
    box-shadow: var(--shadow-lg), 0 0 0 1px rgba(108,92,231,.06);
    animation: cardIn .5s ease;
  }
  @keyframes cardIn {
    from { opacity:0; transform:translateY(24px) scale(.97); }
    to { opacity:1; transform:translateY(0) scale(1); }
  }

  .header {
    text-align: center; margin-bottom: 32px;
  }
  .header .icon {
    width: 60px; height: 60px;
    margin: 0 auto 14px;
    background: linear-gradient(135deg, var(--primary), var(--accent));
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    font-size: 26px;
    box-shadow: 0 6px 24px rgba(108,92,231,.25);
  }
  .header h1 {
    font-size: 24px; font-weight: 700; color: var(--text); margin-bottom: 4px;
  }
  .header p {
    color: var(--text-2); font-size: 14px;
  }

  /* Steps indicator */
  .steps {
    display: flex; align-items: center; justify-content: center;
    gap: 8px; margin-bottom: 28px;
  }
  .step-dot {
    width: 32px; height: 32px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 13px; font-weight: 600;
    transition: background .3s, color .3s;
  }
  .step-dot.active {
    background: var(--primary); color: #fff;
    box-shadow: 0 3px 10px rgba(108,92,231,.3);
  }
  .step-dot.done {
    background: var(--green); color: #fff;
  }
  .step-dot.pending {
    background: var(--surface-2); color: var(--text-3);
  }
  .step-line {
    width: 40px; height: 2px;
    background: var(--border);
    border-radius: 2px;
  }
  .step-line.done { background: var(--green); }

  /* Alert */
  .alert {
    padding: 14px 18px;
    border-radius: var(--radius-sm);
    font-size: 14px; font-weight: 500;
    margin-bottom: 20px;
    border: 1px solid;
    display: flex; align-items: center; gap: 10px;
  }
  .alert-error {
    background: #fff0f0; color: #c0392b; border-color: #ffd5d5;
  }
  .alert-success {
    background: #f0fff4; color: #1a7d42; border-color: #b8f0c8;
  }

  /* Requirements table */
  .req-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 24px;
  }
  .req-item {
    display: flex; align-items: center; gap: 10px;
    padding: 12px 14px;
    background: var(--surface-2);
    border-radius: var(--radius-sm);
    font-size: 14px;
    color: var(--text);
    font-weight: 500;
  }
  .req-item .check {
    width: 22px; height: 22px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 700; flex-shrink: 0;
  }
  .req-item .check.pass { background: #d4edda; color: #155724; }
  .req-item .check.fail { background: #f8d7da; color: #721c24; }

  /* Form */
  .form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    margin-bottom: 20px;
  }
  .form-grid .full { grid-column: 1 / -1; }

  .form-group label {
    display: block; font-size: 13px; font-weight: 600;
    color: var(--text); margin-bottom: 5px;
  }
  .form-group input {
    width: 100%;
    padding: 11px 14px;
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    font-size: 14px; font-family: var(--font);
    color: var(--text);
    outline: none;
    transition: border-color .25s, box-shadow .25s;
  }
  .form-group input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 4px rgba(108,92,231,.1);
  }
  .form-group input::placeholder { color: var(--text-3); }

  .hint {
    font-size: 12px; color: var(--text-3);
    margin-top: 4px;
  }

  /* Buttons */
  .btn-row {
    display: flex; gap: 10px;
  }
  .btn {
    display: inline-flex; align-items: center; justify-content: center;
    gap: 8px;
    padding: 13px 28px;
    border: none; border-radius: var(--radius-sm);
    font-size: 15px; font-weight: 600; font-family: var(--font);
    cursor: pointer;
    transition: transform .2s, box-shadow .2s;
    text-decoration: none;
  }
  .btn:active { transform: translateY(0); }
  .btn-primary {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: #fff; flex: 1;
    box-shadow: 0 4px 14px rgba(108,92,231,.3);
  }
  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 28px rgba(108,92,231,.35);
  }
  .btn-secondary {
    background: var(--surface-2); color: var(--text);
    border: 1px solid var(--border);
  }
  .btn-secondary:hover {
    background: var(--border);
  }
  .btn-success {
    background: linear-gradient(135deg, var(--green), #00a381);
    color: #fff; flex: 1;
    box-shadow: 0 4px 14px rgba(0,184,148,.3);
  }
  .btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 28px rgba(0,184,148,.35);
  }

  /* Done screen */
  .done-icon {
    width: 80px; height: 80px;
    margin: 0 auto 20px;
    background: linear-gradient(135deg, var(--green), #00a381);
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 36px;
    box-shadow: 0 8px 30px rgba(0,184,148,.3);
    animation: popIn .5s ease;
  }
  @keyframes popIn {
    0% { transform: scale(0); }
    60% { transform: scale(1.1); }
    100% { transform: scale(1); }
  }

  .done-actions {
    display: flex; gap: 10px; margin-top: 20px;
  }
  .done-actions .btn { flex: 1; }

  .path-display {
    background: var(--surface-2);
    padding: 10px 14px;
    border-radius: var(--radius-sm);
    font-family: 'SF Mono', 'Fira Code', monospace;
    font-size: 13px;
    color: var(--text-2);
    word-break: break-all;
    margin: 8px 0 4px;
  }

  /* Warning for existing install */
  .warning-box {
    background: #fffbe6;
    border: 1px solid #ffe58f;
    border-radius: var(--radius-sm);
    padding: 16px 18px;
    margin-bottom: 20px;
    display: flex; gap: 12px;
  }
  .warning-box .warn-icon { font-size: 20px; flex-shrink: 0; }
  .warning-box p { font-size: 14px; color: #8d6e00; line-height: 1.5; }

  /* Responsive */
  @media (max-width: 600px) {
    .install-card { padding: 28px 20px 24px; }
    .req-grid { grid-template-columns: 1fr; }
    .form-grid { grid-template-columns: 1fr; }
    .form-grid .full { grid-column: 1; }
    .done-actions { flex-direction: column; }
  }
</style>
</head>
<body>

<div class="bg-deco">
  <div class="blob b1"></div>
  <div class="blob b2"></div>
  <div class="blob b3"></div>
  <div class="dots"></div>
</div>

<div class="install-card">

  <!-- ===== HEADER ===== -->
  <div class="header">
    <div class="icon">💬</div>
    <h1>安装 ChatRoom</h1>
    <p>一键部署你的聊天应用</p>
  </div>

  <!-- Steps -->
  <?php $steps = ['start'=>'检查', 'db_form'=>'数据库', 'done'=>'完成'];
  $stepKeys = array_keys($steps); $currentIdx = array_search($step, $stepKeys); ?>
  <div class="steps">
    <?php foreach ($stepKeys as $i => $s): ?>
      <div class="step-dot <?= $i < $currentIdx ? 'done' : ($i === $currentIdx ? 'active' : 'pending') ?>">
        <?= $i < $currentIdx ? '✓' : $i + 1 ?>
      </div>
      <?php if ($i < count($stepKeys) - 1): ?>
        <div class="step-line <?= $i < $currentIdx ? 'done' : '' ?>"></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <!-- ===== STEP: Permission Error ===== -->
  <?php if ($step === 'permission_error'): ?>
    <div class="alert alert-error">
      ⚠️ 目录不可写，请为 <strong>chat-php</strong> 目录授予写入权限，然后刷新页面。
    </div>
    <div class="path-display"><?= __DIR__ ?></div>
    <div class="btn-row">
      <a href="?" class="btn btn-primary">⟳ 刷新</a>
    </div>

  <!-- ===== STEP: Already installed ===== -->
  <?php elseif ($step === 'already'): ?>
    <div class="warning-box">
      <div class="warn-icon">🔔</div>
      <div>
        <p><strong>ChatRoom 似乎已安装。</strong> config.php 已存在。你可以重新安装以覆盖现有配置。</p>
      </div>
    </div>
      <div class="btn-row">
        <a href="login.php" class="btn btn-success">前往登录 →</a>
        <a href="?step=db" class="btn btn-secondary">重新安装</a>
      </div>

  <!-- ===== STEP: Start / Requirements ===== -->
  <?php elseif ($step === 'start'): ?>
    <h3 style="font-size:15px;font-weight:600;margin-bottom:12px;color:var(--text);">📋 系统环境检查</h3>
    <div class="req-grid">
      <?php foreach ($requirements as $name => $ok): ?>
        <div class="req-item">
          <div class="check <?= $ok ? 'pass' : 'fail' ?>"><?= $ok ? '✓' : '✗' ?></div>
          <?= htmlspecialchars($name) ?>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if (!$allGood): ?>
      <div class="alert alert-error">
        ❌ 部分环境要求未满足，请修复后重新安装。
      </div>
    <?php else: ?>
      <div style="margin-bottom:18px;">
        <div class="path-display">安装路径：<?= __DIR__ ?></div>
      </div>
      <div class="btn-row">
        <a href="?step=db" class="btn btn-primary">继续 →</a>
      </div>
    <?php endif; ?>

  <!-- ===== STEP: Database Form ===== -->
  <?php elseif ($step === 'db_form' || $step === 'already'): ?>
    <?php if ($error): ?>
      <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <h3 style="font-size:15px;font-weight:600;margin-bottom:16px;color:var(--text);">🗄️ 数据库配置</h3>
    <p style="font-size:14px;color:var(--text-2);margin-bottom:18px;">填写 MySQL 数据库连接信息，安装程序将自动创建数据库和数据表。</p>

    <form method="post" id="dbForm">
      <input type="hidden" name="action" value="test_db">
      <div class="form-grid">
        <div class="form-group">
          <label>主机地址</label>
          <input type="text" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>" placeholder="localhost">
        </div>
        <div class="form-group">
          <label>端口</label>
          <input type="text" name="db_port" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306') ?>" placeholder="3306">
        </div>
        <div class="form-group">
          <label>数据库名</label>
          <input type="text" name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? 'chatroom') ?>" placeholder="chatroom">
        </div>
        <div class="form-group">
          <label>数据库用户</label>
          <input type="text" name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? 'root') ?>" placeholder="root">
        </div>
        <div class="form-group full">
          <label>数据库密码</label>
          <input type="password" name="db_pass" value="<?= htmlspecialchars($_POST['db_pass'] ?? '') ?>" placeholder="数据库密码">
        </div>
      </div>
      <div class="btn-row">
        <button type="submit" class="btn btn-primary" id="installBtn">⚡ 立即安装</button>
        <a href="?" class="btn btn-secondary">↩ 返回</a>
      </div>
      <p class="hint" style="margin-top:10px;text-align:center;">安装程序将自动创建数据库和数据表（如不存在）。</p>
    </form>

  <!-- ===== STEP: Done ===== -->
  <?php elseif ($step === 'done'): ?>
    <div style="text-align:center;">
      <div class="done-icon">✅</div>
      <h2 style="font-size:22px;font-weight:700;color:var(--text);margin-bottom:6px;">安装完成！</h2>
      <p style="color:var(--text-2);font-size:14px;margin-bottom:4px;">ChatRoom 已准备就绪。</p>
      <div class="path-display" style="text-align:center;"><?= CONFIG_FILE ?></div>
    </div>
    <div class="done-actions">
      <a href="register.php" class="btn btn-primary">📝 注册账号</a>
      <a href="login.php" class="btn btn-success">🔑 去登录</a>
    </div>
  <?php endif; ?>

  <!-- Footer -->
  <div style="text-align:center;margin-top:28px;padding-top:18px;border-top:1px solid var(--border);">
    <span style="font-size:12px;color:var(--text-3);">ChatRoom v1.0 · 由 PHP + MySQL 驱动</span>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('dbForm');
    if (form) {
        form.addEventListener('submit', function() {
            var btn = document.getElementById('installBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '⏳ 安装中...';
            }
        });
    }
});
</script>
</body>
</html>
