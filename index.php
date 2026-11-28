<?php
/*============================================================================
  Module: File Manager & PBX Audit Log (Issabel 5)
  Version: 2.0
  Authors: Francisco Javier
============================================================================*/

header('Content-Type: text/html; charset=utf-8');

ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (file_exists("libs/paloSantoDB.class.php")) {
    require_once "libs/paloSantoDB.class.php";
}
if (file_exists("libs/misc.lib.php")) {
    require_once "libs/misc.lib.php";
}

require_once dirname(__FILE__) . "/configs/default.conf.php";
require_once dirname(__FILE__) . "/db/gestor_db.php";
require_once dirname(__FILE__) . "/db/root_helper.php";

$GLOBALS['gst_lang_dict'] = [];
$GLOBALS['gst_lang_code'] = 'en';

function normalizarCodigoIdiomaGestor($raw) {
    $code = strtolower(trim((string)$raw));
    if ($code === '') return 'en';

    $code = str_replace('-', '_', $code);
    $map = [
        'es'      => 'es',
        'en'      => 'en',
        'pl'      => 'pl',
        'br'      => 'br',
        'pt'      => 'br',
        'pt_br'   => 'br',
        'cn'      => 'cn',
        'zh'      => 'cn',
        'zh_cn'   => 'cn',
        'zh_hans' => 'cn',
        'tr'      => 'tr',
    ];

    if (isset($map[$code])) {
        return $map[$code];
    }

    $prefix = explode('_', $code)[0];
    if (isset($map[$prefix])) {
        return $map[$prefix];
    }

    return 'en';
}

function cargarIdiomaGestor($module_name = 'gestordearchivos') {
    $rawLang = '';
    if (function_exists('get_language')) {
        $rawLang = (string)@get_language();
    }
    if ($rawLang === '' && !empty($_SESSION['issabel_lang'])) {
        $rawLang = (string)$_SESSION['issabel_lang'];
    }
    if ($rawLang === '' && !empty($_COOKIE['lang'])) {
        $rawLang = (string)$_COOKIE['lang'];
    }

    $lang = normalizarCodigoIdiomaGestor($rawLang);
    $langDir = dirname(__FILE__) . '/lang';

    $dict = [];
    $enFile = $langDir . '/en.lang';
    if (file_exists($enFile)) {
        $arrLangModule = [];
        include $enFile;
        if (isset($arrLangModule) && is_array($arrLangModule)) {
            $dict = $arrLangModule;
        }
    }

    if ($lang !== 'en') {
        $targetFile = $langDir . '/' . $lang . '.lang';
        if (file_exists($targetFile)) {
            $arrLangModule = [];
            include $targetFile;
            if (isset($arrLangModule) && is_array($arrLangModule)) {
                $dict = array_merge($dict, $arrLangModule);
            }
        }
    }

    if (function_exists('load_language_module')) {
        @load_language_module($module_name);
    }

    $GLOBALS['gst_lang_code'] = $lang;
    $GLOBALS['gst_lang_dict'] = $dict;

    return $dict;
}

function gst_t($key, $params = []) {
    $dict = isset($GLOBALS['gst_lang_dict']) ? $GLOBALS['gst_lang_dict'] : [];
    $text = isset($dict[$key]) ? (string)$dict[$key] : (string)$key;
    if (!empty($params) && is_array($params)) {
        foreach ($params as $k => $v) {
            $text = str_replace('{' . $k . '}', (string)$v, $text);
        }
    }
    return $text;
}

function gst_te($key, $params = []) {
    return htmlspecialchars(gst_t($key, $params), ENT_QUOTES, 'UTF-8');
}

function formatearTamanoArchivo($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    } elseif ($bytes == 1) {
        return '1 byte';
    } else {
        return '0 bytes';
    }
}

function obtenerPermisosSimbolicos($archivo) {
    $perms = @fileperms($archivo);
    if ($perms === false) return '---------';

    $info = '';
    $info .= (($perms & 0x0100) ? 'r' : '-');
    $info .= (($perms & 0x0080) ? 'w' : '-');
    $info .= (($perms & 0x0040) ? (($perms & 0x0800) ? 's' : 'x') : (($perms & 0x0800) ? 'S' : '-'));
    $info .= (($perms & 0x0020) ? 'r' : '-');
    $info .= (($perms & 0x0010) ? 'w' : '-');
    $info .= (($perms & 0x0008) ? (($perms & 0x0400) ? 's' : 'x') : (($perms & 0x0400) ? 'S' : '-'));
    $info .= (($perms & 0x0004) ? 'r' : '-');
    $info .= (($perms & 0x0002) ? 'w' : '-');
    $info .= (($perms & 0x0001) ? (($perms & 0x0200) ? 't' : 'x') : (($perms & 0x0200) ? 'T' : '-'));

    return $info;
}

function unirRutaGestor($base, $segmento) {
    $base = ($base === '/') ? '' : rtrim($base, '/');
    return $base . '/' . ltrim($segmento, '/');
}

function esArchivoBinarioGestor($ruta) {
    $fp = @fopen($ruta, 'rb');
    if (!$fp) return false;
    $muestra = @fread($fp, 8192);
    @fclose($fp);
    if ($muestra === false || $muestra === '') return false;
    return strpos($muestra, "\0") !== false;
}

function crearDirectoriosConPropietario($baseDir, $subRutaRelativa) {
    $subRutaRelativa = trim(str_replace('\\', '/', $subRutaRelativa), '/');
    if ($subRutaRelativa === '') {
        return $baseDir;
    }

    $segmentos = explode('/', $subRutaRelativa);
    $actual = $baseDir;

    foreach ($segmentos as $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..') {
            return false;
        }
        $actual = unirRutaGestor($actual, $seg);
        if (!is_dir($actual)) {
            if (!@mkdir($actual, 0775)) {
                return false;
            }
            @chown($actual, 'asterisk');
            @chgrp($actual, 'asterisk');
            @chmod($actual, 0775);
        }
    }

    return $actual;
}

// Elimina recursivamente un directorio y su contenido

function eliminarDirectorioRecursivo($dir) {
    if (!is_dir($dir)) return false;
    $items = scandir($dir);
    if ($items === false) return false;

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = unirRutaGestor($dir, $item);
        if (is_dir($path) && !is_link($path)) {
            eliminarDirectorioRecursivo($path);
        } else {
            @unlink($path);
        }
    }
    return @rmdir($dir);
}

function gstMensajeErrorRoot($res, $fallbackKey = 'err_root_exec') {
    if (is_array($res) && !empty($res['code'])) {
        $params = [];
        if (isset($res['path'])) $params['path'] = $res['path'];
        if (isset($res['size'])) $params['size'] = $res['size'];
        if (isset($res['name'])) $params['name'] = $res['name'];
        return gst_t($res['code'], $params);
    }
    if (is_array($res) && !empty($res['message'])) {
        return (string)$res['message'];
    }
    return gst_t($fallbackKey);
}

function listarDirectorioGestor($rutaSolicitada) {
    $rutaSolicitada = trim((string)$rutaSolicitada);
    if ($rutaSolicitada === '') {
        $rutaSolicitada = '/';
    }

    $esRoot = gstEsModoRootActivo();

    if ($esRoot) {
        if (!rutaEstaEnWhitelist($rutaSolicitada)) {
            return ['status' => 'error', 'message' => gst_t('err_invalid_path'), 'root_active' => true];
        }
        $res = gstEjecutarComoRoot(['op' => 'list_dir', 'path' => $rutaSolicitada]);
        if (!isset($res['status']) || $res['status'] !== 'success') {
            if (isset($res['code']) && $res['code'] === 'err_root_session_expired') {
                gstLimpiarSesionRoot();
                $esRoot = false;
            }
            return ['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_invalid_path'), 'root_active' => $esRoot];
        }

        $rutaReal = $res['ruta_actual'];
        $elementos = [];
        foreach ($res['elementos'] as $el) {
            $esDir = !empty($el['es_directorio']);
            $el['fecha']       = !empty($el['fecha']) ? $el['fecha'] : gst_t('unknown_date');
            $el['borrable']    = $esDir ? carpetaEsBorrable($el['ruta'], true) : archivoEsBorrable($el['ruta'], true);
            $el['renombrable'] = elementoEsRenombrable($el['ruta'], $esDir, true);
            $elementos[] = $el;
        }

        $rutaPadre = '';
        if ($rutaReal !== '/') {
            $candidatoPadre = dirname($rutaReal);
            if ($candidatoPadre !== '' && rutaEstaEnWhitelist($candidatoPadre)) {
                $rutaPadre = $candidatoPadre;
            }
        }

        return [
            'status'               => 'success',
            'ruta_actual'          => $rutaReal,
            'ruta_padre'           => $rutaPadre,
            'es_escribible_actual' => true,
            'propietario_actual'   => isset($res['propietario_actual']) ? $res['propietario_actual'] : 'root:root',
            'root_active'          => true,
            'elementos'            => $elementos
        ];
    }

    $rutaReal = realpath($rutaSolicitada);
    if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_dir($rutaReal)) {
        return ['status' => 'error', 'message' => gst_t('err_invalid_path'), 'root_active' => false];
    }

    $elementos = @scandir($rutaReal);
    if ($elementos === false) {
        return ['status' => 'error', 'message' => gst_t('err_no_read_dir', ['path' => $rutaReal]), 'root_active' => false];
    }

    $carpetas = [];
    $archivos = [];

    foreach ($elementos as $elem) {
        if ($elem === '.' || $elem === '..') continue;

        $rutaCompleta = unirRutaGestor($rutaReal, $elem);

        // Omitir directorios virtuales del kernel en la vista
        if (rutaEstaBloqueada($rutaCompleta)) {
            continue;
        }

        $esDir       = @is_dir($rutaCompleta);
        $mtime       = @filemtime($rutaCompleta);
        $fechaMod    = $mtime ? date('Y-m-d H:i:s', $mtime) : gst_t('unknown_date');
        $permisos    = obtenerPermisosSimbolicos($rutaCompleta);
        $propietario = obtenerPropietarioArchivo($rutaCompleta);
        $esAsterisk  = (strpos($propietario, 'asterisk:') === 0);
        $legible     = @is_readable($rutaCompleta);
        $escribible  = @is_writable($rutaCompleta);

        if ($esDir) {
            $carpetas[] = [
                'nombre'        => $elem,
                'ruta'          => $rutaCompleta,
                'es_directorio' => true,
                'tamano'        => '-',
                'fecha'         => $fechaMod,
                'permisos'      => $permisos,
                'propietario'   => $propietario,
                'es_asterisk'   => $esAsterisk,
                'legible'       => $legible,
                'escribible'    => $escribible,
                'borrable'      => carpetaEsBorrable($rutaCompleta, false),
                'renombrable'   => elementoEsRenombrable($rutaCompleta, true, false)
            ];
        } else {
            $tamanoBytes = @filesize($rutaCompleta);
            if ($tamanoBytes === false) $tamanoBytes = 0;

            $archivos[] = [
                'nombre'        => $elem,
                'ruta'          => $rutaCompleta,
                'es_directorio' => false,
                'tamano'        => formatearTamanoArchivo($tamanoBytes),
                'tamano_bytes'  => $tamanoBytes,
                'fecha'         => $fechaMod,
                'permisos'      => $permisos,
                'propietario'   => $propietario,
                'es_asterisk'   => $esAsterisk,
                'legible'       => $legible,
                'escribible'    => $escribible,
                'borrable'      => archivoEsBorrable($rutaCompleta, false),
                'renombrable'   => elementoEsRenombrable($rutaCompleta, false, false)
            ];
        }
    }

    usort($carpetas, function($a, $b) { return strcasecmp($a['nombre'], $b['nombre']); });
    usort($archivos, function($a, $b) { return strcasecmp($a['nombre'], $b['nombre']); });

    $rutaPadre = '';
    if ($rutaReal !== '/') {
        $candidatoPadre = dirname($rutaReal);
        if ($candidatoPadre !== '' && rutaEstaEnWhitelist($candidatoPadre)) {
            $rutaPadre = $candidatoPadre;
        }
    }

    return [
        'status'               => 'success',
        'ruta_actual'          => $rutaReal,
        'ruta_padre'           => $rutaPadre,
        'es_escribible_actual' => @is_writable($rutaReal),
        'propietario_actual'   => obtenerPropietarioArchivo($rutaReal),
        'root_active'          => false,
        'elementos'            => array_merge($carpetas, $archivos)
    ];
}

function _moduleContent(&$smarty, $module_name) {
    $langDict = cargarIdiomaGestor($module_name);

    if (isset($_REQUEST['action_gestor'])) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        $accion = trim($_REQUEST['action_gestor']);

        if ($accion === 'iniciar_root') {
            $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
            if (trim($password) === '') {
                echo json_encode(['status' => 'error', 'message' => gst_t('notify_enter_root_pass')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $verif = gstVerificarPasswordRoot($password);
            if (!empty($verif['ok']) && gstGuardarSesionRoot($password)) {
                registrarAuditoriaGestor('ROOT_LOGIN', '/ (root session enabled)');
                echo json_encode([
                    'status'      => 'success',
                    'root_active' => true,
                    'message'     => gst_t('msg_root_login_ok')
                ], JSON_UNESCAPED_UNICODE);
            } else {
                $detail = !empty($verif['detail']) ? ' (' . $verif['detail'] . ')' : '';
                registrarAuditoriaGestor('ROOT_FAIL', '/ (failed root login attempt' . $detail . ')');
                echo json_encode([
                    'status'      => 'error',
                    'root_active' => false,
                    'message'     => gst_t('err_root_auth_failed') . $detail
                ], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'cerrar_root') {
            if (gstEsModoRootActivo()) {
                registrarAuditoriaGestor('ROOT_LOGOUT', '/ (root session closed)');
            }
            gstLimpiarSesionRoot();
            echo json_encode([
                'status'      => 'success',
                'root_active' => false,
                'message'     => gst_t('msg_root_logout_ok')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($accion === 'listar_directorio') {
            $dir = isset($_POST['ruta']) && trim($_POST['ruta']) !== '' ? trim($_POST['ruta']) : '/';
            echo json_encode(listarDirectorioGestor($dir), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }

        if ($accion === 'leer_archivo') {
            $ruta = isset($_POST['ruta']) ? trim($_POST['ruta']) : '';
            $esRoot = gstEsModoRootActivo();
            $rutaReal = realpath($ruta);

            if ($esRoot && ($rutaReal === false || !@is_readable($rutaReal) || !@is_writable($rutaReal))) {
                if (!rutaEstaEnWhitelist($ruta)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_file_inaccessible')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot(['op' => 'read_file', 'path' => $ruta]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_file_inaccessible')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $contenido = base64_decode((string)$res['content_b64'], true);
                if ($contenido === false) $contenido = '';
                if (!mb_check_encoding($contenido, 'UTF-8')) {
                    if (function_exists('mb_convert_encoding')) {
                        $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252, ISO-8859-1, UTF-8');
                    } elseif (function_exists('iconv')) {
                        $contenido = @iconv('Windows-1252', 'UTF-8//IGNORE', $contenido);
                    } else {
                        $contenido = utf8_encode($contenido);
                    }
                }
                registrarAuditoriaGestor('LECTURA', $res['ruta']);
                echo json_encode([
                    'status'      => 'success',
                    'ruta'        => $res['ruta'],
                    'nombre'      => $res['nombre'],
                    'contenido'   => $contenido,
                    'borrable'    => archivoEsBorrable($res['ruta'], true),
                    'escribible'  => true,
                    'propietario' => $res['propietario']
                ], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_file($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_file_inaccessible')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!@is_readable($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_no_read_file')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $tamano = @filesize($rutaReal);
            if ($tamano !== false && $tamano > 2097152) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_file_too_large', ['size' => formatearTamanoArchivo($tamano)])], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (esArchivoBinarioGestor($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_binary_file')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $contenido = @file_get_contents($rutaReal);
            if ($contenido === false) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_disk_read')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!mb_check_encoding($contenido, 'UTF-8')) {
                if (function_exists('mb_convert_encoding')) {
                    $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252, ISO-8859-1, UTF-8');
                } elseif (function_exists('iconv')) {
                    $contenido = @iconv('Windows-1252', 'UTF-8//IGNORE', $contenido);
                } else {
                    $contenido = utf8_encode($contenido);
                }
            }

            registrarAuditoriaGestor('LECTURA', $rutaReal);

            echo json_encode([
                'status'      => 'success',
                'ruta'        => $rutaReal,
                'nombre'      => basename($rutaReal),
                'contenido'   => $contenido,
                'borrable'    => archivoEsBorrable($rutaReal, $esRoot),
                'escribible'  => $esRoot ? true : @is_writable($rutaReal),
                'propietario' => obtenerPropietarioArchivo($rutaReal)
            ], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }

        if ($accion === 'guardar_archivo') {
            $ruta       = isset($_POST['ruta']) ? trim($_POST['ruta']) : '';
            $nuevoTexto = isset($_POST['contenido']) ? (string)$_POST['contenido'] : '';
            $nuevoTextoLF = str_replace("\r\n", "\n", $nuevoTexto);
            $esRoot     = gstEsModoRootActivo();
            $rutaReal   = realpath($ruta);

            if ($esRoot && ($rutaReal === false || !@is_writable($rutaReal))) {
                if (!rutaEstaEnWhitelist($ruta)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_save_unauthorized')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot([
                    'op'          => 'write_file',
                    'path'        => $ruta,
                    'content_b64' => base64_encode($nuevoTextoLF)
                ]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_disk_write')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $contenidoPrevio = isset($res['prev_b64']) ? (string)base64_decode($res['prev_b64'], true) : '';
                registrarAuditoriaGestor('EDICION', $res['ruta'], $contenidoPrevio, $nuevoTextoLF);
                echo json_encode(['status' => 'success', 'message' => gst_t('msg_file_saved')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_file($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_save_unauthorized')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!@is_writable($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_file_readonly')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $contenidoPrevio = @file_get_contents($rutaReal);
            if (!mb_check_encoding($contenidoPrevio, 'UTF-8')) {
                if (function_exists('mb_convert_encoding')) {
                    $contenidoPrevio = mb_convert_encoding($contenidoPrevio, 'UTF-8', 'Windows-1252, ISO-8859-1, UTF-8');
                }
            }

            $resEscritura = @file_put_contents($rutaReal, $nuevoTextoLF);

            if ($resEscritura === false) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_disk_write')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            registrarAuditoriaGestor('EDICION', $rutaReal, $contenidoPrevio, $nuevoTextoLF);

            echo json_encode([
                'status'  => 'success',
                'message' => gst_t('msg_file_saved')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($accion === 'crear_archivo') {
            $rutaBase      = isset($_POST['ruta_base']) ? trim($_POST['ruta_base']) : '';
            $nombreArchivo = isset($_POST['nombre_archivo']) ? trim($_POST['nombre_archivo']) : '';
            $extension     = isset($_POST['extension']) ? strtolower(ltrim(trim($_POST['extension']), '.')) : '';
            $contenido     = isset($_POST['contenido']) ? (string)$_POST['contenido'] : '';
            $esRoot        = gstEsModoRootActivo();
            $rutaBaseReal  = realpath($rutaBase);

            $extPermitidas = obtenerExtensionesCreacionPermitidas();
            if (!in_array($extension, $extPermitidas, true)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_ext_not_allowed', ['exts' => '.' . implode(', .', $extPermitidas)])], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($nombreArchivo === '' || strpos($nombreArchivo, '/') !== false || strpos($nombreArchivo, '\\') !== false || strpos($nombreArchivo, '..') !== false) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_invalid_filename')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $sufijo = '.' . $extension;
            if (strtolower(substr($nombreArchivo, -strlen($sufijo))) === $sufijo) {
                $nombreFinal = $nombreArchivo;
            } else {
                $extEscrita = strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION));
                if ($extEscrita !== '' && in_array($extEscrita, $extPermitidas, true)) {
                    $nombreFinal = $nombreArchivo;
                } else {
                    $nombreFinal = $nombreArchivo . $sufijo;
                }
            }

            if (!preg_match('/^[a-zA-Z0-9._-]+$/', $nombreFinal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_filename_chars')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $contenidoLF = str_replace("\r\n", "\n", $contenido);

            if ($esRoot && ($rutaBaseReal === false || !@is_writable($rutaBaseReal))) {
                if (!rutaEstaEnWhitelist($rutaBase)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_invalid_base_dir')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot([
                    'op'          => 'create_file',
                    'base_dir'    => $rutaBase,
                    'filename'    => $nombreFinal,
                    'content_b64' => base64_encode($contenidoLF)
                ]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    if (isset($res['code']) && $res['code'] === 'err_file_exists') {
                        echo json_encode(['status' => 'error', 'message' => gst_t('err_file_exists', ['name' => $nombreFinal])], JSON_UNESCAPED_UNICODE);
                    } else {
                        echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_create_disk')], JSON_UNESCAPED_UNICODE);
                    }
                    exit;
                }
                registrarAuditoriaGestor('CREAR_ARCHIVO', $res['ruta'], null, $contenidoLF);
                echo json_encode([
                    'status'  => 'success',
                    'message' => gst_t('msg_file_created', ['name' => $nombreFinal]),
                    'ruta'    => $res['ruta'],
                    'nombre'  => $nombreFinal
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($rutaBaseReal === false || !rutaEstaEnWhitelist($rutaBaseReal) || !is_dir($rutaBaseReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_invalid_base_dir')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!@is_writable($rutaBaseReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_no_write_create')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $rutaFinal = unirRutaGestor($rutaBaseReal, $nombreFinal);
            if (file_exists($rutaFinal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_file_exists', ['name' => $nombreFinal])], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (@file_put_contents($rutaFinal, $contenidoLF) === false) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_create_disk')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            @chown($rutaFinal, 'asterisk');
            @chgrp($rutaFinal, 'asterisk');
            @chmod($rutaFinal, 0664);

            registrarAuditoriaGestor('CREAR_ARCHIVO', $rutaFinal, null, $contenidoLF);

            echo json_encode([
                'status'  => 'success',
                'message' => gst_t('msg_file_created', ['name' => $nombreFinal]),
                'ruta'    => $rutaFinal,
                'nombre'  => $nombreFinal
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($accion === 'renombrar_elemento') {
            $rutaActual  = isset($_POST['ruta_actual']) ? trim($_POST['ruta_actual']) : '';
            $nuevoNombre = isset($_POST['nuevo_nombre']) ? trim($_POST['nuevo_nombre']) : '';
            $esRoot      = gstEsModoRootActivo();
            $rutaReal    = realpath($rutaActual);

            if ($nuevoNombre === '' || $nuevoNombre === '.' || $nuevoNombre === '..' ||
                strpos($nuevoNombre, '/') !== false || strpos($nuevoNombre, '\\') !== false || strpos($nuevoNombre, '..') !== false) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_invalid_new_name')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($esRoot && ($rutaReal === false || !@is_writable(dirname($rutaReal)))) {
                if (!rutaEstaEnWhitelist($rutaActual)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_item_not_found')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if (!elementoEsRenombrable($rutaActual, is_dir($rutaActual), true)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_rename_blocked')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $dirPadre  = dirname($rutaActual);
                $nuevaRuta = unirRutaGestor($dirPadre, $nuevoNombre);
                if ($nuevaRuta === $rutaActual) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_same_name')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot(['op' => 'rename', 'src' => $rutaActual, 'dst' => $nuevaRuta]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    if (isset($res['code']) && $res['code'] === 'err_target_exists') {
                        echo json_encode(['status' => 'error', 'message' => gst_t('err_target_exists', ['name' => $nuevoNombre])], JSON_UNESCAPED_UNICODE);
                    } else {
                        echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_rename_failed')], JSON_UNESCAPED_UNICODE);
                    }
                    exit;
                }
                registrarAuditoriaGestor('RENOMBRAR', $rutaActual . ' -> ' . $nuevaRuta);
                echo json_encode([
                    'status'     => 'success',
                    'message'    => gst_t('msg_renamed', ['name' => $nuevoNombre]),
                    'nueva_ruta' => $nuevaRuta
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_item_not_found')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!elementoEsRenombrable($rutaReal, is_dir($rutaReal), $esRoot)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_rename_blocked')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $dirPadre  = dirname($rutaReal);
            $nuevaRuta = unirRutaGestor($dirPadre, $nuevoNombre);

            if ($nuevaRuta === $rutaReal) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_same_name')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (file_exists($nuevaRuta)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_target_exists', ['name' => $nuevoNombre])], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (@rename($rutaReal, $nuevaRuta)) {
                registrarAuditoriaGestor('RENOMBRAR', $rutaReal . ' -> ' . $nuevaRuta);
                echo json_encode([
                    'status'     => 'success',
                    'message'    => gst_t('msg_renamed', ['name' => $nuevoNombre]),
                    'nueva_ruta' => $nuevaRuta
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_rename_failed')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'crear_backup') {
            $ruta     = isset($_POST['ruta']) ? trim($_POST['ruta']) : '';
            $esRoot   = gstEsModoRootActivo();
            $rutaReal = realpath($ruta);

            if ($esRoot && ($rutaReal === false || !@is_readable($rutaReal) || !@is_writable(dirname($rutaReal)))) {
                if (!rutaEstaEnWhitelist($ruta)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_backup_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $dirPadre     = dirname($ruta);
                $nombreBase   = basename($ruta);
                $marcaTiempo  = date('Ymd_His');
                $nombreBackup = $nombreBase . '.bak.' . $marcaTiempo;
                $rutaBackup   = unirRutaGestor($dirPadre, $nombreBackup);
                $res = gstEjecutarComoRoot(['op' => 'backup', 'src' => $ruta, 'dst' => $rutaBackup]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_backup_copy')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                registrarAuditoriaGestor('BACKUP', $ruta . ' -> ' . $nombreBackup);
                echo json_encode([
                    'status'        => 'success',
                    'message'       => gst_t('msg_backup_created', ['name' => $nombreBackup]),
                    'backup_nombre' => $nombreBackup,
                    'backup_ruta'   => $rutaBackup
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_file($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_backup_invalid')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!@is_readable($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_backup_no_read')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $dirPadre = dirname($rutaReal);
            if (!@is_writable($dirPadre)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_backup_no_write', ['path' => $dirPadre])], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $nombreBase   = basename($rutaReal);
            $marcaTiempo  = date('Ymd_His');
            $nombreBackup = $nombreBase . '.bak.' . $marcaTiempo;
            $rutaBackup   = unirRutaGestor($dirPadre, $nombreBackup);

            $contador = 1;
            while (file_exists($rutaBackup)) {
                $nombreBackup = $nombreBase . '.bak.' . $marcaTiempo . '_' . $contador;
                $rutaBackup   = unirRutaGestor($dirPadre, $nombreBackup);
                $contador++;
            }

            if (@copy($rutaReal, $rutaBackup)) {
                @chown($rutaBackup, 'asterisk');
                @chgrp($rutaBackup, 'asterisk');
                @chmod($rutaBackup, 0664);

                registrarAuditoriaGestor('BACKUP', $rutaReal . ' -> ' . $nombreBackup);

                echo json_encode([
                    'status'        => 'success',
                    'message'       => gst_t('msg_backup_created', ['name' => $nombreBackup]),
                    'backup_nombre' => $nombreBackup,
                    'backup_ruta'   => $rutaBackup
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_backup_copy')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'crear_carpeta') {
            $rutaBase      = isset($_POST['ruta_base']) ? trim($_POST['ruta_base']) : '';
            $nombreCarpeta = isset($_POST['nombre_carpeta']) ? trim($_POST['nombre_carpeta']) : '';
            $esRoot        = gstEsModoRootActivo();
            $rutaBaseReal  = realpath($rutaBase);

            $nombreLimpio = trim(str_replace(['\\', '..'], ['/', ''], $nombreCarpeta), '/');
            if ($nombreLimpio === '') {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_invalid_foldername')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($esRoot && ($rutaBaseReal === false || !@is_writable($rutaBaseReal))) {
                if (!rutaEstaEnWhitelist($rutaBase)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_base_dir_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot(['op' => 'create_dir', 'base_dir' => $rutaBase, 'rel_path' => $nombreLimpio]);
                if (!isset($res['status']) || $res['status'] !== 'success') {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_folder_create')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                registrarAuditoriaGestor('CREAR_DIR', $res['ruta']);
                echo json_encode(['status' => 'success', 'message' => gst_t('msg_folder_created')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($rutaBaseReal === false || !rutaEstaEnWhitelist($rutaBaseReal) || !is_dir($rutaBaseReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_base_dir_invalid')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!@is_writable($rutaBaseReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_no_write_dir')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $nuevaRuta = unirRutaGestor($rutaBaseReal, $nombreLimpio);
            if (file_exists($nuevaRuta)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_folder_exists')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $creada = crearDirectoriosConPropietario($rutaBaseReal, $nombreLimpio);
            if ($creada !== false) {
                registrarAuditoriaGestor('CREAR_DIR', $creada);
                echo json_encode(['status' => 'success', 'message' => gst_t('msg_folder_created')], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_folder_create')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'subir_archivo') {
            $rutaDestinoDir  = isset($_POST['ruta_destino']) ? trim($_POST['ruta_destino']) : '';
            $esRoot          = gstEsModoRootActivo();
            $rutaDestinoReal = realpath($rutaDestinoDir);
            $usarRootSubida  = $esRoot && ($rutaDestinoReal === false || !@is_writable($rutaDestinoReal));

            if ($usarRootSubida) {
                if (!rutaEstaEnWhitelist($rutaDestinoDir)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_upload_dest_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            } else {
                if ($rutaDestinoReal === false || !rutaEstaEnWhitelist($rutaDestinoReal) || !is_dir($rutaDestinoReal)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_upload_dest_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if (!@is_writable($rutaDestinoReal)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_upload_no_write', ['path' => $rutaDestinoReal])], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            $listaArchivos = [];
            if (isset($_FILES['archivos_subida']) && is_array($_FILES['archivos_subida']['name'])) {
                $rutasRelativas = isset($_POST['rutas_relativas']) && is_array($_POST['rutas_relativas']) ? $_POST['rutas_relativas'] : [];
                $total = count($_FILES['archivos_subida']['name']);
                for ($i = 0; $i < $total; $i++) {
                    $listaArchivos[] = [
                        'name'          => $_FILES['archivos_subida']['name'][$i],
                        'tmp_name'      => $_FILES['archivos_subida']['tmp_name'][$i],
                        'error'         => $_FILES['archivos_subida']['error'][$i],
                        'size'          => $_FILES['archivos_subida']['size'][$i],
                        'ruta_relativa' => isset($rutasRelativas[$i]) ? (string)$rutasRelativas[$i] : $_FILES['archivos_subida']['name'][$i]
                    ];
                }
            } elseif (isset($_FILES['archivo_subida'])) {
                $rutaRel = isset($_POST['ruta_relativa']) && trim($_POST['ruta_relativa']) !== ''
                    ? (string)$_POST['ruta_relativa']
                    : (string)$_FILES['archivo_subida']['name'];
                $listaArchivos[] = [
                    'name'          => $_FILES['archivo_subida']['name'],
                    'tmp_name'      => $_FILES['archivo_subida']['tmp_name'],
                    'error'         => $_FILES['archivo_subida']['error'],
                    'size'          => $_FILES['archivo_subida']['size'],
                    'ruta_relativa' => $rutaRel
                ];
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_no_files_received')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $subidos = 0;
            $errores = [];

            foreach ($listaArchivos as $item) {
                if ($item['error'] !== UPLOAD_ERR_OK) {
                    $errores[] = $item['name'] . ' (' . gst_t('err_php_upload', ['code' => $item['error']]) . ')';
                    continue;
                }

                $relLimpia = trim(str_replace('\\', '/', $item['ruta_relativa']), '/');
                if ($relLimpia === '' || strpos($relLimpia, '..') !== false) {
                    $errores[] = $item['name'] . ' (' . gst_t('err_invalid_relpath') . ')';
                    continue;
                }

                $partes = array_values(array_filter(explode('/', $relLimpia), function($p) {
                    return $p !== '' && $p !== '.';
                }));

                if (empty($partes)) {
                    $errores[] = $item['name'] . ' (' . gst_t('err_empty_name') . ')';
                    continue;
                }

                $nombreArchivo = array_pop($partes);
                if ($nombreArchivo === '' || $nombreArchivo === '.' || $nombreArchivo === '..') {
                    $errores[] = $item['name'] . ' (' . gst_t('err_disallowed_name') . ')';
                    continue;
                }

                if ($usarRootSubida) {
                    $tmpStage = @tempnam(sys_get_temp_dir(), 'gst_up_');
                    if ($tmpStage === false || !@move_uploaded_file($item['tmp_name'], $tmpStage)) {
                        if ($tmpStage) @unlink($tmpStage);
                        $errores[] = $relLimpia . ' (' . gst_t('err_save_disk') . ')';
                        continue;
                    }
                    $res = gstEjecutarComoRoot([
                        'op'        => 'move_upload',
                        'tmp_src'   => $tmpStage,
                        'dest_dir'  => $rutaDestinoDir,
                        'rel_parts' => $partes,
                        'filename'  => $nombreArchivo
                    ]);
                    if (file_exists($tmpStage)) @unlink($tmpStage);
                    if (isset($res['status']) && $res['status'] === 'success') {
                        $prev = !empty($res['prev_b64']) ? base64_decode($res['prev_b64'], true) : null;
                        $new  = !empty($res['new_b64']) ? base64_decode($res['new_b64'], true) : null;
                        registrarAuditoriaGestor(!empty($res['existed']) ? 'EDICION' : 'SUBIDA', $res['ruta'], $prev, $new);
                        $subidos++;
                    } else {
                        $errores[] = $relLimpia . ' (' . gstMensajeErrorRoot($res, 'err_save_disk') . ')';
                    }
                    continue;
                }

                $dirFinal = $rutaDestinoReal;
                if (!empty($partes)) {
                    $dirFinal = crearDirectoriosConPropietario($rutaDestinoReal, implode('/', $partes));
                    if ($dirFinal === false) {
                        $errores[] = $relLimpia . ' (' . gst_t('err_subfolder_create') . ')';
                        continue;
                    }
                }

                $rutaFinal   = unirRutaGestor($dirFinal, $nombreArchivo);
                $esReemplazo = file_exists($rutaFinal);

                $contenidoPrevio = null;
                if ($esReemplazo && @filesize($rutaFinal) <= 524288 && !esArchivoBinarioGestor($rutaFinal)) {
                    $contenidoPrevio = @file_get_contents($rutaFinal);
                }

                if (@move_uploaded_file($item['tmp_name'], $rutaFinal)) {
                    @chown($rutaFinal, 'asterisk');
                    @chgrp($rutaFinal, 'asterisk');
                    @chmod($rutaFinal, 0664);

                    $contenidoNuevo = null;
                    if (@filesize($rutaFinal) <= 524288 && !esArchivoBinarioGestor($rutaFinal)) {
                        $contenidoNuevo = @file_get_contents($rutaFinal);
                    }

                    registrarAuditoriaGestor($esReemplazo ? 'EDICION' : 'SUBIDA', $rutaFinal, $contenidoPrevio, $contenidoNuevo);
                    $subidos++;
                } else {
                    $errores[] = $relLimpia . ' (' . gst_t('err_save_disk') . ')';
                }
            }

            if ($subidos > 0 && empty($errores)) {
                echo json_encode([
                    'status'  => 'success',
                    'subidos' => $subidos,
                    'message' => ($subidos === 1) ? gst_t('msg_file_uploaded_one') : gst_t('msg_file_uploaded_many', ['count' => $subidos])
                ], JSON_UNESCAPED_UNICODE);
            } elseif ($subidos > 0) {
                echo json_encode([
                    'status'  => 'partial',
                    'subidos' => $subidos,
                    'errores' => $errores,
                    'message' => gst_t('msg_upload_partial', ['ok' => $subidos, 'fail' => count($errores)])
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode([
                    'status'  => 'error',
                    'errores' => $errores,
                    'message' => !empty($errores) ? gst_t('err_upload_prefix', ['errors' => implode('; ', $errores)]) : gst_t('err_upload_none')
                ], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'eliminar_archivo') {
            $ruta     = isset($_POST['ruta']) ? trim($_POST['ruta']) : '';
            $esRoot   = gstEsModoRootActivo();
            $rutaReal = realpath($ruta);

            if ($esRoot && ($rutaReal === false || !@is_writable(dirname($rutaReal)))) {
                if (!rutaEstaEnWhitelist($ruta)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_file_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if (!archivoEsBorrable($ruta, true)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_file_blocked')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot(['op' => 'delete_file', 'path' => $ruta]);
                if (isset($res['status']) && $res['status'] === 'success') {
                    $prev = !empty($res['prev_b64']) ? base64_decode($res['prev_b64'], true) : null;
                    registrarAuditoriaGestor('ELIMINACION', $res['ruta'], $prev, null);
                    echo json_encode(['status' => 'success', 'message' => gst_t('msg_file_deleted')], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_delete_file_fail')], JSON_UNESCAPED_UNICODE);
                }
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_file($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_file_invalid')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!archivoEsBorrable($rutaReal, $esRoot)) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => gst_t('err_delete_file_blocked')
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $contenidoRespaldo = (@filesize($rutaReal) <= 524288 && !esArchivoBinarioGestor($rutaReal)) ? @file_get_contents($rutaReal) : null;
            $borrado = @unlink($rutaReal);

            if ($borrado) {
                registrarAuditoriaGestor('ELIMINACION', $rutaReal, $contenidoRespaldo, null);
                echo json_encode(['status' => 'success', 'message' => gst_t('msg_file_deleted')], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_file_fail')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'eliminar_carpeta') {
            $ruta     = isset($_POST['ruta']) ? trim($_POST['ruta']) : '';
            $esRoot   = gstEsModoRootActivo();
            $rutaReal = realpath($ruta);

            if ($esRoot && ($rutaReal === false || !@is_writable(dirname($rutaReal)))) {
                if (!rutaEstaEnWhitelist($ruta)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_folder_invalid')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if (!carpetaEsBorrable($ruta, true)) {
                    echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_folder_blocked')], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = gstEjecutarComoRoot(['op' => 'delete_dir', 'path' => $ruta]);
                if (isset($res['status']) && $res['status'] === 'success') {
                    registrarAuditoriaGestor('ELIMINAR_DIR', $res['ruta'], null, null);
                    echo json_encode(['status' => 'success', 'message' => gst_t('msg_folder_deleted')], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['status' => 'error', 'message' => gstMensajeErrorRoot($res, 'err_delete_folder_fail')], JSON_UNESCAPED_UNICODE);
                }
                exit;
            }

            if ($rutaReal === false || !rutaEstaEnWhitelist($rutaReal) || !is_dir($rutaReal)) {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_folder_invalid')], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!carpetaEsBorrable($rutaReal, $esRoot)) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => gst_t('err_delete_folder_blocked')
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (eliminarDirectorioRecursivo($rutaReal)) {
                registrarAuditoriaGestor('ELIMINAR_DIR', $rutaReal, null, null);
                echo json_encode(['status' => 'success', 'message' => gst_t('msg_folder_deleted')], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_delete_folder_fail')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($accion === 'recargar_dialplan') {
            $salida = @shell_exec("/usr/sbin/asterisk -rx 'dialplan reload' 2>&1");
            registrarAuditoriaGestor('RELOAD', '/etc/asterisk (dialplan reload)');
            echo json_encode([
                'status'  => 'success',
                'message' => gst_t('msg_dialplan_reloaded'),
                'output'  => trim((string)$salida)
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($accion === 'listar_bitacora') {
            $pagina    = isset($_POST['pagina']) ? (int)$_POST['pagina'] : 1;
            $porPagina = isset($_POST['por_pagina']) ? (int)$_POST['por_pagina'] : 30;
            $busqueda  = isset($_POST['busqueda']) ? trim((string)$_POST['busqueda']) : '';
            $resultado = obtenerEventosBitacoraPaginado($pagina, $porPagina, $busqueda);
            echo json_encode([
                'status'        => 'success',
                'eventos'       => $resultado['eventos'],
                'total'         => $resultado['total'],
                'pagina'        => $resultado['pagina'],
                'por_pagina'    => $resultado['por_pagina'],
                'total_paginas' => $resultado['total_paginas']
            ], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }

        if ($accion === 'detalle_diff') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $detalle = obtenerDetalleBitacoraPorId($id);
            if ($detalle) {
                echo json_encode(['status' => 'success', 'detalle' => $detalle], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            } else {
                echo json_encode(['status' => 'error', 'message' => gst_t('err_audit_not_found')], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => gst_t('err_unknown_action')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $html_path  = dirname(__FILE__) . "/themes/default/index.html";
    $css_ver    = @filemtime(dirname(__FILE__) . "/themes/default/style.css") ?: time();
    $js_ver     = @filemtime(dirname(__FILE__) . "/themes/default/script.js") ?: time();

    $css_url    = "modules/$module_name/themes/default/style.css?v=$css_ver";
    $js_url     = "modules/$module_name/themes/default/script.js?v=$js_ver";
    $module_url = "index.php?menu=" . urlencode($module_name);

    $template_html = file_get_contents($html_path);

    $i18nJson = json_encode($langDict, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($i18nJson === false) {
        $i18nJson = '{}';
    }

    $reemplazos = [
        '{{CSS_URL}}'                        => htmlspecialchars($css_url, ENT_QUOTES, 'UTF-8'),
        '{{JS_URL}}'                         => htmlspecialchars($js_url, ENT_QUOTES, 'UTF-8'),
        '{{MODULE_URL}}'                     => htmlspecialchars($module_url, ENT_QUOTES, 'UTF-8'),
        '{{ROOT_ACTIVE}}'                    => gstEsModoRootActivo() ? '1' : '0',
        '{{DIR_ROOT}}'                       => '/',
        '{{DIR_ASTERISK}}'                   => '/etc/asterisk',
        '{{DIR_HTML}}'                       => '/var/www/html',
        '{{DIR_MODULES}}'                    => '/var/www/html/modules',
        '{{DIR_ADMINMODULES}}'               => '/var/www/html/admin/modules',
        '{{DIR_SOUNDS}}'                     => '/var/lib/asterisk/sounds',
        '{{DIR_LOGS}}'                       => '/var/log/asterisk',
        '{{I18N_JSON}}'                      => $i18nJson,

        // Translated HTML strings
        '{{T_HEADER_TITLE}}'                 => gst_te('header_title'),
        '{{T_INSTRUCTIONS_TITLE}}'           => gst_te('instructions_title'),
        '{{T_INSTRUCTION_1}}'                => gst_t('instruction_1'),
        '{{T_INSTRUCTION_2}}'                => gst_t('instruction_2'),
        '{{T_INSTRUCTION_3}}'                => gst_t('instruction_3'),
        '{{T_INSTRUCTION_4}}'                => gst_t('instruction_4'),
        '{{T_TAB_EXPLORER}}'                 => gst_te('tab_explorer'),
        '{{T_TAB_AUDIT}}'                    => gst_te('tab_audit'),
        '{{T_EXPLORER_HEADER}}'              => gst_te('explorer_header'),
        '{{T_QUICK_ROOT_TITLE}}'             => gst_te('quick_root_title'),
        '{{T_QUICK_ROOT}}'                   => gst_te('quick_root'),
        '{{T_QUICK_HTML_TITLE}}'             => gst_te('quick_html_title'),
        '{{T_FILTER_ONLY_ASTERISK_TITLE}}'   => gst_te('filter_only_asterisk_title'),
        '{{T_FILTER_ONLY_ASTERISK}}'         => gst_t('filter_only_asterisk'),
        '{{T_SEARCH_FILES_PLACEHOLDER}}'     => gst_te('search_files_placeholder'),
        '{{T_BTN_BACK}}'                     => gst_te('btn_back'),
        '{{T_BTN_NEW_FILE}}'                 => gst_te('btn_new_file'),
        '{{T_BTN_NEW_FOLDER}}'               => gst_te('btn_new_folder'),
        '{{T_BTN_UPLOAD}}'                   => gst_te('btn_upload'),
        '{{T_BTN_RELOAD_DIALPLAN}}'          => gst_te('btn_reload_dialplan'),
        '{{T_PATH_INPUT_PLACEHOLDER}}'       => gst_te('path_input_placeholder'),
        '{{T_BTN_GO_TITLE}}'                 => gst_te('btn_go_title'),
        '{{T_BTN_GO}}'                       => gst_te('btn_go'),
        '{{T_DROP_HERE_TITLE}}'              => gst_te('drop_here_title'),
        '{{T_DROP_HERE_TARGET}}'             => gst_te('drop_here_target'),
        '{{T_COL_NAME}}'                     => gst_te('col_name'),
        '{{T_COL_SIZE}}'                     => gst_te('col_size'),
        '{{T_COL_OWNER}}'                    => gst_te('col_owner'),
        '{{T_COL_MODIFIED}}'                 => gst_te('col_modified'),
        '{{T_COL_PERMISSIONS}}'              => gst_te('col_permissions'),
        '{{T_COL_OPERATIONS}}'               => gst_te('col_operations'),
        '{{T_LOADING_DIRECTORY}}'            => gst_te('loading_directory'),
        '{{T_AUDIT_HEADER}}'                 => gst_te('audit_header'),
        '{{T_BTN_REFRESH_AUDIT}}'            => gst_te('btn_refresh_audit'),
        '{{T_AUDIT_PER_PAGE_LABEL}}'         => gst_te('audit_per_page_label'),
        '{{T_SEARCH_AUDIT_PLACEHOLDER}}'     => gst_te('search_audit_placeholder'),
        '{{T_BTN_FIRST}}'                    => gst_te('btn_first'),
        '{{T_BTN_PREV}}'                     => gst_te('btn_prev'),
        '{{T_BTN_NEXT}}'                     => gst_te('btn_next'),
        '{{T_BTN_LAST}}'                     => gst_te('btn_last'),
        '{{T_AUDIT_COL_ID}}'                 => gst_te('audit_col_id'),
        '{{T_AUDIT_COL_DATETIME}}'           => gst_te('audit_col_datetime'),
        '{{T_AUDIT_COL_USER}}'               => gst_te('audit_col_user'),
        '{{T_AUDIT_COL_CLIENT}}'             => gst_te('audit_col_client'),
        '{{T_AUDIT_COL_ACTION}}'             => gst_te('audit_col_action'),
        '{{T_AUDIT_COL_PATH}}'               => gst_te('audit_col_path'),
        '{{T_AUDIT_COL_DETAILS}}'            => gst_te('audit_col_details'),
        '{{T_MODAL_NEW_FILE_TITLE}}'         => gst_te('modal_new_file_title'),
        '{{T_MODAL_CREATE_IN}}'              => gst_te('modal_create_in'),
        '{{T_MODAL_ALLOWED_FORMAT}}'         => gst_te('modal_allowed_format'),
        '{{T_MODAL_FILE_NAME}}'              => gst_te('modal_file_name'),
        '{{T_MODAL_FILE_NAME_PLACEHOLDER}}'  => gst_te('modal_file_name_placeholder'),
        '{{T_MODAL_INITIAL_CONTENT}}'        => gst_te('modal_initial_content'),
        '{{T_MODAL_INITIAL_CONTENT_PH}}'     => gst_te('modal_initial_content_placeholder'),
        '{{T_MODAL_OPEN_AFTER_CREATE}}'      => gst_te('modal_open_after_create'),
        '{{T_BTN_CANCEL}}'                   => gst_te('btn_cancel'),
        '{{T_BTN_CREATE_FILE}}'              => gst_te('btn_create_file'),
        '{{T_MODAL_RENAME_TITLE}}'           => gst_te('modal_rename_title'),
        '{{T_MODAL_CURRENT_ITEM}}'           => gst_te('modal_current_item'),
        '{{T_MODAL_NEW_NAME}}'               => gst_te('modal_new_name'),
        '{{T_MODAL_RENAME_HINT}}'            => gst_t('modal_rename_hint'),
        '{{T_BTN_SAVE_NAME}}'                => gst_te('btn_save_name'),
        '{{T_MODAL_NEW_FOLDER_TITLE}}'       => gst_te('modal_new_folder_title'),
        '{{T_MODAL_CREATE_INSIDE}}'          => gst_te('modal_create_inside'),
        '{{T_MODAL_FOLDER_NAME}}'            => gst_te('modal_folder_name'),
        '{{T_MODAL_FOLDER_NAME_PH}}'         => gst_te('modal_folder_name_placeholder'),
        '{{T_MODAL_FOLDER_HINT}}'            => gst_t('modal_folder_hint'),
        '{{T_BTN_CREATE_FOLDER}}'            => gst_te('btn_create_folder'),
        '{{T_MODAL_UPLOAD_TITLE}}'           => gst_te('modal_upload_title'),
        '{{T_MODAL_DEST_DIR}}'               => gst_te('modal_dest_dir'),
        '{{T_MODAL_DROPZONE_TITLE}}'         => gst_te('modal_dropzone_title'),
        '{{T_MODAL_DROPZONE_SUBTITLE}}'      => gst_t('modal_dropzone_subtitle'),
        '{{T_BTN_CHOOSE_FILES}}'             => gst_te('btn_choose_files'),
        '{{T_BTN_CHOOSE_FOLDER}}'            => gst_te('btn_choose_folder'),
        '{{T_BTN_CLEAR_QUEUE}}'              => gst_te('btn_clear_queue'),
        '{{T_STATUS_PREPARING_UPLOAD}}'      => gst_te('status_preparing_upload'),
        '{{T_MODAL_UPLOAD_REPLACE_HINT}}'    => gst_te('modal_upload_replace_hint'),
        '{{T_BTN_UPLOAD_SERVER}}'            => gst_te('btn_upload_server'),
        '{{T_MODAL_EDITOR_TITLE}}'           => gst_te('modal_editor_title'),
        '{{T_BTN_CLOSE}}'                    => gst_te('btn_close'),
        '{{T_BTN_SAVE_CHANGES}}'             => gst_te('btn_save_changes'),
        '{{T_MODAL_DIFF_TITLE}}'             => gst_te('modal_diff_title'),
        '{{T_MODAL_CONFIRM_DELETE_TITLE}}'   => gst_te('modal_confirm_delete_title'),
        '{{T_MODAL_CONFIRM_DELETE_WARNING}}' => gst_te('modal_confirm_delete_warning'),
        '{{T_BTN_DELETE}}'                   => gst_te('btn_delete'),
        '{{T_BTN_ACCEPT}}'                   => gst_te('btn_accept'),
        '{{T_BTN_LOGIN_ROOT}}'               => gst_te('btn_login_root'),
        '{{T_MODAL_ROOT_TITLE}}'             => gst_te('modal_root_title'),
        '{{T_MODAL_ROOT_WARNING}}'           => gst_t('modal_root_warning'),
        '{{T_MODAL_ROOT_PASSWORD}}'          => gst_te('modal_root_password'),
        '{{T_MODAL_ROOT_PASSWORD_PH}}'       => gst_te('modal_root_password_ph'),
        '{{T_BTN_CONFIRM_ROOT}}'             => gst_te('btn_confirm_root')
    ];

    return strtr($template_html, $reemplazos);
}
?>
