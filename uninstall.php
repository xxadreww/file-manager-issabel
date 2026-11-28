<?php
ini_set('log_errors', 1);
ini_set('error_log', dirname(__FILE__) . '/uninstallation_debug.log');

$module_name = 'gestordearchivos';
$mysql_mod   = 'gestordearchivos';

echo "Iniciando desinstalacion del modulo: " . $module_name . "<br>";

$db_menu = "/var/www/db/menu.db";
$db_acl  = "/var/www/db/acl.db";

try {
    // 1. Eliminacion de la entrada de menu en SQLite (menu.db)
    if (file_exists($db_menu)) {
        $db = new PDO("sqlite:$db_menu");
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $db->prepare("DELETE FROM menu WHERE id = ?")->execute([$module_name]);
        echo "[-] Entrada de menu eliminada de menu.db.<br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> No se encontro $db_menu.<br>";
    }

    // 2. Eliminacion de permisos y recurso en SQLite (acl.db)
    if (file_exists($db_acl)) {
        $dbAcl = new PDO("sqlite:$db_acl");
        $dbAcl->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $dbAcl->prepare("DELETE FROM acl_group_permission WHERE id_resource IN (SELECT id FROM acl_resource WHERE name = ?)")->execute([$module_name]);
        $dbAcl->prepare("DELETE FROM acl_resource WHERE name = ?")->execute([$module_name]);
        echo "[-] Permisos y recurso ACL eliminados de acl.db.<br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> No se encontro $db_acl.<br>";
    }

    // 3. Eliminacion del registro en MySQL (asterisk.modules)
    $ampconf = @file_get_contents('/etc/amportal.conf');
    preg_match('/AMPDBUSER=([^\s]+)/', (string)$ampconf, $matchesUser);
    preg_match('/AMPDBPASS=([^\s]+)/', (string)$ampconf, $matchesPass);
    preg_match('/AMPDBHOST=([^\s]+)/', (string)$ampconf, $matchesHost);
    preg_match('/AMPDBNAME=([^\s]+)/', (string)$ampconf, $matchesName);

    $db_user = isset($matchesUser[1]) ? trim($matchesUser[1]) : 'root';
    $db_pass = isset($matchesPass[1]) ? trim($matchesPass[1]) : '';
    $db_host = isset($matchesHost[1]) ? trim($matchesHost[1]) : 'localhost';
    $db_name = isset($matchesName[1]) ? trim($matchesName[1]) : 'asterisk';

    try {
        $db_mysql = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8", $db_user, $db_pass);
        $db_mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db_mysql->prepare("DELETE FROM modules WHERE modulename = ?")->execute([$mysql_mod]);
        echo "[-] Registro del modulo eliminado de MySQL ({$db_name}.modules).<br>";
    } catch (Exception $e) {
        echo "<span style='color:orange;'>[Aviso MySQL]</span> " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>";
    }

    // 4. Limpieza automatica de la cache web del panel de administracion
    $cache_paths = [
        '/var/www/html/admin/tmp',
        '/var/www/html/admin/modules/_cache',
        '/var/www/html/var/templates_c'
    ];
    foreach ($cache_paths as $path) {
        if (is_dir($path)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $file) {
                if ($file->isDir()) {
                    @rmdir($file->getRealPath());
                } else {
                    @unlink($file->getRealPath());
                }
            }
        }
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    echo "[-] Cache web y metadatos del panel limpiados correctamente.<br>";

} catch (Exception $e) {
    echo "<span style='color:red;'>[Error Base de Datos]</span> " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>";
}

// 5. Normalizacion de saltos de linea y ejecucion de uninstall.sh
$uninstallScript = dirname(__FILE__) . "/uninstall.sh";
if (file_exists($uninstallScript)) {
    $sh_content = @file_get_contents($uninstallScript);
    if ($sh_content !== false) {
        @file_put_contents($uninstallScript, str_replace("\r\n", "\n", $sh_content));
    }

    @chmod($uninstallScript, 0755);
    echo "Iniciando limpieza fisica de archivos del modulo...<br>";

    $output = [];
    $retval = 0;
    exec("bash " . escapeshellarg($uninstallScript) . " 2>&1", $output, $retval);

    echo "<pre>" . htmlspecialchars(implode("\n", $output), ENT_QUOTES, 'UTF-8') . "</pre>";

    if ($retval === 0) {
        echo "<span style='color:green;'><b>Modulo File Manager (gestordearchivos) desinstalado exitosamente.</b></span><br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> Ocurrio un inconveniente en la ejecucion de uninstall.sh (codigo: {$retval}).<br>";
    }
} else {
    echo "<span style='color:red;'>[Error]</span> No se encontro uninstall.sh.<br>";
}
?>
