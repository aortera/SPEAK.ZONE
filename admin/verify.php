<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/log.php';

$error = '';

if (!isset($_SESSION['user'])) {
    header('Location: ../auth.php');
    exit;
}

$stmt = $conn->prepare("SELECT id, username, role FROM admin_accounts WHERE username = :username AND enabled = TRUE LIMIT 1");
$stmt->execute([
    ':username' => $_SESSION['user']
]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    unset(
        $_SESSION['admin_authenticated'],
        $_SESSION['admin_id'],
        $_SESSION['admin_role'],
        $_SESSION['admin_login_time'],
        $_SESSION['admin_csrf']
    );

    adminAccessLog($conn, 'denied', $_SESSION['user']);

    header('Location: ../index.php');
    exit;
}

if (
    !empty($_SESSION['admin_authenticated']) &&
    ($_SESSION['admin_id'] ?? null) == (int) $admin['id']
) {
    header('Location: index.php');
    exit;
}

unset(
    $_SESSION['admin_authenticated'],
    $_SESSION['admin_id'],
    $_SESSION['admin_role'],
    $_SESSION['admin_login_time']
);

$stmt = $conn->prepare("SELECT id FROM admin_auth WHERE admin_id = :admin_id AND enabled = TRUE LIMIT 1");
$stmt->execute([
    ':admin_id' => $admin['id']
]);

if (!$stmt->fetch()) {
    header('Location: setup.php');
    exit;
}

if (!isset($_SESSION['admin_csrf']))
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

if (!isset($_SESSION['admin_attempts']))
    $_SESSION['admin_attempts'] = 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $csrf = $_POST['csrf'] ?? '';
    $code = $_POST['code'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['admin_csrf'], $csrf))
        $error = '잘못된 요청입니다.';

    elseif ($_SESSION['admin_attempts'] >= 5)
        $error = '인증 시도 횟수를 초과했습니다. 페이지를 다시 시작하세요.';

    elseif (!is_string($code) || !preg_match('/^[0-9]{6}$/', $code))
        $error = '6자리 인증 코드를 입력하세요.';

    else {
        try {
            $conn->beginTransaction();

            $lock = $conn->prepare("SELECT id FROM admin_accounts WHERE id = :admin_id AND enabled = TRUE FOR UPDATE");
            $lock->execute([
                ':admin_id' => $admin['id']
            ]);

            if (!$lock->fetch())
                throw new RuntimeException('관리자 권한이 확인되지 않습니다.');

            $stmt = $conn->prepare("SELECT id, secret, last_used_step FROM admin_auth WHERE admin_id = :admin_id AND enabled = TRUE FOR UPDATE");
            $stmt->execute([
                ':admin_id' => $admin['id']
            ]);

            $auth = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$auth)
                throw new RuntimeException('관리자 OTP가 등록되지 않았습니다.');

            $secret = adminTotpDecrypt($auth['secret']);
            $currentStep = adminTotpGetCurrentStep();
            $lastUsedStep = $auth['last_used_step'] == null ? -1 : (int) $auth['last_used_step'];
            $verifiedStep = null;

            $google2fa = new \PragmaRX\Google2FA\Google2FA();

            for ($step = $currentStep - 1; $step <= $currentStep + 1; $step++) {
                if ($step <= $lastUsedStep) continue;

                if ($google2fa->verifyKey($secret, $code, 0, $step)) {
                    $verifiedStep = $step;
                    break;
                }
            }

            if ($verifiedStep == null) {
                $conn->rollBack();

                $_SESSION['admin_attempts']++;
                adminAccessLog($conn, 'failed', $_SESSION['user'], 'otp_login');

                $error = $_SESSION['admin_attempts'] >= 5
                    ? '인증 시도 횟수를 초과했습니다.'
                    : '인증 코드가 올바르지 않거나 이미 사용되었습니다. (' . $_SESSION['admin_attempts'] . '/5)';
            }
            else {
                $update = $conn->prepare("UPDATE admin_auth SET last_used_step = :step, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                $update->execute([
                    ':step' => $verifiedStep,
                    ':id' => $auth['id']
                ]);

                $conn->commit();

                session_regenerate_id(true);

                $_SESSION['admin_authenticated'] = true;
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_role'] = $admin['role'];
                $_SESSION['admin_login_time'] = time();
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

                unset($_SESSION['admin_attempts']);

                adminAccessLog($conn, 'success', $_SESSION['user'], 'otp_login');

                header('Location: index.php');
                exit;
            }
        }
        catch (Throwable $e) {
            if ($conn->inTransaction())
                $conn->rollBack();

            error_log($e->getMessage());
            $error = '인증 처리 중 오류가 발생했습니다.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPEAK.ZONE - 관리자 인증</title>
    <link rel="stylesheet" href="verify.css">
</head>
<body>
    <a href="../index.php" class="logo">SPEAK.ZONE</a>
    <h1>관리자 인증</h1>

    <p>현재 계정 : <?= htmlspecialchars($admin['username']) ?></p>

    <?php if ($error != ''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">

        <label for="code">Google OTP 인증 코드</label>
        <input type="text" id="code" name="code" placeholder="숫자 6자리" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>

        <button type="submit">인증</button>
    </form>
</body>
</html>
