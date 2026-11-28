#!/bin/bash

WEB_MODULES_DIR="/var/www/html/modules/gestordearchivos"

echo "====== Desinstalando File Manager / Gestor de Archivos (Issabel 5) ======"

# ---------------------------------------------------------------------
# 1. ELIMINACION DEL DIRECTORIO DEL MODULO EN ISSABEL WEB
# ---------------------------------------------------------------------
if [ -d "$WEB_MODULES_DIR" ]; then
    rm -rf "$WEB_MODULES_DIR"
    echo "[-] Directorio del modulo eliminado: $WEB_MODULES_DIR"
else
    echo "[-] El directorio $WEB_MODULES_DIR no existe o ya fue eliminado."
fi

# ---------------------------------------------------------------------
# 2. LIMPIEZA DE CACHE WEB Y PLANTILLAS
# ---------------------------------------------------------------------
rm -f /var/www/html/var/templates_c/* 2>/dev/null || true
rm -rf /var/www/html/admin/tmp/* 2>/dev/null || true
rm -rf /var/www/html/admin/modules/_cache/* 2>/dev/null || true
echo "[-] Cache de plantillas y panel limpiada."

echo "====== Desinstalacion Finalizada Exitosamente ======"
exit 0
