<?php
$cfg = file_exists(__DIR__ . '/config.local.php')
    ? require __DIR__ . '/config.local.php'
    : [
        'host' => getenv('DB_HOST'),
        'port' => getenv('DB_PORT'),
        'name' => getenv('DB_NAME'),
        'user' => getenv('DB_USER'),
        'pass' => getenv('DB_PASS'),
    ];

$caB64 = getenv('DB_CA_B64');

if ($caB64 !== false && $caB64 !== '') {
    $ca = sys_get_temp_dir() . '/ca.pem';

    if (!file_exists($ca)) {
        $decoded = base64_decode($caB64, true);

        if ($decoded === false || file_put_contents($ca, $decoded) === false) {
            throw new RuntimeException('CA 인증서를 생성할 수 없습니다.');
        }
    }
}
else 
    $ca = realpath(__DIR__ . '/ca.pem');

if ($ca === false || !file_exists($ca)) {
    throw new RuntimeException('CA 인증서 파일을 찾을 수 없습니다.');
}

$ca = str_replace('\\', '/', $ca);

$dsn = "pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};sslmode=verify-full;sslrootcert={$ca}";

$conn = new PDO($dsn, $cfg['user'], $cfg['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_SSL_CA => $ca
]);

date_default_timezone_set('Asia/Seoul');

if (!function_exists('timeAgo')) {
    function timeAgo($datetime) {
        $timestamp = strtotime($datetime);
        $currentTime = time();
        $diff = $currentTime - $timestamp;

        if ($diff < 60) {
            return "방금 전";
        }
        
        $diff = floor($diff / 60);
        if ($diff < 60) {
            return $diff . "분 전";
        }
        
        $diff = floor($diff / 60);
        if ($diff < 24) {
            return $diff . "시간 전";
        }
        
        $diff = floor($diff / 24);
        if ($diff < 30) {
            return $diff . "일 전";
        }
        
        $diff = floor($diff / 30);
        if ($diff < 12) {
            return $diff . "개월 전";
        }
        
        $diff = floor($diff / 12);
        return $diff . "년 전";
    }
}

require_once __DIR__ . '/log.php';
log_access($conn);