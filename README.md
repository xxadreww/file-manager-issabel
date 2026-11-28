<div align="center">

<h1>File Manager &amp; Audit Log — Issabel PBX</h1>

<p>
  Gestor de archivos web estilo WinSCP con editor integrado, subida de carpetas por Drag &amp; Drop, modo Root temporal y bitácora de auditoría con comparador Diff para <b>Issabel 4 / 5</b>.
</p>

<p>
  <img src="https://img.shields.io/badge/Issabel-4_%26_5-a855f7?style=for-the-badge&labelColor=1e1b2e" height="34" />
  <img src="https://img.shields.io/badge/Version-2.0-a855f7?style=for-the-badge&labelColor=1e1b2e" height="34" />
  <img src="https://img.shields.io/badge/Languages-ES_%C2%B7_EN_%C2%B7_PL_%C2%B7_BR_%C2%B7_CN_%C2%B7_TR-a855f7?style=for-the-badge&labelColor=1e1b2e" height="34" />
  <br/>
  <a href="https://portafolio-cc-jv.vercel.app/"><img src="https://img.shields.io/badge/Descargar_Instalador_.tar.gz-Portafolio-9333ea?style=for-the-badge&logo=vercel&logoColor=white&labelColor=1e1b2e" height="36" /></a>
  <a href="https://github.com/xxadreww"><img src="https://img.shields.io/badge/GitHub-xxadreww-9333ea?style=for-the-badge&logo=github&logoColor=white&labelColor=1e1b2e" height="36" /></a>
</p>

</div>

---

### <img src="https://api.iconify.design/lucide/info.svg?color=%23a855f7" width="18" align="absmiddle" /> Descripción

Este módulo agrega un explorador de archivos completo dentro del panel web de **Issabel PBX** (ubicado en **Sistema → File Manager**), pensado para administrar configuraciones de Asterisk, módulos, temas y audios directamente desde el navegador sin depender todo el tiempo de WinSCP o SSH.

Cada operación importante (lectura, creación, edición, renombrado, backup, subida, eliminación e inicios de sesión root) queda registrada en una base de datos SQLite propia con usuario, IP, MAC, dispositivo y comparativo **Diff** línea por línea.

<details>
<summary><b>English summary</b></summary>
<br/>

Web-based WinSCP-style file manager module for **Issabel 4 / 5** (installed under **System → File Manager**). Includes an inline text/code editor, multi-file and folder Drag & Drop uploads, one-click `.bak` backups, temporary Linux `root` elevation, Asterisk `dialplan reload`, 6 languages (`ES`, `EN`, `PL`, `BR`, `CN`, `TR`), and a paginated SQLite audit log with line-by-line diffs.

If you want the ready-to-install `.tar.gz` package for Issabel's Module Admin, download it directly from my portfolio: [portafolio-cc-jv.vercel.app](https://portafolio-cc-jv.vercel.app/).

</details>

---

### <img src="https://api.iconify.design/lucide/download.svg?color=%23a855f7" width="18" align="absmiddle" /> Instalación

#### Opción 1 — Instalador automático `.tar.gz` (Recomendada)

Si prefieres evitar la instalación manual por consola y subir directamente el paquete listo para instalar desde el panel de Issabel (**PBX → Admin → Module Admin → Upload Modules**), el archivo `.tar.gz` oficial está disponible en mi portafolio:

> **Descargar paquete instalador:** [https://portafolio-cc-jv.vercel.app/](https://portafolio-cc-jv.vercel.app/)

Al instalarlo desde el panel, Issabel ejecuta `install.php` y `setup.sh` automáticamente, registra el módulo en **Sistema → File Manager** y aplica todos los permisos necesarios, únicamente deberás dirigirte a **Sistema** → **Usuarios** → **Permisos de Grupo** → **System** y marcar con **Check** el **File Manager** y Guardar.

---

#### Opción 2 — Instalación manual por SSH

Si clonaste este repositorio y deseas instalarlo manualmente en tu servidor Issabel:

1. **Clona o sube el repositorio** en el servidor (por ejemplo en `/tmp/gestordearchivos`):
   ```bash
   cd /tmp
   git clone https://github.com/xxadreww/file-manager-issabel.git gestordearchivos
   cd gestordearchivos
   ```

2. **Normaliza saltos de línea y ejecuta el instalador** (`install.php` registra el módulo en `menu.db`, `acl.db` y MySQL, inicializa la base de datos SQLite y ejecuta `setup.sh` automáticamente):
   ```bash
   sed -i 's/\r$//' setup.sh uninstall.sh
   chmod +x setup.sh uninstall.sh
   php install.php
   ```

3. **Si necesitas ejecutar solo el despliegue de archivos y permisos** por separado:
   ```bash
   bash setup.sh
   ```

4. **Recarga el panel web de Issabel** (cierra sesión y vuelve a entrar si el menú no aparece de inmediato). El módulo aparecerá bajo:
   ```text
   Sistema → File Manager
   ```

> **Nota sobre actualizaciones:** `setup.sh` respalda automáticamente `db/gestordearchivos.db` antes de copiar archivos y lo restaura al finalizar, por lo que tu historial de auditoría no se pierde al reinstalar o actualizar.

---

### <img src="https://api.iconify.design/lucide/trash-2.svg?color=%23a855f7" width="18" align="absmiddle" /> Desinstalación

Para eliminar el módulo limpiamente (entrada en `menu.db`, permisos en `acl.db`, registro en MySQL, caché y archivos en `/var/www/html/modules/gestordearchivos`):

```bash
php /var/www/html/modules/gestordearchivos/uninstall.php
```

O si ya borraste los registros en base de datos y solo quieres limpiar los archivos y la caché:

```bash
bash /var/www/html/modules/gestordearchivos/uninstall.sh
```

---

### <img src="https://api.iconify.design/lucide/sparkles.svg?color=%23a855f7" width="18" align="absmiddle" /> Funcionalidades

- **Explorador estilo WinSCP**
  - Navegación desde la raíz (`/`) con breadcrumbs clicables, barra de ruta directa y botón para subir de nivel (`..`).
  - Accesos rápidos a las rutas más usadas en Issabel: `/`, `/etc/asterisk`, `/var/www/html`, `modules`, `admin/modules`, `sounds` y `logs`.
  - Filtro en tiempo real por nombre y filtro rápido **Solo `asterisk`** para ver únicamente elementos propiedad de `asterisk:asterisk`.
  - Indicador de permisos simbólicos (`rwxrwxr-x`), propietario (`usuario:grupo`), tamaño, fecha de modificación y estado de escritura de la carpeta actual.

- **Creación, edición y respaldos**
  - Editor de texto/código integrado en modal (hasta 2 MB, con detección automática de archivos binarios y conversión segura a UTF-8).
  - Creación directa de archivos `.conf`, `.php`, `.html`, `.css`, `.js` y `.tpl` con opción de abrir inmediatamente en el editor.
  - Creación de carpetas simples o anidadas en un paso (ejemplo: `sounds/es` o `custom/scripts`).
  - Renombrado de archivos/carpetas y generación de copias de respaldo en un clic (`.bak.YYYYMMDD_HHMMSS`).
  - Botón directo **Recargar Dialplan** (`asterisk -rx 'dialplan reload'`).

- **Subida múltiple y Drag & Drop**
  - Subida de múltiples archivos o carpetas completas conservando la estructura de subcarpetas.
  - Soporte para arrastrar y soltar directamente sobre la tabla del explorador o dentro del modal de subida, con cola visual y barra de progreso secuencial (evita límites de `max_file_uploads` en PHP).

- **Modo Root temporal**
  - Botón **Iniciar como Root** en la barra superior que solicita la contraseña de `root` de Linux mediante un modal.
  - Valida las credenciales directamente contra el sistema usando `/bin/su` por PTY (sin pasar la contraseña por argumentos ni guardarla en disco).
  - La sesión root se guarda cifrada con `AES-256-CBC` (clave dividida entre `$_SESSION` y cookie `HttpOnly`), expira automáticamente tras **15 minutos de inactividad** y puede cerrarse manualmente en cualquier momento.
  - Permite explorar `/root` y leer/editar/crear/subir/eliminar archivos propiedad de `root`, manteniendo activas las protecciones contra borrado de rutas críticas del sistema.

- **Bitácora de auditoría con Diff**
  - Registra cada acción en SQLite (`db/gestordearchivos.db`): `LECTURA`, `EDICION`, `CREAR_ARCHIVO`, `CREAR_DIR`, `SUBIDA`, `RENOMBRAR`, `BACKUP`, `ELIMINACION`, `ELIMINAR_DIR`, `RELOAD`, `ROOT_LOGIN`, `ROOT_LOGOUT` y `ROOT_FAIL`.
  - Guarda usuario de Issabel (etiquetado con `[ROOT]` si se hizo en modo elevado), IP remota, dirección MAC (vía `/proc/net/arp`), dispositivo y fecha/hora local.
  - Comparador visual **Diff** para inspeccionar qué líneas se agregaron o eliminaron en cada edición.
  - Paginación configurable (**30, 50, 80, 100 o 150** registros por página; 30 por defecto) y búsqueda en servidor por ID, fecha, usuario, IP, MAC, dispositivo, acción o ruta.

- **Multi-idioma automático**
  - Detecta el idioma configurado en Issabel y carga automáticamente el archivo correspondiente en `lang/`:
    `Español (es)` · `English (en)` · `Polski (pl)` · `Português BR (br)` · `中文 (cn)` · `Türkçe (tr)`

---

### <img src="https://api.iconify.design/lucide/shield.svg?color=%23a855f7" width="18" align="absmiddle" /> Protecciones de seguridad

Aunque el módulo permite navegar todo el sistema de archivos, incluye protecciones activas incluso en **Modo Root**:

- **Directorios virtuales bloqueados:** `/proc`, `/sys`, `/dev` y `/boot` permanecen bloqueados para evitar bloqueos de lectura o daños al arranque (`/root` solo se desbloquea al iniciar sesión como root).
- **Rutas críticas protegidas contra borrado/renombrado:** `/`, `/etc`, `/etc/asterisk`, `/var/www/html`, `/var/www/html/modules`, `/var/lib/asterisk/sounds`, entre otras.
- **Módulos y archivos maestros protegidos:** módulos nativos de Issabel (`dashboard`, `pbxadmin`, `cdrreport`, `userlist`, etc.), archivos clave de Asterisk (`extensions.conf`, `sip.conf`, `pjsip.conf`, `amportal.conf`, `manager.conf`, etc.) y los archivos internos de `gestordearchivos`.

---

### <img src="https://api.iconify.design/lucide/folder-tree.svg?color=%23a855f7" width="18" align="absmiddle" /> Estructura del proyecto

```text
gestordearchivos/
├── index.php                  # Controlador principal y endpoints AJAX
├── install.php                # Registro en menu.db, acl.db, MySQL y ejecución de setup.sh
├── uninstall.php              # Limpieza de menu.db, acl.db, MySQL y ejecución de uninstall.sh
├── setup.sh                   # Despliegue físico, permisos y preservación de SQLite
├── uninstall.sh               # Eliminación de archivos y caché del módulo
├── module.xml                 # Metadatos del módulo para Issabel
├── configs/
│   └── default.conf.php       # Configuración base del módulo
├── db/
│   ├── gestor_db.php          # Conexión SQLite, reglas de protección, diff y bitácora paginada
│   ├── root_helper.php        # Gestión de sesión Root cifrada y puente hacia PTY
│   ├── root_pty.py            # Puente PTY seguro hacia /bin/su (Python 2.7 / 3.x)
│   ├── root_worker.py         # Operaciones de archivos ejecutadas como root
│   └── gestordearchivos.db    # Base de datos SQLite de auditoría (vacía por defecto)
├── lang/
│   ├── en.lang                # Inglés (fallback)
│   ├── es.lang                # Español
│   ├── pl.lang                # Polaco
│   ├── br.lang                # Portugués (Brasil)
│   ├── cn.lang                # Chino simplificado
│   └── tr.lang                # Turco
└── themes/
    └── default/
        ├── index.html         # Vista principal y modales
        ├── style.css          # Estilos del módulo
        └── script.js          # Lógica de interfaz, Drag & Drop, paginación y Modo Root
```

---

### <img src="https://api.iconify.design/lucide/wrench.svg?color=%23a855f7" width="18" align="absmiddle" /> Requisitos

- **Issabel 4** o **Issabel 5** (CentOS 7 / Rocky Linux 8)
- **PHP 5.4+** / **7.x** / **8.x** con extensiones `pdo_sqlite`, `pdo_mysql` y `openssl`
- **Python 2.7** o **Python 3.x** (requerido únicamente para el Modo Root)
- **Asterisk** (opcional, para el botón de recarga de dialplan)

---

### <img src="https://api.iconify.design/lucide/user.svg?color=%23a855f7" width="18" align="absmiddle" /> Autor

Desarrollado por **Francisco Isea** ([@xxadreww](https://github.com/xxadreww)) · [Portafolio](https://portafolio-cc-jv.vercel.app/)
