<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/log.php';
require_once __DIR__ . '/../vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use PragmaRX\Google2FA\Google2FA;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$error = '';
$qrCode = null;

if (!isset($_SESSION['admin_authenticated']) || $_SESSION['admin_authenticated'] != true || !isset($_SESSION['admin_id'], $_SESSION['user'])) {
    header('Location: verify.php');
    exit;
}

$stmt = $conn->prepare("SELECT id, username, role FROM admin_accounts WHERE id = :id AND username = :username AND enabled = TRUE LIMIT 1");
$stmt->execute([
    ':id' => $_SESSION['admin_id'],
    ':username' => $_SESSION['user']
]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    unset(
        $_SESSION['admin_authenticated'],
        $_SESSION['admin_id'],
        $_SESSION['admin_role'],
        $_SESSION['admin_login_time'],
        $_SESSION['admin_csrf'],
        $_SESSION['device_setup_verified_at'],
        $_SESSION['device_setup_attempts'],
        $_SESSION['device_setup_locked_until']
    );

    header('Location: ../index.php');
    exit;
}

$stmt = $conn->prepare("SELECT enabled FROM admin_auth WHERE admin_id = :admin_id LIMIT 1");
$stmt->execute([':admin_id' => $admin['id']]);
$auth = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$auth || !$auth['enabled']) {
    header('Location: setup.php');
    exit;
}

if (!isset($_SESSION['device_setup_csrf']))
    $_SESSION['device_setup_csrf'] = bin2hex(random_bytes(32));

if (isset($_SESSION['device_setup_locked_until']) && time() >= $_SESSION['device_setup_locked_until']) {
    unset(
        $_SESSION['device_setup_locked_until'],
        $_SESSION['device_setup_attempts']
    );
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $csrf = $_POST['csrf'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['device_setup_csrf'], $csrf))
        $error = '잘못된 요청입니다.';

    elseif (isset($_SESSION['device_setup_locked_until']) && time() < $_SESSION['device_setup_locked_until'])
        $error = '인증 시도 횟수를 초과했습니다. 잠시 후 다시 시도하세요.';

    elseif (($_POST['action'] ?? '') == 'verify') {
        $code = $_POST['code'] ?? '';

        if (!is_string($code) || !preg_match('/^[0-9]{6}$/', $code))
            $error = '6자리 인증 코드를 입력하세요.';

        else {
            try {
                $conn->beginTransaction();

                $lock = $conn->prepare("SELECT id FROM admin_accounts WHERE id = :id AND enabled = TRUE FOR UPDATE");
                $lock->execute([':id' => $admin['id']]);

                if (!$lock->fetch())
                    throw new RuntimeException('관리자 권한이 확인되지 않습니다.');

                $check = $conn->prepare("SELECT secret, enabled, last_used_step FROM admin_auth WHERE admin_id = :admin_id FOR UPDATE");
                $check->execute([':admin_id' => $admin['id']]);
                $currentAuth = $check->fetch(PDO::FETCH_ASSOC);

                if (!$currentAuth || !$currentAuth['enabled'])
                    throw new RuntimeException('OTP 등록 정보를 확인할 수 없습니다.');

                $secret = adminTotpDecrypt($currentAuth['secret']);
                $step = adminTotpGetCurrentStep();

                if (!adminTotpVerify($secret, $code)) {
                    $conn->rollBack();

                    $_SESSION['device_setup_attempts'] = ($_SESSION['device_setup_attempts'] ?? 0) + 1;

                    adminAccessLog($conn, 'failed', $admin['username'], 'otp_device_setup');

                    if ($_SESSION['device_setup_attempts'] >= 5) {
                        $_SESSION['device_setup_locked_until'] = time() + 300;
                        unset($_SESSION['device_setup_verified_at']);
                        $error = '인증 시도 횟수를 초과했습니다. 5분 후 다시 시도하세요.';
                    }
                    else $error = '인증 코드가 올바르지 않습니다. (' . $_SESSION['device_setup_attempts'] . '/5)';
                }
                elseif ($currentAuth['last_used_step'] != null && (int)$currentAuth['last_used_step'] >= $step) {
                    $conn->rollBack();
                    $error = '이미 사용된 인증 코드입니다. 새로운 코드를 입력하세요.';
                }
                else {
                    $update = $conn->prepare("UPDATE admin_auth SET last_used_step = :step WHERE admin_id = :admin_id");
                    $update->execute([
                        ':step' => $step,
                        ':admin_id' => $admin['id']
                    ]);

                    $conn->commit();

                    unset($_SESSION['device_setup_attempts']);

                    session_regenerate_id(true);

                    $_SESSION['device_setup_verified_at'] = time();
                    $_SESSION['device_setup_csrf'] = bin2hex(random_bytes(32));

                    adminAccessLog($conn, 'success', $admin['username'], 'otp_device_setup');
                }
            }
            catch (Throwable $e) {
                if ($conn->inTransaction())
                    $conn->rollBack();

                error_log($e->getMessage());
                $error = '인증 중 오류가 발생했습니다.';
            }
        }
    }
}

if (isset($_SESSION['device_setup_verified_at']) && $error == '') {
    try {
        $stmt = $conn->prepare("SELECT secret, enabled FROM admin_auth WHERE admin_id = :admin_id LIMIT 1");
        $stmt->execute([':admin_id' => $admin['id']]);
        $currentAuth = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$currentAuth || !$currentAuth['enabled'])
            throw new RuntimeException('OTP 등록 정보를 확인할 수 없습니다.');

        $secret = adminTotpDecrypt($currentAuth['secret']);

        $google2fa = new Google2FA();

        $uri = $google2fa->getQRCodeUrl(
            'SPEAK.ZONE',
            $admin['username'],
            $secret
        );

        $qrCode = (new QRCode())->render($uri);
    }
    catch (Throwable $e) {
        error_log($e->getMessage());
        $error = 'QR 코드를 생성할 수 없습니다.';
        unset($_SESSION['device_setup_verified_at']);
    }
}
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPEAK.ZONE - 다른 기기에서 OTP 등록</title>
    <link rel="stylesheet" href="../common.css">
</head>
<body>
    <a href="index.php" class="logo">SPEAK.ZONE</a>
    
    <h1>다른 기기에서 OTP 등록</h1>
    <p>관리자 계정: <?= htmlspecialchars($admin['username']) ?></p>

    <!-- <?php if ($error != ''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?> -->

    <?php if ($qrCode): ?>
        <p>다른 기기의 인증 앱으로 아래 QR 코드를 스캔하세요.</p>

        <img width="300" src="<?= htmlspecialchars($qrCode) ?>" alt="OTP QR Code">

        <p>수동 등록 키: <code><?= htmlspecialchars($secret) ?></code></p>

        <p>기존 기기와 동일한 인증 코드가 생성됩니다.</p>
        <p>등록이 끝나면 QR 코드가 표시된 페이지를 닫아주세요.</p>

    <?php elseif (!isset($_SESSION['device_setup_locked_until']) || time() >= $_SESSION['device_setup_locked_until']): ?>
        <p>기존 OTP 인증을 완료해야 다른 기기에 등록할 수 있습니다.</p>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['device_setup_csrf']) ?>">
            <input type="hidden" name="action" value="verify">

            <label for="code">현재 OTP 인증 코드</label>
            <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>

            <button type="submit">인증</button>
        </form>

    <?php else: ?>
        <p>인증 시도 횟수를 초과했습니다.</p>
        <p>5분 후 다시 시도하세요.</p>
    <?php endif; ?>

    <style>
        body
        {
            padding: 30px;
        }

        button
        {
            height: 30px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 16px;
            transition: background-color 0.25s;
            background-color: #fff;
            border: 1px solid $border-color;
            border-radius: 5px;
        }

        button:hover
        {
            background-color: #f0f0f0;
        }

    </style>
</body>
</html>