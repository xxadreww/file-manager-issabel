#!/bin/bash

SRC_DIR="$(dirname "$(readlink -f "$0")")"
WEB_MODULES_DIR="/var/www/html/modules/gestordearchivos"
TMP_DB_BACKUP="/tmp/gestordearchivos_backup_$$.db"

echo "====== Desplegando File Manager / Gestor de Archivos (Issabel 5) ======"

# ---------------------------------------------------------------------
# 1. RESPALDO TEMPORAL DE BASE DE DATOS DE BITACORA EXISTENTE
# ---------------------------------------------------------------------
if [ -f "$WEB_MODULES_DIR/db/gestordearchivos.db" ]; then
    cp -f "$WEB_MODULES_DIR/db/gestordearchivos.db" "$TMP_DB_BACKUP" 2>/dev/null || true
    echo "[-] Respaldo temporal de bitacora existente creado."
fi

# ---------------------------------------------------------------------
# 2. COPIA FISICA DE ARCHIVOS AL MODULO WEB DE ISSABEL
# ---------------------------------------------------------------------
if [ "$SRC_DIR" != "$WEB_MODULES_DIR" ] && [ -d "$SRC_DIR" ]; then
    mkdir -p "$WEB_MODULES_DIR"
    cp -rf "$SRC_DIR/"* "$WEB_MODULES_DIR/" 2>/dev/null || true
    echo "[-] Archivos del modulo copiados a $WEB_MODULES_DIR"
else
    echo "[-] El origen coincide con $WEB_MODULES_DIR, aplicando configuracion local."
fi

# Restaurar bitacora previa si existia antes de la actualizacion
if [ -f "$TMP_DB_BACKUP" ]; then
    mkdir -p "$WEB_MODULES_DIR/db"
    cp -f "$TMP_DB_BACKUP" "$WEB_MODULES_DIR/db/gestordearchivos.db" 2>/dev/null || true
    rm -f "$TMP_DB_BACKUP" 2>/dev/null || true
    echo "[-] Bitacora previa preservada en $WEB_MODULES_DIR/db/gestordearchivos.db"
fi

# ---------------------------------------------------------------------
# 3. NORMALIZACION DE SALTOS DE LINEA (CRLF -> LF) Y PERMISOS
# ---------------------------------------------------------------------
echo "[-] Normalizando saltos de linea y aplicando permisos..."
find "$WEB_MODULES_DIR" -type f \( -name "*.php" -o -name "*.conf" -o -name "*.sh" -o -name "*.html" -o -name "*.css" -o -name "*.js" -o -name "*.lang" -o -name "*.xml" -o -name "*.py" \) -exec sed -i 's/\r$//' {} + 2>/dev/null || true

chown -R asterisk:asterisk "$WEB_MODULES_DIR" 2>/dev/null || true
chmod -R 755 "$WEB_MODULES_DIR" 2>/dev/null || true

if [ -d "$WEB_MODULES_DIR/db" ]; then
    chmod 775 "$WEB_MODULES_DIR/db" 2>/dev/null || true
    chmod 664 "$WEB_MODULES_DIR/db"/*.db 2>/dev/null || true
    chmod 644 "$WEB_MODULES_DIR/db"/*.php 2>/dev/null || true
    chmod 755 "$WEB_MODULES_DIR/db"/*.py 2>/dev/null || true
    echo "[-] Permisos de escritura SQLite y helpers Root aplicados en $WEB_MODULES_DIR/db"
fi

if [ -d "$WEB_MODULES_DIR/lang" ]; then
    chmod 755 "$WEB_MODULES_DIR/lang" 2>/dev/null || true
    chmod 644 "$WEB_MODULES_DIR/lang"/*.lang 2>/dev/null || true
    echo "[-] Archivos de idioma (.lang) configurados en $WEB_MODULES_DIR/lang"
fi

if [ -f "$WEB_MODULES_DIR/setup.sh" ]; then
    chmod 755 "$WEB_MODULES_DIR/setup.sh" 2>/dev/null || true
fi

if [ -f "$WEB_MODULES_DIR/uninstall.sh" ]; then
    chmod 755 "$WEB_MODULES_DIR/uninstall.sh" 2>/dev/null || true
fi

# ---------------------------------------------------------------------
# 4. LIMPIEZA DE CACHE WEB
# ---------------------------------------------------------------------
rm -f /var/www/html/var/templates_c/* 2>/dev/null || true
rm -rf /var/www/html/admin/tmp/* 2>/dev/null || true
rm -rf /var/www/html/admin/modules/_cache/* 2>/dev/null || true
echo "[-] Cache de plantillas y panel limpiada."

echo "====== Proceso de Instalacion Finalizado Exitosamente ======"
exit 0
