<?php
require __DIR__ . '/config.php';
// A separate cookie per port, so MAMP and XAMPP logins don't clash
session_name('TC' . (int)$_SERVER['SERVER_PORT']);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
header('Content-Type: application/json');

function out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit; }
function fail($msg, $code = 400) { out(['error' => $msg], $code); }
function run($db, $sql, $types, ...$args) {
    $s = $db->prepare($sql);
    $s->bind_param($types, ...$args);
    $s->execute();
    return $s;
}

try {
    $db = db();
    $action = $_GET['action'] ?? '';
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    if ($action !== 'list' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'capsule') fail('Bad request');

    if ($action === 'register' || $action === 'login') {
        $name = trim($in['username'] ?? '');
        $pass = $in['password'] ?? '';
        if (strlen($name) < 3 || strlen($name) > 50 || strlen($pass) < 6)
            fail('Use a username of 3+ characters and a password of 6+.');
        if ($action === 'register') {
            try {
                run($db, 'INSERT INTO users (username, password) VALUES (?, ?)', 'ss', $name, password_hash($pass, PASSWORD_DEFAULT));
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) fail('That username is taken.');
                throw $e;
            }
        }
        $s = run($db, 'SELECT id, password FROM users WHERE username = ?', 's', $name);
        $s->bind_result($id, $hash);
        if (!$s->fetch() || !password_verify($pass, $hash)) fail('Wrong username or password.');
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        out(['ok' => true]);
    }

    $uid = $_SESSION['uid'] ?? 0;
    if (!$uid) fail('Please log in.', 401);

    if ($action === 'logout') { session_destroy(); out(['ok' => true]); }

    if ($action === 'create') {
        $title = trim($in['title'] ?? '');
        $msg = trim($in['message'] ?? '');
        $unlock = (int)($in['unlock_at'] ?? 0);
        if ($title === '' || $msg === '' || strlen($title) > 100) fail('Add a title (up to 100 characters) and a message.');
        if ($unlock <= time()) fail('Choose a time in the future.');
        $now = time();
        run($db, 'INSERT INTO capsules (user_id, title, message, unlock_at, created_at) VALUES (?, ?, ?, ?, ?)', 'issii', $uid, $title, $msg, $unlock, $now);
        out(['ok' => true]);
    }

    if ($action === 'delete') {
        run($db, 'DELETE FROM capsules WHERE id = ? AND user_id = ?', 'ii', (int)($in['id'] ?? 0), $uid);
        out(['ok' => true]);
    }

    if ($action === 'list') {
        $s = run($db, 'SELECT id, title, message, unlock_at FROM capsules WHERE user_id = ? ORDER BY unlock_at', 'i', $uid);
        $s->bind_result($id, $title, $msg, $unlock);
        $rows = [];
        while ($s->fetch()) {
            // Locked messages never leave the server
            $rows[] = ['id' => $id, 'title' => $title, 'unlock_at' => $unlock,
                       'message' => $unlock <= time() ? $msg : null];
        }
        out(['capsules' => $rows, 'now' => time()]);
    }
    fail('Unknown action', 404);
} catch (Throwable $e) {
    error_log($e->getMessage());
    fail($e->getMessage(), 500);
}
