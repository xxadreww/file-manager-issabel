<?php
ini_set('log_errors', 1);
ini_set('error_log', dirname(__FILE__) . '/installation_debug.log');

$module_name    = 'gestordearchivos';
$module_version = '2.0';
$mysql_mod      = 'gestordearchivos';

echo "Iniciando instalacion del modulo: " . $module_name . " (v" . $module_version . ")<br>";

$db_menu = "/var/www/db/menu.db";
$db_acl  = "/var/www/db/acl.db";

try {
    // 1. Registro en SQLite (menu.db) bajo el menu Sistema ('system')
    if (file_exists($db_menu)) {
        $db = new PDO("sqlite:$db_menu");
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $db->prepare("DELETE FROM menu WHERE id = ?")->execute([$module_name]);
        $db->prepare("INSERT INTO menu (id, IdParent, Link, Name, Type, order_no) VALUES (?, 'system', ?, 'File Manager', 'module', 90)")->execute([$module_name, $module_name]);
        echo "[-] Entrada de menu registrada en menu.db bajo 'system' (File Manager).<br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> No se encontro $db_menu.<br>";
    }

    // 2. Registro de permisos en SQLite (acl.db)
    if (file_exists($db_acl)) {
        $dbAcl = new PDO("sqlite:$db_acl");
        $dbAcl->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $dbAcl->prepare("DELETE FROM acl_group_permission WHERE id_resource IN (SELECT id FROM acl_resource WHERE name = ?)")->execute([$module_name]);
        $dbAcl->prepare("DELETE FROM acl_resource WHERE name = ?")->execute([$module_name]);
        $dbAcl->prepare("INSERT OR IGNORE INTO acl_resource (name, description) VALUES (?, 'File Manager')")->execute([$module_name]);
        $dbAcl->prepare("INSERT OR IGNORE INTO acl_group_permission (id_action, id_group, id_resource) VALUES (0, 1, (SELECT id FROM acl_resource WHERE name = ?))")->execute([$module_name]);
        echo "[-] Permisos ACL asignados exitosamente al grupo Administrador en acl.db.<br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> No se encontro $db_acl.<br>";
    }

    // 3. Lectura de credenciales y registro en MySQL (asterisk.modules)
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
        $stmt = $db_mysql->prepare("INSERT INTO modules (modulename, version, enabled) VALUES (?, ?, '1')");
        $stmt->execute([$mysql_mod, $module_version]);
        echo "[-] Modulo registrado y habilitado en MySQL ({$db_name}.modules).<br>";
    } catch (Exception $e) {
        echo "<span style='color:orange;'>[Aviso MySQL]</span> " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "<br>";
    }

    // 4. Inicializacion de la base de datos SQLite de bitacora
    $gestorDbFile = dirname(__FILE__) . "/db/gestor_db.php";
    if (file_exists($gestorDbFile)) {
        require_once $gestorDbFile;
        if (function_exists('conectarSQLiteGestor') && conectarSQLiteGestor()) {
            echo "[-] Base de datos SQLite de auditoria inicializada en db/gestordearchivos.db.<br>";
        }
    }

    // 5. Limpieza automatica de la cache web del panel de administracion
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

// 6. Normalizacion de saltos de linea y ejecucion de setup.sh
$uninstallScript = dirname(__FILE__) . "/uninstall.sh";
if (file_exists($uninstallScript)) {
    $u_content = @file_get_contents($uninstallScript);
    if ($u_content !== false) {
        @file_put_contents($uninstallScript, str_replace("\r\n", "\n", $u_content));
    }
    @chmod($uninstallScript, 0755);
}

$setupScript = dirname(__FILE__) . "/setup.sh";
if (file_exists($setupScript)) {
    $sh_content = @file_get_contents($setupScript);
    if ($sh_content !== false) {
        @file_put_contents($setupScript, str_replace("\r\n", "\n", $sh_content));
    }

    @chmod($setupScript, 0755);
    echo "Iniciando despliegue fisico de archivos, idiomas, temas y permisos...<br>";

    $output = [];
    $retval = 0;
    exec("bash " . escapeshellarg($setupScript) . " 2>&1", $output, $retval);

    echo "<pre>" . htmlspecialchars(implode("\n", $output), ENT_QUOTES, 'UTF-8') . "</pre>";

    if ($retval === 0) {
        echo "<span style='color:green;'><b>Modulo File Manager (gestordearchivos) instalado exitosamente.</b></span><br>";
    } else {
        echo "<span style='color:orange;'>[Aviso]</span> Ocurrio un inconveniente en la ejecucion de setup.sh (codigo: {$retval}).<br>";
    }
} else {
    echo "<span style='color:red;'>[Error]</span> No se encontro setup.sh.<br>";
}
?>
