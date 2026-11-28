<?php
/*============================================================================
  Modulo: Gestor de Archivos y Bitacora de Cambios PBX (Issabel 5)
  Archivo: db/gestor_db.php
  Version: 2.0
============================================================================*/

function obtenerRutaDBGestor() {
    return dirname(__FILE__) . '/gestordearchivos.db';
}

function conectarSQLiteGestor() {
    static $db = null;
    if ($db !== null) {
        return $db;
    }

    $db_dir  = dirname(__FILE__);
    $db_path = obtenerRutaDBGestor();

    if (!is_dir($db_dir)) {
        @mkdir($db_dir, 0775, true);
    }

    try {
        $db = new PDO("sqlite:$db_path");
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec("PRAGMA busy_timeout = 5000;");
        $db->exec("PRAGMA journal_mode = WAL;");

        $db->exec("CREATE TABLE IF NOT EXISTS gestor_bitacora (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fecha_hora DATETIME DEFAULT CURRENT_TIMESTAMP,
            usuario TEXT NOT NULL,
            ip_remota TEXT NOT NULL,
            mac_cliente TEXT DEFAULT 'No disponible',
            dispositivo TEXT DEFAULT 'PC',
            accion TEXT NOT NULL,
            ruta_archivo TEXT NOT NULL,
            contenido_previo TEXT,
            contenido_nuevo TEXT,
            resumen_diff TEXT
        )");

        $cols = [];
        $stmtCols = $db->query("PRAGMA table_info(gestor_bitacora)");
        if ($stmtCols) {
            while ($c = $stmtCols->fetch(PDO::FETCH_ASSOC)) {
                $cols[$c['name']] = true;
            }
        }
        if (empty($cols['mac_cliente'])) {
            @$db->exec("ALTER TABLE gestor_bitacora ADD COLUMN mac_cliente TEXT DEFAULT 'No disponible'");
        }
        if (empty($cols['dispositivo'])) {
            @$db->exec("ALTER TABLE gestor_bitacora ADD COLUMN dispositivo TEXT DEFAULT 'PC'");
        }

        $db->exec("CREATE TABLE IF NOT EXISTS gestor_meta (
            clave TEXT PRIMARY KEY,
            valor TEXT
        )");

        $db->prepare("INSERT OR REPLACE INTO gestor_meta (clave, valor) VALUES ('schema_version', '2.0')")->execute();

        return $db;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Accesos rapidos principales del sistema
 */
function obtenerDirectoriosPermitidos() {
    return [
        '/',
        '/etc/asterisk',
        '/var/www/html',
        '/var/www/html/modules',
        '/var/www/html/admin/modules',
        '/var/lib/asterisk/sounds',
        '/var/log/asterisk'
    ];
}

/**
 * Directorios virtuales del kernel o sensibles bloqueados para navegacion
 */
function obtenerRutasBloqueadas() {
    $bloqueadas = [
        '/proc',
        '/sys',
        '/dev',
        '/boot'
    ];
    if (!function_exists('gstEsModoRootActivo') || !gstEsModoRootActivo()) {
        $bloqueadas[] = '/root';
    }
    return $bloqueadas;
}

/**
 * Extensiones permitidas para la creacion directa de archivos desde el gestor
 */
function obtenerExtensionesCreacionPermitidas() {
    return ['conf', 'php', 'html', 'css', 'js', 'tpl'];
}

/**
 * Rutas absolutas del sistema que NUNCA se pueden borrar ni renombrar
 */
function obtenerRutasProtegidasSistema() {
    return [
        '/',
        '/bin',
        '/boot',
        '/dev',
        '/etc',
        '/etc/asterisk',
        '/home',
        '/lib',
        '/lib64',
        '/media',
        '/mnt',
        '/opt',
        '/proc',
        '/root',
        '/run',
        '/sbin',
        '/srv',
        '/sys',
        '/tmp',
        '/usr',
        '/var',
        '/var/lib',
        '/var/lib/asterisk',
        '/var/lib/asterisk/sounds',
        '/var/log',
        '/var/log/asterisk',
        '/var/spool',
        '/var/spool/asterisk',
        '/var/www',
        '/var/www/html',
        '/var/www/html/modules',
        '/var/www/html/admin',
        '/var/www/html/admin/modules',
        '/var/www/html/libs',
        '/var/www/html/themes'
    ];
}

/**
 * Carpetas del nucleo de Issabel que NUNCA se pueden borrar ni renombrar
 */
function obtenerCarpetasProtegidas() {
    return [
        '_issabelpanel',
        '_issabelutils',
        'dashboard',
        'pbxadmin',
        'cdrreport',
        'endpointconfigurator',
        'rep_trunks',
        'sec_weak_keys',
        'userlist',
        'recordings',
        'gestordearchivos' // Proteccion contra autoborrado del modulo
    ];
}

/**
 * Archivos maestros del PBX protegidos contra borrado y renombrado
 */
function obtenerArchivosProtegidosBorrado() {
    return [
        'extensions.conf',
        'extensions_custom.conf',
        'extensions_additional.conf',
        'extensions_override_issabelpbx.conf',
        'sip.conf',
        'sip_additional.conf',
        'sip_custom.conf',
        'pjsip.conf',
        'amportal.conf',
        'asterisk.conf',
        'modules.conf',
        'globals_custom.conf',
        'manager.conf',
        'http.conf'
    ];
}

/**
 * Verifica si una ruta pertenece a los directorios virtuales/bloqueados del kernel
 */
function rutaEstaBloqueada($rutaReal) {
    if ($rutaReal === false || $rutaReal === '') {
        return true;
    }
    $normalizada = ($rutaReal === '/') ? '/' : rtrim($rutaReal, '/');
    foreach (obtenerRutasBloqueadas() as $bloq) {
        if ($normalizada === $bloq || strpos($normalizada, $bloq . '/') === 0) {
            return true;
        }
    }
    return false;
}

/**
 * Permite navegar por cualquier carpeta accesible del sistema (como WinSCP),
 * bloqueando unicamente directorios virtuales del kernel (/proc, /sys, /dev, /boot, /root).
 */
function rutaEstaEnWhitelist($ruta) {
    $ruta = trim((string)$ruta);
    if ($ruta === '') {
        return false;
    }

    $esRoot = function_exists('gstEsModoRootActivo') && gstEsModoRootActivo();

    $rutaReal = realpath($ruta);
    if ($rutaReal === false) {
        $carpetaPadre = realpath(dirname($ruta));
        if ($carpetaPadre === false) {
            if ($esRoot && strpos($ruta, '/') === 0 && strpos($ruta, '..') === false) {
                $rutaReal = ($ruta === '/') ? '/' : rtrim($ruta, '/');
            } else {
                return false;
            }
        } else {
            $rutaReal = $carpetaPadre;
        }
    }

    if (rutaEstaBloqueada($rutaReal)) {
        return false;
    }

    return true;
}

/**
 * Devuelve el propietario y grupo en formato usuario:grupo (ej. asterisk:asterisk)
 */
function obtenerPropietarioArchivo($ruta) {
    $uid = @fileowner($ruta);
    $gid = @filegroup($ruta);
    if ($uid === false && $gid === false) {
        return 'desconocido';
    }

    $user = (string)$uid;
    $group = (string)$gid;

    if ($uid !== false && function_exists('posix_getpwuid')) {
        $pw = @posix_getpwuid($uid);
        if (is_array($pw) && isset($pw['name'])) {
            $user = $pw['name'];
        }
    }
    if ($gid !== false && function_exists('posix_getgrgid')) {
        $gr = @posix_getgrgid($gid);
        if (is_array($gr) && isset($gr['name'])) {
            $group = $gr['name'];
        }
    }

    return $user . ':' . $group;
}

/**
 * Evalua si una carpeta puede ser eliminada
 */
function carpetaEsBorrable($ruta, $esRoot = null) {
    if ($esRoot === null) {
        $esRoot = function_exists('gstEsModoRootActivo') && gstEsModoRootActivo();
    }

    $rutaReal = realpath($ruta);
    if ($rutaReal === false) {
        if (!$esRoot) return false;
        $rutaReal = (string)$ruta;
    } elseif (!is_dir($rutaReal)) {
        return false;
    }

    $normalizada = ($rutaReal === '/') ? '/' : rtrim($rutaReal, '/');

    // 1. Prohibido eliminar rutas criticas del sistema
    foreach (obtenerRutasProtegidasSistema() as $protegida) {
        if ($normalizada === $protegida) {
            return false;
        }
    }

    // 2. Prohibido eliminar modulos nativos o el propio gestor
    $nombre = basename($normalizada);
    $protegidas = obtenerCarpetasProtegidas();
    if (in_array(strtolower($nombre), array_map('strtolower', $protegidas), true)) {
        if (strtolower($nombre) === 'gestordearchivos' ||
            strpos($normalizada, '/var/www/html/modules/') === 0 ||
            strpos($normalizada, '/var/www/html/admin/modules/') === 0) {
            return false;
        }
    }

    // 3. Debe existir permiso de escritura en el directorio padre (salvo en modo Root)
    if (!$esRoot && !@is_writable(dirname($normalizada))) {
        return false;
    }

    return true;
}

/**
 * Evalua si un archivo puede ser eliminado
 */
function archivoEsBorrable($ruta, $esRoot = null) {
    if ($esRoot === null) {
        $esRoot = function_exists('gstEsModoRootActivo') && gstEsModoRootActivo();
    }

    $rutaReal = realpath($ruta);
    if ($rutaReal === false) {
        if (!$esRoot) return false;
        $rutaReal = (string)$ruta;
    } elseif (!is_file($rutaReal)) {
        return false;
    }

    $nombre = basename($rutaReal);

    // 1. Archivos en lista negra estricta
    $protegidos = obtenerArchivosProtegidosBorrado();
    if (in_array(strtolower($nombre), array_map('strtolower', $protegidos), true)) {
        return false;
    }

    // 2. Prohibido eliminar los archivos maestros del propio modulo gestordearchivos
    if (strpos($rutaReal, '/modules/gestordearchivos') !== false) {
        if (in_array(strtolower($nombre), ['index.php', 'install.php', 'uninstall.php', 'setup.sh', 'uninstall.sh', 'module.xml', 'gestor_db.php', 'root_helper.php', 'root_pty.py', 'root_worker.py'], true)) {
            return false;
        }
    }

    // 3. Debe existir permiso de escritura en el directorio padre (salvo en modo Root)
    if (!$esRoot && !@is_writable(dirname($rutaReal))) {
        return false;
    }

    return true;
}

/**
 * Evalua si un archivo o carpeta puede ser renombrado
 */
function elementoEsRenombrable($ruta, $esDirectorio = null, $esRoot = null) {
    if ($esRoot === null) {
        $esRoot = function_exists('gstEsModoRootActivo') && gstEsModoRootActivo();
    }

    $rutaReal = realpath($ruta);
    if ($rutaReal === false) {
        if (!$esRoot) return false;
        return $esDirectorio ? carpetaEsBorrable($ruta, true) : archivoEsBorrable($ruta, true);
    }

    if (is_dir($rutaReal)) {
        return carpetaEsBorrable($rutaReal, $esRoot);
    }
    return archivoEsBorrable($rutaReal, $esRoot);
}

function obtenerMacClienteGestor($ip) {
    $ip = trim((string)$ip);
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
        return 'Localhost';
    }

    if (file_exists('/proc/net/arp')) {
        $arpLines = @file('/proc/net/arp', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($arpLines)) {
            foreach ($arpLines as $line) {
                $cols = preg_split('/\s+/', trim($line));
                if (isset($cols[0]) && $cols[0] === $ip && isset($cols[3])) {
                    $mac = strtoupper(trim($cols[3]));
                    if ($mac !== '00:00:00:00:00:00' && preg_match('/^([0-9A-F]{2}[:-]){5}([0-9A-F]{2})$/', $mac)) {
                        return $mac;
                    }
                }
            }
        }
    }

    $arpCmd = @shell_exec("arp -n " . escapeshellarg($ip) . " 2>/dev/null");
    if ($arpCmd && preg_match('/(([0-9a-f]{2}[:-]){5}([0-9a-f]{2}))/i', $arpCmd, $m)) {
        return strtoupper($m[1]);
    }

    return 'No disponible';
}

function obtenerDispositivoClienteGestor() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if (stripos($ua, 'Windows') !== false) return 'PC-Windows';
    if (stripos($ua, 'Macintosh') !== false) return 'PC-Mac';
    if (stripos($ua, 'Linux') !== false && stripos($ua, 'Android') === false) return 'PC-Linux';
    if (stripos($ua, 'Android') !== false) return 'Movil-Android';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) return 'Movil-iOS';
    return 'Dispositivo PBX';
}

function generarDiffTexto($anterior, $nuevo) {
    $lineasAnteriores = explode("\n", str_replace("\r", "", (string)$anterior));
    $lineasNuevas     = explode("\n", str_replace("\r", "", (string)$nuevo));

    $diff = [];
    $hayCambios = false;
    $i = 0;
    $j = 0;
    $lenA = count($lineasAnteriores);
    $lenB = count($lineasNuevas);

    while ($i < $lenA || $j < $lenB) {
        $lineaA = isset($lineasAnteriores[$i]) ? $lineasAnteriores[$i] : null;
        $lineaB = isset($lineasNuevas[$j]) ? $lineasNuevas[$j] : null;

        if ($lineaA === $lineaB) {
            $i++;
            $j++;
        } elseif ($lineaA !== null && $lineaB !== null) {
            $diff[] = "- [Linea " . ($i + 1) . "] " . $lineaA;
            $diff[] = "+ [Linea " . ($j + 1) . "] " . $lineaB;
            $hayCambios = true;
            $i++;
            $j++;
        } elseif ($lineaA !== null && $lineaB === null) {
            $diff[] = "- [Linea " . ($i + 1) . "] " . $lineaA;
            $hayCambios = true;
            $i++;
        } elseif ($lineaA === null && $lineaB !== null) {
            $diff[] = "+ [Linea " . ($j + 1) . "] " . $lineaB;
            $hayCambios = true;
            $j++;
        }
    }

    if (!$hayCambios) {
        return "Sin cambios detectados en el contenido del archivo.";
    }

    return implode("\n", $diff);
}

function registrarAuditoriaGestor($accion, $rutaArchivo, $contenidoPrevio = null, $contenidoNuevo = null) {
    $db = conectarSQLiteGestor();
    if (!$db) return false;

    $usuario = 'admin';
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (!empty($_SESSION['issabel_user'])) {
        $usuario = trim($_SESSION['issabel_user']);
    } elseif (!empty($_SESSION['palo_login'])) {
        $usuario = trim($_SESSION['palo_login']);
    }
    if (strtoupper(trim($accion)) !== 'ROOT_FAIL' && function_exists('gstEsModoRootActivo') && gstEsModoRootActivo()) {
        $usuario .= ' [ROOT]';
    }

    $ip = !empty($_SERVER['REMOTE_ADDR']) ? trim($_SERVER['REMOTE_ADDR']) : '127.0.0.1';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }

    $mac = obtenerMacClienteGestor($ip);
    $dispositivo = obtenerDispositivoClienteGestor();

    $resumenDiff = null;
    if ($accion === 'EDICION') {
        $resumenDiff = generarDiffTexto($contenidoPrevio, $contenidoNuevo);
    }

    try {
        $stmt = $db->prepare("INSERT INTO gestor_bitacora 
            (usuario, ip_remota, mac_cliente, dispositivo, accion, ruta_archivo, contenido_previo, contenido_nuevo, resumen_diff) 
            VALUES (:usr, :ip, :mac, :disp, :acc, :ruta, :prev, :nuev, :diff)");

        return $stmt->execute([
            ':usr'  => $usuario,
            ':ip'   => $ip,
            ':mac'  => $mac,
            ':disp' => $dispositivo,
            ':acc'  => strtoupper(trim($accion)),
            ':ruta' => $rutaArchivo,
            ':prev' => $contenidoPrevio,
            ':nuev' => $contenidoNuevo,
            ':diff' => $resumenDiff
        ]);
    } catch (Exception $e) {
        return false;
    }
}

function obtenerEventosBitacora($limite = 30) {
    $res = obtenerEventosBitacoraPaginado(1, $limite, '');
    return $res['eventos'];
}

function obtenerEventosBitacoraPaginado($pagina = 1, $porPagina = 30, $busqueda = '') {
    $permitidos = [30, 50, 80, 100, 150];
    $porPagina  = (int)$porPagina;
    if (!in_array($porPagina, $permitidos, true)) {
        $porPagina = 30;
    }

    $pagina = (int)$pagina;
    if ($pagina < 1) {
        $pagina = 1;
    }

    $busqueda = trim((string)$busqueda);

    $vacio = [
        'eventos'       => [],
        'total'         => 0,
        'pagina'        => 1,
        'por_pagina'    => $porPagina,
        'total_paginas' => 1
    ];

    $db = conectarSQLiteGestor();
    if (!$db) return $vacio;

    $whereSql = '';
    $params   = [];
    if ($busqueda !== '') {
        $whereSql = "WHERE (
            CAST(id AS TEXT) LIKE :q
            OR strftime('%Y-%m-%d %H:%M:%S', fecha_hora, 'localtime') LIKE :q
            OR usuario LIKE :q
            OR ip_remota LIKE :q
            OR mac_cliente LIKE :q
            OR dispositivo LIKE :q
            OR accion LIKE :q
            OR ruta_archivo LIKE :q
        )";
        $params[':q'] = '%' . $busqueda . '%';
    }

    try {
        $stmtCount = $db->prepare("SELECT COUNT(*) FROM gestor_bitacora $whereSql");
        foreach ($params as $k => $v) {
            $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtCount->execute();
        $total = (int)$stmtCount->fetchColumn();

        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        if ($pagina > $totalPaginas) {
            $pagina = $totalPaginas;
        }
        $offset = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare("SELECT id, strftime('%Y-%m-%d %H:%M:%S', fecha_hora, 'localtime') as fecha_fmt,
                                     usuario, ip_remota, mac_cliente, dispositivo, accion, ruta_archivo, resumen_diff
                              FROM gestor_bitacora
                              $whereSql
                              ORDER BY id DESC
                              LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $eventos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'eventos'       => $eventos,
            'total'         => $total,
            'pagina'        => $pagina,
            'por_pagina'    => $porPagina,
            'total_paginas' => $totalPaginas
        ];
    } catch (Exception $e) {
        return $vacio;
    }
}

function obtenerDetalleBitacoraPorId($id) {
    $db = conectarSQLiteGestor();
    if (!$db) return null;

    try {
        $stmt = $db->prepare("SELECT id, strftime('%Y-%m-%d %H:%M:%S', fecha_hora, 'localtime') as fecha_fmt,
                                     usuario, ip_remota, mac_cliente, dispositivo, accion, ruta_archivo, 
                                     contenido_previo, contenido_nuevo, resumen_diff 
                              FROM gestor_bitacora 
                              WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Exception $e) {
        return null;
    }
}
?>
