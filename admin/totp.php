<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use PragmaRX\Google2FA\Google2FA;

function adminTotpGenerateSecret(): string
{
    $google2fa = new Google2FA();

    return $google2fa->generateSecretKey();
}

function adminTotpVerify(string $secret, string $code): bool
{
    if (!preg_match('/^[0-9]{6}$/', $code)) {
        return false;
    }

    $google2fa = new Google2FA();

    return $google2fa->verifyKey($secret, $code, 0);
}

function adminTotpGetCurrentStep(): int
{
    return (int) floor(time() / 30);
}

function adminTotpGetEncryptionKey(): string
{
    $key = getenv('ADMIN_TOTP_ENCRYPTION_KEY');

    if ($key == false || $key == '') {
        $configPath = __DIR__ . '/../config.local.php';

        if (file_exists($configPath)) {
            $config = require $configPath;
            $key = $config['admin_totp_encryption_key'] ?? '';
        }
    }

    if (!is_string($key) || $key == '') {
        throw new RuntimeException('TOTP 암호화 키가 설정되지 않았습니다.');
    }

    $decoded = base64_decode($key, true);

    if ($decoded == false || strlen($decoded) != 32) {
        throw new RuntimeException('TOTP 암호화 키가 올바르지 않습니다.');
    }

    return $decoded;
}

function adminTotpEncrypt(string $secret): string
{
    $key = adminTotpGetEncryptionKey();
    $iv = random_bytes(12);
    $tag = '';

    $encrypted = openssl_encrypt(
        $secret,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($encrypted == false) {
        throw new RuntimeException('TOTP 비밀키 암호화에 실패했습니다.');
    }

    return 'v1:' . base64_encode($iv . $tag . $encrypted);
}

function adminTotpDecrypt(string $encryptedSecret): string
{
    if (!str_starts_with($encryptedSecret, 'v1:')) {
        throw new RuntimeException('지원하지 않는 암호화 형식입니다.');
    }

    $data = base64_decode(substr($encryptedSecret, 3), true);

    if ($data == false || strlen($data) < 29) {
        throw new RuntimeException('암호화 데이터가 손상되었습니다.');
    }

    $key = adminTotpGetEncryptionKey();

    $iv = substr($data, 0, 12);
    $tag = substr($data, 12, 16);
    $ciphertext = substr($data, 28);

    $secret = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($secret == false) {
        throw new RuntimeException('TOTP 비밀키 복호화에 실패했습니다.');
    }

    return $secret;
}