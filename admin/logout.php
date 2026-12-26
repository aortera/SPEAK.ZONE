<?php
declare(strict_types=1);

session_start();

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    http_response_code(405);
    exit('허용되지 않은 요청입니다.');
}

$csrf = $_POST['csrf'] ?? '';

if (!is_string($csrf) || !isset($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], $csrf)) {
    http_response_code(403);
    exit('잘못된 요청입니다.');
}

unset(
    $_SESSION['admin_authenticated'],
    $_SESSION['admin_id'],
    $_SESSION['admin_role'],
    $_SESSION['admin_login_time'],
    $_SESSION['admin_csrf'],
    $_SESSION['admin_attempts']
);

session_regenerate_id(true);

header('Location: ../index.php');
exit;