<?php

define('ENABLE_LOGGING', FALSE);

$logFile = __DIR__ . '/log.txt';
if (ENABLE_LOGGING) {
    if (!file_exists($logFile)) { file_put_contents($logFile, ''); chmod($logFile, 0666); }
    ini_set('log_errors', 1);
    ini_set('error_log', $logFile);
} else {
    ini_set('log_errors', 0);
    if (file_exists($logFile)) { unlink($logFile); }
}
ini_set('display_errors', 0);
error_reporting(E_ALL);

ini_set('session.gc_maxlifetime', 86400);
ini_set('session.cookie_lifetime', 86400);
session_start();

header("Cross-Origin-Embedder-Policy: require-corp");
header("Cross-Origin-Opener-Policy: same-origin");

$db_file = 'yello.db';
$upload_dir = 'yello_media/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

try {
    $db = new PDO("sqlite:$db_file");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) { die("Ошибка БД: " . $e->getMessage()); }

$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    alias TEXT UNIQUE COLLATE NOCASE,
    display_name TEXT,
    real_name TEXT,
    password TEXT,
    avatar TEXT DEFAULT 'default.png',
    bio TEXT DEFAULT '',
    last_seen INTEGER DEFAULT 0,
    notification_token TEXT DEFAULT NULL
)");

try {
    $db->exec("ALTER TABLE users ADD COLUMN bio TEXT DEFAULT ''");
} catch (Exception $e) {}

try {
    $db->exec("ALTER TABLE users ADD COLUMN verified INTEGER DEFAULT 0");
} catch (Exception $e) {}

try {
    $db->exec("ALTER TABLE users ADD COLUMN diamonds INTEGER DEFAULT 0");
} catch (Exception $e) {}

function compressImage($source, $destination, $quality) {
    
    $qv = max(2, min(31, (int)round(31 - ($quality / 100) * 29)));
    $src = escapeshellarg($source);
    $dst = escapeshellarg($destination);
    exec("ffmpeg -y -i $src -vf scale='min(1280,iw):-2' -q:v $qv $dst 2>/dev/null", $out, $ret);
    return ($ret === 0) ? $destination : false;
}

function generateDefaultAvatar($alias, $displayName, $upload_dir) {
    $text = trim((string)$displayName) !== '' ? $displayName : ltrim((string)$alias, '@');
    $clean = preg_replace('/[^\p{L}\p{N}]/u', '', $text);
    $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    if (count($words) >= 2) {
        $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    } else {
        $initials = strtoupper(substr($clean, 0, 2));
    }
    if ($initials === '') $initials = '??';

    
    $palette = [
        'FF6B6B','FF9F43','FFCE54','2ECC71',
        '48DBFB','54A0FF','9C88FF','FF76D2',
        '1DD1A1','EE528C','FFCD56','636EFA'
    ];
    $hash = abs(crc32($alias . '|' . $displayName));
    $hex1 = $palette[$hash % count($palette)];
    $hex2 = $palette[($hash + 5) % count($palette)];

    
    $r1 = hexdec(substr($hex1,0,2)); $g1 = hexdec(substr($hex1,2,2)); $b1 = hexdec(substr($hex1,4,2));
    $r2 = hexdec(substr($hex2,0,2)); $g2 = hexdec(substr($hex2,2,2)); $b2 = hexdec(substr($hex2,4,2));

    $size = 256;
    $filename = 'av_gen_' . uniqid() . '.jpg';
    $dest = $upload_dir . $filename;

    
    $fontCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
    ];
    $font = '';
    foreach ($fontCandidates as $f) { if (file_exists($f)) { $font = $f; break; } }

    $initials_esc = escapeshellarg($initials);
    $dest_esc     = escapeshellarg($dest);

    if ($font !== '') {
        $font_esc  = escapeshellarg($font);
        
        $filter = "geq=r='({$r1}+({$r2}-{$r1})*Y/{$size})':g='({$g1}+({$g2}-{$g1})*Y/{$size})':b='({$b1}+({$b2}-{$b1})*Y/{$size})',"
                . "drawtext=fontfile={$font_esc}:text={$initials_esc}:fontcolor=white:fontsize=96:x=(w-text_w)/2:y=(h-text_h)/2";
    } else {
        
        $filter = "geq=r='({$r1}+({$r2}-{$r1})*Y/{$size})':g='({$g1}+({$g2}-{$g1})*Y/{$size})':b='({$b1}+({$b2}-{$b1})*Y/{$size})'";
    }

    $filter_esc = escapeshellarg($filter);
    exec("ffmpeg -y -f lavfi -i color=black:{$size}x{$size} -vf {$filter_esc} -frames:v 1 -q:v 3 {$dest_esc} 2>/dev/null", $out, $ret);

    if ($ret !== 0 || !file_exists($dest)) {
        
        exec("ffmpeg -y -f lavfi -i color=c=#{$hex1}:s={$size}x{$size} -frames:v 1 -q:v 3 {$dest_esc} 2>/dev/null");
    }

    return file_exists($dest) ? $filename : 'default.png';
}

function generateBotAvatar($upload_dir) {
    $dest = $upload_dir . 'aibot_avatar.jpg';
    if (file_exists($dest)) return 'aibot_avatar.jpg'; 

    $size = 256;
    $dest_esc = escapeshellarg($dest);

    
    $fontCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
    ];
    $font = '';
    foreach ($fontCandidates as $f) { if (file_exists($f)) { $font = $f; break; } }

    
    
    $filter  = "geq=r='(108+(0-108)*Y/{$size})':g='(92+(206-92)*Y/{$size})':b='(231+(201-231)*Y/{$size})'";

    
    $filter .= ",drawbox=x=56:y=72:w=144:h=112:color=white@0.18:t=fill";
    $filter .= ",drawbox=x=56:y=72:w=144:h=112:color=white@0.8:t=3";
    
    $filter .= ",drawbox=x=86:y=102:w=30:h=26:color=white@1:t=fill";
    $filter .= ",drawbox=x=140:y=102:w=30:h=26:color=white@1:t=fill";
    
    $filter .= ",drawbox=x=124:y=52:w=8:h=20:color=white@1:t=fill";
    $filter .= ",drawbox=x=116:y=44:w=24:h=10:color=white@0.9:t=fill";

    if ($font !== '') {
        $font_esc = escapeshellarg($font);
        
        $filter .= ",drawtext=fontfile={$font_esc}:text='AI':fontcolor=white:fontsize=28:x=(w-text_w)/2:y=136";
    }

    $filter_esc = escapeshellarg($filter);
    exec("ffmpeg -y -f lavfi -i color=black:{$size}x{$size} -vf {$filter_esc} -frames:v 1 -q:v 2 {$dest_esc} 2>/dev/null", $out, $ret);

    if ($ret !== 0 || !file_exists($dest)) {
        
        exec("ffmpeg -y -f lavfi -i color=c=#6c5ce7:s={$size}x{$size} -frames:v 1 -q:v 2 {$dest_esc} 2>/dev/null");
    }
    return file_exists($dest) ? 'aibot_avatar.jpg' : null;
}

function generateFavoritesAvatar($upload_dir) {
    $dest = $upload_dir . 'favorites_avatar.jpg';
    if (file_exists($dest)) return 'favorites_avatar.jpg'; 

    $size = 256;
    $dest_esc = escapeshellarg($dest);

    $fontCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
    ];
    $font = '';
    foreach ($fontCandidates as $f) { if (file_exists($f)) { $font = $f; break; } }

    
    
    $filter = "geq=r='(249+(224-249)*Y/{$size})':g='(200+(123-200)*Y/{$size})':b='(74+(0-74)*Y/{$size})'";

    
    $filter .= ",drawbox=x=80:y=56:w=96:h=144:color=white@0.22:t=fill";
    $filter .= ",drawbox=x=80:y=56:w=96:h=144:color=white@0.75:t=3";
    
    $filter .= ",drawbox=x=80:y=184:w=48:h=16:color=white@0.22:t=fill";
    $filter .= ",drawbox=x=128:y=184:w=48:h=16:color=white@0.22:t=fill";

    if ($font !== '') {
        $font_esc = escapeshellarg($font);
        $filter .= ",drawtext=fontfile={$font_esc}:text='🔖':fontcolor=white:fontsize=72:x=(w-text_w)/2:y=(h-text_h)/2";
    }

    $filter_esc = escapeshellarg($filter);
    exec("ffmpeg -y -f lavfi -i color=black:{$size}x{$size} -vf {$filter_esc} -frames:v 1 -q:v 2 {$dest_esc} 2>/dev/null", $out, $ret);

    if ($ret !== 0 || !file_exists($dest)) {
        
        exec("ffmpeg -y -f lavfi -i color=c=#f9c84a:s={$size}x{$size} -frames:v 1 -q:v 2 {$dest_esc} 2>/dev/null");
    }
    return file_exists($dest) ? 'favorites_avatar.jpg' : null;
}

generateBotAvatar($upload_dir);

generateFavoritesAvatar($upload_dir);

$avatarMigrationMarker = $upload_dir . '.avatars_migrated';
if (!file_exists($avatarMigrationMarker)) {
    try {
        $stmt = $db->query("SELECT id, alias, display_name FROM users WHERE avatar IS NULL OR avatar = '' OR avatar = 'default.png'");
        $usersToMigrate = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $upd = $db->prepare("UPDATE users SET avatar = ? WHERE id = ?");
        foreach ($usersToMigrate as $u) {
            $file = generateDefaultAvatar($u['alias'], $u['display_name'], $upload_dir);
            $upd->execute([$file, $u['id']]);
        }
        file_put_contents($avatarMigrationMarker, (string)time());
    } catch (Exception $e) {}
}

$db->exec("CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sender_id INTEGER,
    receiver_id INTEGER,
    message TEXT,
    msg_type TEXT DEFAULT 'text',
    file_path TEXT,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS reactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    message_id INTEGER,
    user_id INTEGER,
    emoji TEXT,
    UNIQUE(message_id, user_id)
)");

$db->exec("CREATE TABLE IF NOT EXISTS calls (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    caller_id INTEGER,
    receiver_id INTEGER,
    status TEXT DEFAULT 'calling',
    start_time DATETIME DEFAULT NULL,
    end_time DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS webrtc_signaling (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    call_id INTEGER,
    from_id INTEGER,
    to_id INTEGER,
    type TEXT,
    data TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS channels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_id INTEGER,
    type TEXT DEFAULT 'channel',
    name TEXT,
    description TEXT DEFAULT '',
    username TEXT UNIQUE,
    invite_link TEXT UNIQUE,
    avatar TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS channel_members (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    channel_id INTEGER,
    user_id INTEGER,
    role TEXT DEFAULT 'member',
    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(channel_id, user_id)
)");

$db->exec("CREATE TABLE IF NOT EXISTS channel_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    channel_id INTEGER,
    sender_id INTEGER,
    message TEXT,
    msg_type TEXT DEFAULT 'text',
    file_path TEXT,
    is_system INTEGER DEFAULT 0,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS nft_cooldowns (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    gift_id TEXT NOT NULL UNIQUE,
    purchased_at INTEGER NOT NULL
)");

try {
    $ownerStmt = $db->prepare("SELECT id FROM users WHERE alias = '@longtime'");
    $ownerStmt->execute();
    $ltOwner = $ownerStmt->fetch(PDO::FETCH_ASSOC);
    if ($ltOwner) {
        $chkChannel = $db->prepare("SELECT id FROM channels WHERE username = 'longtime_channel'");
        $chkChannel->execute();
        if (!$chkChannel->fetch()) {
            $db->prepare("INSERT INTO channels (owner_id, type, name, description, username, invite_link) VALUES (?, 'channel', 'Longtime Channel', 'Официальный канал Longtime', 'longtime_channel', ?)")
               ->execute([$ltOwner['id'], 'lt_' . bin2hex(random_bytes(8))]);
            $channelId = $db->lastInsertId();
            
            $db->prepare("INSERT OR IGNORE INTO channel_members (channel_id, user_id, role) VALUES (?, ?, 'admin')")
               ->execute([$channelId, $ltOwner['id']]);
        }
    }
} catch (Exception $e) {}

$db->exec("CREATE TABLE IF NOT EXISTS user_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    session_token TEXT UNIQUE NOT NULL,
    ip_address TEXT NOT NULL,
    user_agent TEXT DEFAULT '',
    created_at INTEGER NOT NULL,
    last_active INTEGER NOT NULL
)");

try { $db->exec("ALTER TABLE user_sessions ADD COLUMN kicked INTEGER DEFAULT 0"); } catch (Exception $e) {}

$db->exec("CREATE TABLE IF NOT EXISTS kicked_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    session_token TEXT NOT NULL,
    ip_address TEXT DEFAULT '',
    user_agent TEXT DEFAULT '',
    kicked_at INTEGER NOT NULL,
    UNIQUE(user_id, session_token)
)");

function getClientIp() {
    foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

function checkAuthFromHeader() {
    $headers = getallheaders();
    if (isset($headers['X-User-Id']) && is_numeric($headers['X-User-Id'])) {
        $_SESSION['user_id'] = (int)$headers['X-User-Id'];
        return true;
    }
    return isset($_SESSION['user_id']);
}

if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    if (checkAuthFromHeader() && isset($_SESSION['user_id'])) {
        $stmt = $db->prepare("UPDATE users SET last_seen = ? WHERE id = ?");
        $stmt->execute([time(), $_SESSION['user_id']]);
        
        $hdrs2 = function_exists('getallheaders') ? getallheaders() : [];
        if (isset($hdrs2['X-Session-Token'])) {
            $db->prepare("UPDATE user_sessions SET last_active = ? WHERE session_token = ? AND user_id = ?")
               ->execute([time(), $hdrs2['X-Session-Token'], $_SESSION['user_id']]);
            $_SESSION['session_token'] = $hdrs2['X-Session-Token'];
        }
    }

    $action = $_GET['action'];

    if ($action == 'ping') {
        echo json_encode(['status' => 'ok', 'time' => time()]);
        exit;
    }
    
    if ($action == 'check_auth') {
        $isAuth = isset($_SESSION['user_id']);
        $userData = null;
        if ($isAuth) {
            $stmt = $db->prepare("SELECT id, alias, display_name, avatar, bio, diamonds FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $userData = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        echo json_encode(['authenticated' => $isAuth, 'user' => $userData]);
        exit;
    }

    if ($action == 'fetch_chats') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $stmt = $db->prepare("
            SELECT * FROM (
            SELECT u.id, u.display_name, u.alias, u.avatar, u.last_seen, u.bio, u.verified,
            (SELECT message FROM messages WHERE (sender_id = u.id AND receiver_id = ?) OR (sender_id = ? AND receiver_id = u.id) ORDER BY id DESC LIMIT 1) as last_msg,
            (SELECT MAX(id) FROM messages WHERE (sender_id = u.id AND receiver_id = ?) OR (sender_id = ? AND receiver_id = u.id)) as last_msg_id
            FROM users u
            WHERE u.id IN (
                SELECT DISTINCT receiver_id FROM messages WHERE sender_id = ?
                UNION
                SELECT DISTINCT sender_id FROM messages WHERE receiver_id = ?
            )
            AND u.id != ?
            UNION
            SELECT u.id, u.display_name, u.alias, u.avatar, u.last_seen, u.bio, u.verified, NULL as last_msg, 0 as last_msg_id
            FROM users u
            WHERE u.alias = '@longtime' AND u.id != ?
            AND u.id NOT IN (
                SELECT DISTINCT receiver_id FROM messages WHERE sender_id = ?
                UNION
                SELECT DISTINCT sender_id FROM messages WHERE receiver_id = ?
            )
            ) ORDER BY CASE WHEN alias = '@longtime' THEN 999999999 ELSE COALESCE(last_msg_id, 0) END DESC
        ");
        $stmt->execute([$me, $me, $me, $me, $me, $me, $me, $me, $me, $me]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }
    
    if ($action == 'fetch_user') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $userId = $_GET['id'];
        $stmt = $db->prepare("SELECT id, alias, display_name, avatar, last_seen, bio, verified FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'toggle_verify' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        
        $stmt = $db->prepare("SELECT alias FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$me || strtolower($me['alias']) !== '@longtime') {
            echo json_encode(['error' => 'Forbidden']); exit;
        }
        $data = json_decode(file_get_contents('php://input'), true);
        $targetId = $data['user_id'] ?? null;
        if (!$targetId) { echo json_encode(['error' => 'Bad request']); exit; }
        $stmt = $db->prepare("SELECT verified FROM users WHERE id = ?");
        $stmt->execute([$targetId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$target) { echo json_encode(['error' => 'Not found']); exit; }
        $newVal = $target['verified'] ? 0 : 1;
        $stmt = $db->prepare("UPDATE users SET verified = ? WHERE id = ?");
        $stmt->execute([$newVal, $targetId]);
        echo json_encode(['success' => true, 'verified' => $newVal]);
        exit;
    }

    if ($action == 'get_file' && isset($_GET['path'])) {
        
        $requestedPath = $_GET['path'];
        
        
        $decoded = json_decode($requestedPath, true);
        if (is_array($decoded) && isset($decoded['path'])) {
            $requestedPath = $decoded['path'];
        }
        
        
        $requestedPath = str_replace(['\\', '..'], ['/', ''], $requestedPath);
        $requestedPath = ltrim($requestedPath, '/');
        
        
        if (strpos($requestedPath, 'yello_media/') !== 0) {
            http_response_code(404);
            exit;
        }
        
        
        $filePath = __DIR__ . '/' . $requestedPath;
        
        
        if (!file_exists($filePath) || !is_file($filePath)) {
            http_response_code(404);
            exit;
        }
        
        $realPath = realpath($filePath);
        $uploadDirReal = realpath(__DIR__ . '/yello_media');
        
        if (!$realPath || !$uploadDirReal || strpos($realPath, $uploadDirReal) !== 0) {
            http_response_code(403);
            exit;
        }
        
        
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp',
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
            'avi' => 'video/x-msvideo', 'mkv' => 'video/x-matroska',
            'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
            'aac' => 'audio/aac', 'flac' => 'audio/flac', 'm4a' => 'audio/mp4',
            'pdf' => 'application/pdf', 'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';
        
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . filesize($filePath));
        header('Content-Disposition: inline; filename="' . basename($filePath) . '"');
        header('Cache-Control: public, max-age=86400');
        readfile($filePath);
        exit;
    }

    if ($action == 'fetch_messages' && isset($_GET['with_id'])) {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id']; $with = $_GET['with_id'];
        $stmt = $db->prepare("SELECT m.*, (SELECT GROUP_CONCAT(emoji) FROM reactions WHERE message_id = m.id) as reacts 
                              FROM messages m WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) ORDER BY timestamp ASC");
        $stmt->execute([$me, $with, $with, $me]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($messages as &$m) {
            if (!empty($m['file_path'])) {
                
                $meta = json_decode($m['file_path'], true);
                if (is_array($meta) && isset($meta['path'])) {
                    $meta['path'] = ltrim($meta['path'], '/');
                    $m['file_path'] = json_encode($meta);
                } else {
                    $m['file_path'] = ltrim($m['file_path'], '/');
                }
            }
        }
        echo json_encode($messages);
        exit;
    }

    if ($action == 'search_users') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $q = '%' . ltrim($_GET['q'], '@') . '%';
        $stmt = $db->prepare("SELECT id, alias, display_name, avatar, last_seen, bio, verified FROM users WHERE (alias LIKE ? OR display_name LIKE ?) AND id != ? LIMIT 10");
        $stmt->execute([$q, $q, $_SESSION['user_id']]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'send' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $to = $_POST['to_id']; $msg = $_POST['text'] ?? ''; $type = 'text'; $file = null;

        if (!empty($_FILES['file']['name'])) {
            
            $maxSize = 100 * 1024 * 1024;
            if ($_FILES['file']['size'] > $maxSize) {
                echo json_encode(['error' => 'Файл слишком большой. Максимум 100 МБ.']); exit;
            }
            $origName = $_FILES['file']['name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $new_name = uniqid() . '.' . $ext;
            $target = $upload_dir . $new_name;
            if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                $compressed = compressImage($_FILES['file']['tmp_name'], $target, 60);
                if (!$compressed || !file_exists($target)) {
                    
                    move_uploaded_file($_FILES['file']['tmp_name'], $target);
                }
                $type = 'photo';
            } elseif (in_array($ext, ['mp4','webm','mov','avi','mkv','3gp'])) {
                move_uploaded_file($_FILES['file']['tmp_name'], $target);
                $type = 'video';
            } elseif (in_array($ext, ['mp3','wav','ogg','aac','flac','m4a','opus','wma'])) {
                move_uploaded_file($_FILES['file']['tmp_name'], $target);
                $type = 'audio';
            } else {
                move_uploaded_file($_FILES['file']['tmp_name'], $target);
                $type = 'file';
                
                if (empty($msg)) $msg = $origName;
            }
            
            if ($type === 'file') {
                $meta = json_encode(['path' => $target, 'name' => $origName]);
                $file = $meta;
            } elseif ($type === 'audio') {
                
                $meta = json_encode(['path' => $target, 'name' => $origName]);
                $file = $meta;
            } else {
                $file = $target;
            }
        }
        $stmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, message, msg_type, file_path) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $to, $msg, $type, $file]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'update_profile' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $name = $_POST['display_name'];
        $bio = $_POST['bio'] ?? '';
        if (!empty($_FILES['avatar']['name'])) {
            $target = $upload_dir . 'av_' . $_SESSION['user_id'] . '.jpg';
            compressImage($_FILES['avatar']['tmp_name'], $target, 50);
            $stmt = $db->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $stmt->execute(['av_' . $_SESSION['user_id'] . '.jpg', $_SESSION['user_id']]);
        }
        $stmt = $db->prepare("UPDATE users SET display_name = ?, bio = ? WHERE id = ?");
        $stmt->execute([$name, $bio, $_SESSION['user_id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'react') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $msgId = $_POST['msg_id']; $emoji = $_POST['emoji']; $uid = $_SESSION['user_id'];
        $stmt = $db->prepare("SELECT emoji FROM reactions WHERE message_id = ? AND user_id = ?");
        $stmt->execute([$msgId, $uid]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing && $existing['emoji'] === $emoji) {
            
            $stmt = $db->prepare("DELETE FROM reactions WHERE message_id = ? AND user_id = ?");
            $stmt->execute([$msgId, $uid]);
            echo json_encode(['success' => true, 'removed' => true]);
        } else {
            $stmt = $db->prepare("INSERT OR REPLACE INTO reactions (message_id, user_id, emoji) VALUES (?, ?, ?)");
            $stmt->execute([$msgId, $uid, $emoji]);
            echo json_encode(['success' => true, 'removed' => false]);
        }
        exit;
    }

    if ($action == 'delete_message' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $msg_id = $_POST['msg_id'];
        $stmt = $db->prepare("SELECT sender_id FROM messages WHERE id = ?");
        $stmt->execute([$msg_id]);
        $message = $stmt->fetch();
        
        if ($message && $message['sender_id'] == $_SESSION['user_id']) {
            $stmt = $db->prepare("DELETE FROM messages WHERE id = ?");
            $stmt->execute([$msg_id]);
            $stmt = $db->prepare("DELETE FROM reactions WHERE message_id = ?");
            $stmt->execute([$msg_id]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Недостаточно прав']);
        }
        exit;
    }

    if ($action == 'start_call') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $caller_id = $_SESSION['user_id'];
        $receiver_id = $_GET['to_id'];
        
        $stmt = $db->prepare("UPDATE calls SET status = 'ended', end_time = CURRENT_TIMESTAMP WHERE (caller_id = ? AND receiver_id = ?) OR (caller_id = ? AND receiver_id = ?) AND status IN ('calling', 'ringing', 'answered')");
        $stmt->execute([$caller_id, $receiver_id, $receiver_id, $caller_id]);
        
        $stmt = $db->prepare("INSERT INTO calls (caller_id, receiver_id, status) VALUES (?, ?, 'calling')");
        $stmt->execute([$caller_id, $receiver_id]);
        $call_id = $db->lastInsertId();
        
        echo json_encode(['success' => true, 'call_id' => $call_id]);
        exit;
    }

    if ($action == 'check_calls') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $user_id = $_SESSION['user_id'];
        $stmt = $db->prepare("SELECT c.*, u.alias, u.display_name, u.avatar FROM calls c JOIN users u ON c.caller_id = u.id WHERE c.receiver_id = ? AND c.status IN ('calling', 'ringing') ORDER BY c.created_at DESC");
        $stmt->execute([$user_id]);
        $calls = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode($calls);
        exit;
    }

    if ($action == 'answer_call') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $call_id = $_GET['call_id'];
        $user_id = $_SESSION['user_id'];
        
        $stmt = $db->prepare("SELECT * FROM calls WHERE id = ? AND receiver_id = ? AND status IN ('calling', 'ringing')");
        $stmt->execute([$call_id, $user_id]);
        $call = $stmt->fetch();
        
        if ($call) {
            $stmt = $db->prepare("UPDATE calls SET status = 'answered', start_time = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$call_id]);
            
            echo json_encode(['success' => true, 'call_id' => $call_id]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Звонок не найден']);
        }
        exit;
    }

    if ($action == 'check_call_status') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $call_id = $_GET['call_id'];
        $user_id = $_SESSION['user_id'];
        
        $db->prepare("UPDATE calls SET status = 'ringing' WHERE id = ? AND status = 'calling'")->execute([$call_id]);
        
        $stmt = $db->prepare("SELECT * FROM calls WHERE id = ? AND (caller_id = ? OR receiver_id = ?)");
        $stmt->execute([$call_id, $user_id, $user_id]);
        $call = $stmt->fetch();
        
        if ($call) {
            $otherId = ($call['caller_id'] == $user_id) ? $call['receiver_id'] : $call['caller_id'];
            $stmt2 = $db->prepare("SELECT id, alias, display_name, avatar FROM users WHERE id = ?");
            $stmt2->execute([$otherId]);
            $otherUser = $stmt2->fetch();
            
            echo json_encode(['success' => true, 'status' => $call['status'], 'call' => $call, 'other_user' => $otherUser]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Звонок не найден']);
        }
        exit;
    }

    if ($action == 'end_call') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $call_id = $_GET['call_id'];
        
        $stmt = $db->prepare("UPDATE calls SET status = 'ended', end_time = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$call_id]);
        
        $stmt = $db->prepare("DELETE FROM webrtc_signaling WHERE call_id = ?");
        $stmt->execute([$call_id]);
        
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($action == 'send_signal') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $call_id = $data['call_id'];
        $to_id = $data['to_id'];
        $type = $data['type'];
        $signal_data = $data['data'];
        
        $stmt = $db->prepare("INSERT INTO webrtc_signaling (call_id, from_id, to_id, type, data) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$call_id, $_SESSION['user_id'], $to_id, $type, $signal_data]);
        
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($action == 'get_signals') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $call_id = $_GET['call_id'];
        $from_id = $_GET['from_id'];
        
        $stmt = $db->prepare("SELECT * FROM webrtc_signaling WHERE call_id = ? AND from_id = ? AND to_id = ? ORDER BY id ASC");
        $stmt->execute([$call_id, $from_id, $_SESSION['user_id']]);
        $signals = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $stmt = $db->prepare("DELETE FROM webrtc_signaling WHERE call_id = ? AND from_id = ? AND to_id = ?");
        $stmt->execute([$call_id, $from_id, $_SESSION['user_id']]);
        
        echo json_encode($signals);
        exit;
    }

    if ($action == 'save_notification_token' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $token = $_POST['token'];
        $stmt = $db->prepare("UPDATE users SET notification_token = ? WHERE id = ?");
        $stmt->execute([$token, $_SESSION['user_id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'get_notification_token') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $user_id = $_GET['user_id'];
        $stmt = $db->prepare("SELECT notification_token FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        echo json_encode(['token' => $user['notification_token'] ?? null]);
        exit;
    }
    
    
    if ($action == 'create_channel' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $type = $data['type'] ?? 'channel'; 
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $username = trim($data['username'] ?? '');
        if (!$name) { echo json_encode(['error' => 'Название обязательно']); exit; }

        if ($type === 'channel') {
            
            $username = ltrim($username, '@');
            if (!$username) { echo json_encode(['error' => 'Нужно указать username канала']); exit; }
            $chk = $db->prepare("SELECT id FROM channels WHERE username = ?");
            $chk->execute([$username]);
            if ($chk->fetch()) { echo json_encode(['error' => 'Этот username уже занят']); exit; }
            $inviteLink = 'ch_' . bin2hex(random_bytes(8));
        } else {
            
            $username = 'grp_' . bin2hex(random_bytes(6));
            $inviteLink = 'grp_' . bin2hex(random_bytes(8));
        }

        try {
            $db->prepare("INSERT INTO channels (owner_id, type, name, description, username, invite_link) VALUES (?, ?, ?, ?, ?, ?)")
               ->execute([$_SESSION['user_id'], $type, $name, $description, $username, $inviteLink]);
            $channelId = $db->lastInsertId();
            $db->prepare("INSERT OR IGNORE INTO channel_members (channel_id, user_id, role) VALUES (?, ?, 'admin')")
               ->execute([$channelId, $_SESSION['user_id']]);
            echo json_encode(['success' => true, 'channel_id' => $channelId, 'invite_link' => $inviteLink, 'username' => $username]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка создания']);
        }
        exit;
    }

    if ($action == 'fetch_channels') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        
        $stmt = $db->prepare("
            SELECT c.*, cm.role,
                (SELECT COUNT(*) FROM channel_members WHERE channel_id = c.id) as member_count,
                (SELECT message FROM channel_messages WHERE channel_id = c.id ORDER BY id DESC LIMIT 1) as last_msg,
                (SELECT MAX(id) FROM channel_messages WHERE channel_id = c.id) as last_msg_id
            FROM channels c
            JOIN channel_members cm ON cm.channel_id = c.id AND cm.user_id = ?
            ORDER BY CASE WHEN c.username = 'longtime_channel' THEN 999999999 ELSE COALESCE(last_msg_id, 0) END DESC
        ");
        $stmt->execute([$me]);
        $channels = $stmt->fetchAll(PDO::FETCH_ASSOC);

        
        $ltChk = $db->prepare("SELECT id FROM channels WHERE username = 'longtime_channel'");
        $ltChk->execute();
        $ltCh = $ltChk->fetch(PDO::FETCH_ASSOC);
        if ($ltCh) {
            $memberCheck = $db->prepare("SELECT id FROM channel_members WHERE channel_id = ? AND user_id = ?");
            $memberCheck->execute([$ltCh['id'], $me]);
            if (!$memberCheck->fetch()) {
                $ltFull = $db->prepare("SELECT c.*, NULL as role, (SELECT COUNT(*) FROM channel_members WHERE channel_id = c.id) as member_count, NULL as last_msg, 0 as last_msg_id FROM channels c WHERE c.id = ?");
                $ltFull->execute([$ltCh['id']]);
                $ltData = $ltFull->fetch(PDO::FETCH_ASSOC);
                if ($ltData) array_unshift($channels, $ltData);
            }
        }

        echo json_encode($channels);
        exit;
    }

    if ($action == 'join_channel') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $channelId = $data['channel_id'] ?? null;
        if (!$channelId) { echo json_encode(['error' => 'Bad request']); exit; }

        $chk = $db->prepare("SELECT id, type FROM channels WHERE id = ?");
        $chk->execute([$channelId]);
        $channel = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$channel) { echo json_encode(['error' => 'Канал не найден']); exit; }

        try {
            $db->prepare("INSERT OR IGNORE INTO channel_members (channel_id, user_id, role) VALUES (?, ?, 'member')")
               ->execute([$channelId, $_SESSION['user_id']]);

            
            $uStmt = $db->prepare("SELECT alias, display_name FROM users WHERE id = ?");
            $uStmt->execute([$_SESSION['user_id']]);
            $uInfo = $uStmt->fetch(PDO::FETCH_ASSOC);
            $uname = $uInfo['alias'] ?? ('User#' . $_SESSION['user_id']);

            if ($channel['type'] === 'group') {
                
                $db->prepare("INSERT INTO channel_messages (channel_id, sender_id, message, msg_type, is_system) VALUES (?, ?, ?, 'system', 1)")
                   ->execute([$channelId, $_SESSION['user_id'], "Пользователь {$uname} вступил в группу"]);
            } else {
                
                $db->prepare("INSERT INTO channel_messages (channel_id, sender_id, message, msg_type, is_system) VALUES (?, ?, ?, 'system_private', 1)")
                   ->execute([$channelId, $_SESSION['user_id'], "Вы подписались на канал"]);
            }

            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка вступления']);
        }
        exit;
    }

    if ($action == 'join_by_link') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $link = $_GET['link'] ?? '';
        $chk = $db->prepare("SELECT * FROM channels WHERE invite_link = ?");
        $chk->execute([$link]);
        $channel = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$channel) { echo json_encode(['error' => 'Ссылка недействительна']); exit; }
        
        $_POST['channel_id'] = $channel['id'];
        
        $data = ['channel_id' => $channel['id']];
        $me = $_SESSION['user_id'];
        $memberCheck = $db->prepare("SELECT id FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memberCheck->execute([$channel['id'], $me]);
        if ($memberCheck->fetch()) { echo json_encode(['success' => true, 'channel' => $channel, 'already_member' => true]); exit; }

        $db->prepare("INSERT OR IGNORE INTO channel_members (channel_id, user_id, role) VALUES (?, ?, 'member')")
           ->execute([$channel['id'], $me]);
        $uStmt = $db->prepare("SELECT alias FROM users WHERE id = ?");
        $uStmt->execute([$me]);
        $uInfo = $uStmt->fetch(PDO::FETCH_ASSOC);
        $uname = $uInfo['alias'] ?? ('User#' . $me);
        if ($channel['type'] === 'group') {
            $db->prepare("INSERT INTO channel_messages (channel_id, sender_id, message, msg_type, is_system) VALUES (?, ?, ?, 'system', 1)")
               ->execute([$channel['id'], $me, "Пользователь {$uname} вступил в группу"]);
        } else {
            $db->prepare("INSERT INTO channel_messages (channel_id, sender_id, message, msg_type, is_system) VALUES (?, ?, ?, 'system_private', 1)")
               ->execute([$channel['id'], $me, "Вы подписались на канал"]);
        }
        echo json_encode(['success' => true, 'channel' => $channel]);
        exit;
    }

    if ($action == 'fetch_channel_messages') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $channelId = $_GET['channel_id'] ?? null;
        if (!$channelId) { echo json_encode(['error' => 'Bad request']); exit; }

        $me = $_SESSION['user_id'];
        
        $memChk = $db->prepare("SELECT role FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memChk->execute([$channelId, $me]);
        $membership = $memChk->fetch(PDO::FETCH_ASSOC);

        
        $chInfo = $db->prepare("SELECT * FROM channels WHERE id = ?");
        $chInfo->execute([$channelId]);
        $channel = $chInfo->fetch(PDO::FETCH_ASSOC);

        $msgs = [];
        if ($membership) {
            $stmt = $db->prepare("
                SELECT cm.*, u.alias, u.display_name, u.avatar, u.verified
                FROM channel_messages cm
                LEFT JOIN users u ON cm.sender_id = u.id
                WHERE cm.channel_id = ?
                AND (cm.msg_type != 'system_private' OR cm.sender_id = ?)
                ORDER BY cm.timestamp ASC
            ");
            $stmt->execute([$channelId, $me]);
            $msgs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($msgs as &$m) {
                if (!empty($m['file_path'])) {
                    $meta = json_decode($m['file_path'], true);
                    if (is_array($meta) && isset($meta['path'])) {
                        $meta['path'] = ltrim($meta['path'], '/');
                        $m['file_path'] = json_encode($meta);
                    } else {
                        $m['file_path'] = ltrim($m['file_path'], '/');
                    }
                }
            }
        }

        $memberCount = $db->prepare("SELECT COUNT(*) as cnt FROM channel_members WHERE channel_id = ?");
        $memberCount->execute([$channelId]);
        $cnt = $memberCount->fetch(PDO::FETCH_ASSOC)['cnt'];

        echo json_encode([
            'messages' => $msgs,
            'channel' => $channel,
            'member_count' => $cnt,
            'is_member' => !!$membership,
            'my_role' => $membership['role'] ?? null,
            'role' => $membership['role'] ?? null
        ]);
        exit;
    }

    if ($action == 'send_channel_message' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($contentType, 'application/json') !== false) {
            $data = json_decode(file_get_contents('php://input'), true);
            $channelId = $data['channel_id'] ?? null;
            $msg = trim($data['message'] ?? '');
        } else {
            $channelId = $_POST['channel_id'] ?? null;
            $msg = trim($_POST['text'] ?? '');
        }
        if (!$channelId) { echo json_encode(['error' => 'Bad request']); exit; }

        $me = $_SESSION['user_id'];
        $memChk = $db->prepare("SELECT role FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memChk->execute([$channelId, $me]);
        $membership = $memChk->fetch(PDO::FETCH_ASSOC);
        if (!$membership) { echo json_encode(['error' => 'Не участник']); exit; }

        $chInfo = $db->prepare("SELECT type FROM channels WHERE id = ?");
        $chInfo->execute([$channelId]);
        $channel = $chInfo->fetch(PDO::FETCH_ASSOC);

        
        if ($channel['type'] === 'channel' && !in_array($membership['role'], ['admin', 'owner'])) {
            
            $aliasChk = $db->prepare("SELECT alias FROM users WHERE id = ?");
            $aliasChk->execute([$me]);
            $aliasRow = $aliasChk->fetch(PDO::FETCH_ASSOC);
            if (!$aliasRow || strtolower($aliasRow['alias']) !== '@longtime') {
                echo json_encode(['error' => 'Только администраторы могут публиковать в канале']); exit;
            }
        }

        $type = 'text';
        $file = null;
        if (!empty($_FILES['file']['name'])) {
            $origName = $_FILES['file']['name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $new_name = uniqid() . '.' . $ext;
            $target = $upload_dir . $new_name;
            if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) { $compressed = compressImage($_FILES['file']['tmp_name'], $target, 60); if (!$compressed || !file_exists($target)) { move_uploaded_file($_FILES['file']['tmp_name'], $target); } $type = 'photo'; $file = $target; }
            elseif (in_array($ext, ['mp4','webm','mov','avi','mkv'])) { move_uploaded_file($_FILES['file']['tmp_name'], $target); $type = 'video'; $file = $target; }
            else { move_uploaded_file($_FILES['file']['tmp_name'], $target); $type = 'file'; if (empty($msg)) $msg = $origName; $file = json_encode(['path' => $target, 'name' => $origName]); }
        }

        if ($msg === '' && $file === null) { echo json_encode(['error' => 'Пустое сообщение']); exit; }

        $db->prepare("INSERT INTO channel_messages (channel_id, sender_id, message, msg_type, file_path) VALUES (?, ?, ?, ?, ?)")
           ->execute([$channelId, $me, $msg, $type, $file]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'update_channel' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $channelId = $data['channel_id'] ?? null;
        $me = $_SESSION['user_id'];
        $memChk = $db->prepare("SELECT role FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memChk->execute([$channelId, $me]);
        $mem = $memChk->fetch(PDO::FETCH_ASSOC);
        if (!$mem || !in_array($mem['role'], ['admin', 'owner'])) { echo json_encode(['error' => 'Forbidden']); exit; }
        $db->prepare("UPDATE channels SET name = ?, description = ? WHERE id = ?")
           ->execute([$data['name'] ?? '', $data['description'] ?? '', $channelId]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'leave_channel' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $channelId = $data['channel_id'] ?? null;
        $db->prepare("DELETE FROM channel_members WHERE channel_id = ? AND user_id = ?")
           ->execute([$channelId, $_SESSION['user_id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'fetch_channel_members') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $channelId = $_GET['channel_id'] ?? null;
        $stmt = $db->prepare("SELECT u.id, u.alias, u.display_name, u.avatar, u.verified, cm.role, cm.user_id FROM channel_members cm JOIN users u ON u.id = cm.user_id WHERE cm.channel_id = ?");
        $stmt->execute([$channelId]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'login') {
        $data = json_decode(file_get_contents('php://input'), true);
        $stmt = $db->prepare("SELECT * FROM users WHERE alias = ?");
        $stmt->execute([$data['alias']]);
        $u = $stmt->fetch();
        if ($u && password_verify($data['password'], $u['password'])) {
            
            $hdrs = function_exists('getallheaders') ? getallheaders() : [];
            $existingToken = $hdrs['X-Session-Token'] ?? '';
            if ($existingToken) {
                $blChk = $db->prepare("SELECT id FROM kicked_tokens WHERE user_id = ? AND session_token = ?");
                $blChk->execute([$u['id'], $existingToken]);
                if ($blChk->fetch()) {
                    echo json_encode(['success' => false, 'error' => 'Ваш доступ к этому аккаунту заблокирован. Обратитесь к владельцу аккаунта.', 'kicked' => true]);
                    exit;
                }
            }
            $_SESSION['user_id'] = $u['id'];
            $_SESSION['LAST_ACTIVITY'] = time();
            
            $token = bin2hex(random_bytes(24));
            $_SESSION['session_token'] = $token;
            $ip = getClientIp();
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $now = time();
            $db->prepare("INSERT OR IGNORE INTO user_sessions (user_id, session_token, ip_address, user_agent, created_at, last_active) VALUES (?,?,?,?,?,?)")
               ->execute([$u['id'], $token, $ip, $ua, $now, $now]);
            echo json_encode(['success' => true, 'user_id' => $u['id'], 'user' => $u, 'session_token' => $token]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Ошибка входа!']);
        }
        exit;
    }
    
    if ($action == 'register') {
        $data = json_decode(file_get_contents('php://input'), true);
        $alias = $data['alias'];
        if (strpos($alias, '@') !== 0) $alias = '@' . $alias;
        try {
            $avatarFile = generateDefaultAvatar($alias, $data['display_name'] ?? '', $upload_dir);
            $stmt = $db->prepare("INSERT INTO users (alias, display_name, real_name, password, avatar) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$alias, $data['display_name'], $data['real_name'] ?? '', password_hash($data['password'], PASSWORD_DEFAULT), $avatarFile]);
            $userId = $db->lastInsertId();
            $_SESSION['user_id'] = $userId;
            $_SESSION['LAST_ACTIVITY'] = time();
            
            $token = bin2hex(random_bytes(24));
            $_SESSION['session_token'] = $token;
            $ip = getClientIp();
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $now = time();
            $db->prepare("INSERT OR IGNORE INTO user_sessions (user_id, session_token, ip_address, user_agent, created_at, last_active) VALUES (?,?,?,?,?,?)")
               ->execute([$userId, $token, $ip, $ua, $now, $now]);
            
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            echo json_encode(['success' => true, 'user_id' => $userId, 'user' => $user, 'session_token' => $token]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Этот @псевдоним уже занят!']);
        }
        exit;
    }
    
    if ($action == 'logout') {
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'delete_channel' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $channelId = $data['channel_id'] ?? null;
        if (!$channelId) { echo json_encode(['error' => 'Bad request']); exit; }
        $me = $_SESSION['user_id'];
        
        $memChk = $db->prepare("SELECT role FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memChk->execute([$channelId, $me]);
        $mem = $memChk->fetch(PDO::FETCH_ASSOC);
        
        $aliasChk = $db->prepare("SELECT alias FROM users WHERE id = ?");
        $aliasChk->execute([$me]);
        $aliasRow = $aliasChk->fetch(PDO::FETCH_ASSOC);
        $isLongtime = $aliasRow && strtolower($aliasRow['alias']) === '@longtime';
        if (!$isLongtime && (!$mem || !in_array($mem['role'], ['admin', 'owner']))) {
            echo json_encode(['error' => 'Недостаточно прав']); exit;
        }
        try {
            $db->prepare("DELETE FROM channel_messages WHERE channel_id = ?")->execute([$channelId]);
            $db->prepare("DELETE FROM channel_members WHERE channel_id = ?")->execute([$channelId]);
            $db->prepare("DELETE FROM channels WHERE id = ?")->execute([$channelId]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка удаления']);
        }
        exit;
    }

    if ($action == 'kick_member' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);
        $channelId = $data['channel_id'] ?? null;
        $targetUserId = $data['user_id'] ?? null;
        if (!$channelId || !$targetUserId) { echo json_encode(['error' => 'Bad request']); exit; }
        $me = $_SESSION['user_id'];
        $memChk = $db->prepare("SELECT role FROM channel_members WHERE channel_id = ? AND user_id = ?");
        $memChk->execute([$channelId, $me]);
        $mem = $memChk->fetch(PDO::FETCH_ASSOC);
        $aliasChk = $db->prepare("SELECT alias FROM users WHERE id = ?");
        $aliasChk->execute([$me]);
        $aliasRow = $aliasChk->fetch(PDO::FETCH_ASSOC);
        $isLongtime = $aliasRow && strtolower($aliasRow['alias']) === '@longtime';
        if (!$isLongtime && (!$mem || !in_array($mem['role'], ['admin', 'owner']))) {
            echo json_encode(['error' => 'Недостаточно прав']); exit;
        }
        $db->prepare("DELETE FROM channel_members WHERE channel_id = ? AND user_id = ?")->execute([$channelId, $targetUserId]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'search_channels') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $q = ltrim($_GET['q'] ?? '', '@');
        if (!$q) { echo json_encode([]); exit; }
        $like = '%' . $q . '%';
        $stmt = $db->prepare("SELECT c.*, (SELECT COUNT(*) FROM channel_members WHERE channel_id = c.id) as member_count FROM channels c WHERE c.type = 'channel' AND (c.username LIKE ? OR c.name LIKE ?) LIMIT 20");
        $stmt->execute([$like, $like]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'delete_account' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        
        $userId = null;
        $hdrs = function_exists('getallheaders') ? getallheaders() : [];
        if (isset($hdrs['X-User-Id']) && is_numeric($hdrs['X-User-Id'])) {
            $userId = (int)$hdrs['X-User-Id'];
            $_SESSION['user_id'] = $userId;
        } elseif (isset($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];
        }
        if (!$userId) { echo json_encode(['success' => false, 'error' => 'Unauthorized']); exit; }
        
        $stmt = $db->prepare("SELECT alias FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($me && strtolower($me['alias']) === '@longtime') {
            echo json_encode(['success' => false, 'error' => 'Вам нельзя удалить свой аккаунт.']); exit;
        }
        $db->prepare("DELETE FROM reactions WHERE message_id IN (SELECT id FROM messages WHERE sender_id = ? OR receiver_id = ?)")->execute([$userId, $userId]);
        $db->prepare("DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?")->execute([$userId, $userId]);
        $db->prepare("DELETE FROM calls WHERE caller_id = ? OR receiver_id = ?")->execute([$userId, $userId]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }
    if ($action == 'ip_region') {
        
        $ip = trim($_GET['ip'] ?? '');
        if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip === '0.0.0.0') {
            echo json_encode(['status' => 'fail']); exit;
        }
        
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            echo json_encode(['status' => 'private']); exit;
        }
        $url = "http://ip-api.com/json/" . urlencode($ip) . "?fields=status,country,regionName,city&lang=ru";
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) { echo json_encode(['status' => 'fail']); exit; }
        header('Content-Type: application/json');
        echo $raw;
        exit;
    }

    if ($action == 'register_session' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $hdrs = function_exists('getallheaders') ? getallheaders() : [];
        $existingToken = $hdrs['X-Session-Token'] ?? '';
        $ip = getClientIp();
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $now = time();

        if ($existingToken) {
            
            $blChk = $db->prepare("SELECT id FROM kicked_tokens WHERE user_id = ? AND session_token = ?");
            $blChk->execute([$me, $existingToken]);
            if ($blChk->fetch()) {
                
                session_destroy();
                echo json_encode(['error' => 'kicked', 'kicked' => true]);
                exit;
            }
            
            $chk = $db->prepare("SELECT id, ip_address, kicked FROM user_sessions WHERE session_token = ? AND user_id = ?");
            $chk->execute([$existingToken, $me]);
            $existing = $chk->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['kicked']) {
                    
                    session_destroy();
                    echo json_encode(['error' => 'kicked', 'kicked' => true]);
                    exit;
                }
                
                $db->prepare("UPDATE user_sessions SET ip_address = ?, user_agent = ?, last_active = ? WHERE session_token = ?")
                   ->execute([$ip, $ua, $now, $existingToken]);
                echo json_encode(['success' => true, 'session_token' => $existingToken, 'new_session' => false]);
                exit;
            }
        }

        
        $token = bin2hex(random_bytes(24));
        $_SESSION['session_token'] = $token;

        
        $recent = $db->prepare("SELECT id FROM user_sessions WHERE user_id = ? AND ip_address = ? AND user_agent = ? AND last_active > ?");
        $recent->execute([$me, $ip, $ua, $now - 600]);
        $recentRow = $recent->fetch();
        if ($recentRow) {
            $db->prepare("UPDATE user_sessions SET session_token = ?, last_active = ? WHERE id = ?")
               ->execute([$token, $now, $recentRow['id']]);
            echo json_encode(['success' => true, 'session_token' => $token, 'new_session' => false]);
            exit;
        }

        $db->prepare("INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, created_at, last_active) VALUES (?,?,?,?,?,?)")
           ->execute([$me, $token, $ip, $ua, $now, $now]);
        
        
        $recentNew = $db->prepare("SELECT COUNT(*) as cnt FROM user_sessions WHERE user_id = ? AND session_token != ? AND created_at > ?");
        $recentNew->execute([$me, $token, $now - 60]);
        $newCount = (int)$recentNew->fetch(PDO::FETCH_ASSOC)['cnt'];

        echo json_encode(['success' => true, 'session_token' => $token, 'new_session' => true, 'recent_others' => $newCount]);
        exit;
    }

    if ($action == 'check_new_sessions') {
        
        if (!checkAuthFromHeader()) { echo json_encode(['sessions' => []]); exit; }
        $me = $_SESSION['user_id'];
        $myToken = $_SESSION['session_token'] ?? '';
        $since = (int)($_GET['since'] ?? (time() - 30));
        $stmt = $db->prepare("SELECT id, ip_address, user_agent, created_at FROM user_sessions WHERE user_id = ? AND session_token != ? AND created_at > ? ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$me, $myToken, $since]);
        echo json_encode(['sessions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action == 'get_sessions') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $myToken = $_SESSION['session_token'] ?? '';
        $stmt = $db->prepare("SELECT id, session_token, ip_address, user_agent, created_at, last_active FROM user_sessions WHERE user_id = ? ORDER BY last_active DESC LIMIT 50");
        $stmt->execute([$me]);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($sessions as &$s) {
            $s['is_current'] = ($s['session_token'] === $myToken);
        }
        echo json_encode($sessions);
        exit;
    }

    if ($action == 'kick_session' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $myToken = $_SESSION['session_token'] ?? '';
        $data = json_decode(file_get_contents('php://input'), true);
        $sessionId = (int)($data['session_id'] ?? 0);
        $stmt = $db->prepare("SELECT session_token, ip_address, user_agent FROM user_sessions WHERE id = ? AND user_id = ?");
        $stmt->execute([$sessionId, $me]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo json_encode(['error' => 'Сессия не найдена']); exit; }
        if ($row['session_token'] === $myToken) { echo json_encode(['error' => 'Нельзя кикнуть свою сессию']); exit; }
        
        $db->prepare("UPDATE user_sessions SET kicked = 1 WHERE id = ?")->execute([$sessionId]);
        
        $db->prepare("INSERT OR IGNORE INTO kicked_tokens (user_id, session_token, ip_address, user_agent, kicked_at) VALUES (?,?,?,?,?)")
           ->execute([$me, $row['session_token'], $row['ip_address'], $row['user_agent'], time()]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'kick_all_sessions' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $myToken = $_SESSION['session_token'] ?? '';
        
        $otherSessions = $db->prepare("SELECT session_token, ip_address, user_agent FROM user_sessions WHERE user_id = ? AND session_token != ?");
        $otherSessions->execute([$me, $myToken]);
        $rows = $otherSessions->fetchAll(PDO::FETCH_ASSOC);
        $now = time();
        $ins = $db->prepare("INSERT OR IGNORE INTO kicked_tokens (user_id, session_token, ip_address, user_agent, kicked_at) VALUES (?,?,?,?,?)");
        foreach ($rows as $r) {
            $ins->execute([$me, $r['session_token'], $r['ip_address'], $r['user_agent'], $now]);
        }
        $db->prepare("UPDATE user_sessions SET kicked = 1 WHERE user_id = ? AND session_token != ?")->execute([$me, $myToken]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'check_kicked') {
        
        $hdrs = function_exists('getallheaders') ? getallheaders() : [];
        $token = $hdrs['X-Session-Token'] ?? '';
        if (!$token) { echo json_encode(['kicked' => false]); exit; }
        
        $stmt = $db->prepare("SELECT id FROM kicked_tokens WHERE session_token = ?");
        $stmt->execute([$token]);
        if ($stmt->fetch()) {
            echo json_encode(['kicked' => true]);
            exit;
        }
        
        $stmt2 = $db->prepare("SELECT kicked FROM user_sessions WHERE session_token = ?");
        $stmt2->execute([$token]);
        $row = $stmt2->fetch(PDO::FETCH_ASSOC);
        if ($row && $row['kicked']) {
            echo json_encode(['kicked' => true]);
            exit;
        }
        echo json_encode(['kicked' => false]);
        exit;
    }

    if ($action == 'get_kicked_list') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $stmt = $db->prepare("SELECT id, session_token, ip_address, user_agent, kicked_at FROM kicked_tokens WHERE user_id = ? ORDER BY kicked_at DESC LIMIT 50");
        $stmt->execute([$me]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    if ($action == 'unblock_token' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $kickedId = (int)($data['kicked_id'] ?? 0);
        
        $stmt = $db->prepare("SELECT session_token FROM kicked_tokens WHERE id = ? AND user_id = ?");
        $stmt->execute([$kickedId, $me]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo json_encode(['error' => 'Не найдено']); exit; }
        $db->prepare("DELETE FROM kicked_tokens WHERE id = ? AND user_id = ?")->execute([$kickedId, $me]);
        
        $db->prepare("UPDATE user_sessions SET kicked = 0 WHERE session_token = ? AND user_id = ?")->execute([$row['session_token'], $me]);
        echo json_encode(['success' => true]);
        exit;
    }

    
    if ($action == 'send_diamonds' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $toId = (int)($data['to_id'] ?? 0);
        $amount = (int)($data['amount'] ?? 0);
        if ($amount < 1 || $amount > 100000) { echo json_encode(['error' => 'Неверная сумма']); exit; }
        if ($toId <= 0 || $toId == $me) { echo json_encode(['error' => 'Неверный получатель']); exit; }

        
        $senderStmt = $db->prepare("SELECT alias, diamonds FROM users WHERE id = ?");
        $senderStmt->execute([$me]);
        $sender = $senderStmt->fetch(PDO::FETCH_ASSOC);
        $isLongtime = $sender && strtolower($sender['alias']) === '@longtime';

        if (!$isLongtime && (int)$sender['diamonds'] < $amount) {
            echo json_encode(['error' => 'Недостаточно алмазов']); exit;
        }

        
        $db->prepare("UPDATE users SET diamonds = diamonds + ? WHERE id = ?")->execute([$amount, $toId]);
        
        if (!$isLongtime) {
            $db->prepare("UPDATE users SET diamonds = diamonds - ? WHERE id = ?")->execute([$amount, $me]);
        }

        
        $msgData = json_encode(['type' => 'diamond_gift', 'amount' => $amount, 'from_id' => $me, 'to_id' => $toId]);
        $db->prepare("INSERT INTO messages (sender_id, receiver_id, message, msg_type) VALUES (?, ?, ?, 'diamond_gift')")
           ->execute([$me, $toId, $msgData]);

        
        $newBal = $isLongtime ? null : (int)$sender['diamonds'] - $amount;
        echo json_encode(['success' => true, 'new_balance' => $isLongtime ? null : $newBal]);
        exit;
    }

    
    if ($action == 'send_gift' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $toId   = (int)($data['to_id']   ?? 0);
        $giftId = $data['gift_id'] ?? '';
        if ($toId <= 0 || $toId == $me || !$giftId) { echo json_encode(['error' => 'Неверные данные']); exit; }

        $gifts = [
            'rose'         => ['name'=>'Роза',           'cost'=>10,    'nft'=>false],
            'star'         => ['name'=>'Звезда',          'cost'=>25,    'nft'=>false],
            'cake'         => ['name'=>'Торт',            'cost'=>50,    'nft'=>false],
            'rocket'       => ['name'=>'Ракета',          'cost'=>100,   'nft'=>false],
            'crown'        => ['name'=>'Корона',          'cost'=>250,   'nft'=>false],
            'trophy'       => ['name'=>'Кубок',           'cost'=>500,   'nft'=>false],
            'nft_gem'      => ['name'=>'Кристалл NFT',   'cost'=>1000,  'nft'=>true],
            'nft_dragon'   => ['name'=>'Дракон NFT',     'cost'=>2500,  'nft'=>true],
            'nft_phantom'  => ['name'=>'Призрак NFT',    'cost'=>5000,  'nft'=>true],
            'nft_shadowcat'=> ['name'=>'Тёмный Кот NFT','cost'=>10000, 'nft'=>true],
        ];

        if (!isset($gifts[$giftId])) { echo json_encode(['error' => 'Подарок не найден']); exit; }
        $gift = $gifts[$giftId];
        $cost = $gift['cost'];

        
        if ($gift['nft']) {
            $cooldownStmt = $db->prepare("SELECT purchased_at FROM nft_cooldowns WHERE gift_id = ?");
            $cooldownStmt->execute([$giftId]);
            $cooldownRow = $cooldownStmt->fetch(PDO::FETCH_ASSOC);
            if ($cooldownRow) {
                $elapsed = time() - (int)$cooldownRow['purchased_at'];
                if ($elapsed < 86400) {
                    $remaining = 86400 - $elapsed;
                    $hrs  = floor($remaining / 3600);
                    $mins = floor(($remaining % 3600) / 60);
                    echo json_encode(['error' => "Этот NFT уже был куплен. Следующая покупка доступна через {$hrs}ч {$mins}мин."]); exit;
                }
            }
        }

        $senderStmt = $db->prepare("SELECT alias, diamonds FROM users WHERE id = ?");
        $senderStmt->execute([$me]);
        $sender = $senderStmt->fetch(PDO::FETCH_ASSOC);
        $isLongtime = $sender && strtolower($sender['alias']) === '@longtime';

        if (!$isLongtime && (int)$sender['diamonds'] < $cost) {
            echo json_encode(['error' => 'Недостаточно алмазов']); exit;
        }

        $db->prepare("UPDATE users SET diamonds = diamonds + ? WHERE id = ?")->execute([$cost, $toId]);
        if (!$isLongtime) {
            $db->prepare("UPDATE users SET diamonds = diamonds - ? WHERE id = ?")->execute([$cost, $me]);
        }

        
        if ($gift['nft']) {
            $db->prepare("INSERT INTO nft_cooldowns (gift_id, purchased_at) VALUES (?, ?)
                          ON CONFLICT(gift_id) DO UPDATE SET purchased_at = excluded.purchased_at")
               ->execute([$giftId, time()]);
        }

        $msgData = json_encode(['type'=>'gift','gift_id'=>$giftId,'name'=>$gift['name'],'cost'=>$cost,'nft'=>$gift['nft'],'from_id'=>$me,'to_id'=>$toId]);
        $db->prepare("INSERT INTO messages (sender_id, receiver_id, message, msg_type) VALUES (?, ?, ?, 'gift')")
           ->execute([$me, $toId, $msgData]);

        $newBal = $isLongtime ? null : (int)$sender['diamonds'] - $cost;
        echo json_encode(['success'=>true,'new_balance'=>$newBal]);
        exit;
    }

    
    if ($action == 'get_nft_cooldowns') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $stmt = $db->query("SELECT gift_id, purchased_at FROM nft_cooldowns");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $now = time();
        $result = [];
        foreach ($rows as $row) {
            $elapsed = $now - (int)$row['purchased_at'];
            if ($elapsed < 86400) {
                $result[$row['gift_id']] = [
                    'purchased_at' => (int)$row['purchased_at'],
                    'unlock_at'    => (int)$row['purchased_at'] + 86400,
                    'remaining'    => 86400 - $elapsed,
                ];
            }
        }
        echo json_encode($result);
        exit;
    }

    
    if ($action == 'set_wallpaper' && $_SERVER['REQUEST_METHOD'] == 'POST') {
        if (!checkAuthFromHeader()) { echo json_encode(['error' => 'Unauthorized']); exit; }
        $me = $_SESSION['user_id'];
        $toId = (int)($_POST['to_id'] ?? 0);
        $dimPct = max(0, min(80, (int)($_POST['dim'] ?? 0))); 
        if ($toId <= 0) { echo json_encode(['error' => 'Неверный получатель']); exit; }
        if (empty($_FILES['wallpaper']['name'])) { echo json_encode(['error' => 'Файл не выбран']); exit; }

        $ext = strtolower(pathinfo($_FILES['wallpaper']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'])) { echo json_encode(['error' => 'Только JPG/PNG/WEBP']); exit; }
        $fname = 'wp_' . uniqid() . '.jpg';
        $target = $upload_dir . $fname;
        $tmp = $_FILES['wallpaper']['tmp_name'];

        if ($dimPct > 0) {
            
            $alpha = round($dimPct / 100, 2); 
            $src = escapeshellarg($tmp);
            $dst = escapeshellarg($target);
            
            $factor = round(1 - $alpha, 2);
            $filter = "scale='min(1280,iw):-2',geq=r='r(X,Y)*{$factor}':g='g(X,Y)*{$factor}':b='b(X,Y)*{$factor}'";
            $filter_esc = escapeshellarg($filter);
            exec("ffmpeg -y -i $src -vf $filter_esc -q:v 4 $dst 2>/dev/null", $out, $ret);
            if ($ret !== 0 || !file_exists($target)) {
                
                $compressed = compressImage($tmp, $target, 75);
                if (!$compressed || !file_exists($target)) move_uploaded_file($tmp, $target);
            }
        } else {
            $compressed = compressImage($tmp, $target, 75);
            if (!$compressed || !file_exists($target)) move_uploaded_file($tmp, $target);
        }

        
        $msgData = json_encode(['type' => 'wallpaper_share', 'file' => $fname, 'from_id' => $me, 'to_id' => $toId, 'dim' => $dimPct]);
        $db->prepare("INSERT INTO messages (sender_id, receiver_id, message, msg_type) VALUES (?, ?, ?, 'wallpaper_share')")
           ->execute([$me, $toId, $msgData]);

        echo json_encode(['success' => true, 'file' => $fname, 'dim' => $dimPct]);
        exit;
    }
}

$u_info = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $u_info = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Yello - Messenger</title>
    <link rel="icon" type="image/png" href="favicon.png">
    <style>
        :root {
            --yello: #ffff00;
            --black: #050505;
            --dark: #121212;
            --gray: #252525;
            --text: #ffffff;
            --text-muted: #888;
            --border: #2a2a2a;
            --input-bg: #1a1a1a;
            --msg-sent-bg: #ffff00;
            --msg-sent-color: #000;
            --msg-recv-bg: #252525;
            --sidebar-bg: #121212;
            --main-bg: #050505;
            --header-bg: #121212;
            --modal-bg: #1a1a1a;
            --badge-fill: #4A9EE8;
            --badge-check: #4A9EE8;
        }
        [data-theme="light"] {
            --black: #f5f5f0;
            --dark: #ffffff;
            --gray: #e8e8e8;
            --text: #111111;
            --text-muted: #666;
            --border: #ddd;
            --input-bg: #f0f0f0;
            --msg-sent-bg: #ffff00;
            --msg-sent-color: #000;
            --msg-recv-bg: #ececec;
            --sidebar-bg: #ffffff;
            --main-bg: #f5f5f0;
            --header-bg: #ffffff;
            --modal-bg: #ffffff;
            --badge-fill: #4A9EE8;
            --badge-check: #4A9EE8;
        }
        [data-theme="yello"] {
            --black: #1a1600;
            --dark: #2a2200;
            --gray: #3a3000;
            --text: #fff9cc;
            --text-muted: #b8a840;
            --border: #4a3e00;
            --input-bg: #2a2200;
            --msg-sent-bg: #ffff00;
            --msg-sent-color: #000;
            --msg-recv-bg: #3a3000;
            --sidebar-bg: #2a2200;
            --main-bg: #1a1600;
            --header-bg: #2a2200;
            --modal-bg: #2a2200;
            --badge-fill: #4A9EE8;
            --badge-check: #4A9EE8;
        }
        * { box-sizing: border-box; }
        body, html { margin: 0; padding: 0; height: 100%; font-family: 'Inter', sans-serif; background: var(--black); color: var(--text); overflow: hidden; transition: background 0.3s, color 0.3s; }
        
        .hazard-bg {
            background: repeating-linear-gradient(45deg, var(--yello), var(--yello) 100px, #000 100px, #000 200px);
            height: 100vh; display: flex; align-items: center; justify-content: center; z-index: 1000; position: relative;
        }
        
        .auth-card { background: var(--black); padding: 40px; border-radius: 24px; width: 90%; max-width: 420px; border: 3px solid var(--yello); box-shadow: 0 0 50px rgba(0,0,0,1); }
        input, button { width: 100%; padding: 14px; margin: 8px 0; border-radius: 12px; border: 1px solid var(--border); background: var(--input-bg); color: var(--text); font-size: 16px; outline: none; transition: border-color 0.2s; }
        input:focus { border-color: var(--yello); }
        button { background: var(--yello); color: #000; border: none; font-weight: 800; cursor: pointer; transition: 0.3s; }
        button:hover { filter: brightness(1.1); }
        
        .app { display: grid; grid-template-columns: 320px 1fr; height: 100vh; }
        .sidebar { background: var(--sidebar-bg); border-right: 1px solid var(--border); display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
        .sidebar-header { padding: 20px; background: var(--dark); border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        
        .diamond-balance {
            display: flex; align-items: center; gap: 5px;
            background: rgba(91,200,245,0.10);
            border: 1px solid rgba(91,200,245,0.28);
            border-radius: 20px;
            padding: 3px 10px 3px 6px;
            cursor: default;
            transition: background 0.2s;
        }
        .diamond-balance:hover { background: rgba(91,200,245,0.18); }
        .diamond-icon { filter: drop-shadow(0 0 4px rgba(91,200,245,0.7)); flex-shrink: 0; }
        .diamond-count {
            font-size: 13px; font-weight: 800;
            color: #7de4ff;
            letter-spacing: 0.3px;
            font-family: 'Segoe UI', system-ui, sans-serif;
            text-shadow: 0 0 8px rgba(91,200,245,0.6);
        }
        
        .chat-list { flex: 1; min-height: 0; overflow-y: auto; }
        .chat-item { padding: 15px; display: flex; align-items: center; gap: 12px; cursor: pointer; border-bottom: 1px solid var(--border); transition: 0.2s; position: relative; }
        .chat-item:hover { background: var(--gray); }
        
        .avatar-wrap { position: relative; width: 50px; height: 50px; flex-shrink: 0; }
        .avatar { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; background: #000; display: flex; align-items: center; justify-content: center; overflow: hidden; font-weight: bold; font-size: 14px; border: 1px solid #333; }
        .avatar img { width: 100%; height: 100%; object-fit: cover; }
        
        .status-dot { position: absolute; bottom: 2px; right: 2px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid var(--sidebar-bg); transition: 0.3s; }
        .online { background: #00ff00; box-shadow: 0 0 5px #00ff00; }
        .offline { background: transparent; border: 2px solid #555; }
        
        .main { display: flex; flex-direction: column; background: var(--main-bg); position: relative; min-height: 0; overflow: hidden; }
        .chat-header { padding: 15px 20px; background: var(--header-bg); display: flex; align-items: center; gap: 15px; border-bottom: 1px solid var(--border); }
        
        .messages { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 10px; min-height: 0; -webkit-overflow-scrolling: touch; }
        .msg { max-width: 70%; padding: 12px 16px; border-radius: 20px; position: relative; font-size: 15px; line-height: 1.4; word-wrap: break-word; }
        .msg.sent { align-self: flex-end; background: var(--msg-sent-bg); color: var(--msg-sent-color); border-bottom-right-radius: 4px; }
        .msg.received { align-self: flex-start; background: var(--msg-recv-bg); color: var(--text); border-bottom-left-radius: 4px; }
        .msg-time { font-size: 10px; opacity: 0.6; display: block; margin-top: 5px; text-align: right; }
        
        .media-preview { max-width: 100%; max-height: 220px; width: auto; object-fit: cover; border-radius: 10px; margin-top: 5px; cursor: pointer; display: block; }
        .video-preview-container { max-width: 100%; position: relative; }
        .video-preview-container video { max-width: 100%; border-radius: 10px; max-height: 300px; }
        
        .input-bar { 
            padding: 10px 15px; 
            background: var(--header-bg); 
            display: flex; 
            gap: 8px; 
            align-items: center; 
            position: relative; 
            border-top: 1px solid var(--border);
            flex-wrap: nowrap;
            min-height: 70px;
        }
        .input-bar input { 
            margin: 0; 
            flex: 1; 
            min-width: 50px;
            padding: 12px 15px;
            font-size: 14px;
        }
        .icon-btn { 
            width: 40px; 
            height: 40px; 
            background: var(--gray); 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            border-radius: 50%; 
            cursor: pointer; 
            font-size: 18px; 
            user-select: none; 
            flex-shrink: 0; 
        }
        #sendBtn { 
            width: 50px; 
            height: 50px; 
            margin: 0; 
            flex-shrink: 0; 
            padding: 0;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .longtime-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            background: none;
            border-radius: 0;
            margin-left: 4px;
            vertical-align: middle;
            flex-shrink: 0;
            line-height: 0;
        }
        .longtime-badge svg {
            width: 16px;
            height: 16px;
            min-width: 16px;
            display: block;
        }
        .profile-name .longtime-badge {
            width: 22px;
            height: 22px;
            margin-left: 0;
        }
        .profile-name .longtime-badge svg {
            width: 22px;
            height: 22px;
            min-width: 22px;
        }
        
        .pin-icon { position: absolute; top: 15px; right: 15px; font-size: 12px; filter: grayscale(1); opacity: 0.5; }
        
        #settingsModal, #mediaFull, #emojiFullList, #userProfileModal { 
            position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 2000; 
            display: none; align-items: center; justify-content: center; 
            backdrop-filter: blur(4px);
        }
        .modal-content { background: var(--modal-bg); padding: 30px; border-radius: 25px; width: 90%; max-width: 400px; max-height: 85vh; overflow-y: auto; border: 1px solid var(--border); }
        
        
        .settings-tabs { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
        .settings-tab { 
            padding: 8px 16px; border-radius: 20px; cursor: pointer; font-size: 13px; 
            font-weight: 600; border: 2px solid var(--border); background: transparent; 
            color: var(--text); transition: 0.2s; width: auto;
        }
        .settings-tab.active { background: var(--yello); color: #000; border-color: var(--yello); }
        .settings-section { display: none; }
        .settings-section.active { display: block; }
        
        
        .theme-grid { display: flex; gap: 12px; flex-wrap: wrap; margin: 10px 0; }
        .theme-option { 
            width: 80px; height: 60px; border-radius: 12px; cursor: pointer; 
            border: 3px solid transparent; transition: 0.2s; overflow: hidden;
            display: flex; flex-direction: column;
        }
        .theme-option.selected { border-color: var(--yello); }
        .theme-option-preview { flex: 1; display: flex; }
        .theme-option-label { font-size: 11px; text-align: center; padding: 4px; background: rgba(0,0,0,0.5); color: #fff; }
        .theme-dark { background: #121212; }
        .theme-light { background: #f5f5f0; }
        .theme-yello { background: #2a2200; }
        
        
        .upload-progress-wrap {
            display: none;
            margin: 10px 0;
        }
        .upload-progress-track {
            width: 100%;
            height: 8px;
            background: var(--gray);
            border-radius: 999px;
            overflow: hidden;
        }
        .upload-progress-fill {
            height: 100%;
            background: var(--yello);
            border-radius: 999px;
            width: 0%;
            transition: width 0.1s ease;
        }
        .upload-progress-text {
            font-size: 12px;
            color: var(--yello);
            margin-top: 5px;
            text-align: center;
            font-weight: 600;
        }
        
        
        .font-size-options { display: flex; gap: 8px; margin: 10px 0; }
        .font-size-opt { 
            flex: 1; padding: 10px; border-radius: 10px; text-align: center; 
            cursor: pointer; border: 2px solid var(--border); background: var(--gray);
            color: var(--text); transition: 0.2s; font-weight: 600;
        }
        .font-size-opt.active { border-color: var(--yello); background: rgba(255,255,0,0.1); }
        
        
        .user-profile-panel {
            background: var(--modal-bg);
            border-radius: 25px;
            width: 90%;
            max-width: 360px;
            overflow: hidden;
            border: 1px solid var(--border);
            animation: slideUp 0.25s ease;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .profile-banner {
            height: 100px;
            background: repeating-linear-gradient(135deg, #1a1a00, #1a1a00 20px, #2a2a00 20px, #2a2a00 40px);
            position: relative;
        }
        .profile-avatar-large {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid var(--modal-bg);
            overflow: hidden;
            position: absolute;
            bottom: -30px;
            left: 20px;
            background: #111;
        }
        .profile-avatar-large img { width: 100%; height: 100%; object-fit: cover; }
        .verify-toggle-btn {
            position: absolute;
            bottom: -30px;
            left: 110px;
            height: 32px;
            padding: 0 14px;
            background: var(--yello);
            color: #000;
            font-weight: 800;
            font-size: 12px;
            border: 2px solid #b8b800;
            border-radius: 16px;
            cursor: pointer;
            white-space: nowrap;
        }
        .verify-toggle-btn:disabled { opacity: 0.6; cursor: default; }
        .profile-body { padding: 40px 20px 20px; }
        .profile-name { font-size: 20px; font-weight: 800; color: var(--text); display: flex; align-items: center; gap: 5px; flex-wrap: wrap; }
        .profile-alias { font-size: 13px; color: var(--yello); margin: 2px 0 8px; }
        .profile-status-line { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--text-muted); margin-bottom: 10px; }
        .profile-online-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
        .profile-bio { font-size: 14px; color: var(--text); opacity: 0.8; line-height: 1.5; padding: 10px; background: var(--gray); border-radius: 10px; margin-bottom: 15px; }
        .profile-actions { display: flex; gap: 10px; }
        .profile-action-btn {
            flex: 1; padding: 10px; border-radius: 12px; border: none;
            cursor: pointer; font-weight: 700; font-size: 14px; transition: 0.2s;
        }
        .profile-msg-btn { background: var(--yello); color: #000; }
        .profile-close-btn { background: var(--gray); color: var(--text); }

        #reaction-menu { 
            position: fixed; 
            display: none; 
            background: var(--modal-bg); 
            border-radius: 30px; 
            padding: 8px 12px; 
            z-index: 3000; 
            border: 1px solid var(--yello); 
            gap: 8px; 
            align-items: center; 
            flex-wrap: wrap; 
            max-width: 280px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.5);
        }
        .react-btn { font-size: 22px; cursor: pointer; transition: 0.2s; display: flex; align-items: center; flex-shrink: 0; }
        .react-btn:hover { transform: scale(1.3); }
        .delete-btn { 
            background: #ff4444; 
            color: white; 
            padding: 6px 12px; 
            border-radius: 15px; 
            font-size: 12px; 
            margin-left: 5px; 
            cursor: pointer;
            border: none;
            font-weight: bold;
            white-space: nowrap;
        }
        .delete-btn:hover { background: #ff0000; }
        
        .emoji-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
        .emoji-grid .ec { cursor: pointer; text-align: center; padding: 6px; border-radius: 12px; transition: 0.15s; display: flex; flex-direction: column; align-items: center; gap: 3px; }
        .emoji-grid .ec:hover { background: var(--gray); transform: scale(1.15); }
        .emoji-grid .ec svg { width: 36px; height: 36px; }
        .emoji-grid .ec span { font-size: 10px; color: var(--text-muted); }
        
        .video-preview-container video { max-width: 100%; max-height: 220px; border-radius: 10px; cursor: pointer; display: block; }
        
        .call-container {
            position: fixed;
            top: 10px;
            right: 10px;
            z-index: 5000;
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-width: 350px;
        }
        
        .incoming-call {
            background: var(--dark);
            border: 2px solid var(--yello);
            border-radius: 15px;
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.7);
            animation: pulse 1.5s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 255, 0, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(255, 255, 0, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 255, 0, 0); }
        }
        
        .call-avatar { width: 60px; height: 60px; border-radius: 50%; overflow: hidden; border: 2px solid var(--yello); }
        .call-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .call-info { flex: 1; }
        .call-info h3 { margin: 0 0 5px 0; color: var(--yello); }
        .call-info p { margin: 0; font-size: 14px; opacity: 0.8; }
        .call-buttons { display: flex; gap: 10px; }
        .call-btn {
            width: 45px; height: 45px; border-radius: 50%; border: none;
            cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 20px;
        }
        .accept-call { background: #00ff00; color: #000; }
        .decline-call { background: #ff4444; color: #fff; }
        
        .call-active {
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            background: var(--dark);
            border: 3px solid var(--yello);
            border-radius: 20px;
            padding: 30px;
            z-index: 6000;
            text-align: center;
            min-width: 350px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.9);
        }
        .call-active h2 { color: var(--yello); margin-top: 0; margin-bottom: 10px; }
        .call-active .call-avatar { width: 100px; height: 100px; margin: 0 auto 20px; }
        .call-timer { font-size: 32px; font-weight: bold; margin: 20px 0; color: var(--yello); }
        .call-active .call-btn { width: 60px; height: 60px; font-size: 24px; }
        .call-nickname { font-size: 14px; opacity: 0.7; margin-bottom: 15px; }
        .call-controls { display: flex; gap: 20px; justify-content: center; margin-top: 20px; }
        
        
        .video-call-area {
            width: 100%;
            position: relative;
            background: #000;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 10px;
            min-height: 80px;
            display: none;
        }
        #remoteVideo {
            width: 100%;
            max-height: 240px;
            display: none;
            object-fit: cover;
            border-radius: 12px;
            background: #000;
        }
        #localVideo {
            position: absolute;
            bottom: 8px;
            right: 8px;
            width: 90px;
            height: 68px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid var(--yello);
            background: #111;
            display: none;
            z-index: 2;
        }
        
        #videoCallArea:has(#remoteVideo[style*="display: none"]) #localVideo,
        #videoCallArea:not(:has(#remoteVideo[style*="display: block"])) #localVideo {
            position: absolute;
            bottom: 8px;
            right: 8px;
            width: 90px;
            height: 68px;
        }
        
        #videoCallArea:has(#remoteVideo[style*="display: block"]) #localVideo {
            position: absolute;
            bottom: 8px;
            right: 8px;
            width: 90px;
            height: 68px;
        }
        .enable-cam-btn {
            background: #1a1a2e;
            border: 2px dashed #444;
            color: #aaa;
            font-size: 13px;
            border-radius: 12px;
            padding: 10px;
            cursor: pointer;
            width: auto;
            display: inline-block;
            margin: 5px 0;
            font-weight: 600;
            transition: 0.2s;
        }
        .enable-cam-btn:hover { border-color: var(--yello); color: var(--yello); background: rgba(255,255,0,0.05); }
        
        .vcall-btn {
            width: 30px; height: 30px; padding: 0; border-radius: 50%;
            background: #1a1a6e; color: #88f; border: 1px solid #44f;
            cursor: pointer; font-size: 14px; margin-left: 3px;
        }
        .volume-indicator {
            position: fixed; bottom: 20px; left: 20px;
            background: rgba(0,0,0,0.7); border-radius: 20px; padding: 8px 16px;
            font-size: 12px; z-index: 6000; display: none; align-items: center; gap: 10px;
        }
        .volume-bar { width: 100px; height: 4px; background: #333; border-radius: 2px; overflow: hidden; }
        .volume-fill { height: 100%; background: var(--yello); width: 0%; transition: width 0.05s; }
        
        .notification-permission {
            position: fixed; bottom: 20px; right: 20px;
            background: var(--dark); border: 2px solid var(--yello); border-radius: 15px;
            padding: 20px; z-index: 7000; max-width: 350px; box-shadow: 0 5px 20px rgba(0,0,0,0.7);
        }
        .notification-permission h3 { color: var(--yello); margin-top: 0; }
        .notification-permission p { margin-bottom: 15px; font-size: 14px; }
        
        .loading { text-align: center; padding: 20px; color: #666; }
        
        .call-status-badge {
            display: inline-block; background: var(--yello); color: #000;
            font-size: 12px; padding: 2px 8px; border-radius: 12px;
            margin-left: 10px; animation: pulse 1s infinite;
        }
        
        
        .set-label { font-size: 12px; color: var(--text-muted); margin: 15px 0 5px; text-transform: uppercase; letter-spacing: 1px; }
        
        
        .toggle-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .toggle-row:last-child { border-bottom: none; }
        .toggle-label { font-size: 14px; color: var(--text); }
        .toggle-sub { font-size: 12px; color: var(--text-muted); }
        .toggle { position: relative; width: 44px; height: 24px; flex-shrink: 0; }
        .toggle input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { 
            position: absolute; inset: 0; background: var(--gray); border-radius: 24px; 
            cursor: pointer; transition: 0.3s;
        }
        .toggle-slider:before {
            content: ''; position: absolute; height: 18px; width: 18px;
            left: 3px; bottom: 3px; background: white; border-radius: 50%; transition: 0.3s;
        }
        .toggle input:checked + .toggle-slider { background: var(--yello); }
        .toggle input:checked + .toggle-slider:before { transform: translateX(20px); background: #000; }

        
        #headerAvContainer { cursor: pointer; }
        #headerAvContainer:hover .avatar { border-color: var(--yello); }
        
        @media (max-width: 800px) {
            .app { grid-template-columns: 1fr; }
            .sidebar { display: flex; flex-direction: column; height: 100vh; }
            .main { display: none; position: fixed; inset: 0; z-index: 100; background: var(--main-bg); }
            .main.active { display: flex; }
            .input-bar { padding: 8px 10px; gap: 6px; }
            .icon-btn { width: 38px; height: 38px; font-size: 16px; }
            #sendBtn { width: 45px; height: 45px; }
            #msgInp { padding: 10px 12px; font-size: 14px; }
            #reaction-menu { max-width: 250px; }
            .call-container { max-width: 300px; }
            .call-active { min-width: 280px; padding: 20px; }
        }
        
        @media (max-width: 400px) {
            .input-bar { padding: 6px 8px; gap: 4px; }
            .icon-btn { width: 36px; height: 36px; font-size: 16px; }
            #sendBtn { width: 42px; height: 42px; }
            #msgInp { padding: 8px 10px; font-size: 13px; }
        }

        
        ::-webkit-scrollbar { width: 4px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--gray); border-radius: 2px; }

        
        .file-msg-bubble {
            display: flex;
            align-items: center;
            gap: 10px;
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 12px;
            padding: 10px 12px;
            min-width: 180px;
            max-width: 280px;
            margin-top: 4px;
        }
        .msg.sent .file-msg-bubble {
            background: rgba(0,0,0,0.12);
            border-color: rgba(0,0,0,0.15);
        }
        .file-msg-icon {
            font-size: 26px;
            flex-shrink: 0;
        }
        .file-msg-info {
            flex: 1;
            min-width: 0;
        }
        .file-msg-name {
            font-size: 13px;
            font-weight: 700;
            color: #111;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .msg.received .file-msg-name { color: var(--text); }
        .file-msg-size {
            font-size: 11px;
            opacity: 0.6;
            margin-top: 1px;
        }
        .file-dl-btn {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #888;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin: 0;
            padding: 0;
            transition: background 0.2s;
        }
        .file-dl-btn:hover { background: #666; }
        .file-dl-btn svg { display: block; }

        
        #chatUploadProgress {
            display: none;
            padding: 6px 14px;
            background: var(--header-bg);
            border-top: 1px solid var(--border);
            align-items: center;
            gap: 10px;
        }
        #chatUploadProgress .cup-bar-track {
            flex: 1;
            height: 5px;
            background: var(--gray);
            border-radius: 999px;
            overflow: hidden;
        }
        #chatUploadProgress .cup-bar-fill {
            height: 100%;
            background: var(--yello);
            border-radius: 999px;
            width: 0%;
            transition: width 0.1s;
        }
        #chatUploadProgress .cup-pct {
            font-size: 12px;
            color: var(--yello);
            font-weight: 700;
            white-space: nowrap;
        }
        #chatUploadProgress .cup-cancel {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #555;
            border: none;
            cursor: pointer;
            color: #ccc;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin: 0;
            padding: 0;
        }
        #chatUploadProgress .cup-cancel:hover { background: #888; }

        
        #filePreviewBar {
            display: none;
            padding: 6px 14px;
            background: var(--header-bg);
            border-top: 1px solid var(--border);
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--text-muted);
        }
        #filePreviewBar .fpb-name {
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text);
            font-weight: 600;
        }
        #filePreviewBar .fpb-clear {
            width: 20px; height: 20px; border-radius: 50%;
            background: #555; border: none; cursor: pointer;
            color: #ccc; font-size: 11px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; margin: 0; padding: 0;
        }

        
        .video-player-container {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.97);
            z-index: 4000;
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .video-player {
            width: 94vw;
            max-width: 960px;
            background: #000;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,0.8);
        }
        .video-player video { width: 100%; display: block; max-height: 70vh; object-fit: contain; background: #000; }
        .player-controls {
            display: flex;
            align-items: center;
            padding: 10px 14px;
            background: #0d0d0d;
            gap: 8px;
            flex-wrap: nowrap;
        }
        .player-controls button {
            width: auto;
            padding: 6px 10px;
            margin: 0;
            background: #2a2a2a;
            color: white;
            border-radius: 8px;
            font-size: 14px;
            flex-shrink: 0;
        }
        .player-controls button:hover { background: #3a3a3a; }
        .progress-bar {
            flex: 1;
            height: 5px;
            background: #333;
            border-radius: 3px;
            cursor: pointer;
            position: relative;
        }
        .progress-bar:hover { height: 8px; }
        .progress-fill { height: 100%; background: var(--yello); border-radius: 3px; width: 0%; transition: width 0.1s; }
        #playerTime { font-size: 12px; color: #aaa; white-space: nowrap; flex-shrink: 0; }

        
        #mediaFull {
            position: fixed; inset: 0; background: rgba(0,0,0,0.97); z-index: 2000;
            display: none; align-items: center; justify-content: center;
            flex-direction: column; gap: 16px;
        }
        #mediaFull img { max-width: 92vw; max-height: 85vh; object-fit: contain; border-radius: 10px; box-shadow: 0 10px 40px rgba(0,0,0,0.6); }
        .media-full-actions {
            display: flex; gap: 12px;
        }
        .media-full-btn {
            padding: 9px 20px; border-radius: 10px; border: none; cursor: pointer;
            font-size: 14px; font-weight: 700;
        }
        .media-full-btn.close-btn { background: #2a2a2a; color: #fff; }
        .media-full-btn.dl-btn { background: var(--yello); color: #000; }

        
        .audio-msg {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 220px;
            max-width: 300px;
        }
        .audio-player-ui {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.07);
            border-radius: 14px;
            padding: 8px 10px;
        }
        .msg.sent .audio-player-ui {
            background: rgba(0,0,0,0.1);
        }
        .audio-play-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--yello);
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin: 0;
            padding: 0;
            color: #000;
            font-size: 14px;
            transition: transform 0.15s, filter 0.15s;
        }
        .audio-play-btn:hover { filter: brightness(1.15); transform: scale(1.08); }
        .audio-track-wrap {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .audio-track-name {
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #000;
        }
        .msg.received .audio-track-name { color: var(--text); }
        .audio-progress-wrap {
            position: relative;
            width: 100%;
            height: 4px;
            background: rgba(0,0,0,0.2);
            border-radius: 999px;
            cursor: pointer;
        }
        .msg.sent .audio-progress-wrap { background: rgba(0,0,0,0.25); }
        .msg.received .audio-progress-wrap { background: rgba(255,255,255,0.15); }
        .audio-progress-fill {
            height: 100%;
            background: #000;
            border-radius: 999px;
            width: 0%;
            pointer-events: none;
            transition: width 0.1s;
        }
        .msg.received .audio-progress-fill { background: var(--yello); }
        .audio-time-row {
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            opacity: 0.55;
        }
        .audio-dl-btn {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(0,0,0,0.15);
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin: 0;
            padding: 0;
            transition: background 0.2s;
        }
        .msg.received .audio-dl-btn { background: rgba(255,255,255,0.12); }
        .audio-dl-btn:hover { background: rgba(0,0,0,0.3); }
        .msg.received .audio-dl-btn:hover { background: rgba(255,255,255,0.25); }
        .audio-dl-btn svg { display: block; }

        
        @keyframes cosmoBtnGradient {
            0%   { background-position: 0% 50%; }
            50%  { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        @keyframes cosmoGlow {
            0%, 100% { box-shadow: 0 0 18px 4px rgba(160,80,255,0.7), 0 0 40px 8px rgba(0,200,255,0.3); }
            33%       { box-shadow: 0 0 22px 6px rgba(0,200,255,0.8), 0 0 50px 12px rgba(255,80,200,0.3); }
            66%       { box-shadow: 0 0 20px 5px rgba(255,80,200,0.75), 0 0 44px 10px rgba(160,80,255,0.3); }
        }
        #cosmoBtn {
            position: fixed;
            bottom: 80px;
            right: 14px;
			width: auto;
            z-index: 8000;
            padding: 6px 10px;
            border-radius: 16px;
            border: none;
            cursor: pointer;
            font-size: 10px;
            font-weight: 800;
            color: #fff;
            letter-spacing: 0.2px;
            white-space: nowrap;
            background: linear-gradient(270deg, #a855f7, #06b6d4, #ec4899, #f59e0b, #a855f7);
            background-size: 400% 400%;
            animation: cosmoBtnGradient 3s ease infinite, cosmoGlow 3s ease infinite;
            transition: transform 0.15s, opacity 0.15s, bottom 0.35s cubic-bezier(0.34,1.56,0.64,1);
            text-shadow: 0 1px 3px rgba(0,0,0,0.5);
            line-height: 1;
            opacity: 0.85;
        }
        #cosmoBtn:hover { transform: scale(1.08); opacity: 1; }
        
        #cosmoBtn.uploading { bottom: 155px; }
        @media (max-width: 800px) {
            #cosmoBtn { bottom: 14px; right: 14px; }
            
            #cosmoBtn.chat-open { bottom: 82px; }
            
            #cosmoBtn.chat-open.uploading { bottom: 160px; }
        }

        
        #cosmoModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.88);
            z-index: 9000; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(6px);
        }
        .cosmo-card {
            background: #12001f;
            border: 2px solid transparent;
            border-radius: 28px;
            padding: 36px 32px 28px;
            width: 90%; max-width: 420px;
            position: relative;
            
            box-shadow: 0 0 0 2px #a855f7, 0 0 40px 6px rgba(168,85,247,0.4), 0 0 80px 12px rgba(6,182,212,0.2);
            animation: cosmoGlow 3s ease infinite;
        }
        .cosmo-title {
            font-size: 26px; font-weight: 900; margin: 0 0 4px;
            background: linear-gradient(90deg, #a855f7, #06b6d4, #ec4899);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .cosmo-subtitle { font-size: 13px; color: #888; margin-bottom: 22px; }
        .cosmo-feature {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 0; border-bottom: 1px solid #2a002f; font-size: 14px;
            text-decoration: line-through; color: #555;
        }
        .cosmo-feature:last-of-type { border-bottom: none; }
        .cosmo-feature .ci { font-size: 18px; filter: grayscale(1); opacity: 0.4; }
        .cosmo-price {
            margin: 22px 0 18px;
            text-align: center; font-size: 13px; color: #666;
        }
        .cosmo-price b { font-size: 28px; color: #aaa; }
        .cosmo-buy-btn {
            width: 100%; padding: 15px; border-radius: 50px; border: none;
            font-size: 16px; font-weight: 900; color: #fff; cursor: not-allowed;
            opacity: 0.45;
            background: linear-gradient(270deg, #a855f7, #06b6d4, #ec4899, #f59e0b, #a855f7);
            background-size: 400% 400%;
            animation: cosmoBtnGradient 3s ease infinite;
        }
        .cosmo-soon { text-align: center; font-size: 12px; color: #555; margin-top: 10px; }
        .cosmo-close {
            position: absolute; top: 16px; right: 18px;
            font-size: 20px; cursor: pointer; color: #555; background: none;
            border: none; width: auto; padding: 0; margin: 0;
        }
        .cosmo-close:hover { color: #aaa; }

        
        .delete-account-btn {
            width: 100%; padding: 13px; border-radius: 14px; border: none;
            background: #e53935; color: #fff; font-size: 15px; font-weight: 700;
            cursor: pointer; margin-top: 20px; transition: 0.2s;
        }
        .delete-account-btn:hover { background: #c62828; }
        #deleteConfirmArea {
            margin-top: 14px; display: none;
        }
        #deleteConfirmArea p {
            font-size: 13px; color: #aaa; margin: 0 0 8px;
        }
        #deleteConfirmInput {
            width: 100%; padding: 12px 14px; border-radius: 12px;
            border: 1px solid #e53935; background: #1a0000; color: #fff;
            font-size: 14px; outline: none; margin: 0;
        }
        #deleteConfirmInput:focus { border-color: #ff5252; }
        #deleteConfirmSubmit {
            width: 100%; margin-top: 10px; padding: 12px;
            border-radius: 12px; border: none; background: #e53935;
            color: #fff; font-weight: 700; font-size: 14px; cursor: pointer; transition: 0.2s;
        }
        #deleteConfirmSubmit:hover { background: #b71c1c; }

        @keyframes errSlideDown {
            from { opacity: 0; transform: translateY(-14px); max-height: 0; }
            to   { opacity: 1; transform: translateY(0);     max-height: 80px; }
        }
        @keyframes errSlideUp {
            from { opacity: 1; transform: translateY(0);     max-height: 80px; }
            to   { opacity: 0; transform: translateY(-14px); max-height: 0; }
        }
        #deleteAccountError {
            overflow: hidden;
            animation: errSlideDown 0.28s cubic-bezier(0.34,1.4,0.64,1) forwards;
        }
        #deleteAccountError.hiding {
            animation: errSlideUp 0.22s ease-in forwards;
        }

        
        .sidebar-tabs {
            display: flex;
            border-bottom: 1px solid var(--border);
            background: var(--dark);
        }
        .sidebar-tab {
            flex: 1;
            padding: 10px;
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            color: var(--text-muted);
            border-bottom: 3px solid transparent;
            transition: 0.2s;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .sidebar-tab.active {
            color: var(--yello);
            border-bottom-color: var(--yello);
        }
        .channel-item {
            padding: 13px 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            border-bottom: 1px solid var(--border);
            transition: 0.2s;
            position: relative;
        }
        .channel-item:hover { background: var(--gray); }
        .channel-avatar {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--gray);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .channel-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .channel-info { flex: 1; overflow: hidden; }
        .channel-name { font-weight: 700; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .channel-meta { font-size: 12px; color: var(--text-muted); display: flex; align-items: center; gap: 6px; margin-top: 2px; }
        .channel-type-badge {
            font-size: 10px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-channel { background: rgba(255,255,0,0.15); color: var(--yello); }
        .badge-group { background: rgba(80,200,120,0.15); color: #50c878; }

        
        .channel-view {
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        .channel-header-info {
            padding: 15px 20px;
            background: var(--header-bg);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .channel-header-av {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: var(--gray);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }
        .channel-header-title { font-weight: 800; font-size: 16px; }
        .channel-header-sub { font-size: 12px; color: var(--yello); margin-top: 2px; }
        .channel-msgs { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
        .channel-msg {
            max-width: 75%;
            padding: 10px 15px;
            border-radius: 18px;
            font-size: 14px;
            line-height: 1.45;
            word-break: break-word;
            position: relative;
        }
        .channel-msg.own { align-self: flex-end; background: var(--msg-sent-bg); color: var(--msg-sent-color); border-bottom-right-radius: 4px; }
        .channel-msg.other { align-self: flex-start; background: var(--msg-recv-bg); color: var(--text); border-bottom-left-radius: 4px; }
        .channel-msg.system-msg {
            align-self: center;
            background: rgba(255,255,255,0.06);
            color: var(--text-muted);
            font-size: 12px;
            padding: 6px 14px;
            border-radius: 20px;
            max-width: 90%;
            text-align: center;
        }
        .channel-msg-sender { font-size: 11px; font-weight: 700; color: var(--yello); margin-bottom: 3px; }
        .channel-msg-time { font-size: 10px; opacity: 0.55; text-align: right; margin-top: 4px; }
        .channel-input-bar {
            padding: 10px 14px;
            background: var(--header-bg);
            border-top: 1px solid var(--border);
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .channel-input-bar input {
            flex: 1;
            margin: 0;
            padding: 11px 15px;
            font-size: 14px;
        }
        .channel-join-bar {
            padding: 14px 20px;
            background: var(--header-bg);
            border-top: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .channel-join-bar .join-info {
            font-size: 13px;
            color: var(--text-muted);
        }
        .join-btn {
            padding: 10px 20px;
            border-radius: 20px;
            background: var(--yello);
            color: #000;
            border: none;
            font-weight: 800;
            font-size: 14px;
            cursor: pointer;
            white-space: nowrap;
            margin: 0;
            width: auto;
            flex-shrink: 0;
            transition: 0.2s;
        }
        .join-btn:hover { filter: brightness(1.1); }
        .subscriber-count {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
            color: var(--text-muted);
        }
        .subscriber-count strong { color: var(--text); font-size: 15px; }

        
        #createChannelModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.85);
            z-index: 2000; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(4px);
        }
        .create-channel-card {
            background: var(--modal-bg);
            border-radius: 24px;
            padding: 28px;
            width: 90%;
            max-width: 400px;
            border: 1px solid var(--border);
        }
        .create-type-toggle {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
        }
        .create-type-btn {
            flex: 1;
            padding: 10px;
            border-radius: 12px;
            border: 2px solid var(--border);
            background: var(--gray);
            color: var(--text);
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            transition: 0.2s;
            width: auto;
            margin: 0;
        }
        .create-type-btn.active { border-color: var(--yello); background: rgba(255,255,0,0.1); color: var(--yello); }

        
        #channelSettingsModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.85);
            z-index: 2000; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(4px);
        }
        .invite-link-box {
            background: var(--gray);
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 13px;
            color: var(--yello);
            word-break: break-all;
            cursor: pointer;
            border: 1px solid var(--border);
            margin: 8px 0 4px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .invite-link-box:hover { border-color: var(--yello); }

        
        .ch-back-btn {
            width: 36px; height: 36px; padding: 0; border-radius: 50%;
            background: var(--gray); color: var(--text); border: none;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; margin: 0; transition: background 0.2s;
        }
        .ch-back-btn:hover { background: var(--border); }
        .ch-edit-btn {
            width: 26px; height: 26px; padding: 0; border-radius: 8px;
            background: rgba(255,255,255,0.08); color: var(--text-muted); border: none;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
            flex-shrink: 0; margin: 0; transition: background 0.2s, color 0.2s;
        }
        .ch-edit-btn:hover { background: rgba(255,255,0,0.15); color: var(--yello); }
        .ch-send-btn {
            width: 44px; height: 44px; padding: 0; border-radius: 50%;
            background: var(--yello); color: #000; border: none;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; margin: 0; transition: filter 0.2s;
        }
        .ch-send-btn:hover { filter: brightness(1.1); }

        
        #newSessionAlert {
            position: fixed;
            top: 16px;
            left: 50%;
            transform: translateX(-50%) translateY(-140%);
            z-index: 9999;
            background: #1a0000;
            border: 1.5px solid #e53935;
            border-radius: 16px;
            padding: 13px 18px 13px 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 6px 32px rgba(229,57,53,0.35);
            max-width: 360px;
            width: calc(100vw - 32px);
            cursor: pointer;
            transition: transform 0.45s cubic-bezier(0.34,1.56,0.64,1), opacity 0.3s;
            opacity: 0;
            pointer-events: none;
        }
        #newSessionAlert.show {
            transform: translateX(-50%) translateY(0);
            opacity: 1;
            pointer-events: auto;
        }
        #newSessionAlert .nsa-icon { flex-shrink: 0; line-height: 1; display: flex; }
        #newSessionAlert .nsa-text { flex: 1; min-width: 0; }
        #newSessionAlert .nsa-title { font-size: 13px; font-weight: 800; color: #ff5252; margin-bottom: 3px; }
        #newSessionAlert .nsa-sub { font-size: 12px; color: #aaa; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        #newSessionAlert .nsa-close {
            width: 22px; height: 22px; border-radius: 50%;
            background: #333; border: none; cursor: pointer;
            color: #aaa; font-size: 11px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; margin: 0; padding: 0;
        }

        
        #diamondGiftModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.88);
            z-index: 3000; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(6px);
        }
        .diamond-gift-panel {
            background: #111; border-radius: 22px; padding: 28px 24px 24px;
            width: 320px; max-width: 95vw;
            border: 1px solid rgba(91,200,245,0.25);
            box-shadow: 0 0 40px rgba(91,200,245,0.15);
            text-align: center;
        }
        .dg-gem-anim {
            width: 90px; height: 90px; margin: 0 auto 16px;
            animation: dg-float 3s ease-in-out infinite;
            filter: drop-shadow(0 0 18px rgba(91,200,245,0.7));
        }
        @keyframes dg-float {
            0%,100%{transform:translateY(0) scale(1);}
            50%{transform:translateY(-8px) scale(1.04);}
        }
        .dg-title { font-size: 17px; font-weight: 900; color: #7de4ff; margin-bottom: 4px; }
        .dg-subtitle { font-size: 12px; color: #888; margin-bottom: 18px; }
        .dg-presets { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; margin-bottom: 14px; }
        .dg-preset {
            padding: 8px 14px; border-radius: 20px; cursor: pointer; font-weight: 800;
            font-size: 13px; border: 1.5px solid rgba(91,200,245,0.3);
            background: rgba(91,200,245,0.08); color: #7de4ff;
            transition: all 0.15s;
        }
        .dg-preset:hover,.dg-preset.active { background: rgba(91,200,245,0.22); border-color: #7de4ff; }
        .dg-custom-row { display: flex; gap: 8px; align-items: center; margin-bottom: 18px; }
        .dg-custom-row input {
            flex: 1; padding: 10px 14px; border-radius: 14px;
            background: #1a1a1a; border: 1.5px solid #333; color: #fff;
            font-size: 14px; font-weight: 700; text-align: center;
            outline: none; transition: border 0.15s;
        }
        .dg-custom-row input:focus { border-color: #7de4ff; }
        .dg-send-btn {
            width: 100%; padding: 13px; border-radius: 16px;
            background: linear-gradient(135deg, #00b4d8, #0077b6);
            color: #fff; font-weight: 900; font-size: 15px; border: none;
            cursor: pointer; letter-spacing: 0.3px;
            box-shadow: 0 4px 18px rgba(0,180,216,0.35);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .dg-send-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 22px rgba(0,180,216,0.5); }
        .dg-send-btn:active { transform: scale(0.97); }
        .dg-close { position: absolute; top: 14px; right: 18px; cursor: pointer; font-size: 20px; color: #555; }
        .diamond-gift-panel { position: relative; }
        .dg-balance-note { font-size: 11px; color: #555; margin-top: 10px; }

        
        .diamond-gift-msg {
            display: flex; flex-direction: column; align-items: center;
            background: linear-gradient(145deg, #0d1b2a, #0a2540);
            border: 1.5px solid rgba(91,200,245,0.35);
            border-radius: 18px; padding: 18px 24px 14px;
            text-align: center; min-width: 200px; max-width: 260px;
            box-shadow: 0 4px 24px rgba(0,120,200,0.2);
        }
        .dg-msg-gem { margin-bottom: 10px; filter: drop-shadow(0 0 12px rgba(91,200,245,0.6)); }
        .dg-msg-amount { font-size: 22px; font-weight: 900; color: #7de4ff; letter-spacing: -0.5px; }
        .dg-msg-label { font-size: 12px; color: #5bc8f5; margin: 2px 0 6px; }
        .dg-msg-desc { font-size: 11px; color: #666; line-height: 1.5; }

        
        #wallpaperModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.88);
            z-index: 3000; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(6px);
        }
        .wp-panel {
            background: #111; border-radius: 22px; padding: 24px;
            width: 320px; max-width: 95vw; position: relative;
            border: 1px solid #2a2a2a;
        }
        .wp-title { font-size: 16px; font-weight: 800; color: var(--yello); margin-bottom: 14px; }
        .wp-preview {
            width: 100%; height: 160px; border-radius: 14px;
            object-fit: cover; background: #1a1a1a;
            display: none; margin-bottom: 12px; border: 1px solid #333;
        }
        .wp-btn { width: 100%; padding: 12px; border-radius: 14px; margin-bottom: 8px; cursor: pointer;
                  background: var(--gray); border: 1px solid #333; color: var(--text);
                  font-size: 14px; font-weight: 700; transition: background 0.15s; }
        .wp-btn:hover { background: #333; }
        .wp-btn-send { background: linear-gradient(135deg, #e0a800, #c77800); color: #000; border: none; }
        .wp-btn-send:hover { background: linear-gradient(135deg, #ffc107, #e09000); }
        .wp-btn-clear { background: #1a1a1a; color: #e53935; border-color: #3a1a1a; }

        
        .wallpaper-share-msg {
            border-radius: 18px; overflow: hidden; max-width: 240px;
            border: 1.5px solid rgba(255,193,7,0.4);
            box-shadow: 0 4px 18px rgba(0,0,0,0.4);
        }
        .wallpaper-share-img { width: 100%; height: 140px; object-fit: cover; display: block; }
        .wallpaper-share-info { padding: 10px 14px; background: #1a1400; }
        .wallpaper-share-title { font-size: 13px; font-weight: 800; color: var(--yello); }
        .wallpaper-share-sub { font-size: 11px; color: #888; margin-top: 2px; }
        .wallpaper-share-accept { 
            width: 100%; margin-top: 8px; padding: 8px; border-radius: 10px;
            background: var(--yello); color: #000; border: none;
            font-size: 12px; font-weight: 800; cursor: pointer; transition: opacity 0.15s;
        }
        .wallpaper-share-accept:hover { opacity: 0.85; }

        
        #giftShopModal {
            position: fixed; inset: 0; background: rgba(0,0,0,0.92);
            z-index: 3100; display: none; align-items: center; justify-content: center;
            backdrop-filter: blur(8px);
            padding: 16px;
        }
        .gift-shop-panel {
            background: #111; border-radius: 22px;
            padding: 22px 20px 28px; width: 100%; max-width: 480px;
            border: 1.5px solid rgba(255,215,0,0.18);
            box-shadow: 0 8px 50px rgba(0,0,0,0.8);
            max-height: 88vh; overflow-y: auto;
            position: relative;
        }
        .gift-shop-title {
            text-align: center; font-size: 17px; font-weight: 900;
            color: #ffd700; margin-bottom: 6px; letter-spacing: 0.3px;
        }
        .gift-shop-sub { text-align: center; font-size: 12px; color: #666; margin-bottom: 18px; }
        .gift-tabs {
            display: flex; gap: 8px; justify-content: center; margin-bottom: 18px;
        }
        .gift-tab {
            padding: 6px 18px; border-radius: 20px; font-size: 13px; font-weight: 700;
            cursor: pointer; border: 1.5px solid #333; color: #888; background: #1a1a1a;
            transition: all 0.15s;
        }
        .gift-tab.active { background: rgba(255,215,0,0.12); border-color: #ffd700; color: #ffd700; }
        .gift-tab.active.diamonds-tab { background: rgba(91,200,245,0.12); border-color: #5bc8f5; color: #5bc8f5; }
        .gift-grid {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px;
        }
        .gift-card {
            background: #1a1a1a; border-radius: 16px; padding: 14px 8px 10px;
            text-align: center; cursor: pointer; border: 2px solid #2a2a2a;
            transition: all 0.18s; position: relative;
        }
        .gift-card:hover { border-color: #ffd700; background: rgba(255,215,0,0.07); transform: translateY(-2px); }
        .gift-card.selected { border-color: #ffd700; background: rgba(255,215,0,0.12); box-shadow: 0 0 18px rgba(255,215,0,0.25); }
        .gift-card.nft-card { border-color: rgba(160,80,255,0.4); background: #130d1f; }
        .gift-card.nft-card:hover { border-color: #a050ff; background: rgba(160,80,255,0.1); }
        .gift-card.nft-card.selected { border-color: #a050ff; box-shadow: 0 0 22px rgba(160,80,255,0.35); }
        .gift-card.nft-locked { cursor: not-allowed; opacity: 0.75; position: relative; overflow: hidden; }
        .gift-card.nft-locked:hover { border-color: rgba(160,80,255,0.4); background: #130d1f; }
        .nft-lock-overlay {
            position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(10,5,20,0.82); display: flex; flex-direction: column;
            align-items: center; justify-content: center; z-index: 2; border-radius: 8px;
            gap: 2px;
        }
        .nft-lock-icon { font-size: 22px; }
        .nft-lock-timer { font-size: 11px; font-weight: 700; color: #c080ff; letter-spacing: 0.5px; }
        .nft-lock-label { font-size: 10px; color: #9060cc; }
        .gift-card-icon { width: 64px; height: 64px; margin: 0 auto 8px; display: block; }
        .gift-card-name { font-size: 12px; font-weight: 700; color: #ddd; margin-bottom: 4px; }
        .gift-card-cost { font-size: 11px; color: #5bc8f5; font-weight: 800; }
        .gift-card.nft-card .gift-card-cost { color: #b87fff; }
        .nft-badge {
            position: absolute; top: 6px; right: 6px; background: linear-gradient(135deg,#7b2fff,#ff2fa0);
            color: #fff; font-size: 8px; font-weight: 900; padding: 2px 5px; border-radius: 6px; letter-spacing: 0.5px;
        }
        .gift-send-row { display: flex; gap: 10px; align-items: center; margin-top: 4px; }
        .gift-send-btn {
            flex: 1; padding: 13px; border-radius: 16px;
            background: linear-gradient(135deg, #ffd700, #ff8c00);
            color: #000; font-weight: 900; font-size: 15px; border: none;
            cursor: pointer; letter-spacing: 0.3px;
            box-shadow: 0 4px 18px rgba(255,180,0,0.35);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .gift-send-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 22px rgba(255,180,0,0.5); }
        .gift-send-btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }
        .gift-balance { font-size: 12px; color: #555; text-align: center; margin-top: 10px; }

        
        .gift-msg-bubble {
            display: flex; flex-direction: column; align-items: center;
            border-radius: 20px; padding: 16px 20px 12px;
            text-align: center; min-width: 180px; max-width: 240px;
            position: relative; overflow: hidden;
        }
        .gift-msg-bubble.regular {
            background: linear-gradient(145deg, #1a1200, #2a1f00);
            border: 1.5px solid rgba(255,215,0,0.3);
            box-shadow: 0 4px 20px rgba(255,160,0,0.15);
        }
        .gift-msg-bubble.nft {
            background: linear-gradient(145deg, #0d0818, #180d2a);
            border: 1.5px solid rgba(160,80,255,0.4);
            box-shadow: 0 4px 24px rgba(160,80,255,0.2);
        }
        .gift-msg-icon { width: 80px; height: 80px; margin: 0 auto 8px; display: block; }
        .gift-msg-name { font-size: 14px; font-weight: 900; color: #ffd700; margin-bottom: 2px; }
        .gift-msg-bubble.nft .gift-msg-name { color: #c080ff; }
        .gift-msg-cost { font-size: 11px; color: #888; margin-bottom: 6px; }
        .gift-msg-desc { font-size: 11px; color: #555; line-height: 1.5; }
        .gift-msg-nft-badge {
            display: inline-block; background: linear-gradient(135deg,#7b2fff,#ff2fa0);
            color: #fff; font-size: 9px; font-weight: 900; padding: 2px 7px;
            border-radius: 8px; margin-bottom: 6px; letter-spacing: 0.8px;
        }

        
        #msgBox.has-wallpaper { background-size: cover; background-position: center; background-repeat: no-repeat; position: relative; }
        #msgBox.has-wallpaper::before {
            content: '';
            position: absolute;
            inset: 0;
            background: var(--wp-dim, transparent);
            pointer-events: none;
            z-index: 0;
        }
        #msgBox.has-wallpaper > * { position: relative; z-index: 1; }

        
        .chat-header-actions { display: flex; gap: 10px; align-items: center; }
        .chat-hdr-icon {
            width: 38px; height: 38px; border-radius: 50%; border: none;
            background: transparent; padding: 0;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            transition: transform 0.18s, filter 0.18s; flex-shrink: 0;
            position: relative;
        }
        .chat-hdr-icon:hover { transform: scale(1.18); }
        .chat-hdr-icon:active { transform: scale(0.93); }
        .chat-hdr-icon .icon-tooltip {
            position: absolute; bottom: -26px; left: 50%; transform: translateX(-50%);
            background: #222; color: #ccc; font-size: 10px; white-space: nowrap;
            padding: 3px 7px; border-radius: 6px; pointer-events: none;
            opacity: 0; transition: opacity 0.15s; z-index: 10;
        }
        .chat-hdr-icon:hover .icon-tooltip { opacity: 1; }
    </style>
</head>
<body>

<div id="appRoot">
    <div class="loading">Загрузка...</div>
</div>

<script>
    
    const Storage = {
        set(key, value) { localStorage.setItem(key, JSON.stringify(value)); },
        get(key) {
            const val = localStorage.getItem(key);
            try { return val ? JSON.parse(val) : null; } catch(e) { return val; }
        },
        remove(key) { localStorage.removeItem(key); },
        setUser(user) { this.set('yello_user', user); },
        getUser() { return this.get('yello_user'); },
        clearUser() { this.remove('yello_user'); },
        isLoggedIn() { return !!this.getUser(); }
    };

    
    const Themes = {
        apply(theme) {
            document.documentElement.setAttribute('data-theme', theme || 'dark');
            Storage.set('yello_theme', theme || 'dark');
        },
        load() {
            const saved = Storage.get('yello_theme') || 'dark';
            this.apply(saved);
            return saved;
        }
    };
    Themes.load();

    
    const FontSizes = {
        options: { small: '13px', medium: '15px', large: '17px' },
        apply(size) {
            document.documentElement.style.setProperty('--chat-font-size', this.options[size] || '15px');
            Storage.set('yello_fontsize', size);
        },
        load() {
            const saved = Storage.get('yello_fontsize') || 'medium';
            this.apply(saved);
            return saved;
        }
    };
    FontSizes.load();
    
    
    const BOT_AVATAR = <?php echo json_encode(file_exists($upload_dir . 'aibot_avatar.jpg') ? 'aibot_avatar.jpg' : null); ?>;
    const FAVORITES_AVATAR = <?php echo json_encode(file_exists($upload_dir . 'favorites_avatar.jpg') ? 'favorites_avatar.jpg' : null); ?>;
    let MY_ID = null, MY_ALIAS = null, MY_NAME = null, MY_AV = null, MY_BIO = null, MY_DIAMONDS = 0;
    let currentTarget = null, currentTargetUser = null;
    let isAiBotChat = false; 
    let selectedMsgId = null, selectedMsgSenderId = null;
    let emojiPurpose = 'message';
    let activeVideos = new Map();
    
    let currentCall = null, currentCallOtherUser = null;
    let callTimer = null, callStartTime = null, callStatusInterval = null;
    let peerConnection = null, localStream = null, isMuted = false, volumeInterval = null;
    let isCamOff = false, isVideoCall = false;
    let serviceWorkerRegistration = null;
    
    let makingOffer = false, ignoreOffer = false, isPolite = false, pendingCandidates = [];
    
    const configuration = {
        iceServers: [
            { urls: 'stun:stun.l.google.com:19302' },
            { urls: 'stun:stun1.l.google.com:19302' },
        ]
    };
    
    
    function makeFace(eyes, mouth, extras = '', bg = '#FFD93D', label = '') {
        return `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <circle cx="20" cy="20" r="18" fill="${bg}" stroke="#c8a000" stroke-width="1.2"/>
            ${extras}${eyes}${mouth}
        </svg>`;
    }
    const YELLO_EMOJIS = [
        
        { char: '😊', label: 'Улыбка', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M13 24 Q20 30 27 24" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`) },
        { char: '😂', label: 'Смех', svg: makeFace(
            `<path d="M12 15 Q14 12 16 15" stroke="#333" stroke-width="1.5" fill="none"/><path d="M24 15 Q26 12 28 15" stroke="#333" stroke-width="1.5" fill="none"/>`,
            `<path d="M11 24 Q20 34 29 24" stroke="#333" stroke-width="2.2" fill="none" stroke-linecap="round"/>`,
            `<ellipse cx="8" cy="22" rx="4" ry="5" fill="#FF9999" opacity="0.5"/><ellipse cx="32" cy="22" rx="4" ry="5" fill="#FF9999" opacity="0.5"/>`) },
        { char: '😍', label: 'Влюблён', svg: makeFace(
            `<path d="M12 15 C12 12 16 12 16 15 C16 18 12 20 12 20 C12 20 8 18 8 15 C8 12 12 12 12 15Z" fill="#FF4444" transform="translate(2,-1) scale(0.95)"/>
             <path d="M12 15 C12 12 16 12 16 15 C16 18 12 20 12 20 C12 20 8 18 8 15 C8 12 12 12 12 15Z" fill="#FF4444" transform="translate(14,-1) scale(0.95)"/>`,
            `<path d="M13 27 Q20 33 27 27" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`) },
        { char: '😢', label: 'Плачу', svg: makeFace(
            `<path d="M13 18 Q14 15 15 18" stroke="#333" stroke-width="1.8" fill="none"/><path d="M25 18 Q26 15 27 18" stroke="#333" stroke-width="1.8" fill="none"/>`,
            `<path d="M14 27 Q20 23 26 27" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<ellipse cx="15" cy="28" rx="1.5" ry="4" fill="#6af" opacity="0.8"/><ellipse cx="25" cy="28" rx="1.5" ry="4" fill="#6af" opacity="0.8"/>`) },
        { char: '😠', label: 'Злой', svg: makeFace(
            `<circle cx="14" cy="18" r="2.2" fill="#333"/><circle cx="26" cy="18" r="2.2" fill="#333"/>`,
            `<path d="M13 26 Q20 22 27 26" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M10 12 L17 16" stroke="#333" stroke-width="2" stroke-linecap="round"/><path d="M30 12 L23 16" stroke="#333" stroke-width="2" stroke-linecap="round"/>`,
            '#FF7043') },
        
        { char: '😎', label: 'Круто', svg: makeFace(
            `<rect x="9" y="14" width="9" height="6" rx="3" fill="#222"/><rect x="22" y="14" width="9" height="6" rx="3" fill="#222"/><line x1="18" y1="17" x2="22" y2="17" stroke="#222" stroke-width="1.5"/>`,
            `<path d="M14 26 Q20 30 26 26" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`) },
        { char: '🥰', label: 'Обожаю', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M13 24 Q20 30 27 24" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M18 8 C18 5 22 5 22 8 C22 11 18 13 18 13 C18 13 14 11 14 8 C14 5 18 5 18 8Z" fill="#FF6B6B"/>
             <path d="M26 6 C26 4 29 4 29 6 C29 8 26 9.5 26 9.5 C26 9.5 23 8 23 6 C23 4 26 4 26 6Z" fill="#FF6B6B"/>`) },
        { char: '🤔', label: 'Думаю', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M14 25 Q20 28 24 24" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M26 30 Q28 28 30 30" stroke="#AAA" stroke-width="2" fill="none" stroke-linecap="round"/><circle cx="31" cy="30" r="1.5" fill="#AAA"/>`) },
        { char: '😴', label: 'Сплю', svg: makeFace(
            `<path d="M11 17 Q14 15 17 17" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/><path d="M23 17 Q26 15 29 17" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M15 25 Q20 28 25 25" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<text x="29" y="12" font-size="7" fill="#6af">Z</text><text x="32" y="8" font-size="5" fill="#6af">z</text>`) },
        { char: '🤯', label: 'Взрыв', svg: makeFace(
            `<circle cx="14" cy="19" r="2.2" fill="#333"/><circle cx="26" cy="19" r="2.2" fill="#333"/>`,
            `<path d="M14 27 Q20 24 26 27" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M10 10 L13 6 M20 8 L20 4 M30 10 L27 6 M8 16 L4 14 M32 16 L36 14" stroke="#FF4444" stroke-width="2" stroke-linecap="round"/>`) },
        
        { char: '👍', label: 'Лайк', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M10 38 L10 20 L17 20 L20 8 Q21 4 24 6 Q27 8 24 16 L32 16 Q36 16 36 20 Q36 23 33 24 Q35 24 35 27 Q35 30 32 31 Q33 31 33 34 Q33 37 28 37 L14 37 Q10 37 10 34Z" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/>
            <rect x="4" y="19" width="8" height="19" rx="2" fill="#c8a000"/>
        </svg>` },
        { char: '👎', label: 'Дизлайк', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M10 2 L10 20 L17 20 L20 32 Q21 36 24 34 Q27 32 24 24 L32 24 Q36 24 36 20 Q36 17 33 16 Q35 16 35 13 Q35 10 32 9 Q33 9 33 6 Q33 3 28 3 L14 3 Q10 3 10 6Z" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/>
            <rect x="4" y="2" width="8" height="19" rx="2" fill="#c8a000"/>
        </svg>` },
        { char: '❤️', label: 'Сердце', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M20 35 C20 35 4 24 4 13 C4 7 9 3 14 4 C17 4 19 6 20 8 C21 6 23 4 26 4 C31 3 36 7 36 13 C36 24 20 35 20 35Z" fill="#FF4757" stroke="#c0002a" stroke-width="1.2"/>
            <path d="M12 12 Q14 9 17 11" stroke="#FF8FA3" stroke-width="1.5" fill="none" stroke-linecap="round"/>
        </svg>` },
        { char: '🔥', label: 'Огонь', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M20 38 C10 38 5 30 8 22 C10 16 14 14 13 8 C16 12 15 16 17 18 C17 12 21 6 20 2 C26 8 28 14 25 20 C27 18 28 14 30 16 C33 22 34 30 28 35 C26 37 23 38 20 38Z" fill="#FF6B35"/>
            <path d="M20 36 C14 36 11 30 13 25 C15 21 17 20 18 24 C18 20 21 16 22 20 C24 24 22 30 20 36Z" fill="#FFD93D"/>
        </svg>` },
        { char: '😮', label: 'Удивлён', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<ellipse cx="20" cy="27" rx="4" ry="5" fill="#333"/>`) },
        
        { char: '🥺', label: 'Прошу', svg: makeFace(
            `<circle cx="14" cy="17" r="2.8" fill="#333"/><circle cx="26" cy="17" r="2.8" fill="#333"/><circle cx="15" cy="16" r="1" fill="white"/><circle cx="27" cy="16" r="1" fill="white"/>`,
            `<path d="M14 26 Q20 23 26 26" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<ellipse cx="10" cy="22" rx="4" ry="3" fill="#FF9999" opacity="0.6"/><ellipse cx="30" cy="22" rx="4" ry="3" fill="#FF9999" opacity="0.6"/>`) },
        { char: '😏', label: 'Ухмылка', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M15 25 Q22 29 27 24" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`) },
        { char: '🤗', label: 'Обнимаю', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M13 24 Q20 30 27 24" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`,
            `<path d="M4 26 Q8 20 12 24" stroke="#FFD93D" stroke-width="4" fill="none" stroke-linecap="round"/>
             <path d="M36 26 Q32 20 28 24" stroke="#FFD93D" stroke-width="4" fill="none" stroke-linecap="round"/>`) },
        { char: '🙄', label: 'Закатил', svg: makeFace(
            `<circle cx="14" cy="15" r="4" fill="white"/><circle cx="26" cy="15" r="4" fill="white"/><circle cx="13" cy="13" r="2" fill="#333"/><circle cx="25" cy="13" r="2" fill="#333"/>`,
            `<path d="M14 27 Q20 24 26 27" stroke="#333" stroke-width="2" fill="none" stroke-linecap="round"/>`) },
        { char: '😬', label: 'Гримаса', svg: makeFace(
            `<circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/>`,
            `<path d="M12 25 L28 25" stroke="#333" stroke-width="2" stroke-linecap="round"/>
             <path d="M13 25 L13 28 M16 25 L16 29 M20 25 L20 29 M24 25 L24 29 M27 25 L27 28" stroke="white" stroke-width="1.5" stroke-linecap="round"/>
             <path d="M12 25 L28 25" stroke="#333" stroke-width="1"/>`) },
        
        { char: '💀', label: 'Череп', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <ellipse cx="20" cy="17" rx="13" ry="13" fill="#f0f0f0" stroke="#999" stroke-width="1.2"/>
            <rect x="13" y="28" width="14" height="8" rx="2" fill="#f0f0f0" stroke="#999" stroke-width="1"/>
            <line x1="17" y1="29" x2="17" y2="36" stroke="#999" stroke-width="1.2"/>
            <line x1="20" y1="29" x2="20" y2="36" stroke="#999" stroke-width="1.2"/>
            <line x1="23" y1="29" x2="23" y2="36" stroke="#999" stroke-width="1.2"/>
            <ellipse cx="14" cy="17" rx="4" ry="4.5" fill="#555"/>
            <ellipse cx="26" cy="17" rx="4" ry="4.5" fill="#555"/>
            <path d="M18 24 Q20 26 22 24" stroke="#999" stroke-width="1.2" fill="none"/>
        </svg>` },
        { char: '💩', label: 'Какашка', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M20 4 Q22 4 22 8 Q26 7 27 12 Q32 11 32 18 Q36 18 36 24 Q36 34 20 34 Q4 34 4 24 Q4 18 8 18 Q8 11 13 12 Q14 7 18 8 Q18 4 20 4Z" fill="#8B4513"/>
            <path d="M20 4 Q22 6 21 9 Q24 8 25 12 Q29 12 30 17 Q33 18 33 23" stroke="#6B3410" stroke-width="1" fill="none"/>
            <circle cx="15" cy="23" r="2.5" fill="white"/><circle cx="15" cy="23" r="1.2" fill="#333"/>
            <circle cx="25" cy="23" r="2.5" fill="white"/><circle cx="25" cy="23" r="1.2" fill="#333"/>
            <path d="M15 29 Q20 32 25 29" stroke="#6B3410" stroke-width="1.5" fill="none" stroke-linecap="round"/>
        </svg>` },
        { char: '🎉', label: 'Ура!', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M6 34 L18 10 L22 14 Z" fill="#FF6B35" stroke="#c0400a" stroke-width="1"/>
            <circle cx="18" cy="10" r="3" fill="#FFD93D"/>
            <circle cx="28" cy="8" r="2" fill="#FF4757"/><circle cx="32" cy="14" r="1.5" fill="#FFD93D"/>
            <circle cx="10" cy="12" r="1.5" fill="#7BED9F"/><circle cx="34" cy="24" r="2" fill="#70a1ff"/>
            <path d="M24 18 L28 12" stroke="#FF4757" stroke-width="2" stroke-linecap="round"/>
            <path d="M30 20 L36 18" stroke="#FFD93D" stroke-width="2" stroke-linecap="round"/>
            <path d="M26 28 L32 30" stroke="#7BED9F" stroke-width="2" stroke-linecap="round"/>
        </svg>` },
        { char: '⭐', label: 'Звезда', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path d="M20 4 L23.5 14.5 L35 14.5 L25.8 21 L29.2 31.5 L20 25 L10.8 31.5 L14.2 21 L5 14.5 L16.5 14.5 Z" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/>
        </svg>` },
        { char: '💯', label: '100', svg: `<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <rect x="3" y="8" width="34" height="26" rx="6" fill="#FF4757"/>
            <text x="5" y="26" font-size="13" font-weight="bold" fill="white" font-family="Arial">100</text>
            <text x="26" y="22" font-size="9" fill="#FFD93D">%</text>
        </svg>` },
    ];
    
    
    async function api(act, params = '', body = null, isFormData = false) {
        try {
            const headers = {};
            if (!isFormData) headers['Content-Type'] = 'application/json';
            if (MY_ID) headers['X-User-Id'] = MY_ID;
            const st = Storage.get('yello_session_token');
            if (st) headers['X-Session-Token'] = st;
            let options = { method: 'GET', headers };
            if (body) { options.method = 'POST'; options.body = isFormData ? body : JSON.stringify(body); }
            const res = await fetch(`?action=${act}${params}`, options);
            return await res.json();
        } catch (e) { console.error('API Error:', e); return []; }
    }
    
    
    async function sendSignal(callId, toId, type, data) {
        return await api('send_signal', '', { call_id: callId, to_id: toId, type, data });
    }
    async function getSignals(callId, fromId) {
        return await api('get_signals', `&call_id=${callId}&from_id=${fromId}`);
    }
    async function pollSignals(callId, fromId) {
        if (!currentCall) return;
        const signals = await getSignals(callId, fromId);
        for (const signal of signals) {
            if (signal.type === 'offer') await handleOffer(JSON.parse(signal.data));
            else if (signal.type === 'answer') await handleAnswer(JSON.parse(signal.data));
            else if (signal.type === 'ice-candidate') await handleIceCandidate(JSON.parse(signal.data));
        }
        if (currentCall && currentCall === callId && peerConnection) setTimeout(() => pollSignals(callId, fromId), 1000);
    }
    async function requestMicrophone(withVideo = false) {
        try {
            const constraints = { audio: true };
            if (withVideo) {
                try {
                    const vs = await navigator.mediaDevices.getUserMedia({ audio: true, video: true });
                    if (localStream) localStream.getTracks().forEach(t => t.stop());
                    localStream = vs;
                    isVideoCall = true;
                    const lv = document.getElementById('localVideo');
                    if (lv) { lv.srcObject = vs; lv.style.display = 'block'; }
                    attachVolumeAnalyser(vs);
                    return true;
                } catch(ve) {
                    
                    isVideoCall = false;
                    const as = await navigator.mediaDevices.getUserMedia({ audio: true });
                    if (localStream) localStream.getTracks().forEach(t => t.stop());
                    localStream = as;
                    attachVolumeAnalyser(as);
                    return true;
                }
            }
            const stream = await navigator.mediaDevices.getUserMedia(constraints);
            if (localStream) localStream.getTracks().forEach(t => t.stop());
            localStream = stream;
            isVideoCall = false;
            attachVolumeAnalyser(stream);
            return true;
        } catch (err) { alert('Не удалось получить доступ к микрофону'); return false; }
    }
    function attachVolumeAnalyser(stream) {
        const vi = document.getElementById('volumeIndicator');
        if (vi) vi.style.display = 'flex';
        try {
            const ctx = new AudioContext();
            const src = ctx.createMediaStreamSource(stream);
            const analyser = ctx.createAnalyser();
            analyser.fftSize = 256;
            src.connect(analyser);
            const data = new Uint8Array(analyser.frequencyBinCount);
            if (volumeInterval) clearInterval(volumeInterval);
            volumeInterval = setInterval(() => {
                analyser.getByteFrequencyData(data);
                let avg = 0;
                data.forEach(v => avg += v);
                avg /= data.length;
                const vf = document.getElementById('volumeFill');
                if (vf) vf.style.width = ((avg / 255) * 100) + '%';
            }, 50);
        } catch(e) {}
    }
    async function createPeerConnection(isCaller, targetId) {
        if (peerConnection) { peerConnection.close(); peerConnection = null; }
        peerConnection = new RTCPeerConnection(configuration);
        
        
        
        
        
        makingOffer = false;
        ignoreOffer = false;
        pendingCandidates = [];
        isPolite = Number(MY_ID) > Number(targetId);
        if (localStream) localStream.getTracks().forEach(t => peerConnection.addTrack(t, localStream));
        peerConnection.onicecandidate = async (e) => {
            if (e.candidate && currentCall) await sendSignal(currentCall, targetId, 'ice-candidate', JSON.stringify(e.candidate));
        };
        peerConnection.ontrack = (e) => {
            const stream = e.streams[0];
            const ra = document.getElementById('remoteAudio');
            const rv = document.getElementById('remoteVideo');
            if (ra) { ra.srcObject = stream; ra.play().catch(() => {}); }
            
            if (rv && stream.getVideoTracks().length > 0) {
                rv.srcObject = stream;
                rv.style.display = 'block';
                rv.play().catch(() => {});
                
                const avatarDiv = document.getElementById('activeCallAvatar');
                const nameDiv = document.getElementById('activeCallName');
                const nicknameDiv = document.getElementById('activeCallNickname');
                if (avatarDiv) avatarDiv.style.display = 'none';
                if (nameDiv) nameDiv.style.display = 'none';
                if (nicknameDiv) nicknameDiv.style.display = 'none';
                const videoArea = document.getElementById('videoCallArea');
                if (videoArea) videoArea.style.display = 'block';
            } else if (rv && stream.getVideoTracks().length === 0) {
                
                rv.style.display = 'none';
                rv.srcObject = null;
            }
        };
        peerConnection.onconnectionstatechange = () => {
            const state = peerConnection.connectionState;
            console.log('[WebRTC] connectionState:', state);
            if (state === 'failed') endActiveCall();
        };
        
        
        if (!isCaller) {
            pollSignals(currentCall, targetId);
        }
    }
    async function sendWebRTCOffer(targetId) {
        if (!peerConnection) return;
        try {
            makingOffer = true;
            const offer = await peerConnection.createOffer();
            await peerConnection.setLocalDescription(offer);
            await sendSignal(currentCall, targetId, 'offer', JSON.stringify(offer));
            pollSignals(currentCall, targetId);
        } catch(e) { console.error('[WebRTC] offer error:', e); }
        finally { makingOffer = false; }
    }
    async function handleOffer(offer) {
        if (!peerConnection) return;
        try {
            
            
            const offerCollision = makingOffer || peerConnection.signalingState !== 'stable';
            ignoreOffer = !isPolite && offerCollision;
            if (ignoreOffer) {
                console.warn('[WebRTC] ignoring colliding offer (impolite peer)');
                return;
            }
            if (offerCollision) {
                
                await Promise.all([
                    peerConnection.setLocalDescription({ type: 'rollback' }),
                    peerConnection.setRemoteDescription(new RTCSessionDescription(offer))
                ]);
            } else {
                await peerConnection.setRemoteDescription(new RTCSessionDescription(offer));
            }
            
            for (const c of pendingCandidates) {
                try { await peerConnection.addIceCandidate(new RTCIceCandidate(c)); } catch(e) {}
            }
            pendingCandidates = [];
            const answer = await peerConnection.createAnswer();
            await peerConnection.setLocalDescription(answer);
            if (currentCall && currentCallOtherUser) await sendSignal(currentCall, currentCallOtherUser.id, 'answer', JSON.stringify(answer));
        } catch(e) { console.error('[WebRTC] handleOffer error:', e); }
        finally { ignoreOffer = false; }
    }
    async function handleAnswer(answer) {
        if (!peerConnection) return;
        try {
            await peerConnection.setRemoteDescription(new RTCSessionDescription(answer));
            for (const c of pendingCandidates) {
                try { await peerConnection.addIceCandidate(new RTCIceCandidate(c)); } catch(e) {}
            }
            pendingCandidates = [];
        } catch(e) {}
    }
    async function handleIceCandidate(candidate) {
        if (!peerConnection) return;
        
        
        
        if (!peerConnection.remoteDescription || !peerConnection.remoteDescription.type) {
            pendingCandidates.push(candidate);
            return;
        }
        try { await peerConnection.addIceCandidate(new RTCIceCandidate(candidate)); } catch(e) {
            if (!ignoreOffer) console.error('[WebRTC] addIceCandidate error:', e);
        }
    }
    function toggleMute() {
        if (localStream) {
            isMuted = !isMuted;
            localStream.getAudioTracks().forEach(t => t.enabled = !isMuted);
            const btn = document.getElementById('muteCallBtn');
            if (btn) btn.textContent = isMuted ? '🔇' : '🎤';
        }
    }
    function toggleCamera() {
        if (localStream) {
            const vTracks = localStream.getVideoTracks();
            if (vTracks.length > 0) {
                isCamOff = !isCamOff;
                vTracks.forEach(t => t.enabled = !isCamOff);
                const btn = document.getElementById('camToggleBtn');
                if (btn) btn.textContent = isCamOff ? '📵' : '📹';
                const lv = document.getElementById('localVideo');
                if (lv) lv.style.opacity = isCamOff ? '0.3' : '1';
            }
        }
    }
    async function enableCamera() {
        
        if (!currentCall) return;
        try {
            const vs = await navigator.mediaDevices.getUserMedia({ audio: true, video: true });
            if (localStream) localStream.getTracks().forEach(t => t.stop());
            localStream = vs;
            isVideoCall = true;
            
            if (peerConnection) {
                const senders = peerConnection.getSenders();
                for (const track of vs.getTracks()) {
                    const sender = senders.find(s => s.track && s.track.kind === track.kind);
                    if (sender) {
                        await sender.replaceTrack(track);
                    } else {
                        peerConnection.addTrack(track, vs);
                    }
                }
                
                if (currentCallOtherUser) {
                    try {
                        makingOffer = true;
                        const offer = await peerConnection.createOffer();
                        await peerConnection.setLocalDescription(offer);
                        await sendSignal(currentCall, currentCallOtherUser.id, 'offer', JSON.stringify(offer));
                    } catch(e) { console.error('[WebRTC] renegotiation error:', e); }
                    finally { makingOffer = false; }
                }
            }
            
            const lv = document.getElementById('localVideo');
            if (lv) { lv.srcObject = vs; lv.style.display = 'block'; }
            const videoArea = document.getElementById('videoCallArea');
            if (videoArea) videoArea.style.display = 'block';
            const camBtn = document.getElementById('camToggleBtn');
            if (camBtn) camBtn.style.display = 'flex';
            
            const enableBtn = document.getElementById('enableCamBtn');
            if (enableBtn) enableBtn.style.display = 'none';
            attachVolumeAnalyser(vs);
        } catch(e) { alert('Не удалось включить камеру: ' + e.message); }
    }
    
    
    async function login(alias, password) {
        const r = await api('login', '', { alias, password });
        if (r.success) { Storage.setUser(r.user); setUserVars(r.user); if (r.session_token) Storage.set('yello_session_token', r.session_token); startKickedPolling(); renderApp(); return true; }
        if (r.kicked) {
            
            const errEl = document.getElementById('loginError') || document.createElement('div');
            errEl.id = 'loginError';
            errEl.style.cssText = 'margin-top:12px;padding:12px 16px;background:#1a0000;border:2px solid #ff4444;border-radius:14px;color:#ff7070;font-size:13px;font-weight:700;text-align:center;line-height:1.5;';
            errEl.innerHTML = '🚫 Ваш доступ к этому аккаунту заблокирован.<br><span style="font-weight:400;font-size:12px;">Обратитесь к владельцу аккаунта для разблокировки.</span>';
            if (!errEl.parentNode) {
                const form = document.querySelector('.auth-card') || document.body;
                form.appendChild(errEl);
            }
            return false;
        }
        return false;
    }
    async function register(alias, display_name, real_name, password) {
        const r = await api('register', '', { alias, display_name, real_name, password });
        if (r.success) { Storage.setUser(r.user); setUserVars(r.user); if (r.session_token) Storage.set('yello_session_token', r.session_token); startKickedPolling(); renderApp(); return true; }
        return false;
    }
    async function logout() {
        if (peerConnection) { peerConnection.close(); peerConnection = null; }
        if (localStream) { localStream.getTracks().forEach(t => t.stop()); localStream = null; }
        if (volumeInterval) clearInterval(volumeInterval);
        await api('logout');
        Storage.clearUser();
        MY_ID = null; endActiveCall(); renderApp();
    }
    async function checkAuth() {
        const user = Storage.getUser();
        if (user && user.id) {
            setUserVars(user);
            
            setTimeout(async () => {
                try {
                    const r = await api('register_session', '', {});
                    if (r && r.kicked) {
                        
                        Storage.clearUser();
                        MY_ID = null;
                        showKickedScreen();
                        return;
                    }
                    if (r && r.session_token) {
                        Storage.set('yello_session_token', r.session_token);
                    }
                } catch(e) {}
            }, 500);
            return true;
        }
        return false;
    }
    function setUserVars(user) {
        MY_ID = user.id; MY_ALIAS = user.alias;
        MY_NAME = user.display_name; MY_AV = user.avatar; MY_BIO = user.bio || '';
        MY_DIAMONDS = user.diamonds ?? 0;
    }
    
    
    async function updateChats() {
        const list = document.getElementById('chatList');
        if (!list) return;
        const q = document.getElementById('userSearch')?.value || '';
        let chats = q.length > 0 ? await api('search_users', `&q=${encodeURIComponent(q)}`) : await api('fetch_chats');
        if (!Array.isArray(chats)) chats = [];
        
        
        if (q.length > 0) {
            const qLower = q.toLowerCase().replace(/^@/, '').trim();
            if (qLower && ('aibot'.includes(qLower) || 'ии бот'.includes(qLower) || 'ai bot'.includes(qLower) || 'бот'.includes(qLower))) {
                const aiBotEntry = { __isAiBot: true };
                chats = [aiBotEntry, ...chats];
            }
        }
        
        
        if (q.length === 0) checkNewMessageNotifications(chats);
        
        
        if (q.length === 0 && currentTarget && currentTargetUser && !currentTargetUser.isFav) {
            const partner = chats.find(u => String(u.id) === String(currentTarget));
            if (partner && partner.last_seen !== undefined && partner.last_seen !== currentTargetUser.last_seen) {
                currentTargetUser.last_seen = partner.last_seen;
                const newOnline = partner.last_seen && (Date.now()/1000 - partner.last_seen < 12);
                const hav = document.getElementById('headerAvContainer');
                if (hav) hav.innerHTML = getAvatarHtml(currentTargetUser.avatar, currentTargetUser.alias, partner.last_seen, false);
                const cbc = document.getElementById('callButtonContainer');
                if (cbc) cbc.style.display = newOnline ? 'block' : 'none';
            }
        }
        
        let html = '';
        if (q.length === 0) {
            html += `<div class="chat-item" onclick="openChat(${MY_ID}, 'Избранное', '${MY_ALIAS}', '${MY_AV}', null, true)">
                ${getAvatarHtml(null, null, null, true)}
                <div style="flex:1"><b>Избранное</b><br><small style="opacity:0.5">Ваши заметки</small></div>
                <span class="pin-icon">📌</span>
            </div>`;
            html += `<div class="chat-item" onclick="openAiBot()">
                ${getAvatarHtml(null, null, null, false, true)}
                <div style="flex:1;overflow:hidden;">
                    <div style="display:flex;align-items:center;">
                        <b style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">ИИ Бот</b>
                        ${getBadge('@aibot', 1)}
                    </div>
                    <small style="opacity:0.5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block;">Скоро будет доступен</small>
                </div>
                <span class="pin-icon">📌</span>
            </div>`;
        }
        
        chats.sort((a, b) => {
            if (a.alias?.toLowerCase() === '@longtime') return -1;
            if (b.alias?.toLowerCase() === '@longtime') return 1;
            
            const aId = parseInt(a.last_msg_id) || 0;
            const bId = parseInt(b.last_msg_id) || 0;
            return bId - aId;
        });
        
        html += chats.map(u => {
            if (u.__isAiBot) {
                return `<div class="chat-item" onclick="openAiBot()">
                    ${getAvatarHtml(null, null, null, false, true)}
                    <div style="flex:1;overflow:hidden;">
                        <div style="display:flex;align-items:center;">
                            <b style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">ИИ Бот</b>
                            ${getBadge('@aibot', 1)}
                        </div>
                        <small style="opacity:0.5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block;">@aibot</small>
                    </div>
                </div>`;
            }
            const isOnline = u.last_seen && (Date.now()/1000 - u.last_seen < 12);
            const callBtn = isOnline ? `<button onclick="startCallWithUser(${u.id},'${escapeHtml(u.display_name)}','${escapeHtml(u.avatar||'default.png')}','${escapeHtml(u.alias)}'); event.stopPropagation();" style="width:30px;height:30px;padding:0;border-radius:50%;background:var(--yello);color:#000;border:none;cursor:pointer;font-size:14px;margin-left:5px;">📞</button>` : '';
            const displayName = u.display_name || u.alias || 'Пользователь';
            const alias = u.alias || '';
            const isPinned = alias.toLowerCase() === '@longtime';
            return `<div class="chat-item" data-bio="${escapeHtml(u.bio||'')}" onclick="openChat(${u.id},'${escapeHtml(displayName)}','${escapeHtml(alias)}','${escapeHtml(u.avatar||'default.png')}',${u.last_seen||0},false,this.dataset.bio,${u.verified?1:0})">
                ${getAvatarHtml(u.avatar, alias, u.last_seen)}
                <div style="flex:1;overflow:hidden;">
                    <div style="display:flex;align-items:center;">
                        <b style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(displayName)}</b>
                        ${getBadge(alias, u.verified)}${callBtn}
                    </div>
                    <small style="opacity:0.5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block;">${escapeHtml(formatLastMsg(u.last_msg, u.id)||alias||'Нет сообщений')}</small>
                </div>
                ${isPinned ? '<span class="pin-icon">📌</span>' : ''}
            </div>`;
        }).join('');
        
        list.innerHTML = html || '<div style="padding:20px;text-align:center;color:#666;">Нет чатов</div>';
    }
    
    function escapeHtml(text) {
        if (!text) return '';
        const d = document.createElement('div');
        d.textContent = text;
        return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    

    
    function formatLastMsg(msg, partnerId) {
        if (!msg) return '';
        try {
            const data = JSON.parse(msg);
            if (data && typeof data === 'object') {
                if (data.type === 'diamond_gift') {
                    const amt = data.amount || 0;
                    if (String(data.to_id) === String(MY_ID)) {
                        return 'Вам подарили ' + amt + ' 💎';
                    } else {
                        return 'Вы подарили ' + amt + ' 💎';
                    }
                }
                if (data.type === 'wallpaper_share') {
                    return '🖼 Поделились обоями';
                }
                if (data.type === 'gift') {
                    const isNft = data.nft;
                    const nm = data.name || 'Подарок';
                    if (String(data.to_id) === String(MY_ID)) {
                        return (isNft ? '🏅 ' : '🎁 ') + 'Вам подарили: ' + nm;
                    } else {
                        return (isNft ? '🏅 ' : '🎁 ') + 'Подарок: ' + nm;
                    }
                }
            }
        } catch(e) {}
        return msg;
    }

    
    
    
    const AVATAR_PALETTE = [
        '#FF6B6B','#FF9F43','#FFCE54','#2ECC71',
        '#48DBFB','#54A0FF','#9C88FF','#FF76D2',
        '#1DD1A1','#EE528C','#FFCD56','#636EFA'
    ];
    function avatarGradient(alias) {
        let hash = 0;
        const s = alias || '';
        for (let i = 0; i < s.length; i++) hash = (hash * 31 + s.charCodeAt(i)) >>> 0;
        const c1 = AVATAR_PALETTE[hash % AVATAR_PALETTE.length];
        const c2 = AVATAR_PALETTE[(hash + 5) % AVATAR_PALETTE.length];
        return `linear-gradient(135deg, ${c1}, ${c2})`;
    }
    
    function getAvatarHtml(avatar, alias, lastSeen = null, isFavorites = false, isAiBot = false) {
        if (isFavorites) {
            if (FAVORITES_AVATAR) {
                return `<div class="avatar-wrap"><div class="avatar"><img src="yello_media/${FAVORITES_AVATAR}" style="width:100%;height:100%;object-fit:cover;" onerror="this.parentElement.style.background='var(--yello)';this.parentElement.style.color='#000';this.parentElement.innerHTML='🔖';"></div></div>`;
            }
            return `<div class="avatar-wrap"><div class="avatar" style="background:var(--yello);color:#000;">🔖</div></div>`;
        }
        if (isAiBot) {
            const botSvg = `<svg viewBox="0 0 44 44" width="38" height="38" xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0"><rect x="10" y="14" width="24" height="18" rx="4" fill="none" stroke="#fff" stroke-width="2"/><rect x="15" y="19" width="4" height="4" rx="1" fill="#fff"/><rect x="25" y="19" width="4" height="4" rx="1" fill="#fff"/><path d="M16 29 Q22 33 28 29" stroke="#fff" stroke-width="1.8" stroke-linecap="round" fill="none"/><line x1="22" y1="14" x2="22" y2="9" stroke="#fff" stroke-width="2" stroke-linecap="round"/><circle cx="22" cy="7" r="2" fill="#00cec9"/><line x1="10" y1="20" x2="6" y2="20" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><line x1="10" y1="26" x2="6" y2="26" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><line x1="34" y1="20" x2="38" y2="20" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><line x1="34" y1="26" x2="38" y2="26" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg>`;
            const botInner = BOT_AVATAR
                ? `<div class="avatar"><img src="yello_media/${BOT_AVATAR}" style="width:100%;height:100%;object-fit:cover;" onerror="this.parentElement.innerHTML='<div style=\'width:100%;height:100%;background:linear-gradient(135deg,#6c5ce7,#00cec9);display:flex;align-items:center;justify-content:center;\'>' + botSvg + '</div>';"></div>`
                : `<div class="avatar" style="background:linear-gradient(135deg,#6c5ce7,#00cec9);display:flex;align-items:center;justify-content:center;padding:0;overflow:hidden;">${botSvg}</div>`;
            return `<div class="avatar-wrap">${botInner}</div>`;
        }
        const isOnline = lastSeen && (Date.now()/1000 - lastSeen < 30);
        const nameInitial = alias ? alias.replace('@','').substring(0,2).toUpperCase() : '??';
        let imgContent = (!avatar || avatar === 'default.png')
            ? `<div class="avatar" style="background:${avatarGradient(alias)};color:#fff;">${nameInitial}</div>`
            : `<div class="avatar"><img src="yello_media/${avatar}" onerror="this.parentElement.style.background='${avatarGradient(alias)}';this.parentElement.style.color='#fff';this.parentElement.innerHTML='${nameInitial}'"></div>`;
        return `<div class="avatar-wrap">${imgContent}<div class="status-dot ${isOnline ? 'online' : 'offline'}"></div></div>`;
    }
    
    function getBadge(alias, verified) {
        const isVerified = alias?.toLowerCase() === '@longtime' || verified == 1 || verified === true;
        return isVerified ? '<span class="longtime-badge"><svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="12" fill="var(--badge-fill)"/><circle cx="12" cy="12" r="11" fill="var(--badge-check)"/><path d="M7 12.5 L10.2 15.5 L17 8.5" stroke="white" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>' : '';
    }
    
    
    async function openChat(id, name, alias, av, last_seen, isFav = false, bio = '', verified = 0) {
        currentTarget = id;
        currentTargetUser = { id, name, alias, avatar: av, last_seen, bio, verified };
        
        
        if (isAiBotChat) {
            isAiBotChat = false;
            const inputBarReset = document.querySelector('.input-bar');
            if (inputBarReset) inputBarReset.style.display = 'flex';
            const inpReset = document.getElementById('msgInp');
            if (inpReset) { inpReset.disabled = false; inpReset.placeholder = 'Напишите сообщение...'; }
            const sbReset = document.getElementById('sendBtn');
            if (sbReset) sbReset.disabled = false;
        }
        
        
        if (_channelInterval) { clearInterval(_channelInterval); _channelInterval = null; }
        _currentChannel = null;
        const cv = document.getElementById('channelView');
        if (cv) cv.style.display = 'none';
        
        document.getElementById('noChat')?.style.setProperty('display','none');
        const chatActive = document.getElementById('chatActive');
        if (chatActive) chatActive.style.display = 'flex';
        
        if (window.innerWidth < 800) {
            document.getElementById('chatWindow')?.classList.add('active');
            const bb = document.getElementById('backBtn');
            if (bb) bb.style.display = 'block';
        }
        
        if (document.getElementById('headerName')) document.getElementById('headerName').innerText = isFav ? 'Избранное' : name;
        if (document.getElementById('headerAlias')) document.getElementById('headerAlias').innerText = isFav ? 'Личное пространство' : alias;
        if (document.getElementById('headerBadge')) document.getElementById('headerBadge').innerHTML = isFav ? '' : getBadge(alias, verified);
        if (document.getElementById('headerAvContainer')) {
            document.getElementById('headerAvContainer').innerHTML = getAvatarHtml(av, alias, last_seen, isFav);
            if (!isFav) {
                document.getElementById('headerAvContainer').onclick = () => showUserProfile(id, name, alias, av, last_seen, bio, verified);
            } else {
                document.getElementById('headerAvContainer').onclick = null;
            }
        }
        
        const isOnline = last_seen && (Date.now()/1000 - last_seen < 12);
        const cbc = document.getElementById('callButtonContainer');
        if (cbc) cbc.style.display = (!isFav && isOnline) ? 'block' : 'none';
        
        fetchMessages();
        const cb = document.getElementById('cosmoBtn');
        if (cb) cb.classList.add('chat-open');

        
        const giftBtn = document.getElementById('giftBtn');
        const wallpaperBtn = document.getElementById('wallpaperBtn');
        if (giftBtn) giftBtn.style.display = isFav ? 'none' : 'flex';
        if (wallpaperBtn) wallpaperBtn.style.display = isFav ? 'none' : 'flex';

        
        loadChatWallpaper(id);
    }
    
    
    function openAiBot() {
        currentTarget = null;
        isAiBotChat = true;
        currentTargetUser = { id: null, name: 'ИИ Бот', alias: '@aibot', avatar: null, last_seen: null, bio: '', verified: 1 };
        
        
        if (_channelInterval) { clearInterval(_channelInterval); _channelInterval = null; }
        _currentChannel = null;
        const cv = document.getElementById('channelView');
        if (cv) cv.style.display = 'none';
        
        document.getElementById('noChat')?.style.setProperty('display','none');
        const chatActive = document.getElementById('chatActive');
        if (chatActive) chatActive.style.display = 'flex';
        
        if (window.innerWidth < 800) {
            document.getElementById('chatWindow')?.classList.add('active');
            const bb = document.getElementById('backBtn');
            if (bb) bb.style.display = 'block';
        }
        
        if (document.getElementById('headerName')) document.getElementById('headerName').innerText = 'ИИ Бот';
        if (document.getElementById('headerAlias')) document.getElementById('headerAlias').innerText = '';
        if (document.getElementById('headerBadge')) document.getElementById('headerBadge').innerHTML = getBadge('@aibot', 1);
        if (document.getElementById('headerAvContainer')) {
            document.getElementById('headerAvContainer').innerHTML = getAvatarHtml(null, null, null, false, true);
            document.getElementById('headerAvContainer').onclick = () => showAiBotProfile();
        }
        
        const cbc = document.getElementById('callButtonContainer');
        if (cbc) cbc.style.display = 'none';
        
        const box = document.getElementById('msgBox');
        if (box) box.innerHTML = `<div style="text-align:center;padding:50px 20px;color:var(--text-muted);">
            <div style="margin-bottom:16px;display:flex;justify-content:center;align-items:center;">
                <svg viewBox="0 0 120 120" width="96" height="96" xmlns="http://www.w3.org/2000/svg">
                  <defs>
                    <linearGradient id="botGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" style="stop-color:#6c5ce7"/>
                      <stop offset="100%" style="stop-color:#00cec9"/>
                    </linearGradient>
                  </defs>
                  <circle cx="60" cy="60" r="54" fill="url(#botGrad)" opacity="0.15"/>
                  <rect x="28" y="40" width="64" height="50" rx="12" fill="url(#botGrad)"/>
                  <rect x="40" y="54" width="12" height="12" rx="3" fill="#fff"/>
                  <rect x="68" y="54" width="12" height="12" rx="3" fill="#fff"/>
                  <path d="M44 78 Q60 88 76 78" stroke="#fff" stroke-width="3.5" stroke-linecap="round" fill="none"/>
                  <line x1="60" y1="40" x2="60" y2="26" stroke="url(#botGrad)" stroke-width="3.5" stroke-linecap="round"/>
                  <circle cx="60" cy="22" r="6" fill="#00cec9"/>
                  <line x1="28" y1="54" x2="16" y2="54" stroke="#6c5ce7" stroke-width="3.5" stroke-linecap="round"/>
                  <line x1="28" y1="68" x2="16" y2="68" stroke="#6c5ce7" stroke-width="3.5" stroke-linecap="round"/>
                  <line x1="92" y1="54" x2="104" y2="54" stroke="#00cec9" stroke-width="3.5" stroke-linecap="round"/>
                  <line x1="92" y1="68" x2="104" y2="68" stroke="#00cec9" stroke-width="3.5" stroke-linecap="round"/>
                  <text x="60" y="118" text-anchor="middle" font-family="system-ui,sans-serif" font-size="9" font-weight="700" fill="#6c5ce7" letter-spacing="0.5"></text>
                </svg>
            </div>
            <div style="font-weight:700;font-size:15px;margin-bottom:6px;color:var(--text);">ИИ Бот</div>
            <div style="font-size:13px;">Общение с ним пока не работает — загляните позже!</div>
        </div>`;
        
        
        const inputBar = document.querySelector('.input-bar');
        if (inputBar) inputBar.style.display = 'none';
        const inp = document.getElementById('msgInp');
        if (inp) { inp.disabled = true; inp.value = ''; }
        const sb = document.getElementById('sendBtn');
        if (sb) sb.disabled = true;
        
        const giftBtn = document.getElementById('giftBtn');
        if (giftBtn) giftBtn.style.display = 'none';
        const wallpaperBtn2 = document.getElementById('wallpaperBtn');
        if (wallpaperBtn2) wallpaperBtn2.style.display = 'none';
        
        const cb = document.getElementById('cosmoBtn');
        if (cb) cb.classList.add('chat-open');
    }
    function showUserProfile(id, name, alias, av, last_seen, bio, verified = 0) {
        const modal = document.getElementById('userProfileModal');
        if (!modal) return;
        const isOnline = last_seen && (Date.now()/1000 - last_seen < 12);
        const avatarSrc = (!av || av === 'default.png') ? null : `yello_media/${av}`;
        const nameInitial = alias ? alias.replace('@','').substring(0,2).toUpperCase() : '??';
        const avatarHtml = avatarSrc
            ? `<img src="${avatarSrc}" onerror="this.outerHTML='<div style=\\'width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:bold;color:#fff;background:${avatarGradient(alias)}\\'>${nameInitial}</div>'">`
            : `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:bold;color:#fff;background:${avatarGradient(alias)};">${nameInitial}</div>`;
        
        const canManageVerify = MY_ALIAS?.toLowerCase() === '@longtime' && Number(id) !== Number(MY_ID);
        const verifyBtnHtml = canManageVerify
            ? `<button class="verify-toggle-btn" id="verifyToggleBtn" data-verified="${verified ? 1 : 0}" onclick="toggleVerify(${id}, '${escapeHtml(alias)}', '${escapeHtml(name)}', '${escapeHtml(av)}', ${last_seen||0}, '${escapeHtml(bio||'')}')">${verified ? 'Снять галочку' : 'Дать галочку'}</button>`
            : '';
        
        modal.querySelector('.user-profile-panel').innerHTML = `
            <div class="profile-banner">
                <div class="profile-avatar-large">${avatarHtml}</div>
                ${verifyBtnHtml}
            </div>
            <div class="profile-body">
                <div class="profile-name">${escapeHtml(name)}${getBadge(alias, verified)}</div>
                <div class="profile-alias">${escapeHtml(alias)}</div>
                <div class="profile-status-line">
                    <div class="profile-online-dot" style="background:${isOnline ? '#00ff00' : '#555'};${isOnline ? 'box-shadow:0 0 5px #00ff00;' : ''}"></div>
                    <span>${isOnline ? 'В сети' : 'Не в сети'}</span>
                </div>
                ${bio ? `<div class="profile-bio">${escapeHtml(bio)}</div>` : ''}
                <div class="profile-actions">
                    <button class="profile-action-btn profile-msg-btn" onclick="document.getElementById('userProfileModal').style.display='none'">💬 Написать</button>
                    <button class="profile-action-btn profile-close-btn" onclick="document.getElementById('userProfileModal').style.display='none'">Закрыть</button>
                </div>
            </div>
        `;
        modal.style.display = 'flex';
    }
    
    function showAiBotProfile() {
        const modal = document.getElementById('userProfileModal');
        if (!modal) return;
        const botSvgLarge = `<svg viewBox="0 0 120 120" width="80" height="80" xmlns="http://www.w3.org/2000/svg">
          <defs><linearGradient id="bpGrad" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" style="stop-color:#6c5ce7"/><stop offset="100%" style="stop-color:#00cec9"/></linearGradient></defs>
          <circle cx="60" cy="60" r="54" fill="url(#bpGrad)" opacity="0.2"/>
          <rect x="28" y="40" width="64" height="50" rx="12" fill="url(#bpGrad)"/>
          <rect x="40" y="54" width="12" height="12" rx="3" fill="#fff"/>
          <rect x="68" y="54" width="12" height="12" rx="3" fill="#fff"/>
          <path d="M44 78 Q60 88 76 78" stroke="#fff" stroke-width="3.5" stroke-linecap="round" fill="none"/>
          <line x1="60" y1="40" x2="60" y2="26" stroke="url(#bpGrad)" stroke-width="3.5" stroke-linecap="round"/>
          <circle cx="60" cy="22" r="6" fill="#00cec9"/>
          <line x1="28" y1="54" x2="16" y2="54" stroke="#6c5ce7" stroke-width="3.5" stroke-linecap="round"/>
          <line x1="28" y1="68" x2="16" y2="68" stroke="#6c5ce7" stroke-width="3.5" stroke-linecap="round"/>
          <line x1="92" y1="54" x2="104" y2="54" stroke="#00cec9" stroke-width="3.5" stroke-linecap="round"/>
          <line x1="92" y1="68" x2="104" y2="68" stroke="#00cec9" stroke-width="3.5" stroke-linecap="round"/>
        </svg>`;

        const avatarInner = BOT_AVATAR
            ? `<img src="yello_media/${BOT_AVATAR}" style="width:100%;height:100%;object-fit:cover;" onerror="this.parentElement.style.background='linear-gradient(135deg,#6c5ce7,#00cec9)';this.parentElement.innerHTML='${botSvgLarge}';">`
            : botSvgLarge;

        modal.querySelector('.user-profile-panel').innerHTML = `
            <div class="profile-banner" style="background:linear-gradient(135deg,#1a0030,#003030);">
                <div class="profile-avatar-large" style="background:linear-gradient(135deg,#6c5ce7,#00cec9);display:flex;align-items:center;justify-content:center;">${avatarInner}</div>
            </div>
            <div class="profile-body">
                <div class="profile-name" style="color:var(--text);">ИИ Бот${getBadge('@aibot', 1)}</div>
                <div class="profile-alias" style="color:#00cec9;">@aibot</div>
                <div class="profile-status-line">
                    <div class="profile-online-dot" style="background:#6c5ce7;box-shadow:0 0 5px #6c5ce7;"></div>
                    <span>Скоро будет доступен</span>
                </div>
                <div class="profile-bio">🤖 Умный ИИ-ассистент для Yello Messenger.<br><br>Поможет с вопросами, идеями, текстами и многим другим. Функционал в разработке — совсем скоро будет доступен!</div>
                <div style="padding:10px;background:rgba(108,92,231,0.1);border:1px solid rgba(108,92,231,0.3);border-radius:10px;font-size:12px;color:#a29bfe;margin-bottom:15px;text-align:center;">
                    🚀 Запуск ожидается в ближайшее время
                </div>
                <div class="profile-actions">
                    <button class="profile-action-btn profile-close-btn" onclick="document.getElementById('userProfileModal').style.display='none'" style="flex:1;">Закрыть</button>
                </div>
            </div>
        `;
        modal.style.display = 'flex';
    }
    async function toggleVerify(userId, alias, name, av, last_seen, bio) {
        const btn = document.getElementById('verifyToggleBtn');
        if (btn) btn.disabled = true;
        try {
            const r = await api('toggle_verify', '', { user_id: userId });
            if (r && r.success) {
                const newVerified = r.verified ? 1 : 0;
                if (currentTargetUser && Number(currentTargetUser.id) === Number(userId)) {
                    currentTargetUser.verified = newVerified;
                    if (document.getElementById('headerBadge')) document.getElementById('headerBadge').innerHTML = getBadge(alias, newVerified);
                }
                showUserProfile(userId, name, alias, av, last_seen, bio, newVerified);
                updateChats();
            } else {
                alert(r?.error || 'Не удалось изменить галочку');
            }
        } catch(e) { alert('Ошибка соединения'); }
        finally { if (btn) btn.disabled = false; }
    }
    
    
    async function fetchMessages() {
        if (!currentTarget) return;
        const msgs = await api('fetch_messages', `&with_id=${currentTarget}`);
        const box = document.getElementById('msgBox');
        if (!box) return;
        const prevActive = new Map(activeVideos);
        activeVideos.clear();
        
        let html = msgs.map(m => {
            let content = m.message || '';
            if (m.msg_type == 'photo' && m.file_path) {
                const caption = m.message && m.message !== m.file_path ? `<div style="margin-top:6px;font-size:13px;">${escapeHtml(m.message)}</div>` : '';
                const rawPath = m.file_path.replace(/^\//, '');
                const fileUrl = `?action=get_file&path=${encodeURIComponent(rawPath)}`;
                const safePath = rawPath.replace(/'/g, "\\'");
                content = `<img src="${fileUrl}" class="media-preview" onclick="showFull('${safePath}','img')">${caption}`;
            }
            if (m.msg_type == 'video' && m.file_path) {
                const videoId = 'vid_' + m.id;
                const caption = m.message ? `<div style="font-size:13px;margin-top:5px;">${escapeHtml(m.message)}</div>` : '';
                const rawPath = m.file_path.replace(/^\//, '');
                const fileUrl = `?action=get_file&path=${encodeURIComponent(rawPath)}`;
                const fileName = rawPath.split('/').pop();
                const safePath = rawPath.replace(/'/g, "\\'");
                content = `<div class="video-preview-container" id="${videoId}">
                    <video class="media-preview" onclick="openPlayer('${safePath}','${escapeHtml(fileName)}')" style="cursor:pointer;" preload="metadata">
                        <source src="${fileUrl}" type="video/mp4">
                        Ваш браузер не поддерживает видео
                    </video>
                    ${caption}
                </div>`;
            }
            if (m.msg_type == 'file' && m.file_path) {
                let filePath = '', fileName = '';
                try {
                    const meta = JSON.parse(m.file_path);
                    filePath = (meta.path || m.file_path).replace(/^\//, '');
                    fileName = meta.name || filePath.split('/').pop();
                } catch(e) {
                    filePath = m.file_path.replace(/^\//, '');
                    fileName = filePath.split('/').pop();
                }
                const caption = m.message && m.message !== fileName ? `<div style="font-size:13px;margin-top:6px;">${escapeHtml(m.message)}</div>` : '';
                const ext = fileName.split('.').pop().toUpperCase();
                const fileIcon = getFileIcon(ext);
                const fileUrl = `?action=get_file&path=${encodeURIComponent(filePath)}`;
                content = `<div class="file-msg-bubble">
                    <div class="file-msg-icon">${fileIcon}</div>
                    <div class="file-msg-info">
                        <div class="file-msg-name" title="${escapeHtml(fileName)}">${escapeHtml(fileName)}</div>
                        <div class="file-msg-size">${ext}</div>
                    </div>
                    <button class="file-dl-btn" onclick="downloadFile('${fileUrl}','${escapeHtml(fileName)}')" title="Скачать">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3v13M5 16l7 7 7-7"/><line x1="3" y1="22" x2="21" y2="22"/>
                        </svg>
                    </button>
                </div>${caption}`;
            }
            if (m.msg_type == 'audio' && m.file_path) {
                let filePath = '', fileName = '';
                try {
                    const meta = JSON.parse(m.file_path);
                    filePath = (meta.path || m.file_path).replace(/^\//, '');
                    fileName = meta.name || filePath.split('/').pop();
                } catch(e) {
                    filePath = m.file_path.replace(/^\//, '');
                    fileName = filePath.split('/').pop();
                }
                const audioId = 'aud_' + m.id;
                const caption = m.message && m.message !== fileName ? `<div style="font-size:13px;margin-top:4px;">${escapeHtml(m.message)}</div>` : '';
                const isSent = m.sender_id == MY_ID;
                const fileUrl = `?action=get_file&path=${encodeURIComponent(filePath)}`;
                content = `<div class="audio-msg">
                    <div class="audio-player-ui" id="ui_${audioId}">
                        <audio id="${audioId}" src="${fileUrl}" preload="metadata"></audio>
                        <button class="audio-play-btn" id="btn_${audioId}" onclick="audioToggle('${audioId}')" title="Играть/Пауза">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="5,3 19,12 5,21"/></svg>
                        </button>
                        <div class="audio-track-wrap">
                            <div class="audio-track-name" title="${escapeHtml(fileName)}">${escapeHtml(fileName)}</div>
                            <div class="audio-progress-wrap" id="prog_${audioId}" onclick="audioSeek(event,'${audioId}')">
                                <div class="audio-progress-fill" id="fill_${audioId}"></div>
                            </div>
                            <div class="audio-time-row">
                                <span id="cur_${audioId}">0:00</span>
                                <span id="dur_${audioId}">0:00</span>
                            </div>
                        </div>
                        <button class="audio-dl-btn" onclick="downloadFile('${fileUrl}','${escapeHtml(fileName)}')" title="Скачать">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="${isSent ? '#000' : 'var(--text)'}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 3v13M5 16l7 7 7-7"/><line x1="3" y1="22" x2="21" y2="22"/>
                            </svg>
                        </button>
                    </div>
                    ${caption}
                </div>`;
            }
            
            if (m.msg_type == 'diamond_gift') {
                let gdata = {};
                try { gdata = JSON.parse(m.message); } catch(e) {}
                const amt = gdata.amount || 0;
                const isSender = m.sender_id == MY_ID;
                const desc = isSender ? 'Вы подарили алмазы' : 'Вам подарили алмазы';
                content = `<div class="diamond-gift-msg">
                    <div class="dg-msg-gem">
                        <svg viewBox="0 0 70 70" width="60" height="60" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="dgm1_${m.id}" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" style="stop-color:#a8edff"/><stop offset="100%" style="stop-color:#0080c0"/>
                                </linearGradient>
                                <linearGradient id="dgm3_${m.id}" x1="100%" y1="0%" x2="0%" y2="100%">
                                    <stop offset="0%" style="stop-color:#003c6e"/><stop offset="100%" style="stop-color:#0060a0"/>
                                </linearGradient>
                                <filter id="dgmglow_${m.id}"><feGaussianBlur stdDeviation="1.5" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                            </defs>
                            <polygon points="35,64 7,30 35,40" fill="url(#dgm3_${m.id})" opacity="0.95"/>
                            <polygon points="35,64 63,30 35,40" fill="url(#dgm3_${m.id})" opacity="0.8"/>
                            <polygon points="35,7 14,30 35,40 56,30" fill="url(#dgm1_${m.id})" filter="url(#dgmglow_${m.id})"/>
                            <polygon points="7,30 14,30 35,7" fill="#d0f4ff" opacity="0.8"/>
                            <polygon points="63,30 56,30 35,7" fill="#7dd6f0" opacity="0.7"/>
                            <polygon points="27,14 35,7 43,14 35,24" fill="white" opacity="0.5"/>
                        </svg>
                    </div>
                    <div class="dg-msg-amount">+${amt.toLocaleString('ru-RU')} 💎</div>
                    <div class="dg-msg-label">алмазов</div>
                    <div class="dg-msg-desc">${desc}<br>Используйте алмазы для<br>подарков в Yello.</div>
                </div>`;
            }
            
            if (m.msg_type == 'wallpaper_share') {
                let wdata = {};
                try { wdata = JSON.parse(m.message); } catch(e) {}
                const wfile = wdata.file || '';
                const wurl = wfile ? `?action=get_file&path=${encodeURIComponent('yello_media/' + wfile)}` : '';
                const isSender = m.sender_id == MY_ID;
                const acceptBtn = !isSender && wfile
                    ? `<button class="wallpaper-share-accept" onclick="acceptWallpaper('${wfile}', ${wdata.dim || 0})">✅ Применить эти обои</button>`
                    : '';
                content = `<div class="wallpaper-share-msg">
                    ${wurl ? `<img class="wallpaper-share-img" src="${wurl}" alt="Обои">` : ''}
                    <div class="wallpaper-share-info">
                        <div class="wallpaper-share-title">🖼 ${isSender ? 'Вы поделились обоями' : 'Поделились обоями'}</div>
                        <div class="wallpaper-share-sub">${isSender ? 'Собеседник может принять их' : 'Нажмите чтобы применить'}</div>
                        ${acceptBtn}
                    </div>
                </div>`;
            }

            
            if (m.msg_type == 'gift') {
                let gdata = {};
                try { gdata = JSON.parse(m.message); } catch(e) {}
                const giftId = gdata.gift_id || '';
                const giftName = gdata.name || 'Подарок';
                const giftCost = gdata.cost || 0;
                const isNft = !!gdata.nft;
                const isSender = m.sender_id == MY_ID;
                const desc = isSender ? `Вы подарили ${giftName}` : `Вам подарили ${giftName}`;
                const svgIcon = getGiftSvg(giftId, 80);
                const nftBadge = isNft ? `<div class="gift-msg-nft-badge">NFT</div>` : '';
                content = `<div class="gift-msg-bubble ${isNft ? 'nft' : 'regular'}">
                    ${nftBadge}
                    ${svgIcon}
                    <div class="gift-msg-name">${giftName}</div>
                    <div class="gift-msg-cost">${giftCost.toLocaleString('ru-RU')} 💎</div>
                    <div class="gift-msg-desc">${desc}<br>Yello Подарки</div>
                </div>`;
            }
            const reacts = m.reacts ? `<div style="position:absolute;bottom:-10px;right:10px;font-size:14px;background:#222;border:1px solid #444;border-radius:12px;padding:2px 6px;display:flex;gap:2px;">${Array.from(new Set(m.reacts.split(','))).slice(-3).join('')}</div>` : '';
            return `<div class="msg ${m.sender_id == MY_ID ? 'sent' : 'received'}" data-sender-id="${m.sender_id}" data-msg-id="${m.id}"
                oncontextmenu="showMenu(event,${m.id},${m.sender_id})"
                onclick="if(window.innerWidth<800)showMenu(event,${m.id},${m.sender_id})">
                ${content}
                <span class="msg-time">${m.timestamp ? m.timestamp.split(' ')[1].slice(0,5) : ''}</span>
                ${reacts}
            </div>`;
        }).join('');
        
        const isBottom = box.scrollHeight - box.scrollTop <= box.clientHeight + 100;
        box.innerHTML = html || '<div style="text-align:center;padding:20px;color:#666;">Нет сообщений</div>';
        if (isBottom) box.scrollTop = box.scrollHeight;
    }
    
    function getFileIcon(ext) {
        const icons = {
            PDF: '📄', DOC: '📝', DOCX: '📝', XLS: '📊', XLSX: '📊',
            ZIP: '🗜️', RAR: '🗜️', '7Z': '🗜️', TXT: '📃', CSV: '📊',
            MP3: '🎵', WAV: '🎵', OGG: '🎵', AAC: '🎵',
            MP4: '🎬', MOV: '🎬', AVI: '🎬',
        };
        return icons[ext] || '📁';
    }
    
    function downloadFile(path, name) {
        const a = document.createElement('a');
        a.href = path;
        a.download = name || path.split('/').pop();
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }
    
    
    let _currentAudioId = null;
    const _audioTimers = {};
    
    function audioToggle(id) {
        const audio = document.getElementById(id);
        if (!audio) return;
        
        if (_currentAudioId && _currentAudioId !== id) {
            const other = document.getElementById(_currentAudioId);
            if (other && !other.paused) {
                other.pause();
                _setAudioBtn(_currentAudioId, false);
                if (_audioTimers[_currentAudioId]) { clearInterval(_audioTimers[_currentAudioId]); delete _audioTimers[_currentAudioId]; }
            }
        }
        if (audio.paused) {
            audio.play();
            _currentAudioId = id;
            _setAudioBtn(id, true);
            _audioTimers[id] = setInterval(() => _updateAudioProgress(id), 100);
            audio.onended = () => { _setAudioBtn(id, false); if(_audioTimers[id]){clearInterval(_audioTimers[id]);delete _audioTimers[id];} _updateAudioProgress(id); };
        } else {
            audio.pause();
            _setAudioBtn(id, false);
            if (_audioTimers[id]) { clearInterval(_audioTimers[id]); delete _audioTimers[id]; }
        }
        
        audio.onloadedmetadata = () => {
            const durEl = document.getElementById('dur_' + id);
            if (durEl) durEl.textContent = _fmtTime(audio.duration);
        };
        if (!isNaN(audio.duration)) {
            const durEl = document.getElementById('dur_' + id);
            if (durEl) durEl.textContent = _fmtTime(audio.duration);
        }
    }
    
    function _setAudioBtn(id, playing) {
        const btn = document.getElementById('btn_' + id);
        if (!btn) return;
        btn.innerHTML = playing
            ? `<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><rect x="5" y="3" width="4" height="18"/><rect x="15" y="3" width="4" height="18"/></svg>`
            : `<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="5,3 19,12 5,21"/></svg>`;
    }
    
    function _updateAudioProgress(id) {
        const audio = document.getElementById(id);
        if (!audio) return;
        const fill = document.getElementById('fill_' + id);
        const curEl = document.getElementById('cur_' + id);
        const durEl = document.getElementById('dur_' + id);
        if (!isNaN(audio.duration) && audio.duration > 0) {
            if (fill) fill.style.width = ((audio.currentTime / audio.duration) * 100) + '%';
            if (durEl) durEl.textContent = _fmtTime(audio.duration);
        }
        if (curEl) curEl.textContent = _fmtTime(audio.currentTime);
    }
    
    function audioSeek(e, id) {
        const audio = document.getElementById(id);
        const prog = document.getElementById('prog_' + id);
        if (!audio || !prog || isNaN(audio.duration)) return;
        const rect = prog.getBoundingClientRect();
        audio.currentTime = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width)) * audio.duration;
        _updateAudioProgress(id);
    }
    
    function _fmtTime(t) {
        if (!t || isNaN(t)) return '0:00';
        return `${Math.floor(t/60)}:${String(Math.floor(t%60)).padStart(2,'0')}`;
    }
    
    let currentUploadXhr = null;
    
    async function send() {
        if (isAiBotChat) return; 
        const inp = document.getElementById('msgInp');
        const file = document.getElementById('fileInp');
        if (!inp.value.trim() && (!file || !file.files.length)) return;
        
        const fd = new FormData();
        fd.append('to_id', currentTarget);
        fd.append('text', inp.value);
        
        if (file && file.files[0]) {
            const f = file.files[0];
            
            if (f.size > 100 * 1024 * 1024) {
                alert('Файл слишком большой. Максимум 100 МБ.');
                return;
            }
            fd.append('file', f);
            
            
            document.getElementById('filePreviewBar').style.display = 'none';
            const prog = document.getElementById('chatUploadProgress');
            const fill = document.getElementById('cupBarFill');
            const pct  = document.getElementById('cupPct');
            const fname = document.getElementById('cupFileName');
            if (prog) { prog.style.display = 'flex'; fill.style.width='0%'; pct.textContent='0%'; fname.textContent = f.name; }
            
            
            const cosmoBtn = document.getElementById('cosmoBtn');
            if (cosmoBtn) cosmoBtn.classList.add('uploading');
            
            
            inp.disabled = true;
            document.getElementById('sendBtn').disabled = true;
            
            await new Promise((resolve) => {
                const xhr = new XMLHttpRequest();
                currentUploadXhr = xhr;
                xhr.open('POST', '?action=send');
                xhr.setRequestHeader('X-User-Id', MY_ID);
                xhr.upload.onprogress = (e) => {
                    if (e.lengthComputable) {
                        const p = Math.round((e.loaded / e.total) * 100);
                        if (fill) fill.style.width = p + '%';
                        if (pct) pct.textContent = p + '%';
                    }
                };
                xhr.onload = () => { currentUploadXhr = null; resolve(); };
                xhr.onerror = () => { currentUploadXhr = null; resolve(); };
                xhr.onabort = () => { currentUploadXhr = null; resolve(); };
                
                
                const cancelBtn = document.getElementById('cupCancelBtn');
                if (cancelBtn) cancelBtn.onclick = () => {
                    xhr.abort();
                    hideUploadProgress();
                    const cb = document.getElementById('cosmoBtn');
                    if (cb) cb.classList.remove('uploading');
                };
                
                xhr.send(fd);
            });
            
            hideUploadProgress();
            const cosmoBtn2 = document.getElementById('cosmoBtn');
            if (cosmoBtn2) cosmoBtn2.classList.remove('uploading');
            inp.disabled = false;
            document.getElementById('sendBtn').disabled = false;
        } else {
            await fetch('?action=send', { method: 'POST', body: fd, headers: { 'X-User-Id': MY_ID } });
        }
        
        inp.value = '';
        clearFileSelection();
        const inp2 = document.getElementById('msgInp');
        if (inp2) inp2.placeholder = 'Напишите сообщение...';
        fetchMessages();
    }
    
    function hideUploadProgress() {
        const prog = document.getElementById('chatUploadProgress');
        if (prog) prog.style.display = 'none';
    }
    
    function clearFileSelection() {
        const file = document.getElementById('fileInp');
        if (file) file.value = '';
        const bar = document.getElementById('filePreviewBar');
        if (bar) bar.style.display = 'none';
        const inp = document.getElementById('msgInp');
        if (inp) inp.placeholder = 'Напишите сообщение...';
    }
    
    
    async function startCall(withVideo = false) {
        if (!currentTarget) return;
        if (!localStream) { if (!await requestMicrophone(withVideo)) return; }
        else if (withVideo && !localStream.getVideoTracks().length) {
            
            if (!await requestMicrophone(true)) return;
        }
        try {
            const r = await api('start_call', `&to_id=${currentTarget}`);
            if (r.success) {
                currentCall = r.call_id;
                
                await createPeerConnection(true, currentTarget);
                showCallStatus('Звонок...');
                startCallStatusPolling();
            } else alert(r.error || 'Ошибка звонка');
        } catch(e) { alert('Ошибка соединения'); }
    }
    function startCallWithUser(userId, userName, userAvatar, userAlias, withVideo = false) {
        if (currentCall) { alert('У вас уже есть активный звонок'); return; }
        openChat(userId, userName, userAlias, userAvatar, Date.now()/1000);
        setTimeout(() => startCall(withVideo), 500);
    }
    function startCallStatusPolling() {
        if (callStatusInterval) clearInterval(callStatusInterval);
        let offerSent = false;
        callStatusInterval = setInterval(async () => {
            if (!currentCall) { clearInterval(callStatusInterval); callStatusInterval = null; return; }
            try {
                const r = await api('check_call_status', `&call_id=${currentCall}`);
                if (r.success) {
                    if (r.status === 'answered' && !callStartTime) {
                        clearInterval(callStatusInterval); callStatusInterval = null;
                        currentCallOtherUser = r.other_user;
                        showActiveCall(currentCallOtherUser.display_name || 'Пользователь',
                            currentCallOtherUser.avatar ? `yello_media/${currentCallOtherUser.avatar}` : 'default.png',
                            currentCallOtherUser.alias);
                        if (currentTarget !== currentCallOtherUser.id)
                            openChat(currentCallOtherUser.id, currentCallOtherUser.display_name, currentCallOtherUser.alias, currentCallOtherUser.avatar, Date.now()/1000);
                        startCallTimer();
                        
                        if (!offerSent) {
                            offerSent = true;
                            await sendWebRTCOffer(currentCallOtherUser.id);
                        }
                    } else if (r.status === 'ended') { clearInterval(callStatusInterval); callStatusInterval = null; endActiveCall(); }
                } else endActiveCall();
            } catch(e) {}
        }, 1000);
    }
    async function checkCalls() {
        try {
            const calls = await api('check_calls');
            if (calls && calls.length > 0 && !currentCall) {
                displayIncomingCalls(calls);
                if ('Notification' in window && Notification.permission === 'granted')
                    calls.forEach(c => { if (!document.hasFocus()) showBrowserNotification(c); });
            } else if (calls && calls.length === 0) {
                const cc = document.getElementById('callContainer');
                if (cc && cc.innerHTML !== '') cc.innerHTML = '';
            }
        } catch(e) {}
    }
    function displayIncomingCalls(calls) {
        const cc = document.getElementById('callContainer');
        if (!cc) return;
        cc.innerHTML = calls.map(c => !c?.id ? '' : `
            <div class="incoming-call" id="call-${c.id}">
                <div class="call-avatar"><img src="yello_media/${c.avatar||'default.png'}" onerror="this.src='default.png'"></div>
                <div class="call-info"><h3>${c.display_name||'Пользователь'}</h3><p>Входящий звонок...</p><small>${c.alias||''}</small></div>
                <div class="call-buttons">
                    <button class="call-btn accept-call" onclick="answerCall(${c.id})"><svg viewBox="0 0 24 24" width="22" height="22" xmlns="http://www.w3.org/2000/svg"><path d="M5 12.5L10 17.5L19 6.5" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <button class="call-btn decline-call" onclick="declineCall(${c.id})">✕</button>
                </div>
            </div>`).join('');
    }
    async function answerCall(callId, withVideo = false) {
        if (!localStream) { if (!await requestMicrophone(withVideo)) return; }
        try {
            const r = await api('answer_call', `&call_id=${callId}`);
            if (r.success) {
                currentCall = callId;
                document.getElementById('callContainer').innerHTML = '';
                const ci = await api('check_call_status', `&call_id=${callId}`);
                if (ci.success && ci.other_user) {
                    currentCallOtherUser = ci.other_user;
                    currentTarget = currentCallOtherUser.id;
                    openChat(currentCallOtherUser.id, currentCallOtherUser.display_name, currentCallOtherUser.alias, currentCallOtherUser.avatar, Date.now()/1000);
                    await createPeerConnection(false, currentCallOtherUser.id);
                    showActiveCall(currentCallOtherUser.display_name||'Пользователь',
                        currentCallOtherUser.avatar ? `yello_media/${currentCallOtherUser.avatar}` : 'default.png',
                        currentCallOtherUser.alias);
                    startCallTimer();
                    startEndedPolling(callId);
                }
            } else alert(r.error || 'Не удалось ответить на звонок');
        } catch(e) { alert('Ошибка при ответе на звонок'); }
    }
    function startEndedPolling(callId) {
        const interval = setInterval(async () => {
            if (!currentCall || currentCall !== callId) { clearInterval(interval); return; }
            try {
                const r = await api('check_call_status', `&call_id=${callId}`);
                if (!r.success || r.status === 'ended') { clearInterval(interval); endActiveCall(); }
            } catch(e) {}
        }, 2000);
    }
    async function declineCall(callId) {
        try { await api('end_call', `&call_id=${callId}`); document.getElementById(`call-${callId}`)?.remove(); } catch(e) {}
    }
    function showActiveCall(name, avatar, alias) {
        document.getElementById('activeCallName').textContent = name;
        document.getElementById('activeCallAvatar').innerHTML = `<img src="${avatar}" onerror="this.src='default.png'">`;
        document.getElementById('activeCallNickname').textContent = alias || '';
        document.getElementById('activeCallModal').style.display = 'block';
        const ra = document.getElementById('remoteAudio');
        if (ra) ra.volume = 1.0;
        
        const lv = document.getElementById('localVideo');
        const hasLocalVideo = lv && localStream && localStream.getVideoTracks().length > 0;
        if (hasLocalVideo) {
            lv.srcObject = localStream;
            lv.style.display = 'block';
            const videoArea = document.getElementById('videoCallArea');
            if (videoArea) videoArea.style.display = 'block';
            const camBtn = document.getElementById('camToggleBtn');
            if (camBtn) camBtn.style.display = 'flex';
            const enableBtn = document.getElementById('enableCamBtn');
            if (enableBtn) enableBtn.style.display = 'none';
        } else {
            if (lv) lv.style.display = 'none';
            const camBtn = document.getElementById('camToggleBtn');
            if (camBtn) camBtn.style.display = 'none';
            
            const enableBtn = document.getElementById('enableCamBtn');
            if (enableBtn) enableBtn.style.display = 'inline-block';
        }
    }
    function startCallTimer() {
        callStartTime = new Date();
        if (callTimer) clearInterval(callTimer);
        callTimer = setInterval(() => {
            if (!callStartTime) return;
            const diff = Math.floor((new Date() - callStartTime) / 1000);
            const el = document.getElementById('callTimer');
            if (el) el.textContent = `${String(Math.floor(diff/60)).padStart(2,'0')}:${String(diff%60).padStart(2,'0')}`;
        }, 1000);
    }
    async function endActiveCall() {
        if (currentCall) try { await api('end_call', `&call_id=${currentCall}`); } catch(e) {}
        if (peerConnection) { peerConnection.close(); peerConnection = null; }
        if (localStream) { localStream.getTracks().forEach(t => t.stop()); localStream = null; }
        if (volumeInterval) { clearInterval(volumeInterval); volumeInterval = null; }
        if (callTimer) { clearInterval(callTimer); callTimer = null; }
        if (callStatusInterval) { clearInterval(callStatusInterval); callStatusInterval = null; }
        document.getElementById('activeCallModal').style.display = 'none';
        document.querySelector('.call-status-badge')?.remove();
        const ra = document.getElementById('remoteAudio');
        if (ra) ra.srcObject = null;
        const rv = document.getElementById('remoteVideo');
        if (rv) { rv.srcObject = null; rv.style.display = 'none'; }
        const lv = document.getElementById('localVideo');
        if (lv) { lv.srcObject = null; lv.style.display = 'none'; }
        const videoArea = document.getElementById('videoCallArea');
        if (videoArea) videoArea.style.display = 'none';
        const avatarDiv = document.getElementById('activeCallAvatar');
        const nameDiv = document.getElementById('activeCallName');
        const nicknameDiv = document.getElementById('activeCallNickname');
        if (avatarDiv) avatarDiv.style.display = 'block';
        if (nameDiv) nameDiv.style.display = 'block';
        if (nicknameDiv) nicknameDiv.style.display = 'block';
        document.getElementById('volumeIndicator').style.display = 'none';
        const enableBtn = document.getElementById('enableCamBtn');
        if (enableBtn) enableBtn.style.display = 'none';
        document.getElementById('callContainer').innerHTML = '';
        currentCall = null; currentCallOtherUser = null; callStartTime = null; isMuted = false; isCamOff = false; isVideoCall = false;
    }
    function showCallStatus(msg) {
        document.getElementById('callContainer').innerHTML = `
            <div class="incoming-call">
                <div class="call-info"><h3>${msg}</h3></div>
                <button class="call-btn decline-call" onclick="endActiveCall()">✕</button>
            </div>`;
    }
    function showBrowserNotification(call) {
        if ('Notification' in window && Notification.permission === 'granted') {
            const n = new Notification('Входящий звонок', {
                body: `${call.display_name||'Пользователь'} (${call.alias||''}) звонит вам`,
                icon: call.avatar ? `yello_media/${call.avatar}` : 'default.png',
                tag: `call-${call.id}`, requireInteraction: true
            });
            n.onclick = () => { window.focus(); n.close(); };
            setTimeout(() => n.close(), 10000);
        }
    }
    function requestNotificationPermission() {
        if ('Notification' in window) Notification.requestPermission().then(p => {
            if (p === 'granted') { document.getElementById('notificationPermission').style.display = 'none'; registerServiceWorker(); }
        });
    }
    async function registerServiceWorker() {
        if ('serviceWorker' in navigator && 'PushManager' in window) {
            try { serviceWorkerRegistration = await navigator.serviceWorker.register('sw.js'); } catch(e) {}
        }
    }
    
    
    function toggleEmojiPicker() { emojiPurpose = 'message'; openEmojiGrid(); }
    function openEmojiGrid() {
        document.getElementById('emojiGrid').innerHTML = YELLO_EMOJIS.map(e =>
            `<div class="ec" onclick="selectEmoji('${e.char}')" title="${e.label}">${e.svg}<span>${e.label}</span></div>`
        ).join('');
        document.getElementById('emojiFullList').style.display = 'flex';
    }
    function selectEmoji(emoji) {
        if (emojiPurpose === 'message') { const i = document.getElementById('msgInp'); if (i) i.value += emoji; }
        else sendReact(emoji);
        document.getElementById('emojiFullList').style.display = 'none';
    }
    
    
    function showMenu(e, id, senderId) {
        e.preventDefault();
        selectedMsgId = id; selectedMsgSenderId = senderId;
        const m = document.getElementById('reaction-menu');
        const db = document.getElementById('deleteBtnContainer');
        if (db) db.style.display = senderId == MY_ID ? 'inline-block' : 'none';
        if (m) {
            m.style.display = 'flex';
            let x = e.clientX || (e.touches?.[0]?.clientX || 100);
            let y = e.clientY || (e.touches?.[0]?.clientY || 100);
            const mw = m.offsetWidth, mh = m.offsetHeight;
            m.style.left = Math.max(10, Math.min(x, window.innerWidth - mw - 10)) + 'px';
            m.style.top = Math.max(10, Math.min(y, window.innerHeight - mh - 10)) + 'px';
        }
    }
    async function sendReact(emoji) {
        const fd = new FormData();
        fd.append('msg_id', selectedMsgId); fd.append('emoji', emoji);
        await fetch('?action=react', { method: 'POST', body: fd, headers: { 'X-User-Id': MY_ID } });
        document.getElementById('reaction-menu').style.display = 'none';
        fetchMessages();
    }
    async function deleteMessage() {
        if (!selectedMsgId || selectedMsgSenderId != MY_ID) return;
        if (!confirm('Удалить это сообщение?')) { document.getElementById('reaction-menu').style.display = 'none'; return; }
        const fd = new FormData();
        fd.append('msg_id', selectedMsgId);
        const r = await (await fetch('?action=delete_message', { method: 'POST', body: fd, headers: { 'X-User-Id': MY_ID } })).json();
        if (r.success) { document.getElementById('reaction-menu').style.display = 'none'; fetchMessages(); }
        else alert('Не удалось удалить: ' + (r.error || 'Ошибка'));
    }
    
    
    function openSettings() {
        const modal = document.getElementById('settingsModal');
        if (!modal) return;
        
        
        const currentTheme = Storage.get('yello_theme') || 'dark';
        const currentFont = Storage.get('yello_fontsize') || 'medium';
        
        modal.querySelectorAll('.theme-option').forEach(el => {
            el.classList.toggle('selected', el.dataset.theme === currentTheme);
        });
        modal.querySelectorAll('.font-size-opt').forEach(el => {
            el.classList.toggle('active', el.dataset.size === currentFont);
        });
        
        const setName = document.getElementById('setName');
        const setBio = document.getElementById('setBio');
        if (setName) setName.value = MY_NAME || '';
        if (setBio) setBio.value = MY_BIO || '';
        
        const setAvWrap = document.getElementById('setAvWrap');
        if (setAvWrap) setAvWrap.innerHTML = getAvatarHtml(MY_AV, MY_ALIAS);

        
        const accAlias = document.getElementById('accAlias');
        const accName = document.getElementById('accName');
        if (accAlias) accAlias.textContent = MY_ALIAS || '';
        if (accName) accName.textContent = MY_NAME || '';

        
        const dca = document.getElementById('deleteConfirmArea');
        const dci = document.getElementById('deleteConfirmInput');
        if (dca) dca.style.display = 'none';
        if (dci) dci.value = '';
        
        modal.style.display = 'flex';
        switchSettingsTab('account');
    }

    function showDeleteConfirm() {
        const area = document.getElementById('deleteConfirmArea');
        if (area) { area.style.display = 'block'; document.getElementById('deleteConfirmInput').focus(); }
    }

    async function confirmDeleteAccount() {
        const input = document.getElementById('deleteConfirmInput');
        const val = (input?.value || '').trim().toLowerCase();
        if (val !== 'да, я хочу') {
            input.style.borderColor = '#ff1744';
            input.placeholder = 'Напишите: Да, я хочу';
            setTimeout(() => { input.style.borderColor = '#e53935'; input.placeholder = 'Да, я хочу'; }, 1500);
            return;
        }
        const btn = document.getElementById('deleteConfirmSubmit');
        if (btn) { btn.textContent = 'Удаляем...'; btn.disabled = true; }
        const r = await api('delete_account', '', { confirm: input.value.trim() });
        if (r && r.success) {
            Storage.clearUser();
            MY_ID = null;
            document.getElementById('settingsModal').style.display = 'none';
            
            const ghostOverlay = document.createElement('div');
            ghostOverlay.id = 'ghostOverlay';
            ghostOverlay.style.cssText = `
                position:fixed;inset:0;background:#000;z-index:99999;
                display:flex;flex-direction:column;align-items:center;justify-content:center;
                animation:ghostFadeIn 0.3s ease;
            `;
            ghostOverlay.innerHTML = `
                <style>
                    @keyframes ghostFadeIn { from{opacity:0} to{opacity:1} }
                    @keyframes ghostFloat { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-12px)} }
                    @keyframes ghostFadeOut { from{opacity:1} to{opacity:0} }
                    #ghostOverlay .ghost-icon { font-size:80px; animation:ghostFloat 1.8s ease-in-out infinite; }
                    #ghostOverlay .ghost-text { color:#555; font-size:15px; margin-top:18px; font-family:Inter,sans-serif; letter-spacing:0.5px; }
                </style>
                <div class="ghost-icon">👻</div>
                <div class="ghost-text">Аккаунт удалён</div>
            `;
            document.body.appendChild(ghostOverlay);
            setTimeout(() => {
                ghostOverlay.style.animation = 'ghostFadeOut 0.4s ease forwards';
                setTimeout(() => { ghostOverlay.remove(); renderApp(); }, 400);
            }, 1400);
        } else {
            if (btn) { btn.textContent = 'Удалить навсегда'; btn.disabled = false; }
            const errMsg = r?.error || 'Ошибка удаления аккаунта';
            
            document.getElementById('deleteAccountError')?.remove();
            const errEl = document.createElement('div');
            errEl.id = 'deleteAccountError';
            errEl.style.cssText = 'margin-top:10px;padding:10px 14px;background:#1a0000;border:1px solid #ff5252;border-radius:10px;color:#ff5252;font-size:13px;font-weight:600;text-align:center;';
            errEl.textContent = '⛔ ' + errMsg;
            btn.parentNode.insertBefore(errEl, btn.nextSibling);
            
            setTimeout(() => {
                if (!errEl.parentNode) return;
                errEl.classList.add('hiding');
                errEl.addEventListener('animationend', () => errEl.remove(), { once: true });
            }, 3000);
        }
    }
    
    function switchSettingsTab(tab) {
        document.querySelectorAll('.settings-tab').forEach(el => el.classList.toggle('active', el.dataset.tab === tab));
        document.querySelectorAll('.settings-section').forEach(el => el.classList.toggle('active', el.dataset.section === tab));
    }
    
    
    const _ipRegionCache = {};
    async function getIpRegion(ip) {
        if (!ip || ip === '0.0.0.0' || ip === '127.0.0.1' || ip.startsWith('192.168.') || ip.startsWith('10.') || ip.startsWith('172.')) return 'Локальная сеть';
        if (_ipRegionCache[ip]) return _ipRegionCache[ip];
        try {
            const r = await fetch(`?action=ip_region&ip=${encodeURIComponent(ip)}`, { signal: AbortSignal.timeout(5000) });
            const d = await r.json();
            if (d.status === 'success') {
                const region = [d.city, d.regionName, d.country].filter(Boolean).join(', ');
                _ipRegionCache[ip] = region;
                return region;
            }
            if (d.status === 'private') { _ipRegionCache[ip] = 'Локальная сеть'; return 'Локальная сеть'; }
        } catch(e) {}
        _ipRegionCache[ip] = 'Неизвестно';
        return 'Неизвестно';
    }
    
    function formatSessionTime(ts) {
        if (!ts) return '—';
        const d = new Date(ts * 1000);
        const now = new Date();
        const diff = Math.floor((now - d) / 1000);
        if (diff < 60) return 'только что';
        if (diff < 3600) return Math.floor(diff/60) + ' мин. назад';
        if (diff < 86400) return Math.floor(diff/3600) + ' ч. назад';
        return d.toLocaleDateString('ru-RU', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' });
    }
    
    function parseUserAgent(ua) {
        if (!ua) return '—';
        let browser = 'Браузер';
        let os = '';
        if (/Chrome\/(\d+)/.test(ua) && !/Chromium|Edg|OPR|YaBrowser/.test(ua)) browser = 'Chrome';
        else if (/Edg\//.test(ua)) browser = 'Edge';
        else if (/Firefox\//.test(ua)) browser = 'Firefox';
        else if (/Safari\//.test(ua) && !/Chrome/.test(ua)) browser = 'Safari';
        else if (/OPR\/|Opera\//.test(ua)) browser = 'Opera';
        else if (/YaBrowser\//.test(ua)) browser = 'Яндекс';
        if (/Windows NT/.test(ua)) os = 'Windows';
        else if (/Mac OS X/.test(ua)) os = 'macOS';
        else if (/Android/.test(ua)) os = 'Android';
        else if (/iPhone|iPad/.test(ua)) os = 'iOS';
        else if (/Linux/.test(ua)) os = 'Linux';
        return os ? `${browser} · ${os}` : browser;
    }
    
    async function loadSessions() {
        const loading = document.getElementById('sessionsLoading');
        const list = document.getElementById('sessionsList');
        if (!list) return;
        if (loading) loading.style.display = 'block';
        list.style.display = 'none';
        
        const sessions = await api('get_sessions');
        if (!Array.isArray(sessions)) {
            if (loading) loading.textContent = 'Ошибка загрузки';
            return;
        }
        
        if (loading) loading.style.display = 'none';
        list.style.display = 'block';
        
        const otherSessions = sessions.filter(s => !s.is_current);
        const mySession = sessions.find(s => s.is_current);
        
        let html = '';
        
        if (mySession) {
            html += `<div style="padding:10px 12px;background:rgba(255,255,0,0.07);border:1px solid rgba(255,255,0,0.2);border-radius:12px;margin-bottom:12px;">
                <div style="font-size:11px;color:var(--yello);font-weight:700;margin-bottom:4px;">ЭТО УСТРОЙСТВО</div>
                <div style="font-size:13px;font-weight:600;">${escapeHtml(mySession.ip_address)}</div>
                <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">${parseUserAgent(mySession.user_agent)}</div>
                <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Вход: ${formatSessionTime(mySession.created_at)}</div>
                <div id="region-current" style="font-size:11px;color:var(--text-muted);margin-top:2px;">📍 Загрузка...</div>
            </div>`;
        }
        
        if (otherSessions.length === 0) {
            html += `<div style="padding:14px;text-align:center;color:var(--text-muted);font-size:13px;background:var(--gray);border-radius:12px;">Других активных сессий нет</div>`;
        } else {
            html += `<div style="font-size:12px;color:var(--text-muted);margin-bottom:8px;">${otherSessions.length} другая сессия${otherSessions.length > 1 ? 'и' : ''}</div>`;
            otherSessions.forEach(s => {
                html += `<div id="session-${s.id}" style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;background:var(--gray);border-radius:12px;margin-bottom:8px;border:1px solid var(--border);">
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:13px;font-weight:600;color:var(--text);">${escapeHtml(s.ip_address)}</div>
                        <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">${parseUserAgent(s.user_agent)}</div>
                        <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Вход: ${formatSessionTime(s.created_at)} · Активность: ${formatSessionTime(s.last_active)}</div>
                        <div id="region-${s.id}" style="font-size:11px;color:var(--text-muted);margin-top:2px;">📍 Загрузка...</div>
                    </div>
                    <button onclick="kickSession(${s.id})" title="Кикнуть" style="width:32px;height:32px;padding:0;border-radius:50%;background:#e53935;color:#fff;font-size:14px;margin:0;flex-shrink:0;display:flex;align-items:center;justify-content:center;border:none;cursor:pointer;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><polyline points="16 17 21 12 16 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><line x1="21" y1="12" x2="9" y2="12" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
                    </button>
                </div>`;
            });
        }
        
        list.innerHTML = html;
        
        
        if (mySession) {
            getIpRegion(mySession.ip_address).then(region => {
                const el = document.getElementById('region-current');
                if (el) el.textContent = '📍 ' + region;
            });
        }
        otherSessions.forEach(s => {
            getIpRegion(s.ip_address).then(region => {
                const el = document.getElementById('region-' + s.id);
                if (el) el.textContent = '📍 ' + region;
            });
        });
    }
    
    async function kickSession(sessionId) {
        if (!confirm('Завершить эту сессию? Устройство будет немедленно отключено и заблокировано до разблокировки.')) return;
        const r = await api('kick_session', '', { session_id: sessionId });
        if (r.success) {
            const el = document.getElementById('session-' + sessionId);
            if (el) { el.style.opacity = '0.4'; el.style.pointerEvents = 'none'; setTimeout(() => el.remove(), 400); }
            loadSessions(); 
        } else alert(r.error || 'Ошибка');
    }
    
    async function kickAllSessions() {
        if (!confirm('Завершить все остальные сессии? Все устройства будут заблокированы.')) return;
        const btn = document.getElementById('kickAllSessionsBtn');
        if (btn) { btn.disabled = true; btn.innerHTML = '...'; }
        const r = await api('kick_all_sessions', '');
        if (btn) { btn.disabled = false; btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2.2"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg> Кикнуть всех'; }
        if (r.success) loadSessions();
        else alert(r.error || 'Ошибка');
    }

    async function loadKickedList() {
        const container = document.getElementById('kickedListContainer');
        if (!container) return;
        container.innerHTML = '<div style="color:var(--text-muted);font-size:13px;padding:8px 0;">Загрузка...</div>';
        const list = await api('get_kicked_list');
        if (!Array.isArray(list) || list.length === 0) {
            container.innerHTML = '<div style="padding:12px;text-align:center;color:var(--text-muted);font-size:13px;background:var(--gray);border-radius:12px;">Заблокированных устройств нет</div>';
            return;
        }
        container.innerHTML = list.map(k => `
            <div style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;background:rgba(229,57,53,0.1);border:1px solid rgba(229,57,53,0.3);border-radius:12px;margin-bottom:8px;">
                <div style="flex:1;min-width:0;">
                    <div style="font-size:13px;font-weight:600;color:#ff7070;">${escapeHtml(k.ip_address)}</div>
                    <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">${parseUserAgent(k.user_agent)}</div>
                    <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">🚫 Кикнуто: ${formatSessionTime(k.kicked_at)}</div>
                </div>
                <button onclick="unblockToken(${k.id})" title="Разблокировать" style="width:auto;padding:6px 12px;height:auto;border-radius:8px;background:#2e7d32;color:#fff;font-size:12px;font-weight:700;margin:0;flex-shrink:0;border:none;cursor:pointer;">
                    🔓 Разблокировать
                </button>
            </div>`).join('');
    }

    async function unblockToken(kickedId) {
        const r = await api('unblock_token', '', { kicked_id: kickedId });
        if (r.success) loadKickedList();
        else alert(r.error || 'Ошибка');
    }

    
    let _kickedCheckInterval = null;
    function startKickedPolling() {
        if (_kickedCheckInterval) return;
        _kickedCheckInterval = setInterval(async () => {
            const token = Storage.get('yello_session_token');
            if (!token) return;
            try {
                const res = await fetch(`?action=check_kicked`, {
                    headers: { 'X-Session-Token': token, 'Content-Type': 'application/json' }
                });
                const data = await res.json();
                if (data.kicked) {
                    clearInterval(_kickedCheckInterval);
                    _kickedCheckInterval = null;
                    showKickedScreen();
                }
            } catch(e) {}
        }, 3000);
    }

    function showKickedScreen() {
        
        Storage.clearUser();
        MY_ID = null;
        
        const overlay = document.createElement('div');
        overlay.style.cssText = `
            position:fixed;inset:0;z-index:99999;
            background: repeating-linear-gradient(45deg,#1a0000,#1a0000 60px,#2a0000 60px,#2a0000 120px);
            display:flex;flex-direction:column;align-items:center;justify-content:center;
            animation:kickFadeIn 0.4s ease;
        `;
        overlay.innerHTML = `
            <style>
                @keyframes kickFadeIn { from{opacity:0;transform:scale(1.04)} to{opacity:1;transform:scale(1)} }
                @keyframes kickShake { 0%,100%{transform:translateX(0)} 20%,60%{transform:translateX(-8px)} 40%,80%{transform:translateX(8px)} }
            </style>
            <div style="font-size:72px;animation:kickShake 0.6s ease 0.2s;">🚫</div>
            <div style="color:#ff4444;font-size:22px;font-weight:900;margin-top:20px;letter-spacing:1px;">ВЫ БЫЛИ КИКНУТЫ</div>
            <div style="color:#ff9999;font-size:14px;margin-top:12px;text-align:center;max-width:300px;line-height:1.6;">
                Владелец аккаунта завершил вашу сессию.<br>
                Вы заблокированы для повторного входа.
            </div>
            <div style="color:#666;font-size:12px;margin-top:10px;">Обратитесь к владельцу аккаунта для разблокировки.</div>
            <button onclick="location.reload()" style="
                margin-top:28px;width:auto;padding:12px 32px;border-radius:14px;
                background:#ff4444;color:#fff;font-size:15px;font-weight:800;
                border:none;cursor:pointer;
            ">Вернуться к входу</button>
        `;
        document.body.appendChild(overlay);
    }
    
    function selectTheme(theme) {
        Themes.apply(theme);
        document.querySelectorAll('.theme-option').forEach(el => el.classList.toggle('selected', el.dataset.theme === theme));
    }
    
    function selectFontSize(size) {
        FontSizes.apply(size);
        document.querySelectorAll('.font-size-opt').forEach(el => el.classList.toggle('active', el.dataset.size === size));
    }
    
    async function saveSettings() {
        const fd = new FormData();
        const setName = document.getElementById('setName');
        const setBio = document.getElementById('setBio');
        const avInp = document.getElementById('avInp');
        
        if (setName) fd.append('display_name', setName.value);
        if (setBio) fd.append('bio', setBio.value);
        
        if (avInp && avInp.files[0]) {
            fd.append('avatar', avInp.files[0]);
            
            
            const progressWrap = document.getElementById('avatarProgressWrap');
            const progressFill = document.getElementById('avatarProgressFill');
            const progressText = document.getElementById('avatarProgressText');
            if (progressWrap) progressWrap.style.display = 'block';
            
            
            await new Promise((resolve) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', '?action=update_profile');
                xhr.setRequestHeader('X-User-Id', MY_ID);
                xhr.upload.onprogress = (e) => {
                    if (e.lengthComputable) {
                        const pct = Math.round((e.loaded / e.total) * 100);
                        if (progressFill) progressFill.style.width = pct + '%';
                        if (progressText) progressText.textContent = pct + '%';
                    }
                };
                xhr.onload = () => resolve();
                xhr.onerror = () => resolve();
                xhr.send(fd);
            });
            
            location.reload();
        } else {
            await fetch('?action=update_profile', { method: 'POST', body: fd, headers: { 'X-User-Id': MY_ID } });
            location.reload();
        }
    }
    
    
    let _currentMediaSrc = '';
    function showFull(path, type) {
        _currentMediaSrc = path;
        const m = document.getElementById('mediaFull');
        if (m) {
            if (type == 'img') {
                const fname = path.split('/').pop();
                const fileUrl = `?action=get_file&path=${encodeURIComponent(path.replace(/^\//,''))}`;
                m.innerHTML = `
                    <img src="${fileUrl}" style="max-width:92vw;max-height:82vh;object-fit:contain;border-radius:10px;box-shadow:0 10px 40px rgba(0,0,0,0.6);">
                    <div class="media-full-actions">
                        <button class="media-full-btn dl-btn" onclick="downloadFile('${fileUrl}','${escapeHtml(fname)}')">↓ Скачать</button>
                        <button class="media-full-btn close-btn" onclick="closeFull()">✕ Закрыть</button>
                    </div>`;
            }
            m.style.display = 'flex';
        }
    }
    function closeFull() {
        const m = document.getElementById('mediaFull');
        if (m) m.style.display = 'none';
    }
    
    let _currentPlayerSrc = '';
    let playerInterval = null;
    function openPlayer(src, name) {
        _currentPlayerSrc = src;
        const pv = document.getElementById('playerVideo');
        if (pv) {
            
            const fileUrl = `?action=get_file&path=${encodeURIComponent(src.replace(/^\//,''))}`;
            pv.src = fileUrl;
            document.getElementById('videoPlayer').style.display = 'flex';
            pv.play();
            document.getElementById('playerPlayBtn').textContent = '⏸';
            updatePlayerTime();
            if (playerInterval) clearInterval(playerInterval);
            playerInterval = setInterval(updatePlayerTime, 250);
            
            const pb = document.getElementById('playerProgressBar');
            if (pb) pb.onmousedown = playerDragSeek;
        }
    }
    function playerDownload() {
        if (_currentPlayerSrc) {
            const fileUrl = `?action=get_file&path=${encodeURIComponent(_currentPlayerSrc.replace(/^\//,''))}`;
            downloadFile(fileUrl, _currentPlayerSrc.split('/').pop());
        }
    }
    function closePlayer() {
        document.getElementById('playerVideo')?.pause();
        document.getElementById('videoPlayer').style.display = 'none';
        if (playerInterval) { clearInterval(playerInterval); playerInterval = null; }
    }
    function playerPlayPause() {
        const pv = document.getElementById('playerVideo');
        if (!pv) return;
        if (pv.paused) { pv.play(); document.getElementById('playerPlayBtn').textContent = '⏸'; }
        else { pv.pause(); document.getElementById('playerPlayBtn').textContent = '▶'; }
    }
    function playerMute() {
        const pv = document.getElementById('playerVideo');
        if (!pv) return;
        pv.muted = !pv.muted;
        document.getElementById('playerMuteBtn').textContent = pv.muted ? '🔇' : '🔊';
    }
    function playerSeek(e) {
        const pv = document.getElementById('playerVideo');
        if (!pv || isNaN(pv.duration)) return;
        const rect = e.currentTarget.getBoundingClientRect();
        pv.currentTime = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width)) * pv.duration;
        updatePlayerTime();
    }
    function playerDragSeek(e) {
        const pb = document.getElementById('playerProgressBar');
        const pv = document.getElementById('playerVideo');
        if (!pb || !pv) return;
        const move = (ev) => {
            const r = pb.getBoundingClientRect();
            pv.currentTime = Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)) * pv.duration;
            updatePlayerTime();
        };
        document.addEventListener('mousemove', move);
        document.addEventListener('mouseup', () => document.removeEventListener('mousemove', move), { once: true });
    }
    function playerFullscreen() {
        const pl = document.querySelector('.video-player');
        if (pl) (pl.requestFullscreen || pl.webkitRequestFullscreen || pl.mozRequestFullScreen)?.call(pl);
    }
    function updatePlayerTime() {
        const pv = document.getElementById('playerVideo');
        if (!pv || isNaN(pv.duration)) return;
        const pct = (pv.currentTime / pv.duration) * 100;
        document.getElementById('playerProgress').style.width = pct + '%';
        const fmt = t => `${Math.floor(t/60)}:${String(Math.floor(t%60)).padStart(2,'0')}`;
        document.getElementById('playerTime').textContent = `${fmt(pv.currentTime)} / ${fmt(pv.duration)}`;
        if (pv.ended) document.getElementById('playerPlayBtn').textContent = '▶';
    }
    
    function closeChat() {
        document.getElementById('chatWindow')?.classList.remove('active');
        currentTarget = null;
        if (isAiBotChat) {
            isAiBotChat = false;
            const inputBar = document.querySelector('.input-bar');
            if (inputBar) inputBar.style.display = 'flex';
            const inp = document.getElementById('msgInp');
            if (inp) { inp.disabled = false; inp.placeholder = 'Напишите сообщение...'; }
            const sb = document.getElementById('sendBtn');
            if (sb) sb.disabled = false;
        }
        document.getElementById('callButtonContainer').style.display = 'none';
        const cb = document.getElementById('cosmoBtn');
        if (cb) cb.classList.remove('chat-open');
        const giftBtn = document.getElementById('giftBtn');
        if (giftBtn) giftBtn.style.display = 'none';
        const wallpaperBtn = document.getElementById('wallpaperBtn');
        if (wallpaperBtn) wallpaperBtn.style.display = 'none';
    }
    
    
    function renderAuthForm(showReg = false) {
        return `<div class="hazard-bg">
            <div class="auth-card">
                <h1 style="color:var(--yello);text-align:center;margin:0 0 20px 0;font-size:42px;">YELLO</h1>
                <div id="authForm">
                    <input type="text" id="aliasInput" placeholder="@nickname" value="@">
                    ${showReg ? `<input type="text" id="displayNameInput" placeholder="Отображаемое имя" required>
                    <input type="text" id="realNameInput" placeholder="Настоящее имя (скрыто)">` : ''}
                    <input type="password" id="passwordInput" placeholder="Пароль" required>
                    <button id="authSubmitBtn">${showReg ? 'РЕГИСТРАЦИЯ' : 'ВОЙТИ'}</button>
                    <center style="margin-top:15px;">
                        <a href="#" id="toggleAuthMode" style="color:var(--yello);text-decoration:none;font-weight:bold;">${showReg ? 'Вход' : 'Создать аккаунт'}</a>
                    </center>
                </div>
                <div style="text-align:center;margin-top:20px;opacity:0.3;font-size:12px;">LONG-TIME.RU</div>
            </div>
        </div>`;
    }
    
    function renderMainApp() {
        return `
        <audio id="remoteAudio" autoplay></audio>
        <div class="app">
            <div class="sidebar">
                <div class="sidebar-header">
                    <div style="color:var(--yello);font-weight:900;letter-spacing:2px;">YELLO</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <div class="diamond-balance" id="diamondBalance" title="Алмазный баланс">
                            <svg class="diamond-icon" viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" width="22" height="22">
                                <defs>
                                    <linearGradient id="dg1" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" style="stop-color:#a8edff;stop-opacity:1"/>
                                        <stop offset="40%" style="stop-color:#5bc8f5;stop-opacity:1"/>
                                        <stop offset="100%" style="stop-color:#0080c0;stop-opacity:1"/>
                                    </linearGradient>
                                    <linearGradient id="dg2" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" style="stop-color:#d0f4ff;stop-opacity:0.95"/>
                                        <stop offset="100%" style="stop-color:#7dd6f0;stop-opacity:0.8"/>
                                    </linearGradient>
                                    <linearGradient id="dg3" x1="100%" y1="0%" x2="0%" y2="100%">
                                        <stop offset="0%" style="stop-color:#003c6e;stop-opacity:1"/>
                                        <stop offset="100%" style="stop-color:#0060a0;stop-opacity:1"/>
                                    </linearGradient>
                                    <filter id="dglow">
                                        <feGaussianBlur stdDeviation="1.2" result="blur"/>
                                        <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                                    </filter>
                                </defs>
                                <!-- Bottom halves (dark) -->
                                <polygon points="20,38 4,17 20,23" fill="url(#dg3)" opacity="0.95"/>
                                <polygon points="20,38 36,17 20,23" fill="url(#dg3)" opacity="0.8"/>
                                <!-- Top face (bright) -->
                                <polygon points="20,4 8,17 20,23 32,17" fill="url(#dg1)" filter="url(#dglow)"/>
                                <!-- Left top triangle -->
                                <polygon points="4,17 8,17 20,4" fill="url(#dg2)" opacity="0.9"/>
                                <!-- Right top triangle -->
                                <polygon points="36,17 32,17 20,4" fill="url(#dg1)" opacity="0.7"/>
                                <!-- Top bar -->
                                <polygon points="8,14 32,14 36,17 4,17" fill="#cff0ff" opacity="0.6"/>
                                <!-- Specular highlight -->
                                <polygon points="15,8 20,4 25,8 20,14" fill="white" opacity="0.55"/>
                            </svg>
                            <span class="diamond-count" id="diamondCount">0</span>
                        </div>
                        <div onclick="openCreateChannelModal()" style="cursor:pointer;font-size:18px;" title="Создать канал или группу">✏️</div>
                        <div onclick="openSettings()" style="cursor:pointer;font-size:20px;">⚙️</div>
                    </div>
                </div>
                <div class="sidebar-tabs">
                    <div class="sidebar-tab active" id="tabChats" onclick="switchSidebarTab('chats')">💬 Чаты</div>
                    <div class="sidebar-tab" id="tabChannels" onclick="switchSidebarTab('channels')">📢 Каналы</div>
                </div>
                <div style="padding:10px;" id="searchWrap">
                    <input type="text" id="userSearch" placeholder="Найти пользователя..." style="padding:10px;" oninput="updateChats()">
                </div>
                <div style="padding:10px;display:none;" id="channelSearchWrap">
                    <input type="text" id="channelSearch" placeholder="Найти канал по @username..." style="padding:10px;" oninput="searchChannels()">
                </div>
                <div class="chat-list" id="chatList"></div>
                <div class="chat-list" id="channelList" style="display:none;"></div>
                <div style="padding:10px;text-align:center;"><a href="#" onclick="logout()" style="color:#666;font-size:12px;text-decoration:none;">Выйти из аккаунта</a></div>
            </div>
            
            <div class="main" id="chatWindow">
                <div id="noChat" style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#444;">
                    <h2 style="color:var(--yello)">Yellow Messenger</h2>
                    <p>Выберите чат или введите ник для поиска</p>
                    <small>long-time.ru</small>
                </div>
                <div id="chatActive" style="display:none;flex:1;flex-direction:column;height:100%;min-height:0;overflow:hidden;">
                    <div class="chat-header">
                        <button onclick="closeChat()" id="backBtn" style="width:40px;margin:0;display:none;">←</button>
                        <div id="headerAvContainer" title="Нажмите чтобы посмотреть профиль"></div>
                        <div style="flex:1;">
                            <div style="display:flex;align-items:center;justify-content:space-between;">
                                <div style="display:flex;align-items:center;">
                                    <b id="headerName"></b>
                                    <span id="headerBadge"></span>
                                </div>
                                <div class="chat-header-actions">
                                    <div class="chat-hdr-icon" id="giftBtn" onclick="openGiftShop()" style="display:none;">
                                        <svg viewBox="0 0 48 48" width="34" height="34" xmlns="http://www.w3.org/2000/svg">
                                            <defs>
                                                <linearGradient id="hdrDg1" x1="0%" y1="0%" x2="100%" y2="100%">
                                                    <stop offset="0%" style="stop-color:#b8f0ff"/>
                                                    <stop offset="45%" style="stop-color:#4ec9f0"/>
                                                    <stop offset="100%" style="stop-color:#006bb3"/>
                                                </linearGradient>
                                                <linearGradient id="hdrDg2" x1="0%" y1="0%" x2="60%" y2="100%">
                                                    <stop offset="0%" style="stop-color:#002a50"/>
                                                    <stop offset="100%" style="stop-color:#0055a0"/>
                                                </linearGradient>
                                                <filter id="hdrDgGlow">
                                                    <feGaussianBlur stdDeviation="1.6" result="b"/>
                                                    <feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
                                                </filter>
                                            </defs>
                                            <!-- Bottom halves -->
                                            <polygon points="24,45 5,20 24,27" fill="url(#hdrDg2)" opacity="0.97"/>
                                            <polygon points="24,45 43,20 24,27" fill="url(#hdrDg2)" opacity="0.82"/>
                                            <!-- Main top face -->
                                            <polygon points="24,5 10,20 24,27 38,20" fill="url(#hdrDg1)" filter="url(#hdrDgGlow)"/>
                                            <!-- Side top triangles -->
                                            <polygon points="5,20 10,20 24,5" fill="#cdf5ff" opacity="0.88"/>
                                            <polygon points="43,20 38,20 24,5" fill="#7dddf5" opacity="0.72"/>
                                            <!-- Top band -->
                                            <polygon points="10,16 38,16 43,20 5,20" fill="#e0f9ff" opacity="0.55"/>
                                            <!-- Highlight -->
                                            <polygon points="18,9 24,4 30,9 24,16" fill="white" opacity="0.6"/>
                                        </svg>
                                        <span class="icon-tooltip">Подарить алмазы</span>
                                    </div>
                                    <div class="chat-hdr-icon" id="wallpaperBtn" onclick="openWallpaperModal()" style="display:none;">
                                        <svg viewBox="0 0 48 48" width="34" height="34" xmlns="http://www.w3.org/2000/svg">
                                            <defs>
                                                <linearGradient id="wpIconGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                                    <stop offset="0%" style="stop-color:#667eea"/>
                                                    <stop offset="100%" style="stop-color:#764ba2"/>
                                                </linearGradient>
                                                <linearGradient id="wpSkyGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                                                    <stop offset="0%" style="stop-color:#74b9ff"/>
                                                    <stop offset="100%" style="stop-color:#0984e3"/>
                                                </linearGradient>
                                                <linearGradient id="wpMtnGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                                                    <stop offset="0%" style="stop-color:#55efc4"/>
                                                    <stop offset="100%" style="stop-color:#00b894"/>
                                                </linearGradient>
                                                <clipPath id="wpFrame">
                                                    <rect x="5" y="8" width="38" height="32" rx="5"/>
                                                </clipPath>
                                            </defs>
                                            <!-- Frame border -->
                                            <rect x="5" y="8" width="38" height="32" rx="5" fill="none" stroke="url(#wpIconGrad)" stroke-width="2.5"/>
                                            <!-- Sky -->
                                            <rect x="5" y="8" width="38" height="20" rx="5" fill="url(#wpSkyGrad)" clip-path="url(#wpFrame)"/>
                                            <!-- Ground -->
                                            <rect x="5" y="28" width="38" height="12" rx="0" fill="#2d3436" clip-path="url(#wpFrame)"/>
                                            <!-- Mountains -->
                                            <polygon points="5,32 16,18 27,32" fill="url(#wpMtnGrad)" clip-path="url(#wpFrame)" opacity="0.95"/>
                                            <polygon points="20,32 32,20 44,32" fill="url(#wpMtnGrad)" clip-path="url(#wpFrame)" opacity="0.8"/>
                                            <!-- Sun -->
                                            <circle cx="37" cy="16" r="4" fill="#ffeaa7" clip-path="url(#wpFrame)"/>
                                            <!-- Corner pin icon -->
                                            <circle cx="40" cy="38" r="5" fill="#fdcb6e"/>
                                            <path d="M38,38 L42,38 M40,36 L40,40" stroke="#2d3436" stroke-width="1.8" stroke-linecap="round"/>
                                        </svg>
                                        <span class="icon-tooltip">Обои чата</span>
                                    </div>
                                    <div id="callButtonContainer" style="display:none;">
                                        <button onclick="startCall(true)" title="Видеозвонок" style="width:40px;height:40px;padding:0;border-radius:50%;background:var(--yello);color:#000;border:none;cursor:pointer;font-size:18px;margin-right:6px;">🎥</button>
                                        <button onclick="startCall()" style="width:40px;height:40px;padding:0;border-radius:50%;background:var(--yello);color:#000;border:none;cursor:pointer;font-size:20px;">📞</button>
                                    </div>
                                </div>
                            </div>
                            <small id="headerAlias" style="color:var(--yello)"></small>
                        </div>
                    </div>
                    <div class="messages" id="msgBox" style="flex:1;min-height:0;"></div>
                    <!-- File preview bar (shown when file selected) -->
                    <div id="filePreviewBar">
                        <span>📎</span>
                        <span class="fpb-name" id="fpbName"></span>
                        <button class="fpb-clear" onclick="clearFileSelection()" title="Убрать файл">✕</button>
                    </div>
                    <!-- Upload progress bar -->
                    <div id="chatUploadProgress">
                        <span id="cupFileName" style="font-size:12px;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:120px;"></span>
                        <div class="cup-bar-track"><div class="cup-bar-fill" id="cupBarFill"></div></div>
                        <span class="cup-pct" id="cupPct">0%</span>
                        <button class="cup-cancel" id="cupCancelBtn" title="Отменить загрузку">✕</button>
                    </div>
                    <div class="input-bar">
                        <label class="icon-btn" title="Прикрепить файл (макс. 100 МБ)">📎<input type="file" id="fileInp" hidden accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.7z,.txt,.csv"></label>
                        <div class="icon-btn" onclick="toggleEmojiPicker()">😊</div>
                        <input type="text" id="msgInp" placeholder="Напишите сообщение...">
                        <button id="sendBtn">➤</button>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="volume-indicator" id="volumeIndicator">
            <span>🎤</span>
            <div class="volume-bar"><div class="volume-fill" id="volumeFill"></div></div>
        </div>
        
        <!-- SETTINGS MODAL -->
        <div id="settingsModal">
            <div class="modal-content">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px;">
                    <h2 style="color:var(--yello);margin:0;">Настройки</h2>
                    <span onclick="document.getElementById('settingsModal').style.display='none'" style="cursor:pointer;font-size:20px;opacity:0.6;">✕</span>
                </div>
                <div class="settings-tabs">
                    <button class="settings-tab active" data-tab="account" onclick="switchSettingsTab('account')">Аккаунт</button>
                    <button class="settings-tab" data-tab="profile" onclick="switchSettingsTab('profile')">Профиль</button>
                    <button class="settings-tab" data-tab="appearance" onclick="switchSettingsTab('appearance')">Вид</button>
                    <button class="settings-tab" data-tab="notifications" onclick="switchSettingsTab('notifications')">Уведомления</button>
                    <button class="settings-tab" data-tab="sessions" onclick="switchSettingsTab('sessions');loadSessions();loadKickedList()">Сессии</button>
                </div>

                <!-- Account Section -->
                <div class="settings-section active" data-section="account">
                    <div class="set-label">Информация</div>
                    <div style="padding:12px;background:var(--gray);border-radius:12px;font-size:13px;color:var(--text-muted);margin-bottom:5px;">
                        <b style="color:var(--text);" id="accAlias"></b><br>
                        <span id="accName"></span>
                    </div>
                    <button onclick="logout()" style="background:var(--gray);color:var(--text);margin-top:10px;">🚪 Выйти из аккаунта</button>

                    <button class="delete-account-btn" onclick="showDeleteConfirm()">🗑️ Удалить Аккаунт</button>

                    <div id="deleteConfirmArea">
                        <p>Чтобы подтвердить, напишите: <b style="color:#ff5252;">Да, я хочу</b></p>
                        <input type="text" id="deleteConfirmInput" placeholder="Да, я хочу" autocomplete="off">
                        <button id="deleteConfirmSubmit" onclick="confirmDeleteAccount()">Удалить навсегда</button>
                    </div>
                </div>

                <!-- Profile Section -->
                <div class="settings-section" data-section="profile">
                    <center id="setAvWrap" style="margin-bottom:10px;"></center>
                    <input type="file" id="avInp" hidden accept="image/*" onchange="previewAvatar(this)">
                    <p onclick="document.getElementById('avInp').click()" style="cursor:pointer;color:var(--yello);text-align:center;margin:0 0 10px;">📷 Сменить фото</p>
                    
                    <!-- Avatar Upload Progress Bar -->
                    <div class="upload-progress-wrap" id="avatarProgressWrap">
                        <div class="upload-progress-track">
                            <div class="upload-progress-fill" id="avatarProgressFill"></div>
                        </div>
                        <div class="upload-progress-text" id="avatarProgressText">0%</div>
                    </div>
                    
                    <div class="set-label">Отображаемое имя</div>
                    <input type="text" id="setName" placeholder="Ваше имя">
                    
                    <div class="set-label">О себе</div>
                    <input type="text" id="setBio" placeholder="Расскажите о себе..." maxlength="150">
                    <div style="font-size:11px;color:var(--text-muted);margin-top:3px;">До 150 символов</div>
                    
                    <button onclick="saveSettings()" style="margin-top:15px;">💾 Сохранить</button>
                </div>
                
                <!-- Appearance Section -->
                <div class="settings-section" data-section="appearance">
                    <div class="set-label">Тема</div>
                    <div class="theme-grid">
                        <div class="theme-option" data-theme="dark" onclick="selectTheme('dark')">
                            <div class="theme-option-preview theme-dark"></div>
                            <div class="theme-option-label">Тёмная</div>
                        </div>
                        <div class="theme-option" data-theme="light" onclick="selectTheme('light')">
                            <div class="theme-option-preview theme-light"></div>
                            <div class="theme-option-label">Светлая</div>
                        </div>
                        <div class="theme-option" data-theme="yello" onclick="selectTheme('yello')">
                            <div class="theme-option-preview theme-yello"></div>
                            <div class="theme-option-label">Жёлтая</div>
                        </div>
                    </div>
                    
                    <div class="set-label">Размер шрифта</div>
                    <div class="font-size-options">
                        <div class="font-size-opt" data-size="small" onclick="selectFontSize('small')" style="font-size:13px;">A</div>
                        <div class="font-size-opt" data-size="medium" onclick="selectFontSize('medium')" style="font-size:15px;">A</div>
                        <div class="font-size-opt" data-size="large" onclick="selectFontSize('large')" style="font-size:18px;">A</div>
                    </div>
                </div>
                
                <!-- Notifications Section -->
                <div class="settings-section" data-section="notifications">
                    <div class="toggle-row">
                        <div>
                            <div class="toggle-label">Уведомления браузера</div>
                            <div class="toggle-sub">Звонки и сообщения вне сайта</div>
                        </div>
                        <label class="toggle">
                            <input type="checkbox" id="notifToggle" onchange="toggleNotifications(this.checked)">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <div style="margin-top:15px;padding:12px;background:var(--gray);border-radius:12px;font-size:13px;color:var(--text-muted);">
                        💡 Уведомления нужны для получения входящих звонков, когда вы не на странице
                    </div>
                </div>
                <!-- Sessions Section -->
                <div class="settings-section" data-section="sessions">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                        <div class="set-label" style="margin:0;">Активные сессии</div>
                        <button id="kickAllSessionsBtn" onclick="kickAllSessions()" style="width:auto;padding:7px 14px;font-size:12px;background:#e53935;color:#fff;border-radius:10px;margin:0;display:flex;align-items:center;gap:6px;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2.2"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg> Кикнуть всех</button>
                    </div>
                    <div id="sessionsLoading" style="text-align:center;color:var(--text-muted);font-size:13px;padding:20px 0;">Загрузка...</div>
                    <div id="sessionsList" style="display:none;"></div>
                    
                    <!-- Kicked / Blacklist section -->
                    <div style="margin-top:20px;">
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                            <div class="set-label" style="margin:0;color:#ff7070;">🚫 Заблокированные устройства</div>
                            <button onclick="loadKickedList()" style="width:auto;padding:5px 10px;font-size:11px;background:var(--gray);color:var(--text);border-radius:8px;margin:0;">↻ Обновить</button>
                        </div>
                        <div style="font-size:12px;color:var(--text-muted);margin-bottom:10px;">Устройства, кикнутые из аккаунта. Они не смогут войти, пока вы их не разблокируете.</div>
                        <div id="kickedListContainer"></div>
                    </div>
                </div>
            </div>
        </div>
        <div id="reaction-menu">
            <span class="react-btn" onclick="sendReact('👍')" title="Лайк"><svg width="26" height="26" viewBox="0 0 40 40"><path d="M10 38 L10 20 L17 20 L20 8 Q21 4 24 6 Q27 8 24 16 L32 16 Q36 16 36 20 Q36 23 33 24 Q35 24 35 27 Q35 30 32 31 Q33 31 33 34 Q33 37 28 37 L14 37 Q10 37 10 34Z" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/><rect x="4" y="19" width="8" height="19" rx="2" fill="#c8a000"/></svg></span>
            <span class="react-btn" onclick="sendReact('❤️')" title="Сердце"><svg width="26" height="26" viewBox="0 0 40 40"><path d="M20 35 C20 35 4 24 4 13 C4 7 9 3 14 4 C17 4 19 6 20 8 C21 6 23 4 26 4 C31 3 36 7 36 13 C36 24 20 35 20 35Z" fill="#FF4757" stroke="#c0002a" stroke-width="1.2"/></svg></span>
            <span class="react-btn" onclick="sendReact('😂')" title="Смех"><svg width="26" height="26" viewBox="0 0 40 40"><circle cx="20" cy="20" r="18" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/><path d="M12 15 Q14 12 16 15" stroke="#333" stroke-width="1.5" fill="none"/><path d="M24 15 Q26 12 28 15" stroke="#333" stroke-width="1.5" fill="none"/><path d="M11 24 Q20 34 29 24" stroke="#333" stroke-width="2.2" fill="none" stroke-linecap="round"/></svg></span>
            <span class="react-btn" onclick="sendReact('🔥')" title="Огонь"><svg width="26" height="26" viewBox="0 0 40 40"><path d="M20 38 C10 38 5 30 8 22 C10 16 14 14 13 8 C16 12 15 16 17 18 C17 12 21 6 20 2 C26 8 28 14 25 20 C27 18 28 14 30 16 C33 22 34 30 28 35 C26 37 23 38 20 38Z" fill="#FF6B35"/><path d="M20 36 C14 36 11 30 13 25 C15 21 17 20 18 24 C18 20 21 16 22 20 C24 24 22 30 20 36Z" fill="#FFD93D"/></svg></span>
            <span class="react-btn" onclick="sendReact('😮')" title="Удивлён"><svg width="26" height="26" viewBox="0 0 40 40"><circle cx="20" cy="20" r="18" fill="#FFD93D" stroke="#c8a000" stroke-width="1.2"/><circle cx="14" cy="17" r="2.2" fill="#333"/><circle cx="26" cy="17" r="2.2" fill="#333"/><ellipse cx="20" cy="27" rx="4" ry="5" fill="#333"/></svg></span>
            <span onclick="document.getElementById('btnMoreReactions').click()" style="font-size:16px;background:#444;width:28px;height:28px;display:flex;align-items:center;justify-content:center;border-radius:50%;cursor:pointer;color:white;font-weight:bold;">+</span>
            <span id="deleteBtnContainer" style="display:none;">
                <button class="delete-btn" onclick="deleteMessage()">Удалить</button>
            </span>
        </div>
        <button id="btnMoreReactions" style="display:none;"></button>
        
        <!-- EMOJI GRID -->
        <div id="emojiFullList" onclick="if(event.target==this)this.style.display='none'">
            <div class="modal-content">
                <h3 style="color:var(--yello);margin-top:0;">Выберите эмодзи</h3>
                <div class="emoji-grid" id="emojiGrid"></div>
            </div>
        </div>
        
        <!-- DIAMOND GIFT MODAL -->
        <div id="diamondGiftModal" onclick="if(event.target==this)closeDiamondGift()">
            <div class="diamond-gift-panel">
                <span class="dg-close" onclick="closeDiamondGift()">✕</span>
                <div class="dg-gem-anim">
                    <svg viewBox="0 0 90 90" width="90" height="90" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="dgg1" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" style="stop-color:#a8edff"/>
                                <stop offset="40%" style="stop-color:#5bc8f5"/>
                                <stop offset="100%" style="stop-color:#0080c0"/>
                            </linearGradient>
                            <linearGradient id="dgg2" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" style="stop-color:#d0f4ff;stop-opacity:0.95"/>
                                <stop offset="100%" style="stop-color:#7dd6f0;stop-opacity:0.8"/>
                            </linearGradient>
                            <linearGradient id="dgg3" x1="100%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" style="stop-color:#003c6e"/>
                                <stop offset="100%" style="stop-color:#0060a0"/>
                            </linearGradient>
                            <filter id="dggl">
                                <feGaussianBlur stdDeviation="2.5" result="blur"/>
                                <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                            </filter>
                        </defs>
                        <polygon points="45,85 9,38 45,52" fill="url(#dgg3)" opacity="0.95"/>
                        <polygon points="45,85 81,38 45,52" fill="url(#dgg3)" opacity="0.8"/>
                        <polygon points="45,8 18,38 45,52 72,38" fill="url(#dgg1)" filter="url(#dggl)"/>
                        <polygon points="9,38 18,38 45,8" fill="url(#dgg2)" opacity="0.9"/>
                        <polygon points="81,38 72,38 45,8" fill="url(#dgg1)" opacity="0.7"/>
                        <polygon points="18,30 72,30 81,38 9,38" fill="#cff0ff" opacity="0.6"/>
                        <polygon points="35,17 45,8 55,17 45,30" fill="white" opacity="0.55"/>
                    </svg>
                </div>
                <div class="dg-title">Подарить алмазы</div>
                <div class="dg-subtitle" id="dgSubtitle">Выберите сумму для отправки</div>
                <div class="dg-presets">
                    <div class="dg-preset" onclick="selectDgPreset(50)">💎 50</div>
                    <div class="dg-preset" onclick="selectDgPreset(100)">💎 100</div>
                    <div class="dg-preset" onclick="selectDgPreset(150)">💎 150</div>
                    <div class="dg-preset" onclick="selectDgPreset(200)">💎 200</div>
                </div>
                <div class="dg-custom-row">
                    <input type="number" id="dgCustomInput" placeholder="Своё число (макс. 100 000)" min="1" max="100000" oninput="onDgCustomInput()">
                </div>
                <button class="dg-send-btn" onclick="sendDiamonds()">💎 Отправить алмазы</button>
                <div class="dg-balance-note" id="dgBalanceNote"></div>
            </div>
        </div>

        <!-- GIFT SHOP MODAL -->
        <div id="giftShopModal" onclick="if(event.target==this)closeGiftShop()">
            <div class="gift-shop-panel">
                <div class="gift-shop-title">🎁 Магазин подарков</div>
                <div class="gift-shop-sub" id="giftShopSub">Выберите подарок для отправки</div>
                <div class="gift-tabs">
                    <div class="gift-tab active diamonds-tab" id="giftTabDiamonds" onclick="switchGiftTab('diamonds')">💎 Алмазы</div>
                    <div class="gift-tab" id="giftTabRegular" onclick="switchGiftTab('regular')">Подарки</div>
                    <div class="gift-tab" id="giftTabNft" onclick="switchGiftTab('nft')">NFT 🏅</div>
                </div>

                <!-- Diamonds panel -->
                <div id="giftDiamondsPanel">
                    <div class="dg-presets" style="margin-bottom:14px;">
                        <div class="dg-preset" onclick="selectDgPresetInShop(50)">💎 50</div>
                        <div class="dg-preset" onclick="selectDgPresetInShop(100)">💎 100</div>
                        <div class="dg-preset" onclick="selectDgPresetInShop(150)">💎 150</div>
                        <div class="dg-preset" onclick="selectDgPresetInShop(200)">💎 200</div>
                    </div>
                    <div class="dg-custom-row">
                        <input type="number" id="dgShopCustomInput" placeholder="Своё число (макс. 100 000)" min="1" max="100000" oninput="onDgShopCustomInput()">
                    </div>
                    <button class="dg-send-btn" id="dgShopSendBtn" onclick="sendDiamondsFromShop()">💎 Отправить алмазы</button>
                </div>

                <!-- Gift grid panel -->
                <div id="giftGridPanel" style="display:none;">
                    <div class="gift-grid" id="giftGrid"></div>
                    <div class="gift-send-row">
                        <button class="gift-send-btn" id="giftSendBtn" onclick="sendGift()" disabled>Выбрать подарок</button>
                    </div>
                </div>

                <div class="gift-balance" id="giftBalance"></div>
            </div>
        </div>

        <!-- WALLPAPER MODAL -->
        <div id="wallpaperModal" onclick="if(event.target==this)closeWallpaperModal()">
            <div class="wp-panel">
                <span class="dg-close" onclick="closeWallpaperModal()">✕</span>
                <div class="wp-title">🖼 Обои чата</div>
                <div id="wpPreviewWrap" style="position:relative;display:none;margin-bottom:12px;">
                    <img id="wpPreviewImg" class="wp-preview" alt="Предпросмотр" style="display:block;margin-bottom:0;">
                    <div id="wpDimOverlay" style="position:absolute;inset:0;border-radius:14px;background:rgba(0,0,0,0);pointer-events:none;transition:background 0.15s;"></div>
                </div>
                <div id="wpDimRow" style="display:none;margin-bottom:14px;">
                    <div style="font-size:12px;color:#888;margin-bottom:6px;display:flex;justify-content:space-between;">
                        <span>Затемнение</span><span id="wpDimLabel">0%</span>
                    </div>
                    <input type="range" id="wpDimSlider" min="0" max="80" value="0" step="5"
                        style="width:100%;accent-color:#7de4ff;height:4px;cursor:pointer;"
                        oninput="onWpDimChange(this.value)">
                    <div style="display:flex;justify-content:space-between;font-size:10px;color:#555;margin-top:3px;">
                        <span>Нет</span><span>Макс</span>
                    </div>
                </div>
                <input type="file" id="wpFileInp" accept="image/*" hidden onchange="previewWallpaper(this)">
                <button class="wp-btn" onclick="document.getElementById('wpFileInp').click()">📁 Выбрать фото с устройства</button>
                <button class="wp-btn wp-btn-send" id="wpSendBtn" onclick="sendWallpaper()" style="display:none;">📤 Поделиться обоями с собеседником</button>
                <button class="wp-btn" id="wpApplyBtn" onclick="applyWallpaperLocal()" style="display:none;">✅ Применить только у себя</button>
                <button class="wp-btn wp-btn-clear" onclick="clearWallpaper()">🗑 Убрать обои</button>
            </div>
        </div>

        <!-- USER PROFILE MODAL -->
        <div id="userProfileModal" onclick="if(event.target==this)this.style.display='none'">
            <div class="user-profile-panel"></div>
        </div>
        
        <div id="mediaFull" onclick="if(event.target==this||event.target.classList.contains('media-full-actions')||event.target===document.getElementById('mediaFull'))closeFull()">
        </div>
        
        <!-- VIDEO PLAYER -->
        <div id="videoPlayer" class="video-player-container">
            <div class="video-player">
                <video id="playerVideo" src="" onclick="playerPlayPause()"></video>
                <div class="player-controls">
                    <button onclick="playerPlayPause()" id="playerPlayBtn" title="Играть/Пауза">▶</button>
                    <div class="progress-bar" id="playerProgressBar" onclick="playerSeek(event)">
                        <div class="progress-fill" id="playerProgress"></div>
                    </div>
                    <span id="playerTime">0:00 / 0:00</span>
                    <button onclick="playerMute()" id="playerMuteBtn" title="Звук">🔊</button>
                    <button onclick="playerFullscreen()" title="Полный экран">⛶</button>
                    <button onclick="playerDownload()" title="Скачать" style="background:var(--yello);color:#000;">↓</button>
                    <button onclick="closePlayer()" title="Закрыть" style="background:#444;">✕</button>
                </div>
            </div>
        </div>
        
        <div id="callContainer" class="call-container"></div>
        
        <!-- ACTIVE CALL -->
        <div id="activeCallModal" class="call-active" style="display:none;">
            <div id="videoCallArea" class="video-call-area">
                <video id="remoteVideo" autoplay playsinline></video>
                <video id="localVideo" autoplay playsinline muted></video>
            </div>
            <div id="activeCallAvatar" class="call-avatar"></div>
            <h2 id="activeCallName"></h2>
            <div class="call-nickname" id="activeCallNickname"></div>
            <div class="call-timer" id="callTimer">00:00</div>
            <button class="enable-cam-btn" id="enableCamBtn" onclick="enableCamera()" title="Включить камеру">📷 Включить камеру</button>
            <div class="call-controls">
                <button class="call-btn" id="muteCallBtn" onclick="toggleMute()" style="background:var(--gray);">🎤</button>
                <button id="camToggleBtn" onclick="toggleCamera()" title="Камера">📹</button>
                <button class="call-btn decline-call" onclick="endActiveCall()">✕</button>
            </div>
        </div>
        
        <div id="notificationPermission" class="notification-permission" style="display:none;">
            <h3>Уведомления</h3>
            <p>Разрешите уведомления, чтобы получать звонки и сообщения, когда вы не на сайте.</p>
            <button onclick="requestNotificationPermission()">Разрешить</button>
            <button onclick="document.getElementById('notificationPermission').style.display='none'" style="background:#333;color:#fff;margin-left:5px;width:auto;padding:10px 16px;">Позже</button>
        </div>

        <!-- CREATE CHANNEL/GROUP MODAL -->
        <div id="createChannelModal" onclick="if(event.target==this)this.style.display='none'">
            <div class="create-channel-card">
                <h3 style="color:var(--yello);margin-top:0;">✏️ Новый канал или группа</h3>
                <div class="create-type-toggle">
                    <button id="createTypeBtnChannel" class="create-type-btn active" onclick="setCreateType('channel')">📢 Канал</button>
                    <button id="createTypeBtnGroup" class="create-type-btn" onclick="setCreateType('group')">👥 Группа</button>
                </div>
                <div id="createChType" data-type="channel" style="display:none;"></div>
                <div class="set-label">Название *</div>
                <input type="text" id="createChName" placeholder="Название канала или группы">
                <div class="set-label">Описание</div>
                <input type="text" id="createChDesc" placeholder="Кратко о чём канал...">
                <div id="createUsernameRow">
                    <div class="set-label">Username канала (только для каналов)</div>
                    <input type="text" id="createChUsername" placeholder="например: mychannel">
                    <div style="font-size:11px;color:var(--text-muted);margin-top:3px;">Должен быть уникальным. Для групп генерируется автоматически.</div>
                </div>
                <button id="createChSubmit" onclick="submitCreateChannel()" style="margin-top:15px;">Создать</button>
                <button onclick="document.getElementById('createChannelModal').style.display='none'" style="background:var(--gray);color:var(--text);margin-top:8px;">Отмена</button>
            </div>
        </div>
        
        <!-- CHANNEL SETTINGS MODAL -->
        <div id="channelSettingsModal" onclick="if(event.target==this)this.style.display='none'">
            <div class="modal-content"></div>
        </div>
        
        <!-- КОСМО-ПОДПИСКА кнопка -->
        <!-- NEW SESSION ALERT -->
        <div id="newSessionAlert" onclick="openSettingsToSessions()">
            <div class="nsa-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#e53935" stroke-width="2"/><path d="M12 7v5l3 3" stroke="#e53935" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="nsa-text">
                <div class="nsa-title">Новый вход в аккаунт!</div>
                <div class="nsa-sub" id="newSessionAlertSub">Проверьте сессии в настройках</div>
            </div>
            <button class="nsa-close" onclick="event.stopPropagation();hideNewSessionAlert()">✕</button>
        </div>

        <button id="cosmoBtn" onclick="document.getElementById('cosmoModal').style.display='flex'">✦ Космо-Подписка</button>

        <!-- КОСМО-ПОДПИСКА модалка -->
        <div id="cosmoModal" onclick="if(event.target==this)this.style.display='none'">
            <div class="cosmo-card">
                <button class="cosmo-close" onclick="document.getElementById('cosmoModal').style.display='none'">✕</button>
                <div class="cosmo-title">✦ Космо-Подписка</div>
                <div class="cosmo-subtitle">Скоро будет доступна · Следите за обновлениями</div>
                <div class="cosmo-feature"><span class="ci">🌌</span> Уникальные космические темы оформления</div>
                <div class="cosmo-feature"><span class="ci">✨</span> Анимированный аватар с эффектами</div>
                <div class="cosmo-feature"><span class="ci">🚀</span> Приоритетная доставка сообщений</div>
                <div class="cosmo-feature"><span class="ci">🔮</span> Эксклюзивные эмодзи-реакции</div>
                <div class="cosmo-feature"><span class="ci">🛡️</span> Расширенная защита аккаунта</div>
                <div class="cosmo-feature"><span class="ci">📊</span> Статистика переписки и активности</div>
                <div class="cosmo-feature"><span class="ci">🌠</span> Значок «Космо» в профиле</div>
                <div class="cosmo-price">от <b>299 ₽</b> / месяц</div>
                <button class="cosmo-buy-btn" disabled>🔒 Купить Космо-Подписку</button>
                <div class="cosmo-soon">Функция находится в разработке</div>
            </div>
        </div>`;
    }
    
    function previewAvatar(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = (e) => {
                const wrap = document.getElementById('setAvWrap');
                if (wrap) wrap.innerHTML = `<div style="width:80px;height:80px;border-radius:50%;overflow:hidden;border:3px solid var(--yello);margin:0 auto;"><img src="${e.target.result}" style="width:100%;height:100%;object-fit:cover;"></div>`;
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    function toggleNotifications(enabled) {
        if (enabled) requestNotificationPermission();
    }
    
    
    let _dgSelectedAmount = 0;

    
    const GIFT_CATALOGUE = [
        { id:'rose',    name:'Роза',        cost:10,    nft:false },
        { id:'star',    name:'Звезда',      cost:25,    nft:false },
        { id:'cake',    name:'Торт',        cost:50,    nft:false },
        { id:'rocket',  name:'Ракета',      cost:100,   nft:false },
        { id:'crown',   name:'Корона',      cost:250,   nft:false },
        { id:'trophy',  name:'Кубок',       cost:500,   nft:false },
        { id:'nft_gem',       name:'Кристалл NFT',    cost:1000,  nft:true },
        { id:'nft_dragon',    name:'Дракон NFT',      cost:2500,  nft:true },
        { id:'nft_phantom',   name:'Призрак NFT',     cost:5000,  nft:true },
        { id:'nft_shadowcat', name:'Тёмный Кот NFT',  cost:10000, nft:true },
    ];
    let _selectedGiftId = null;
    let _giftTab = 'regular';

    function getGiftSvg(id, size = 64) {
        const s = size;
        const svgs = {
            rose: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="32" cy="26" r="14" fill="#e8335a" opacity="0.9"/>
                <ellipse cx="32" cy="24" rx="10" ry="8" fill="#ff6b8a"/>
                <ellipse cx="28" cy="22" rx="5" ry="6" fill="#ff8fa3" opacity="0.7"/>
                <ellipse cx="36" cy="23" rx="4" ry="5" fill="#ff8fa3" opacity="0.5"/>
                <path d="M30 40 Q32 58 32 58 Q32 58 34 40" stroke="#3aad5e" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <ellipse cx="26" cy="48" rx="6" ry="4" fill="#3aad5e" transform="rotate(-30 26 48)"/>
                <ellipse cx="38" cy="46" rx="6" ry="4" fill="#3aad5e" transform="rotate(30 38 46)"/>
            </svg>`,
            star: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <polygon points="32,6 38,24 58,24 43,36 49,54 32,43 15,54 21,36 6,24 26,24" fill="#ffd700"/>
                <polygon points="32,6 38,24 58,24 43,36 49,54 32,43 15,54 21,36 6,24 26,24" fill="url(#starG)" opacity="0.5"/>
                <defs><linearGradient id="starG" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#fff" stop-opacity="0.8"/><stop offset="100%" stop-color="#ff8c00" stop-opacity="0"/></linearGradient></defs>
                <polygon points="32,16 36,26 47,26 38,33 41,43 32,37 23,43 26,33 17,26 28,26" fill="#fff8" opacity="0.25"/>
            </svg>`,
            cake: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="10" y="36" width="44" height="20" rx="6" fill="#f9a03c"/>
                <rect x="14" y="28" width="36" height="12" rx="5" fill="#fc6c8f"/>
                <rect x="10" y="36" width="44" height="6" rx="3" fill="#fff" opacity="0.25"/>
                <circle cx="22" cy="27" r="3" fill="#ff3366" opacity="0.6"/>
                <circle cx="32" cy="27" r="3" fill="#ff3366" opacity="0.6"/>
                <circle cx="42" cy="27" r="3" fill="#ff3366" opacity="0.6"/>
                <rect x="21" y="16" width="3" height="12" rx="1.5" fill="#ffe066"/>
                <rect x="31" y="16" width="3" height="12" rx="1.5" fill="#ffe066"/>
                <rect x="41" y="16" width="3" height="12" rx="1.5" fill="#ffe066"/>
                <ellipse cx="22" cy="15" rx="3" ry="5" fill="#ff6600" opacity="0.9"/>
                <ellipse cx="32" cy="15" rx="3" ry="5" fill="#ff9900" opacity="0.9"/>
                <ellipse cx="42" cy="15" rx="3" ry="5" fill="#ff4400" opacity="0.9"/>
            </svg>`,
            rocket: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M32 8 C38 14 42 24 42 36 L22 36 C22 24 26 14 32 8Z" fill="#546dff"/>
                <path d="M32 8 C28 14 24 22 24 30 L32 30 Z" fill="#8899ff" opacity="0.6"/>
                <ellipse cx="32" cy="25" rx="5" ry="5" fill="#a8d8ff" opacity="0.7"/>
                <path d="M22 36 L16 44 L22 42 Z" fill="#ff4444"/>
                <path d="M42 36 L48 44 L42 42 Z" fill="#ff4444"/>
                <rect x="28" y="36" width="8" height="10" rx="2" fill="#334"/>
                <ellipse cx="32" cy="48" rx="6" ry="4" fill="#ff8800" opacity="0.9"/>
                <ellipse cx="32" cy="50" rx="4" ry="5" fill="#ffcc00" opacity="0.7"/>
            </svg>`,
            crown: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M8 48 L12 24 L24 38 L32 14 L40 38 L52 24 L56 48 Z" fill="#ffd700"/>
                <path d="M8 48 L56 48 L54 54 L10 54 Z" fill="#ffaa00"/>
                <circle cx="32" cy="14" r="5" fill="#ff3366"/>
                <circle cx="12" cy="24" r="4" fill="#3399ff"/>
                <circle cx="52" cy="24" r="4" fill="#3399ff"/>
                <circle cx="20" cy="50" r="3" fill="#ff3366" opacity="0.7"/>
                <circle cx="32" cy="50" r="3" fill="#3399ff" opacity="0.7"/>
                <circle cx="44" cy="50" r="3" fill="#ff3366" opacity="0.7"/>
                <path d="M8 48 L12 24 L24 38" fill="#ffe066" opacity="0.3"/>
            </svg>`,
            trophy: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M20 10 L44 10 L42 32 Q32 40 22 32 Z" fill="#ffd700"/>
                <path d="M20 10 L24 10 L22 30 Q20 24 20 10Z" fill="#fff" opacity="0.2"/>
                <rect x="29" y="38" width="6" height="12" fill="#e0a800"/>
                <rect x="22" y="50" width="20" height="6" rx="3" fill="#c47f00"/>
                <path d="M44 14 Q54 14 54 22 Q54 30 44 32" stroke="#ffd700" stroke-width="4" fill="none" stroke-linecap="round"/>
                <path d="M20 14 Q10 14 10 22 Q10 30 20 32" stroke="#ffd700" stroke-width="4" fill="none" stroke-linecap="round"/>
                <circle cx="32" cy="22" r="6" fill="#fff" opacity="0.25"/>
            </svg>`,
            nft_gem: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="gemG1" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#b87fff"/><stop offset="100%" stop-color="#4020c0"/></linearGradient>
                    <linearGradient id="gemG2" x1="1" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#ff80ff"/><stop offset="100%" stop-color="#6030e0"/></linearGradient>
                    <filter id="gemGlow"><feGaussianBlur stdDeviation="2" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                </defs>
                <polygon points="32,56 6,28 32,40 58,28" fill="url(#gemG1)" opacity="0.9" filter="url(#gemGlow)"/>
                <polygon points="32,56 6,28 32,40" fill="#2010a0" opacity="0.7"/>
                <polygon points="32,56 58,28 32,40" fill="#3015b0" opacity="0.6"/>
                <polygon points="32,8 14,28 32,40 50,28" fill="url(#gemG2)" filter="url(#gemGlow)"/>
                <polygon points="6,28 14,28 32,8" fill="#e0c0ff" opacity="0.7"/>
                <polygon points="58,28 50,28 32,8" fill="#c090ff" opacity="0.6"/>
                <polygon points="24,16 32,8 40,16 32,26" fill="white" opacity="0.45"/>
                <circle cx="32" cy="8" r="4" fill="#fff" opacity="0.5"/>
            </svg>`,
            nft_dragon: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs><linearGradient id="drG" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#44ff88"/><stop offset="100%" stop-color="#0060a0"/></linearGradient></defs>
                <ellipse cx="32" cy="36" rx="16" ry="14" fill="#1a4a2a"/>
                <path d="M20 34 Q14 20 22 16 Q26 14 28 18 Q30 12 32 10 Q34 12 36 18 Q38 14 42 16 Q50 20 44 34" fill="#2a6a3a"/>
                <path d="M20 34 Q18 28 22 26 Q26 24 28 30" fill="#44aa55" opacity="0.5"/>
                <circle cx="26" cy="26" r="3.5" fill="#88ff44"/>
                <circle cx="38" cy="26" r="3.5" fill="#88ff44"/>
                <circle cx="26" cy="26" r="1.8" fill="#ff4400"/>
                <circle cx="38" cy="26" r="1.8" fill="#ff4400"/>
                <path d="M28 36 Q32 40 36 36" stroke="#44ff88" stroke-width="1.5" fill="none" stroke-linecap="round"/>
                <path d="M14 18 Q8 10 16 8 Q18 14 20 16 Z" fill="#2a6a3a"/>
                <path d="M50 18 Q56 10 48 8 Q46 14 44 16 Z" fill="#2a6a3a"/>
                <ellipse cx="32" cy="48" rx="10" ry="6" fill="#1a4a2a" opacity="0.7"/>
            </svg>`,
            nft_phantom: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <radialGradient id="phG" cx="50%" cy="40%" r="50%"><stop offset="0%" stop-color="#8844cc"/><stop offset="100%" stop-color="#110022" stop-opacity="0.9"/></radialGradient>
                    <filter id="phGlow"><feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                </defs>
                <path d="M16 56 Q16 30 32 10 Q48 30 48 56 Q44 52 40 56 Q36 52 32 56 Q28 52 24 56 Q20 52 16 56 Z" fill="url(#phG)" filter="url(#phGlow)"/>
                <ellipse cx="26" cy="36" rx="4" ry="5" fill="#cc88ff" opacity="0.9"/>
                <ellipse cx="38" cy="36" rx="4" ry="5" fill="#cc88ff" opacity="0.9"/>
                <ellipse cx="26" cy="37" rx="2" ry="3" fill="#000"/>
                <ellipse cx="38" cy="37" rx="2" ry="3" fill="#000"/>
                <circle cx="25" cy="35" r="1" fill="#fff" opacity="0.7"/>
                <circle cx="37" cy="35" r="1" fill="#fff" opacity="0.7"/>
                <path d="M27 46 Q32 50 37 46" stroke="#cc88ff" stroke-width="1.5" fill="none" stroke-linecap="round"/>
                <circle cx="32" cy="10" r="4" fill="#fff" opacity="0.2"/>
            </svg>`,
            nft_shadowcat: `<svg width="${s}" height="${s}" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <radialGradient id="catBg" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="#1a1a2e"/><stop offset="100%" stop-color="#0a0a14"/></radialGradient>
                    <radialGradient id="catBody" cx="40%" cy="40%" r="60%"><stop offset="0%" stop-color="#2a2a3a"/><stop offset="100%" stop-color="#0d0d18"/></radialGradient>
                    <filter id="catGlow"><feGaussianBlur stdDeviation="2.5" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                    <filter id="eyeGlow"><feGaussianBlur stdDeviation="1.5" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                </defs>
                <!-- dark atmospheric background -->
                <circle cx="32" cy="32" r="30" fill="url(#catBg)"/>
                <!-- subtle paw prints in bg -->
                <circle cx="12" cy="14" r="2" fill="#ffffff" opacity="0.04"/>
                <circle cx="9" cy="10" r="1.2" fill="#ffffff" opacity="0.04"/>
                <circle cx="14" cy="9" r="1.2" fill="#ffffff" opacity="0.04"/>
                <circle cx="50" cy="50" r="2" fill="#ffffff" opacity="0.04"/>
                <circle cx="47" cy="46" r="1.2" fill="#ffffff" opacity="0.04"/>
                <circle cx="53" cy="47" r="1.2" fill="#ffffff" opacity="0.04"/>
                <!-- arched cat body -->
                <ellipse cx="32" cy="42" rx="14" ry="10" fill="url(#catBody)" filter="url(#catGlow)"/>
                <!-- arch on back -->
                <path d="M18 42 Q20 28 32 26 Q44 28 46 42" fill="url(#catBody)" filter="url(#catGlow)"/>
                <!-- head -->
                <ellipse cx="32" cy="27" rx="10" ry="9" fill="url(#catBody)" filter="url(#catGlow)"/>
                <!-- ears -->
                <polygon points="23,20 20,10 28,18" fill="#1a1a28"/>
                <polygon points="24,19 22,12 27,18" fill="#2a1828" opacity="0.7"/>
                <polygon points="41,20 44,10 36,18" fill="#1a1a28"/>
                <polygon points="40,19 42,12 37,18" fill="#2a1828" opacity="0.7"/>
                <!-- tail -->
                <path d="M46 44 Q56 38 56 30 Q56 24 52 26" stroke="#1a1a28" stroke-width="4" fill="none" stroke-linecap="round" filter="url(#catGlow)"/>
                <!-- eyes - glowing yellow-green -->
                <ellipse cx="27" cy="27" rx="4" ry="4.5" fill="#e8e8d0" filter="url(#eyeGlow)"/>
                <ellipse cx="37" cy="27" rx="4" ry="4.5" fill="#e8e8d0" filter="url(#eyeGlow)"/>
                <ellipse cx="27" cy="27.5" rx="1.8" ry="3.2" fill="#0a0a0a"/>
                <ellipse cx="37" cy="27.5" rx="1.8" ry="3.2" fill="#0a0a0a"/>
                <!-- shine on eyes -->
                <circle cx="25.5" cy="25.5" r="0.9" fill="white" opacity="0.8"/>
                <circle cx="35.5" cy="25.5" r="0.9" fill="white" opacity="0.8"/>
                <!-- subtle highlight on body -->
                <ellipse cx="30" cy="36" rx="6" ry="4" fill="white" opacity="0.03"/>
            </svg>`,
        };
        return svgs[id] || `<svg width="${s}" height="${s}" viewBox="0 0 64 64"><text x="32" y="40" text-anchor="middle" font-size="36">🎁</text></svg>`;
    }

    let _dgShopSelectedAmount = 0;
    let _nftCooldowns = {}; 

    function openGiftShop() {
        if (!currentTarget) return;
        _selectedGiftId = null;
        _dgShopSelectedAmount = 0;
        const sub = document.getElementById('giftShopSub');
        if (sub) sub.textContent = `Получатель: ${currentTargetUser?.name || ''}`;
        switchGiftTab('diamonds');
        document.getElementById('giftShopModal').style.display = 'flex';
    }

    function closeGiftShop() {
        document.getElementById('giftShopModal').style.display = 'none';
    }

    function switchGiftTab(tab) {
        _giftTab = tab;
        _selectedGiftId = null;
        _dgShopSelectedAmount = 0;
        document.querySelectorAll('.gift-tab').forEach(t => t.classList.remove('active'));
        const tabEl = document.getElementById(
            tab === 'diamonds' ? 'giftTabDiamonds' :
            tab === 'regular'  ? 'giftTabRegular' : 'giftTabNft'
        );
        if (tabEl) tabEl.classList.add('active');

        
        const dPanel = document.getElementById('giftDiamondsPanel');
        const gPanel = document.getElementById('giftGridPanel');
        if (dPanel) dPanel.style.display = tab === 'diamonds' ? '' : 'none';
        if (gPanel) gPanel.style.display = tab !== 'diamonds' ? '' : 'none';

        
        document.querySelectorAll('.dg-preset').forEach(p => p.classList.remove('active'));
        const inp = document.getElementById('dgShopCustomInput');
        if (inp) inp.value = '';
        const dgBtn = document.getElementById('dgShopSendBtn');
        if (dgBtn) dgBtn.textContent = '💎 Отправить алмазы';

        const isLongtime = MY_ALIAS?.toLowerCase() === '@longtime';
        const bal = document.getElementById('giftBalance');
        if (bal) bal.textContent = isLongtime ? '∞ алмазов' : `Ваш баланс: ${MY_DIAMONDS.toLocaleString('ru-RU')} 💎`;

        if (tab !== 'diamonds') renderGiftGrid();
        if (tab === 'nft') loadNftCooldowns();
    }

    function selectDgPresetInShop(val) {
        _dgShopSelectedAmount = val;
        document.getElementById('dgShopCustomInput').value = '';
        document.querySelectorAll('.dg-preset').forEach(p => {
            p.classList.toggle('active', parseInt(p.textContent.replace(/\D/g,'')) === val);
        });
    }

    function onDgShopCustomInput() {
        _dgShopSelectedAmount = 0;
        document.querySelectorAll('.dg-preset').forEach(p => p.classList.remove('active'));
    }

    async function sendDiamondsFromShop() {
        const customVal = parseInt(document.getElementById('dgShopCustomInput')?.value);
        const amount = customVal > 0 ? customVal : _dgShopSelectedAmount;
        if (!amount || amount < 1) { alert('Выберите сумму'); return; }
        if (amount > 100000) { alert('Максимум 100 000 алмазов'); return; }
        const isLongtime = MY_ALIAS?.toLowerCase() === '@longtime';
        if (!isLongtime && MY_DIAMONDS < amount) { alert('Недостаточно алмазов на балансе'); return; }
        const btn = document.getElementById('dgShopSendBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Отправка...'; }
        const r = await api('send_diamonds', '', { to_id: currentTarget, amount });
        if (btn) { btn.disabled = false; btn.textContent = '💎 Отправить алмазы'; }
        if (r.success) {
            if (!isLongtime && r.new_balance !== null && r.new_balance !== undefined) {
                MY_DIAMONDS = r.new_balance;
                updateDiamondBalance();
            }
            closeGiftShop();
            fetchMessages();
        } else {
            alert(r.error || 'Ошибка отправки');
        }
    }

    async function loadNftCooldowns() {
        try {
            const data = await api('get_nft_cooldowns', '');
            if (data && typeof data === 'object' && !data.error) {
                _nftCooldowns = data;
            } else {
                _nftCooldowns = {};
            }
        } catch(e) { _nftCooldowns = {}; }
        renderGiftGrid();
        
        if (Object.keys(_nftCooldowns).length > 0) {
            clearInterval(window._nftCooldownInterval);
            window._nftCooldownInterval = setInterval(() => {
                const now = Math.floor(Date.now() / 1000);
                let anyActive = false;
                for (const id in _nftCooldowns) {
                    const rem = _nftCooldowns[id].unlock_at - now;
                    if (rem > 0) { _nftCooldowns[id].remaining = rem; anyActive = true; }
                    else delete _nftCooldowns[id];
                }
                if (_giftTab === 'nft') renderGiftGrid();
                if (!anyActive) clearInterval(window._nftCooldownInterval);
            }, 1000);
        }
    }

    function formatCooldownTime(seconds) {
        const h = Math.floor(seconds / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        if (h > 0) return `${h}ч ${String(m).padStart(2,'0')}м ${String(s).padStart(2,'0')}с`;
        if (m > 0) return `${m}м ${String(s).padStart(2,'0')}с`;
        return `${s}с`;
    }

    function renderGiftGrid() {
        const grid = document.getElementById('giftGrid');
        if (!grid) return;
        const items = GIFT_CATALOGUE.filter(g => _giftTab === 'nft' ? g.nft : !g.nft);
        const now = Math.floor(Date.now() / 1000);
        grid.innerHTML = items.map(g => {
            const cd = g.nft ? _nftCooldowns[g.id] : null;
            const isLocked = cd && (cd.unlock_at - now) > 0;
            const rem = isLocked ? (cd.unlock_at - now) : 0;
            if (isLocked) {
                return `
                <div class="gift-card nft-card nft-locked" title="Недоступно: уже куплено">
                    <div class="nft-badge">NFT</div>
                    <div class="nft-lock-overlay">
                        <div class="nft-lock-icon">🔒</div>
                        <div class="nft-lock-timer" data-gift-id="${g.id}">${formatCooldownTime(rem)}</div>
                        <div class="nft-lock-label">Уже куплен</div>
                    </div>
                    ${getGiftSvg(g.id, 64)}
                    <div class="gift-card-name">${g.name}</div>
                    <div class="gift-card-cost">${g.cost.toLocaleString('ru-RU')} 💎</div>
                </div>`;
            }
            return `
            <div class="gift-card ${g.nft ? 'nft-card' : ''} ${_selectedGiftId === g.id ? 'selected' : ''}" onclick="selectGift('${g.id}')">
                ${g.nft ? '<div class="nft-badge">NFT</div>' : ''}
                ${getGiftSvg(g.id, 64)}
                <div class="gift-card-name">${g.name}</div>
                <div class="gift-card-cost">${g.cost.toLocaleString('ru-RU')} 💎</div>
            </div>`;
        }).join('');
        const btn = document.getElementById('giftSendBtn');
        if (btn) {
            btn.disabled = !_selectedGiftId;
            btn.textContent = _selectedGiftId ? `🎁 Отправить` : 'Выбрать подарок';
        }
    }

    function selectGift(id) {
        _selectedGiftId = id;
        renderGiftGrid();
        const gift = GIFT_CATALOGUE.find(g => g.id === id);
        const btn = document.getElementById('giftSendBtn');
        if (btn && gift) {
            btn.disabled = false;
            btn.textContent = `🎁 Подарить «${gift.name}» — ${gift.cost.toLocaleString('ru-RU')} 💎`;
        }
    }

    async function sendGift() {
        if (!_selectedGiftId || !currentTarget) return;
        const gift = GIFT_CATALOGUE.find(g => g.id === _selectedGiftId);
        if (!gift) return;
        const isLongtime = MY_ALIAS?.toLowerCase() === '@longtime';
        if (!isLongtime && MY_DIAMONDS < gift.cost) {
            alert('Недостаточно алмазов на балансе'); return;
        }
        const btn = document.getElementById('giftSendBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Отправка...'; }
        const r = await api('send_gift', '', { to_id: currentTarget, gift_id: _selectedGiftId });
        if (btn) { btn.disabled = false; }
        if (r.success) {
            if (!isLongtime && r.new_balance !== null && r.new_balance !== undefined) {
                MY_DIAMONDS = r.new_balance;
                updateDiamondBalance();
            }
            closeGiftShop();
            fetchMessages();
        } else {
            alert(r.error || 'Ошибка отправки');
            if (btn) btn.textContent = `🎁 Подарить «${gift.name}»`;
        }
    }

    function openDiamondGift() {
        if (!currentTarget) return;
        _dgSelectedAmount = 0;
        document.getElementById('dgCustomInput').value = '';
        document.querySelectorAll('.dg-preset').forEach(p => p.classList.remove('active'));
        const isLongtime = MY_ALIAS?.toLowerCase() === '@longtime';
        const balNote = document.getElementById('dgBalanceNote');
        if (balNote) balNote.textContent = isLongtime ? '∞ алмазов (безлимитный счёт)' : `Ваш баланс: ${MY_DIAMONDS.toLocaleString('ru-RU')} 💎`;
        const sub = document.getElementById('dgSubtitle');
        if (sub) sub.textContent = `Получатель: ${currentTargetUser?.name || ''}`;
        document.getElementById('diamondGiftModal').style.display = 'flex';
    }

    function closeDiamondGift() {
        document.getElementById('diamondGiftModal').style.display = 'none';
    }

    function selectDgPreset(val) {
        _dgSelectedAmount = val;
        document.getElementById('dgCustomInput').value = '';
        document.querySelectorAll('.dg-preset').forEach(p => {
            p.classList.toggle('active', parseInt(p.textContent.replace(/\D/g,'')) === val);
        });
    }

    function onDgCustomInput() {
        _dgSelectedAmount = 0;
        document.querySelectorAll('.dg-preset').forEach(p => p.classList.remove('active'));
    }

    async function sendDiamonds() {
        const customVal = parseInt(document.getElementById('dgCustomInput').value);
        const amount = customVal > 0 ? customVal : _dgSelectedAmount;
        if (!amount || amount < 1) { alert('Выберите сумму'); return; }
        if (amount > 100000) { alert('Максимум 100 000 алмазов'); return; }
        const isLongtime = MY_ALIAS?.toLowerCase() === '@longtime';
        if (!isLongtime && MY_DIAMONDS < amount) { alert('Недостаточно алмазов на балансе'); return; }

        const btn = document.querySelector('.dg-send-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Отправка...'; }

        const r = await api('send_diamonds', '', { to_id: currentTarget, amount });

        if (btn) { btn.disabled = false; btn.textContent = '💎 Отправить алмазы'; }

        if (r.success) {
            if (!isLongtime && r.new_balance !== null && r.new_balance !== undefined) {
                MY_DIAMONDS = r.new_balance;
                updateDiamondBalance();
            }
            closeDiamondGift();
            fetchMessages();
        } else {
            alert(r.error || 'Ошибка отправки');
        }
    }

    
    let _wpSelectedFile = null;

    function openWallpaperModal() {
        _wpSelectedFile = null;
        document.getElementById('wpPreviewImg').style.display = 'none';
        const wpWrap = document.getElementById('wpPreviewWrap');
        if (wpWrap) wpWrap.style.display = 'none';
        document.getElementById('wpFileInp').value = '';
        document.getElementById('wpSendBtn').style.display = 'none';
        document.getElementById('wpApplyBtn').style.display = 'none';
        const dimRow = document.getElementById('wpDimRow');
        if (dimRow) dimRow.style.display = 'none';
        const dimSlider = document.getElementById('wpDimSlider');
        if (dimSlider) dimSlider.value = 0;
        const dimLabel = document.getElementById('wpDimLabel');
        if (dimLabel) dimLabel.textContent = '0%';
        const overlay = document.getElementById('wpDimOverlay');
        if (overlay) overlay.style.background = 'rgba(0,0,0,0)';
        document.getElementById('wallpaperModal').style.display = 'flex';
    }

    function closeWallpaperModal() {
        document.getElementById('wallpaperModal').style.display = 'none';
    }

    function previewWallpaper(input) {
        const file = input.files[0];
        if (!file) return;
        _wpSelectedFile = file;
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('wpPreviewImg');
            img.src = e.target.result;
            img.style.display = 'block';
            const wpWrap = document.getElementById('wpPreviewWrap');
            if (wpWrap) wpWrap.style.display = 'block';
            const dimRow = document.getElementById('wpDimRow');
            if (dimRow) dimRow.style.display = 'block';
            const dimSlider = document.getElementById('wpDimSlider');
            if (dimSlider) { dimSlider.value = 0; onWpDimChange(0); }
            document.getElementById('wpSendBtn').style.display = 'block';
            document.getElementById('wpApplyBtn').style.display = 'block';
        };
        reader.readAsDataURL(file);
    }

    function onWpDimChange(val) {
        const v = parseInt(val);
        const label = document.getElementById('wpDimLabel');
        if (label) label.textContent = v + '%';
        const overlay = document.getElementById('wpDimOverlay');
        if (overlay) overlay.style.background = 'rgba(0,0,0,' + (v / 100).toFixed(2) + ')';
    }

    async function sendWallpaper() {
        if (!_wpSelectedFile || !currentTarget) return;
        const btn = document.getElementById('wpSendBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Отправка...'; }

        const fd = new FormData();
        fd.append('wallpaper', _wpSelectedFile);
        fd.append('to_id', currentTarget);
        const dimVal = parseInt(document.getElementById('wpDimSlider')?.value || 0);
        fd.append('dim', dimVal);

        const r = await fetch('?action=set_wallpaper', {
            method: 'POST',
            body: fd,
            headers: { 'X-User-Id': MY_ID }
        }).then(res => res.json()).catch(() => ({}));

        if (btn) { btn.disabled = false; btn.textContent = '📤 Поделиться обоями с собеседником'; }

        if (r.success) {
            
            applyWallpaperLocal();
            closeWallpaperModal();
            fetchMessages();
        } else {
            alert(r.error || 'Ошибка загрузки');
        }
    }

    function applyWallpaperLocal() {
        const previewImg = document.getElementById('wpPreviewImg');
        if (!_wpSelectedFile && !(previewImg && previewImg.src)) return;
        const src = previewImg ? previewImg.src : '';
        if (!src) return;
        const dimVal = parseInt(document.getElementById('wpDimSlider')?.value || 0);
        const msgBox = document.getElementById('msgBox');
        if (msgBox) {
            applyWallpaperToChatBox(msgBox, src, dimVal);
        }
        if (currentTarget) {
            try {
                const wpData = JSON.stringify({ src: src, dim: dimVal });
                localStorage.setItem('wp_' + MY_ID + '_' + currentTarget, wpData);
            } catch(e) {}
        }
        closeWallpaperModal();
    }

    function applyWallpaperToChatBox(msgBox, src, dimVal) {
        msgBox.style.backgroundImage = "url('" + src + "')";
        msgBox.style.backgroundSize = 'cover';
        msgBox.style.backgroundPosition = 'center';
        msgBox.classList.add('has-wallpaper');
        if (dimVal > 0) {
            msgBox.style.setProperty('--wp-dim', 'rgba(0,0,0,' + (dimVal / 100).toFixed(2) + ')');
        } else {
            msgBox.style.removeProperty('--wp-dim');
        }
    }

    function acceptWallpaper(file, dim) {
        const url = '?action=get_file&path=' + encodeURIComponent('yello_media/' + file);
        const dimVal = parseInt(dim || 0);
        const msgBox = document.getElementById('msgBox');
        if (msgBox) {
            applyWallpaperToChatBox(msgBox, url, dimVal);
        }
        if (currentTarget) {
            try {
                const wpData = JSON.stringify({ src: url, dim: dimVal });
                localStorage.setItem('wp_' + MY_ID + '_' + currentTarget, wpData);
            } catch(e) {}
        }
    }

    function clearWallpaper() {
        const msgBox = document.getElementById('msgBox');
        if (msgBox) {
            msgBox.style.backgroundImage = '';
            msgBox.classList.remove('has-wallpaper');
        }
        if (currentTarget) {
            try { localStorage.removeItem('wp_' + MY_ID + '_' + currentTarget); } catch(e) {}
        }
        closeWallpaperModal();
    }

    function loadChatWallpaper(partnerId) {
        const msgBox = document.getElementById('msgBox');
        if (!msgBox) return;
        try {
            const saved = localStorage.getItem('wp_' + MY_ID + '_' + partnerId);
            if (saved) {
                let src = saved, dimVal = 0;
                try {
                    const parsed = JSON.parse(saved);
                    if (parsed && parsed.src) { src = parsed.src; dimVal = parseInt(parsed.dim || 0); }
                } catch(e) {  }
                applyWallpaperToChatBox(msgBox, src, dimVal);
            } else {
                msgBox.style.backgroundImage = '';
                msgBox.style.removeProperty('--wp-dim');
                msgBox.classList.remove('has-wallpaper');
            }
        } catch(e) {
            msgBox.style.backgroundImage = '';
            msgBox.classList.remove('has-wallpaper');
        }
    }

    function updateDiamondBalance() {
        const countEl = document.getElementById('diamondCount');
        if (!countEl) return;
        const isLongtime = MY_ALIAS && MY_ALIAS.toLowerCase() === '@longtime';
        if (isLongtime) {
            countEl.textContent = '∞';
            countEl.style.fontSize = '16px';
        } else {
            countEl.textContent = MY_DIAMONDS || 0;
            countEl.style.fontSize = '13px';
        }
    }
    
    function renderApp() {
        const root = document.getElementById('appRoot');
        if (!root) return;
        if (Storage.isLoggedIn() && MY_ID) {
            root.innerHTML = renderMainApp();
            setupAppEventListeners();
            startAppIntervals();
            updateDiamondBalance();
        } else {
            const showReg = new URLSearchParams(window.location.search).get('reg') === '1';
            root.innerHTML = renderAuthForm(showReg);
            setupAuthEventListeners(showReg);
        }
    }
    
    function setupAppEventListeners() {
        document.getElementById('sendBtn')?.addEventListener('click', send);
        document.getElementById('msgInp')?.addEventListener('keydown', e => { if (e.key === 'Enter') send(); });
        document.getElementById('btnMoreReactions')?.addEventListener('click', () => {
            emojiPurpose = 'reaction';
            document.getElementById('reaction-menu').style.display = 'none';
            openEmojiGrid();
        });
        
        
        document.getElementById('fileInp')?.addEventListener('change', function() {
            const f = this.files[0];
            if (!f) { clearFileSelection(); return; }
            if (f.size > 100 * 1024 * 1024) {
                alert('Файл слишком большой. Максимум 100 МБ.');
                this.value = '';
                return;
            }
            const bar = document.getElementById('filePreviewBar');
            const nameEl = document.getElementById('fpbName');
            if (bar && nameEl) {
                nameEl.textContent = f.name;
                bar.style.display = 'flex';
            }
            
            const inp = document.getElementById('msgInp');
            if (inp) inp.placeholder = 'Подпись к файлу (необязательно)...';
        });
        
        window.onclick = (e) => {
            const rm = document.getElementById('reaction-menu');
            if (rm?.style.display === 'flex' && !rm.contains(e.target)) rm.style.display = 'none';
        };
        
        
        const nt = document.getElementById('notifToggle');
        if (nt && 'Notification' in window) nt.checked = Notification.permission === 'granted';
        
        
        document.addEventListener('DOMContentLoaded', () => FontSizes.load());
    }
    
    function setupAuthEventListeners(showReg) {
        const aliasInput = document.getElementById('aliasInput');
        if (aliasInput) {
            aliasInput.oninput = function() { if (!this.value.startsWith('@')) this.value = '@' + this.value.replace(/@/g, ''); };
            aliasInput.onkeydown = function(e) { if (e.key === 'Backspace' && this.selectionStart <= 1) e.preventDefault(); };
        }
        document.getElementById('authSubmitBtn')?.addEventListener('click', async () => {
            const alias = document.getElementById('aliasInput')?.value || '';
            const password = document.getElementById('passwordInput')?.value || '';
            if (showReg) {
                const displayName = document.getElementById('displayNameInput')?.value || '';
                const realName = document.getElementById('realNameInput')?.value || '';
                if (!await register(alias, displayName, realName, password)) alert('Ошибка регистрации! Псевдоним уже занят.');
            } else {
                if (!await login(alias, password)) alert('Ошибка входа! Неверный псевдоним или пароль.');
            }
        });
        document.getElementById('toggleAuthMode')?.addEventListener('click', e => {
            e.preventDefault();
            const url = new URL(window.location.href);
            if (!showReg) url.searchParams.set('reg', '1'); else url.searchParams.delete('reg');
            window.history.pushState({}, '', url);
            renderApp();
        });
    }
    
    
    
    const _knownMsgIds = {};
    let _msgNotifReady = false; 

    function checkNewMessageNotifications(chats) {
        if ('Notification' in window && Notification.permission !== 'granted') return;
        if (document.hasFocus()) {
            
            chats.forEach(u => {
                const mid = parseInt(u.last_msg_id) || 0;
                if (mid > 0) _knownMsgIds[u.id] = Math.max(_knownMsgIds[u.id] || 0, mid);
            });
            _msgNotifReady = true;
            return;
        }

        chats.forEach(u => {
            const mid = parseInt(u.last_msg_id) || 0;
            if (!mid) return;
            const prev = _knownMsgIds[u.id] || 0;
            if (_msgNotifReady && mid > prev && u.last_msg) {
                
                
                
                const isActiveChat = String(currentTarget) === String(u.id);
                if (!isActiveChat) {
                    const displayName = u.display_name || u.alias || 'Пользователь';
                    const alias = u.alias || '';
                    const tag = `msg-${u.id}`;
                    const avatarUrl = (u.avatar && u.avatar !== 'default.png') ? `yello_media/${u.avatar}` : 'favicon.png';
                    const n = new Notification(displayName + (alias && alias !== displayName ? ' (' + alias + ')' : ''), {
                        body: formatLastMsg(u.last_msg, u.id) || u.last_msg,
                        icon: avatarUrl,
                        tag: tag,
                        renotify: true,
                    });
                    n.onclick = () => {
                        window.focus();
                        openChat(u.id, displayName, alias, u.avatar || 'default.png', u.last_seen || 0, false, u.bio || '', u.verified || 0);
                        n.close();
                    };
                    setTimeout(() => n.close(), 8000);
                }
            }
            _knownMsgIds[u.id] = Math.max(prev, mid);
        });
        _msgNotifReady = true;
    }

    
    let _sessionPollSince = Math.floor(Date.now() / 1000) - 5;
    let _sessionAlertTimer = null;

    function showNewSessionAlert(ip, ua) {
        const alert = document.getElementById('newSessionAlert');
        const sub = document.getElementById('newSessionAlertSub');
        if (!alert) return;
        if (sub) {
            const browser = parseUserAgent(ua);
            sub.textContent = `${ip} · ${browser} — Проверьте сессии в настройках`;
        }
        alert.classList.add('show');
        if (_sessionAlertTimer) clearTimeout(_sessionAlertTimer);
        _sessionAlertTimer = setTimeout(() => hideNewSessionAlert(), 8000);
    }

    function hideNewSessionAlert() {
        const alert = document.getElementById('newSessionAlert');
        if (alert) alert.classList.remove('show');
    }

    function openSettingsToSessions() {
        hideNewSessionAlert();
        openSettings();
        setTimeout(() => { switchSettingsTab('sessions'); loadSessions(); loadKickedList(); }, 100);
    }

    async function pollNewSessions() {
        if (!MY_ID) return;
        try {
            const r = await api('check_new_sessions', `&since=${_sessionPollSince}`);
            _sessionPollSince = Math.floor(Date.now() / 1000);
            if (r && Array.isArray(r.sessions) && r.sessions.length > 0) {
                const s = r.sessions[0];
                showNewSessionAlert(s.ip_address, s.user_agent);
            }
        } catch(e) {}
    }

    function startAppIntervals() {
        setInterval(() => api('ping'), 3000);
        setInterval(updateChats, 3000);
        setInterval(checkCalls, 2000);
        setInterval(updateChannelList, 8000);
        setInterval(pollNewSessions, 15000);
        updateChats();
        checkCalls();
        updateChannelList();
        
        setTimeout(pollNewSessions, 3000);
        
        if ('Notification' in window && Notification.permission === 'default') {
            setTimeout(() => { document.getElementById('notificationPermission').style.display = 'block'; }, 2000);
        }
        if ('Notification' in window && Notification.permission === 'granted') registerServiceWorker();
    }
    
    
    let _sidebarTab = 'chats';
    function switchSidebarTab(tab) {
        _sidebarTab = tab;
        document.getElementById('tabChats')?.classList.toggle('active', tab === 'chats');
        document.getElementById('tabChannels')?.classList.toggle('active', tab === 'channels');
        const chatList = document.getElementById('chatList');
        const channelList = document.getElementById('channelList');
        const searchWrap = document.getElementById('searchWrap');
        const channelSearchWrap = document.getElementById('channelSearchWrap');
        if (chatList) chatList.style.display = tab === 'chats' ? '' : 'none';
        if (channelList) channelList.style.display = tab === 'channels' ? '' : 'none';
        if (searchWrap) searchWrap.style.display = tab === 'chats' ? '' : 'none';
        if (channelSearchWrap) channelSearchWrap.style.display = tab === 'channels' ? '' : 'none';
        if (tab === 'channels') updateChannelList();
    }
    
    
    let _channels = [];
    async function updateChannelList() {
        const list = document.getElementById('channelList');
        if (!list) return;
        const data = await api('fetch_channels');
        if (!Array.isArray(data)) return;
        _channels = data;
        
        list.innerHTML = `
            <div style="padding:10px;">
                <button onclick="openCreateChannelModal()" style="width:100%;padding:12px;border-radius:14px;font-size:14px;font-weight:700;background:rgba(255,255,0,0.1);color:var(--yello);border:2px dashed rgba(255,255,0,0.3);cursor:pointer;margin:0;">+ Создать канал или группу</button>
            </div>
        ` + data.map(ch => {
            const icon = ch.type === 'group'
                ? `<svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="9" cy="8" r="3" fill="var(--yello)"/><circle cx="15" cy="8" r="3" fill="var(--yello)" opacity="0.6"/><path d="M3 19C3 15.686 5.686 13 9 13C10.5 13 11.9 13.6 13 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M12 19C12 15.686 14.686 13 18 13" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round" opacity="0.6"/></svg>`
                : `<svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M3 8.5L9 6V18L3 15.5V8.5Z" fill="var(--yello)" stroke="var(--yello)" stroke-width="1" stroke-linejoin="round"/><rect x="9" y="6" width="4" height="12" rx="1" fill="var(--yello)"/><path d="M13 9.5C14.3 10 15 10.9 15 12C15 13.1 14.3 14 13 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M13 7C15.8 7.8 17.5 9.7 17.5 12C17.5 14.3 15.8 16.2 13 17" stroke="var(--yello)" stroke-width="1.5" stroke-linecap="round" opacity="0.55"/></svg>`;
            const typeBadge = ch.type === 'group'
                ? `<span class="channel-type-badge badge-group">Группа</span>`
                : `<span class="channel-type-badge badge-channel">Канал</span>`;
            const isPinned = ch.username === 'longtime_channel';
            const isAdmin = ch.role === 'admin';
            const memberCount = ch.member_count || 0;
            const lastMsg = ch.last_msg ? `<span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(ch.last_msg)}</span>` : `<span>${memberCount} подписчиков</span>`;
            return `<div class="channel-item" onclick="openChannel(${ch.id})">
                <div class="channel-avatar">${icon}</div>
                <div class="channel-info">
                    <div class="channel-name">${escapeHtml(ch.name)} ${isPinned ? '📌' : ''}</div>
                    <div class="channel-meta">
                        ${typeBadge}
                        ${lastMsg}
                    </div>
                </div>
                ${isAdmin ? '<span style="font-size:11px;color:var(--text-muted);">✏️</span>' : ''}
            </div>`;
        }).join('') || '<div style="padding:20px;text-align:center;color:#666;">Нет каналов</div>';
    }
    
    function searchChannels() {
        const searchInput = document.getElementById('channelSearch');
        const list = document.getElementById('channelList');
        if (!searchInput || !list) return;
        
        const query = searchInput.value.toLowerCase().trim();
        const filtered = _channels.filter(ch => {
            if (!query) return true;
            
            const username = (ch.username || '').toLowerCase();
            const usernameWithAt = '@' + username;
            const queryWithAt = query.startsWith('@') ? query : '@' + query;
            const queryWithoutAt = query.startsWith('@') ? query.slice(1) : query;
            
            return username.includes(queryWithoutAt) || usernameWithAt.includes(query);
        });
        
        if (!filtered.length && query) {
            list.innerHTML = `<div style="padding:20px;text-align:center;color:#666;">Каналы не найдены</div>`;
            return;
        }
        
        const html = `
            <div style="padding:10px;">
                <button onclick="openCreateChannelModal()" style="width:100%;padding:12px;border-radius:14px;font-size:14px;font-weight:700;background:rgba(255,255,0,0.1);color:var(--yello);border:2px dashed rgba(255,255,0,0.3);cursor:pointer;margin:0;">+ Создать канал или группу</button>
            </div>
        ` + filtered.map(ch => {
            const icon = ch.type === 'group'
                ? `<svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="9" cy="8" r="3" fill="var(--yello)"/><circle cx="15" cy="8" r="3" fill="var(--yello)" opacity="0.6"/><path d="M3 19C3 15.686 5.686 13 9 13C10.5 13 11.9 13.6 13 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M12 19C12 15.686 14.686 13 18 13" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round" opacity="0.6"/></svg>`
                : `<svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M3 8.5L9 6V18L3 15.5V8.5Z" fill="var(--yello)" stroke="var(--yello)" stroke-width="1" stroke-linejoin="round"/><rect x="9" y="6" width="4" height="12" rx="1" fill="var(--yello)"/><path d="M13 9.5C14.3 10 15 10.9 15 12C15 13.1 14.3 14 13 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M13 7C15.8 7.8 17.5 9.7 17.5 12C17.5 14.3 15.8 16.2 13 17" stroke="var(--yello)" stroke-width="1.5" stroke-linecap="round" opacity="0.55"/></svg>`;
            const typeBadge = ch.type === 'group'
                ? `<span class="channel-type-badge badge-group">Группа</span>`
                : `<span class="channel-type-badge badge-channel">Канал</span>`;
            const isPinned = ch.username === 'longtime_channel';
            const isAdmin = ch.role === 'admin';
            const memberCount = ch.member_count || 0;
            const lastMsg = ch.last_msg ? `<span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(ch.last_msg)}</span>` : `<span>${memberCount} подписчиков</span>`;
            const usernameDisplay = ch.username ? `<div style="font-size:11px;color:var(--text-muted);">@${escapeHtml(ch.username)}</div>` : '';
            return `<div class="channel-item" onclick="openChannel(${ch.id})">
                <div class="channel-avatar">${icon}</div>
                <div class="channel-info">
                    <div class="channel-name">${escapeHtml(ch.name)} ${isPinned ? '📌' : ''}</div>
                    <div class="channel-meta">
                        ${typeBadge}
                        ${lastMsg}
                    </div>
                    ${usernameDisplay}
                </div>
                ${isAdmin ? '<span style="font-size:11px;color:var(--text-muted);">✏️</span>' : ''}
            </div>`;
        }).join('');
        
        list.innerHTML = html || '<div style="padding:20px;text-align:center;color:#666;">Нет каналов</div>';
    }
    
    
    let _currentChannel = null;
    let _channelInterval = null;
    
    async function openChannel(channelId) {
        
        const data = await api('fetch_channel_messages', `&channel_id=${channelId}`);
        _currentChannel = channelId;
        
        const ch = data.channel || {};
        const msgs = data.messages || [];
        const memberCount = data.member_count || 0;
        const isMember = data.is_member;
        const myRole = data.my_role || data.role;
        
        const isAdmin = myRole === 'admin' || myRole === 'owner' || MY_ALIAS?.toLowerCase() === '@longtime';
        const isChannel = ch.type === 'channel';
        const icon = isChannel ? `<svg width="26" height="26" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M3 8.5L9 6V18L3 15.5V8.5Z" fill="var(--yello)" stroke="var(--yello)" stroke-width="1.5" stroke-linejoin="round"/><rect x="9" y="6" width="5" height="12" rx="1" fill="var(--yello)"/><path d="M14 9.5C15.5 10 16.5 11 16.5 12C16.5 13 15.5 14 14 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M14 7C17 7.8 19 9.7 19 12C19 14.3 17 16.2 14 17" stroke="var(--yello)" stroke-width="1.5" stroke-linecap="round" opacity="0.6"/></svg>` : `<svg width="26" height="26" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="9" cy="8" r="3" fill="var(--yello)"/><circle cx="15" cy="8" r="3" fill="var(--yello)" opacity="0.7"/><path d="M3 19C3 15.686 5.686 13 9 13C10.5 13 11.9 13.6 13 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round"/><path d="M12 19C12 15.686 14.686 13 18 13C19.5 13 20.9 13.6 22 14.5" stroke="var(--yello)" stroke-width="1.8" stroke-linecap="round" opacity="0.7"/></svg>`;
        const isPinned = ch.username === 'longtime_channel';
        
        const main = document.getElementById('chatWindow');
        if (main) {
            if (window.innerWidth <= 800) main.classList.add('active');
            document.getElementById('noChat').style.display = 'none';
            document.getElementById('chatActive').style.display = 'none';
            
            let channelView = document.getElementById('channelView');
            if (!channelView) {
                channelView = document.createElement('div');
                channelView.id = 'channelView';
                channelView.className = 'channel-view';
                main.appendChild(channelView);
            }
            
            
            const settingsSvg = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M11 4H4C3.44772 4 3 4.44772 3 5V20C3 20.5523 3.44772 21 4 21H19C19.5523 21 20 20.5523 20 20V13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M18.5 2.5C19.3284 1.67157 20.6716 1.67157 21.5 2.5C22.3284 3.32843 22.3284 4.67157 21.5 5.5L12 15L8 16L9 12L18.5 2.5Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
            
            
            const settingsBtn = isAdmin
                ? `<button onclick="openChannelSettings(${channelId})" class="ch-edit-btn" title="Редактировать канал">${settingsSvg}</button>`
                : '';

            const subInfo = isChannel
                ? `<div class="subscriber-count"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="4" fill="currentColor" opacity="0.7"/><path d="M4 20C4 16.686 7.134 14 11 14H13C16.866 14 20 16.686 20 20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg> <strong>${memberCount}</strong> подписчиков</div>`
                : `<div class="subscriber-count"><svg width="14" height="14" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="4" fill="currentColor" opacity="0.7"/><path d="M4 20C4 16.686 7.134 14 11 14H13C16.866 14 20 16.686 20 20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg> <strong>${memberCount}</strong> участников</div>`;
            
            const canPost = isChannel ? isAdmin : isMember;
            
            const msgsHtml = renderChannelMsgs(msgs, ch.type);
            
            const backSvg = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M19 12H5M5 12L12 19M5 12L12 5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
            const sendSvg = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M22 2L11 13M22 2L15 22L11 13L2 9L22 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
            
            channelView.innerHTML = `
                <div class="channel-header-info">
                    <button onclick="closeChannelView()" class="ch-back-btn" title="Назад">${backSvg}</button>
                    <div class="channel-header-av">${icon}</div>
                    <div style="flex:1;overflow:hidden;">
                        <div class="channel-header-title" style="display:flex;align-items:center;gap:6px;">
                            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(ch.name)}</span>
                            ${isPinned ? '<span style="font-size:12px;">📌</span>' : ''}
                            ${settingsBtn}
                        </div>
                        <div class="channel-header-sub">@${escapeHtml(ch.username || '')} · ${memberCount} ${isChannel ? 'подписчиков' : 'участников'}</div>
                    </div>
                </div>
                <div class="channel-msgs" id="channelMsgBox">${msgsHtml}</div>
                ${!isMember
                    ? `<div class="channel-join-bar">${subInfo}<button class="join-btn" onclick="joinChannel(${channelId})">Подписаться</button></div>`
                    : canPost
                        ? `<div class="channel-input-bar"><input type="text" id="chMsgInp" placeholder="${isChannel ? 'Написать в канал...' : 'Написать в группу...'}" onkeydown="if(event.key==='Enter')sendChannelMsg(${channelId})"><button onclick="sendChannelMsg(${channelId})" class="ch-send-btn" title="Отправить">${sendSvg}</button></div>`
                        : `<div class="channel-join-bar" style="justify-content:center;"><span style="color:var(--text-muted);font-size:13px;">Только администраторы могут писать в канал</span></div>`
                }
            `;
            
            const msgBox = document.getElementById('channelMsgBox');
            if (msgBox) msgBox.scrollTop = msgBox.scrollHeight;
            
            channelView.style.display = 'flex';
        }
        
        if (_channelInterval) clearInterval(_channelInterval);
        _channelInterval = setInterval(() => refreshChannelMsgs(channelId), 4000);
        document.getElementById('cosmoBtn')?.classList.add('chat-open');
    }
    
    function renderChannelMsgs(msgs, type) {
        if (!msgs || msgs.length === 0) return '<div style="text-align:center;padding:20px;color:#666;">Нет сообщений</div>';
        return msgs.map(m => {
            const isOwn = m.sender_id == MY_ID;
            const isSystem = m.is_system == 1 || m.msg_type === 'system' || m.msg_type === 'system_private';
            if (isSystem) {
                return `<div class="channel-msg system-msg">${escapeHtml(m.message)}</div>`;
            }
            const senderName = type === 'group' && !isOwn
                ? `<div class="channel-msg-sender">${escapeHtml(m.display_name || m.alias || 'Пользователь')}${getBadge(m.alias, m.verified)}</div>`
                : '';
            const time = m.timestamp ? m.timestamp.split(' ')[1]?.slice(0,5) || '' : '';

            let mediaContent = '';
            if (m.msg_type === 'photo' && m.file_path) {
                const rawPath = m.file_path.replace(/^\//, '');
                const fileUrl = `?action=get_file&path=${encodeURIComponent(rawPath)}`;
                const safePath = rawPath.replace(/'/g, "\\'");
                const caption = m.message ? `<div style="margin-top:6px;font-size:13px;">${escapeHtml(m.message)}</div>` : '';
                mediaContent = `<img src="${fileUrl}" class="media-preview" onclick="showFull('${safePath}','img')" style="max-width:100%;border-radius:10px;cursor:pointer;">${caption}`;
            } else if (m.msg_type === 'video' && m.file_path) {
                const rawPath = m.file_path.replace(/^\//, '');
                const fileUrl = `?action=get_file&path=${encodeURIComponent(rawPath)}`;
                const safePath = rawPath.replace(/'/g, "\\'");
                const fileName = rawPath.split('/').pop();
                const caption = m.message ? `<div style="font-size:13px;margin-top:5px;">${escapeHtml(m.message)}</div>` : '';
                mediaContent = `<div class="video-preview-container">
                    <video class="media-preview" onclick="openPlayer('${safePath}','${escapeHtml(fileName)}')" style="cursor:pointer;" preload="metadata">
                        <source src="${fileUrl}" type="video/mp4">
                    </video>${caption}</div>`;
            } else if (m.msg_type === 'file' && m.file_path) {
                let filePath = '', fileName = '';
                try { const meta = JSON.parse(m.file_path); filePath = (meta.path || m.file_path).replace(/^\//, ''); fileName = meta.name || filePath.split('/').pop(); }
                catch(e) { filePath = m.file_path.replace(/^\//, ''); fileName = filePath.split('/').pop(); }
                const fileUrl = `?action=get_file&path=${encodeURIComponent(filePath)}`;
                const ext = fileName.split('.').pop().toUpperCase();
                mediaContent = `<div class="file-msg-bubble">
                    <div class="file-msg-icon">${getFileIcon(ext)}</div>
                    <div class="file-msg-info"><div class="file-msg-name" title="${escapeHtml(fileName)}">${escapeHtml(fileName)}</div><div class="file-msg-size">${ext}</div></div>
                    <button class="file-dl-btn" onclick="downloadFile('${fileUrl}','${escapeHtml(fileName)}')" title="Скачать">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v13M5 16l7 7 7-7"/><line x1="3" y1="22" x2="21" y2="22"/></svg>
                    </button></div>`;
            } else if (m.msg_type === 'audio' && m.file_path) {
                let filePath = '', fileName = '';
                try { const meta = JSON.parse(m.file_path); filePath = (meta.path || m.file_path).replace(/^\//, ''); fileName = meta.name || filePath.split('/').pop(); }
                catch(e) { filePath = m.file_path.replace(/^\//, ''); fileName = filePath.split('/').pop(); }
                const audioId = 'chaud_' + m.id;
                const fileUrl = `?action=get_file&path=${encodeURIComponent(filePath)}`;
                mediaContent = `<div class="audio-msg">
                    <div class="audio-player-ui" id="ui_${audioId}">
                        <audio id="${audioId}" src="${fileUrl}" preload="metadata"></audio>
                        <button class="audio-play-btn" id="btn_${audioId}" onclick="audioToggle('${audioId}')">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="5,3 19,12 5,21"/></svg>
                        </button>
                        <div class="audio-track-wrap">
                            <div class="audio-track-name" title="${escapeHtml(fileName)}">${escapeHtml(fileName)}</div>
                            <div class="audio-progress-wrap" id="prog_${audioId}" onclick="audioSeek(event,'${audioId}')">
                                <div class="audio-progress-fill" id="fill_${audioId}"></div>
                            </div>
                            <div class="audio-time-row"><span id="cur_${audioId}">0:00</span><span id="dur_${audioId}">0:00</span></div>
                        </div>
                        <button class="audio-dl-btn" onclick="downloadFile('${fileUrl}','${escapeHtml(fileName)}')">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="${isOwn ? '#000' : 'var(--text)'}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v13M5 16l7 7 7-7"/><line x1="3" y1="22" x2="21" y2="22"/></svg>
                        </button>
                    </div></div>`;
            }

            return `<div class="channel-msg ${isOwn ? 'own' : 'other'}">
                ${senderName}
                ${mediaContent || escapeHtml(m.message || '')}
                <div class="channel-msg-time">${time}</div>
            </div>`;
        }).join('');
    }
    
    async function refreshChannelMsgs(channelId) {
        if (!_currentChannel || _currentChannel !== channelId) return;
        const data = await api('fetch_channel_messages', `&channel_id=${channelId}`);
        const box = document.getElementById('channelMsgBox');
        if (!box || !data.messages) return;
        const ch = data.channel || {};
        const wasAtBottom = box.scrollHeight - box.scrollTop <= box.clientHeight + 80;
        box.innerHTML = renderChannelMsgs(data.messages, ch.type);
        if (wasAtBottom) box.scrollTop = box.scrollHeight;
    }
    
    async function sendChannelMsg(channelId) {
        const inp = document.getElementById('chMsgInp');
        if (!inp || !inp.value.trim()) return;
        const msg = inp.value.trim();
        inp.value = '';
        await api('send_channel_message', '', { channel_id: channelId, message: msg });
        await refreshChannelMsgs(channelId);
    }
    
    async function joinChannel(channelId) {
        const r = await api('join_channel', '', { channel_id: channelId });
        if (r.success) {
            await openChannel(channelId);
            updateChannelList();
        } else alert(r.error || 'Ошибка вступления');
    }
    
    function closeChannelView() {
        if (_channelInterval) { clearInterval(_channelInterval); _channelInterval = null; }
        _currentChannel = null;
        const cv = document.getElementById('channelView');
        if (cv) cv.style.display = 'none';
        
        if (currentTarget) {
            document.getElementById('noChat').style.display = 'none';
            const chatActive = document.getElementById('chatActive');
            if (chatActive) chatActive.style.display = 'flex';
        } else {
            document.getElementById('noChat').style.display = '';
            if (window.innerWidth <= 800) document.getElementById('chatWindow')?.classList.remove('active');
            document.getElementById('cosmoBtn')?.classList.remove('chat-open');
        }
    }
    
    
    function openCreateChannelModal() {
        document.getElementById('createChannelModal').style.display = 'flex';
        document.getElementById('createChType').dataset.type = 'channel';
        updateCreateTypeUI();
    }
    
    function updateCreateTypeUI() {
        const type = document.getElementById('createChType')?.dataset.type || 'channel';
        document.getElementById('createTypeBtnChannel')?.classList.toggle('active', type === 'channel');
        document.getElementById('createTypeBtnGroup')?.classList.toggle('active', type === 'group');
        const usernameRow = document.getElementById('createUsernameRow');
        if (usernameRow) usernameRow.style.display = type === 'channel' ? '' : 'none';
    }
    
    function setCreateType(type) {
        const el = document.getElementById('createChType');
        if (el) el.dataset.type = type;
        updateCreateTypeUI();
    }
    
    async function submitCreateChannel() {
        const type = document.getElementById('createChType')?.dataset.type || 'channel';
        const name = document.getElementById('createChName')?.value.trim();
        const desc = document.getElementById('createChDesc')?.value.trim();
        const username = document.getElementById('createChUsername')?.value.trim();
        if (!name) { alert('Введите название'); return; }
        const btn = document.getElementById('createChSubmit');
        if (btn) { btn.disabled = true; btn.textContent = 'Создание...'; }
        const r = await api('create_channel', '', { type, name, description: desc, username });
        if (btn) { btn.disabled = false; btn.textContent = 'Создать'; }
        if (r.success) {
            document.getElementById('createChannelModal').style.display = 'none';
            document.getElementById('createChName').value = '';
            document.getElementById('createChDesc').value = '';
            if (document.getElementById('createChUsername')) document.getElementById('createChUsername').value = '';
            switchSidebarTab('channels');
            await updateChannelList();
            openChannel(r.channel_id);
        } else alert(r.error || 'Ошибка создания');
    }
    
    
    async function openChannelSettings(channelId) {
        
        const freshData = await api('fetch_channel_messages', `&channel_id=${channelId}`);
        const ch = freshData.channel || _channels.find(c => c.id == channelId) || {};
        const modal = document.getElementById('channelSettingsModal');
        if (!modal) return;
        
        const myDbRole = freshData.my_role || freshData.role;
        const isOwner = MY_ALIAS?.toLowerCase() === '@longtime' || myDbRole === 'admin' || myDbRole === 'owner';
        
        const linkBase = window.location.origin + window.location.pathname;
        const inviteUrl = ch.invite_link ? `${linkBase}?join=${ch.invite_link}` : '';

        const editSvg = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M11 4H4C3.45 4 3 4.45 3 5V20C3 20.55 3.45 21 4 21H19C19.55 21 20 20.55 20 20V13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M18.5 2.5C19.33 1.67 20.67 1.67 21.5 2.5S22.33 4.67 21.5 5.5L12 15L8 16L9 12L18.5 2.5Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
        const trashSvg = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><polyline points="3 6 5 6 21 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M19 6l-1 14H6L5 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M10 11v6M14 11v6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M9 6V4h6v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>`;
        const closeSvg = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>`;
        const clipSvg = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="9" y="9" width="13" height="13" rx="2" stroke="currentColor" stroke-width="2"/><path d="M5 15H4C2.9 15 2 14.1 2 13V4C2 2.9 2.9 2 4 2H13C14.1 2 15 2.9 15 4V5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>`;
        
        modal.querySelector('.modal-content').innerHTML = `
            <h3 style="color:var(--yello);margin-top:0;display:flex;align-items:center;gap:6px;">${editSvg} ${escapeHtml(ch.name || 'Настройки')}</h3>
            
            <div class="set-label">Название</div>
            <input type="text" id="chSetName" value="${escapeHtml(ch.name || '')}" placeholder="Название">
            
            <div class="set-label">Описание</div>
            <input type="text" id="chSetDesc" value="${escapeHtml(ch.description || '')}" placeholder="Описание">
            
            ${ch.type === 'channel' ? `
            <div class="set-label">Username канала</div>
            <input type="text" id="chSetUsername" value="${escapeHtml(ch.username || '')}" placeholder="username">
            ` : ''}
            
            <div class="set-label">Ссылка-приглашение</div>
            <div class="invite-link-box" onclick="copyInviteLink('${escapeHtml(inviteUrl)}')">
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(inviteUrl || 'Нет ссылки')}</span>
                <span style="flex-shrink:0;">${clipSvg}</span>
            </div>
            <small style="color:var(--text-muted);">Нажмите чтобы скопировать</small>
            
            <div class="set-label">Участники</div>
            <div id="chMembersList" style="max-height:200px;overflow-y:auto;"></div>
            
            <button onclick="saveChannelSettings(${channelId})" style="margin-top:15px;display:flex;align-items:center;justify-content:center;gap:6px;">${editSvg} Сохранить</button>
            <button onclick="document.getElementById('channelSettingsModal').style.display='none'" style="background:var(--gray);color:var(--text);margin-top:8px;display:flex;align-items:center;justify-content:center;gap:6px;">${closeSvg} Закрыть</button>
            ${isOwner ? `<button onclick="if(confirm('Удалить канал?'))deleteChannel(${channelId})" style="background:#e53935;color:#fff;margin-top:8px;display:flex;align-items:center;justify-content:center;gap:6px;">${trashSvg} Удалить</button>` : ''}
        `;
        modal.style.display = 'flex';
        
        
        const members = await api('fetch_channel_members', `&channel_id=${channelId}`);
        const membersList = document.getElementById('chMembersList');
        if (membersList && Array.isArray(members)) {
            membersList.innerHTML = members.map(m => `
                <div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border);">
                    ${getAvatarHtml(m.avatar, m.alias)}
                    <div style="flex:1;overflow:hidden;">
                        <div style="font-weight:700;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(m.display_name || m.alias)}${getBadge(m.alias, m.verified)}</div>
                        <div style="font-size:11px;color:var(--text-muted);">${escapeHtml(m.alias)} · ${m.role === 'admin' ? '👑 Админ' : 'Участник'}</div>
                    </div>
                    ${m.user_id != MY_ID && isOwner ? `<button onclick="kickMember(${channelId},${m.user_id})" style="width:30px;height:30px;padding:0;border-radius:50%;background:#e53935;color:#fff;font-size:14px;margin:0;flex-shrink:0;display:flex;align-items:center;justify-content:center;">✕</button>` : ''}
                </div>`).join('') || '<div style="color:var(--text-muted);font-size:13px;padding:8px 0;">Нет участников</div>';
        }
    }
    
    async function saveChannelSettings(channelId) {
        const name = document.getElementById('chSetName')?.value.trim();
        const desc = document.getElementById('chSetDesc')?.value.trim();
        const username = document.getElementById('chSetUsername')?.value.trim();
        if (!name) { alert('Название не может быть пустым'); return; }
        const r = await api('update_channel', '', { channel_id: channelId, name, description: desc, username });
        if (r.success) {
            document.getElementById('channelSettingsModal').style.display = 'none';
            updateChannelList();
            if (_currentChannel === channelId) openChannel(channelId);
        } else alert(r.error || 'Ошибка сохранения');
    }
    
    function copyInviteLink(url) {
        if (!url) return;
        navigator.clipboard.writeText(url).then(() => {
            const el = document.querySelector('.invite-link-box span:last-child');
            if (el) { el.textContent = '✅'; setTimeout(() => { el.textContent = '📋'; }, 2000); }
        });
    }
    
    async function kickMember(channelId, userId) {
        if (!confirm('Исключить участника?')) return;
        const r = await api('kick_member', '', { channel_id: channelId, user_id: userId });
        if (r.success) openChannelSettings(channelId);
        else alert(r.error || 'Ошибка');
    }
    
    async function deleteChannel(channelId) {
        const r = await api('delete_channel', '', { channel_id: channelId });
        if (r.success) {
            document.getElementById('channelSettingsModal').style.display = 'none';
            closeChannelView();
            updateChannelList();
        } else alert(r.error || 'Ошибка удаления');
    }
    
    
    (async function init() {
        await checkAuth();
        renderApp();
        
        if (Storage.isLoggedIn()) startKickedPolling();
        
        const joinLink = new URLSearchParams(window.location.search).get('join');
        if (joinLink && Storage.isLoggedIn()) {
            setTimeout(async () => {
                const r = await api('join_by_link', `&link=${encodeURIComponent(joinLink)}`);
                if (r && r.success && r.channel) {
                    
                    const url = new URL(window.location.href);
                    url.searchParams.delete('join');
                    window.history.replaceState({}, '', url);
                    switchSidebarTab('channels');
                    await updateChannelList();
                    openChannel(r.channel.id);
                } else if (r && r.error) alert(r.error);
            }, 800);
        }
    })();
</script>
</body>
</html>
