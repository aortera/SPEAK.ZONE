<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/log.php';
require_once __DIR__ . '/../vendor/autoload.php';

use chillerlan\QRCode\QRCode;

$error = '';
$success = '';

if (!isset($_SESSION['user'])) {
    adminAccessLog($conn, 'denied', null);

    header('Location: ../auth.php');
    exit;
}

$stmt = $conn->prepare("SELECT id, username, role FROM admin_accounts WHERE username = :username AND enabled = TRUE LIMIT 1");
$stmt->execute([
    ':username' => $_SESSION['user']
]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    adminAccessLog($conn, 'denied', $_SESSION['user']);

    header('Location: ../index.php');
    exit;
}

$stmt = $conn->prepare("SELECT enabled FROM admin_auth WHERE admin_id = :admin_id LIMIT 1");
$stmt->execute([
    ':admin_id' => $admin['id']
]);

$auth = $stmt->fetch(PDO::FETCH_ASSOC);

adminAccessLog($conn, 'allowed', $_SESSION['user']);

if ($auth && $auth['enabled']) {
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['setup_csrf']))
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $csrf = $_POST['csrf'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['setup_csrf'], $csrf))
        $error = '잘못된 요청입니다.';

    elseif (($_POST['action'] ?? '') == 'start') {
        if (isset($_SESSION['pending_secret']))
            $error = '이미 등록 절차가 진행 중입니다.';

        else {
            $_SESSION['pending_secret'] = adminTotpGenerateSecret();
            $_SESSION['setup_attempts'] = 0;

            session_regenerate_id(true);
            $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
        }
    }

    elseif (($_POST['action'] ?? '') == 'verify') {
        $code = $_POST['code'] ?? '';
        $secret = $_SESSION['pending_secret'] ?? '';

        if (!is_string($secret) || $secret == '')
            $error = '먼저 등록 절차를 시작하세요.';

        elseif (!is_string($code) || !preg_match('/^[0-9]{6}$/', $code))
            $error = '6자리 인증 코드를 입력하세요.';

        elseif (($_SESSION['setup_attempts'] ?? 0) >= 5) {
            unset(
                $_SESSION['pending_secret'],
                $_SESSION['setup_attempts']
            );

            $error = '인증 시도 횟수를 초과했습니다.';
        }

        elseif (!adminTotpVerify($secret, $code)) {
            $_SESSION['setup_attempts'] = ($_SESSION['setup_attempts'] ?? 0) + 1;
            adminAccessLog($conn, 'failed', $_SESSION['user'], 'otp_setup');

            if ($_SESSION['setup_attempts'] >= 5) {
                unset($_SESSION['pending_secret'], $_SESSION['setup_attempts']);
                $error = '인증 시도 횟수를 초과했습니다. 다시 시작하세요.';
            }
            else $error = '인증 코드가 올바르지 않습니다. (' . $_SESSION['setup_attempts'] . '/5)';
        }

        else {
            try {
                $encryptedSecret = adminTotpEncrypt($secret);

                $conn->beginTransaction();

                $lock = $conn->prepare("SELECT id FROM admin_accounts WHERE id = :admin_id AND enabled = TRUE FOR UPDATE");
                $lock->execute([
                    ':admin_id' => $admin['id']
                ]);

                if (!$lock->fetch())
                    throw new RuntimeException('관리자 권한이 확인되지 않습니다.');

                $check = $conn->prepare("SELECT enabled FROM admin_auth WHERE admin_id = :admin_id FOR UPDATE");
                $check->execute([
                    ':admin_id' => $admin['id']
                ]);

                $existing = $check->fetch(PDO::FETCH_ASSOC);

                if ($existing && $existing['enabled'])
                    throw new RuntimeException('이미 OTP가 등록되어 있습니다.');

                if ($existing) {
                    $update = $conn->prepare("UPDATE admin_auth SET secret = :secret, enabled = TRUE, last_used_step = :step, updated_at = CURRENT_TIMESTAMP WHERE admin_id = :admin_id");
                    $update->execute([
                        ':secret' => $encryptedSecret,
                        ':step' => adminTotpGetCurrentStep(),
                        ':admin_id' => $admin['id']
                    ]);
                }
                else {
                    $insert = $conn->prepare("INSERT INTO admin_auth (admin_id, secret, enabled, last_used_step) VALUES (:admin_id, :secret, TRUE, :step)");
                    $insert->execute([
                        ':admin_id' => $admin['id'],
                        ':secret' => $encryptedSecret,
                        ':step' => adminTotpGetCurrentStep()
                    ]);
                }

                $conn->commit();
                adminAccessLog($conn, 'success', $_SESSION['user'], 'otp_setup');

                unset(
                    $_SESSION['pending_secret'],
                    $_SESSION['setup_attempts']
                );

                session_regenerate_id(true);

                $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));

                $success = '관리자 OTP 등록이 완료되었습니다.';
            }
            catch (Throwable $e) {
                if ($conn->inTransaction())
                    $conn->rollBack();

                error_log($e->getMessage());
                $error = '등록 중 오류가 발생했습니다.';
            }
        }
    }
}

$secret = $_SESSION['pending_secret'] ?? null;
$qrCode = null;

if (is_string($secret) && $secret != '') {
    $google2fa = new \PragmaRX\Google2FA\Google2FA();

    $uri = $google2fa->getQRCodeUrl(
        'SPEAK.ZONE',
        $admin['username'],
        $secret
    );

    $qrCode = (new QRCode())->render($uri);
}
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPEAK.ZONE - OTP 등록</title>
    <link rel="stylesheet" href="../common.css">
</head>
<body>
    <a href="index.php" class="logo">SPEAK.ZONE</a>
    
    <h1>OTP 등록</h1>
    <p>관리자 계정: <?= htmlspecialchars($admin['username']) ?></p>

    <!-- <?php if ($error != ''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?> -->

    <?php if ($success != ''): ?>
        <p><?= htmlspecialchars($success) ?></p>
        <a href="index.php">관리자 페이지로 이동</a>

    <?php elseif (!$secret): ?>
        <p>관리자 계정에 OTP 인증을 등록해야 합니다.</p>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['setup_csrf']) ?>">
            <input type="hidden" name="action" value="start">

            <button type="submit">OTP 등록 시작</button>
        </form>

    <?php else: ?>
        <p>인증 앱에서 아래 QR 코드를 스캔하세요.</p>

        <img width="300px" src="<?= htmlspecialchars($qrCode) ?>" alt="OTP QR Code">

        <p>수동 등록 키: <code><?= htmlspecialchars($secret) ?></code></p>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['setup_csrf']) ?>">
            <input type="hidden" name="action" value="verify">

            <input type="text" placeholder="OTP 코드" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>

            <button type="submit">인증 및 등록</button>
        </form>
    <?php endif; ?>

    <style>
        body
        {
            padding: 30px;
        }

        button
        {
            height: 40px;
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

        form
        {
            display: flex;
        }
    </style>
</body>
</html>