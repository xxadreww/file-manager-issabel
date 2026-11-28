<?php
/*============================================================================
  Modulo: Gestor de Archivos y Bitacora de Cambios PBX (Issabel 5)
  Archivo: configs/default.conf.php
  Descripcion:
    Definicion de rutas base y directivas predeterminadas del modulo.
============================================================================*/

global $arrConf;
global $arrConfModule;

$arrConfModule['module_name']    = 'gestordearchivos';
$arrConfModule['module_title']   = 'File Manager';
$arrConfModule['module_version'] = '2.0';

// Ruta inicial al abrir el modulo (raiz tipo WinSCP)
$arrConfModule['default_path']   = '/';
?>
