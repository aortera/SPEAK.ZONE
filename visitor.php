<?php
declare(strict_types=1);

if (session_status() != PHP_SESSION_ACTIVE) session_start();

require_once __DIR__ . '/db.php';

$cookieName = 'SPEAK_ZONE_VISITOR';
$visitorId = $_COOKIE[$cookieName] ?? '';

function generateVisitorId(): string
{
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        random_int(0, 0xffff), random_int(0, 0xffff),
        random_int(0, 0xffff),
        random_int(0, 0x0fff) | 0x4000,
        random_int(0, 0x3fff) | 0x8000,
        random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
    );
}

function setVisitorCookie(string $cookieName, string $visitorId): void
{
    setcookie($cookieName, $visitorId, [
        'expires' => time() + (365 * 24 * 60 * 60),
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function registerVisitor(PDO $conn): string
{
    $stmt = $conn->prepare("INSERT INTO visitors (visitor_id) VALUES (:visitor_id) ON CONFLICT (visitor_id) DO NOTHING");

    for ($i = 0; $i < 5; $i++) {
        $visitorId = generateVisitorId();
        $stmt->execute([':visitor_id' => $visitorId]);

        if ($stmt->rowCount() == 1) return $visitorId;
    }

    throw new RuntimeException('방문자 ID 생성에 실패했습니다.');
}

if (!is_string($visitorId) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $visitorId)) {
    $visitorId = registerVisitor($conn);
    setVisitorCookie($cookieName, $visitorId);
}
else {
    $stmt = $conn->prepare("UPDATE visitors SET last_visit_at = CURRENT_TIMESTAMP WHERE visitor_id = :visitor_id");
    $stmt->execute([':visitor_id' => $visitorId]);

    if ($stmt->rowCount() == 0) {
        $visitorId = registerVisitor($conn);
        setVisitorCookie($cookieName, $visitorId);
    }
}