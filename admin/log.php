<?php
declare(strict_types=1);

function adminAccessLog(PDO $conn, string $status, ?string $username = null, string $action = 'access'): void {
    $validLogs = [
        'access' => ['allowed', 'denied'],
        'otp_setup' => ['success', 'failed'],
        'otp_login' => ['success', 'failed'],
        'otp_device_setup' => ['success', 'failed']
    ];

    if (!isset($validLogs[$action]) || !in_array($status, $validLogs[$action], true))
        throw new InvalidArgumentException('잘못된 로그 유형입니다.');
    
    try
    {
        $stmt = $conn->prepare("INSERT INTO access_logs (username, ip, method, path, user_agent, status, category, action) VALUES (:username, :ip, :method, :path, :user_agent, :status, 'admin', :action)");
        $stmt->execute([
            ':username' => $username,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
            ':path' => $_SERVER['REQUEST_URI'] ?? null,
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            ':status' => $status,
            ':action' => $action
        ]);
    }
    catch (PDOException $e)
    {
        error_log('Admin access log error: ' . $e->getMessage());
    }
}