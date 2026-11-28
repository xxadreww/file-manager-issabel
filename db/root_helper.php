<?php
/*============================================================================
  Module: File Manager & PBX Audit Log (Issabel 5)
  File: db/root_helper.php
  Description:
    Secure temporary Root Mode session management (AES-256-CBC split between
    PHP session and HttpOnly cookie, 15-minute inactivity timeout) and PTY
    bridge to Linux /bin/su for root filesystem operations.
============================================================================*/

define('GST_ROOT_TIMEOUT', 900); // 15 minutes of inactivity
define('GST_ROOT_COOKIE', 'gst_root_key');

function gstDetectarPython() {
    $candidates = ['/usr/bin/python3', '/usr/local/bin/python3', '/usr/bin/python'];
    foreach ($candidates as $bin) {
        if (@is_executable($bin)) {
            return $bin;
        }
    }
    $which = trim((string)@shell_exec('command -v python3 2>/dev/null || command -v python 2>/dev/null'));
    return $which !== '' ? $which : 'python3';
}

function gstLimpiarSesionRoot() {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    unset($_SESSION['gst_root_active'], $_SESSION['gst_root_enc'], $_SESSION['gst_root_iv'], $_SESSION['gst_root_ts']);
    @setcookie(GST_ROOT_COOKIE, '', time() - 3600, '/', '', !empty($_SERVER['HTTPS']), true);
    unset($_COOKIE[GST_ROOT_COOKIE]);
}

function gstGenerarBytesAleatorios($len) {
    if (function_exists('random_bytes')) {
        return random_bytes($len);
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        return openssl_random_pseudo_bytes($len);
    }
    $bytes = '';
    for ($i = 0; $i < $len; $i++) {
        $bytes .= chr(mt_rand(0, 255));
    }
    return $bytes;
}

function gstGuardarSesionRoot($password) {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (!function_exists('openssl_encrypt')) {
        return false;
    }

    $key = gstGenerarBytesAleatorios(32);
    $iv  = gstGenerarBytesAleatorios(16);
    $opt = defined('OPENSSL_RAW_DATA') ? OPENSSL_RAW_DATA : 1;
    $enc = openssl_encrypt($password, 'AES-256-CBC', $key, $opt, $iv);
    if ($enc === false) {
        return false;
    }

    $keyB64 = base64_encode($key);
    $_SESSION['gst_root_active'] = true;
    $_SESSION['gst_root_enc']    = base64_encode($enc);
    $_SESSION['gst_root_iv']     = base64_encode($iv);
    $_SESSION['gst_root_ts']     = time();

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    @setcookie(GST_ROOT_COOKIE, $keyB64, 0, '/', '', $secure, true);
    $_COOKIE[GST_ROOT_COOKIE] = $keyB64;

    return true;
}

function gstObtenerPasswordRootSesion() {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (empty($_SESSION['gst_root_active']) || empty($_SESSION['gst_root_enc']) || empty($_SESSION['gst_root_iv']) || empty($_COOKIE[GST_ROOT_COOKIE])) {
        return null;
    }

    $ts = isset($_SESSION['gst_root_ts']) ? (int)$_SESSION['gst_root_ts'] : 0;
    if ($ts <= 0 || (time() - $ts) > GST_ROOT_TIMEOUT) {
        gstLimpiarSesionRoot();
        return null;
    }

    if (!function_exists('openssl_decrypt')) {
        gstLimpiarSesionRoot();
        return null;
    }

    $key = base64_decode((string)$_COOKIE[GST_ROOT_COOKIE], true);
    $iv  = base64_decode((string)$_SESSION['gst_root_iv'], true);
    $enc = base64_decode((string)$_SESSION['gst_root_enc'], true);
    if ($key === false || $iv === false || $enc === false) {
        gstLimpiarSesionRoot();
        return null;
    }

    $opt  = defined('OPENSSL_RAW_DATA') ? OPENSSL_RAW_DATA : 1;
    $pass = openssl_decrypt($enc, 'AES-256-CBC', $key, $opt, $iv);
    if ($pass === false || $pass === '') {
        gstLimpiarSesionRoot();
        return null;
    }

    $_SESSION['gst_root_ts'] = time();
    return $pass;
}

function gstEsModoRootActivo() {
    return gstObtenerPasswordRootSesion() !== null;
}

function gstEjecutarComoRoot($payload, $overridePassword = null) {
    $password = ($overridePassword !== null) ? (string)$overridePassword : gstObtenerPasswordRootSesion();
    if ($password === null || $password === '') {
        return ['status' => 'error', 'code' => 'err_root_session_expired'];
    }

    $ptyScript = dirname(__FILE__) . '/root_pty.py';
    if (!file_exists($ptyScript)) {
        return ['status' => 'error', 'code' => 'err_root_helper_missing'];
    }

    $reqFile = @tempnam(sys_get_temp_dir(), 'gst_rq_');
    $resFile = @tempnam(sys_get_temp_dir(), 'gst_rs_');
    if ($reqFile === false || $resFile === false) {
        if ($reqFile) @unlink($reqFile);
        if ($resFile) @unlink($resFile);
        return ['status' => 'error', 'code' => 'err_root_temp'];
    }

    @chmod($reqFile, 0600);
    @chmod($resFile, 0666);
    @file_put_contents($reqFile, json_encode($payload, JSON_UNESCAPED_UNICODE));

    $pyBin = gstDetectarPython();
    $cmd   = escapeshellcmd($pyBin) . ' ' . escapeshellarg($ptyScript);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ];

    $proc = @proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        @unlink($reqFile);
        @unlink($resFile);
        return ['status' => 'error', 'code' => 'err_root_exec'];
    }

    $bridgeInput = json_encode([
        'password' => $password,
        'req'      => $reqFile,
        'res'      => $resFile
    ], JSON_UNESCAPED_UNICODE) . "\n";

    @fwrite($pipes[0], $bridgeInput);
    @fclose($pipes[0]);

    $stdout = (string)@stream_get_contents($pipes[1]);
    @fclose($pipes[1]);
    $stderr = (string)@stream_get_contents($pipes[2]);
    @fclose($pipes[2]);

    $exitCode = @proc_close($proc);

    $resRaw = @file_get_contents($resFile);
    @unlink($reqFile);
    @unlink($resFile);

    if ($exitCode !== 0 || $resRaw === false || trim($resRaw) === '') {
        $detail = trim($stderr !== '' ? $stderr : $stdout);
        if ($password !== '') {
            $detail = str_replace($password, '***', $detail);
        }
        $detail = preg_replace('/Password:\s*/i', '', $detail);
        $detail = trim($detail);
        return [
            'status'    => 'error',
            'code'      => 'err_root_auth_failed',
            'exit_code' => $exitCode,
            'detail'    => $detail
        ];
    }

    $decoded = json_decode($resRaw, true);
    if (!is_array($decoded)) {
        return ['status' => 'error', 'code' => 'err_root_exec'];
    }

    return $decoded;
}

function gstVerificarPasswordRoot($password) {
    $res = gstEjecutarComoRoot(['op' => 'ping'], $password);
    $ok  = isset($res['status']) && $res['status'] === 'success' && isset($res['uid']) && (int)$res['uid'] === 0;
    return [
        'ok'     => $ok,
        'detail' => isset($res['detail']) ? (string)$res['detail'] : (isset($res['message']) ? (string)$res['message'] : '')
    ];
}
?>
