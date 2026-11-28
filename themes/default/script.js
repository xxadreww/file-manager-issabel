$(document).ready(function() {
    var I18N = {};
    try {
        var i18nEl = document.getElementById("gst-i18n-data");
        if (i18nEl && i18nEl.textContent) {
            I18N = JSON.parse(i18nEl.textContent);
        }
    } catch (e) {
        I18N = {};
    }

    function t(key, params) {
        var str = (I18N && Object.prototype.hasOwnProperty.call(I18N, key)) ? String(I18N[key]) : String(key);
        if (params && typeof params === "object") {
            Object.keys(params).forEach(function(k) {
                str = str.split("{" + k + "}").join(String(params[k]));
            });
        }
        return str;
    }

    function translateAction(actionCode) {
        var key = "action_" + actionCode;
        return (I18N && Object.prototype.hasOwnProperty.call(I18N, key)) ? String(I18N[key]) : String(actionCode || "");
    }

    var currentPath = "/";
    var parentPath = "";
    var currentDirWritable = false;
    var isRootActive = $("#gestorDataBridge").attr("data-root-active") === "1";
    var targetToDelete = "";
    var deleteType = "archivo";
    var targetToRename = "";
    var uploadQueue = []; // [{ file: File, relativePath: "folder/file.php" }]
    var isUploading = false;
    var dragCounterExplorer = 0;

    function escapeHtml(str) {
        return String(str === null || str === undefined ? "" : str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function formatearBytesJS(bytes) {
        if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + " GB";
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + " MB";
        if (bytes >= 1024) return (bytes / 1024).toFixed(1) + " KB";
        return bytes + " B";
    }

    function subirPantallaAlTope() {
        try {
            window.scrollTo({ top: 0, left: 0, behavior: "smooth" });
        } catch (e) {
            window.scrollTo(0, 0);
        }

        $("html, body").stop(true).animate({ scrollTop: 0 }, 150);

        $("#neo-contentbox, #neo-contentbox-maincolumn, .content-wrapper, .main-content, #content, .right_col").each(function() {
            this.scrollTop = 0;
        });

        try {
            if (window.parent && window.parent !== window) {
                window.parent.scrollTo({ top: 0, left: 0, behavior: "smooth" });
            }
        } catch (err) {}
    }

    [
        "#gestorNewFileModal",
        "#gestorRenameModal",
        "#gestorFolderModal",
        "#gestorUploadModal",
        "#gestorEditorModal",
        "#gestorDiffModal",
        "#gestorConfirmModal",
        "#gestorRootModal",
        "#gestorNotifyModal"
    ].forEach(function(id) {
        var existingInBody = $("body > " + id);
        var inContainer = $(".candado-container").siblings(id).add($(".candado-container " + id));
        if (inContainer.length) {
            if (existingInBody.length > 1) {
                existingInBody.not(":last").remove();
            }
            $(id).appendTo("body");
        }
    });

    function abrirModal(selector) {
        var $modal = $(selector);
        if (!$modal.length) return;

        subirPantallaAlTope();
        $("html, body").addClass("cnd-modal-open");

        $modal.addClass("cnd-modal-active in show").attr("aria-hidden", "false").css("display", "flex");
        $modal.scrollTop(0);
    }

    function cerrarModal(selector) {
        var $modal = $(selector);
        if (!$modal.length) return;
        $modal.removeClass("cnd-modal-active in show").attr("aria-hidden", "true").css("display", "none");

        if ($(".cnd-modal-overlay.cnd-modal-active").length === 0) {
            $("html, body").removeClass("cnd-modal-open");
        }
    }

    $(document).on("click", "[data-cnd-dismiss='modal'], [data-dismiss='modal']", function(e) {
        e.preventDefault();
        if (isUploading && $(this).closest("#gestorUploadModal").length) return;
        cerrarModal($(this).closest(".cnd-modal-overlay"));
    });

    $(document).on("mousedown", ".cnd-modal-overlay", function(e) {
        if ($(e.target).hasClass("cnd-modal-overlay")) {
            if (isUploading && $(this).is("#gestorUploadModal")) return;
            cerrarModal($(this));
        }
    });

    $(document).on("keydown", function(e) {
        if (e.key === "Escape" || e.keyCode === 27) {
            var $visible = $(".cnd-modal-overlay.cnd-modal-active");
            if ($visible.length) {
                if (isUploading && $visible.last().is("#gestorUploadModal")) return;
                cerrarModal($visible.last());
            }
        }
    });

    function mostrarNotificacion(titulo, mensaje, esError) {
        if (esError) {
            $("#modalHeaderNotify").removeClass().addClass("cnd-modal-header cnd-header-error");
            $("#modalNotifyTitle").html("<i class='fas fa-exclamation-triangle mr-2'></i> " + escapeHtml(titulo));
            $("#modalNotifyIcon").html("<i class='fas fa-times-circle fa-4x text-danger'></i>");
        } else {
            $("#modalHeaderNotify").removeClass().addClass("cnd-modal-header cnd-header-success");
            $("#modalNotifyTitle").html("<i class='fas fa-check-circle mr-2'></i> " + escapeHtml(titulo));
            $("#modalNotifyIcon").html("<i class='fas fa-check-circle fa-4x' style='color: #5c2e7e;'></i>");
        }
        $("#modalNotifyText").html(mensaje);
        abrirModal("#gestorNotifyModal");
    }

    // =========================================================================
    // TABS
    // =========================================================================
    $("#tabBtnExplorador").on("click", function() {
        $(".gst-tab-btn").removeClass("active");
        $(this).addClass("active");
        $("#panelBitacora").hide();
        $("#panelExplorador").fadeIn(150);
    });

    $("#tabBtnBitacora").on("click", function() {
        $(".gst-tab-btn").removeClass("active");
        $(this).addClass("active");
        $("#panelExplorador").hide();
        $("#panelBitacora").fadeIn(150);
        cargarBitacora();
    });

    // =========================================================================
    // WINSCP BAR: BREADCRUMBS, QUICK PATHS AND FILTERS
    // =========================================================================
    function renderizarBreadcrumbs(ruta) {
        var html = '<a href="javascript:void(0);" class="gst-crumb-link btn-abrir-carpeta" data-path="/"><i class="fas fa-hdd mr-1"></i>/</a>';
        if (ruta && ruta !== "/") {
            var partes = ruta.split("/").filter(function(p) { return p !== ""; });
            var acumulada = "";
            partes.forEach(function(parte) {
                acumulada += "/" + parte;
                html += '<span class="gst-crumb-sep">&rsaquo;</span>' +
                        '<a href="javascript:void(0);" class="gst-crumb-link btn-abrir-carpeta" data-path="' + escapeHtml(acumulada) + '">' + escapeHtml(parte) + '</a>';
            });
        }
        $("#gstBreadcrumbs").html(html);
        $("#txtRutaActual").text(ruta);
        $("#txtIrRuta").val(ruta);
        $("#lblDropTargetRuta").text(ruta);

        $(".btn-quick-path").removeClass("active-quick");
        $(".btn-quick-path").each(function() {
            if ($(this).attr("data-path") === ruta) {
                $(this).addClass("active-quick");
            }
        });
    }

    function aplicarFiltrosTabla() {
        var val = ($("#gst_search_files").val() || "").toLowerCase().trim();
        var soloAsterisk = $("#chkSoloAsterisk").is(":checked");

        $("#gst_table_body tr").each(function() {
            var $tr = $(this);
            if ($tr.hasClass("gst-row-parent") || $tr.hasClass("gst-row-empty")) {
                $tr.show();
                return;
            }
            var text = $tr.text().toLowerCase();
            var matchText = (val === "" || text.indexOf(val) > -1);
            var isAst = $tr.attr("data-asterisk") === "1";
            var matchAst = (!soloAsterisk || isAst);
            $tr.toggle(matchText && matchAst);
        });
    }

    // =========================================================================
    // LOAD DIRECTORY
    // =========================================================================
    function cargarDirectorio(ruta) {
        var rutaSolicitada = (ruta && ruta.trim() !== "") ? ruta.trim() : "/";
        $("#gst_table_body").html('<tr><td colspan="6" class="text-center text-muted py-5"><i class="fas fa-spinner fa-spin fa-2x mb-2 text-secondary"></i><p class="mb-0">' + escapeHtml(t("reading_directory")) + '</p></td></tr>');

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "listar_directorio",
                ruta: rutaSolicitada
            },
            success: function(resp) {
                if (resp.status !== "success") {
                    mostrarNotificacion(t("notify_nav_error"), escapeHtml(resp.message), true);
                    $("#txtIrRuta").val(currentPath);
                    return;
                }

                if (typeof resp.root_active === "boolean") {
                    isRootActive = resp.root_active;
                    actualizarBotonRoot();
                }

                currentPath = resp.ruta_actual;
                parentPath = resp.ruta_padre || "";
                currentDirWritable = !!resp.es_escribible_actual;

                renderizarBreadcrumbs(currentPath);

                if (currentDirWritable) {
                    $("#lblEstadoEscrituraDir")
                        .removeClass("gst-dir-readonly")
                        .addClass("gst-dir-writable")
                        .html('<i class="fas fa-unlock mr-1"></i> ' + escapeHtml(t("dir_writable")));
                } else {
                    $("#lblEstadoEscrituraDir")
                        .removeClass("gst-dir-writable")
                        .addClass("gst-dir-readonly")
                        .html('<i class="fas fa-lock mr-1"></i> ' + escapeHtml(t("dir_readonly")));
                }

                if (parentPath && parentPath !== "") {
                    $("#btnSubirNivel").prop("disabled", false).show();
                } else {
                    $("#btnSubirNivel").prop("disabled", true).hide();
                }

                var html = "";

                if (parentPath && parentPath !== "") {
                    html += '<tr class="gst-row-parent" style="background-color: #f8f9fa;">' +
                        '<td class="align-middle pl-4 font-weight-bold" colspan="5">' +
                            '<a href="javascript:void(0);" class="btn-abrir-carpeta text-secondary" data-path="' + escapeHtml(parentPath) + '">' +
                                '<i class="fas fa-level-up-alt mr-2" style="color: #5c2e7e !important;"></i> .. (' + escapeHtml(t("parent_up_to", { path: parentPath })) + ')' +
                            '</a>' +
                        '</td>' +
                        '<td class="align-middle pr-4 text-center">' +
                            '<div class="gst-actions-row">' +
                                '<button type="button" class="btn btn-secondary btn-tab-size btn-abrir-carpeta" data-path="' + escapeHtml(parentPath) + '">' +
                                    '<i class="fas fa-arrow-up"></i> ' + escapeHtml(t("btn_up")) +
                                '</button>' +
                            '</div>' +
                        '</td>' +
                    '</tr>';
                }

                if (!resp.elementos || resp.elementos.length === 0) {
                    html += '<tr class="gst-row-empty"><td colspan="6" class="text-center text-muted py-4"><i class="fas fa-folder-open fa-2x mb-2 text-secondary"></i><p class="mb-0">' + escapeHtml(t("dir_empty")) + '</p></td></tr>';
                    $("#gst_table_body").html(html);
                    return;
                }

                resp.elementos.forEach(function(item) {
                    var nombreEsc = escapeHtml(item.nombre);
                    var rutaEsc = escapeHtml(item.ruta);
                    var propEsc = escapeHtml(item.propietario || t("unknown"));
                    var ownerClass = item.es_asterisk ? "gst-owner-asterisk" : "gst-owner-other";
                    var dataAst = item.es_asterisk ? "1" : "0";

                    if (item.es_directorio) {
                        var btnRenombrarDir = item.renombrable ?
                            '<button type="button" class="btn btn-issabel-amber btn-tab-size btn-renombrar-item" title="' + escapeHtml(t("title_rename")) + '" data-path="' + rutaEsc + '" data-name="' + nombreEsc + '"><i class="fas fa-pen"></i></button>' : '';
                        var btnBorrarCarpeta = item.borrable ?
                            '<button type="button" class="btn btn-danger btn-tab-size btn-borrar-item" title="' + escapeHtml(t("title_delete_folder")) + '" data-type="carpeta" data-path="' + rutaEsc + '" data-name="' + nombreEsc + '"><i class="fas fa-trash-alt"></i></button>' : '';

                        var iconoCarpeta = item.legible
                            ? '<i class="fas fa-folder mr-2" style="color: #245269 !important;"></i>'
                            : '<i class="fas fa-folder mr-2 text-muted"></i>';

                        html += '<tr data-asterisk="' + dataAst + '">' +
                            '<td class="align-middle pl-4 font-weight-bold">' +
                                '<a href="javascript:void(0);" class="btn-abrir-carpeta text-dark" data-path="' + rutaEsc + '">' +
                                    iconoCarpeta + nombreEsc +
                                '</a>' +
                            '</td>' +
                            '<td class="align-middle text-muted">-</td>' +
                            '<td class="align-middle"><span class="' + ownerClass + '">' + propEsc + '</span></td>' +
                            '<td class="align-middle text-secondary small"><i class="far fa-calendar-alt text-muted mr-1"></i> ' + escapeHtml(item.fecha) + '</td>' +
                            '<td class="align-middle text-muted font-italic small" style="font-family: Consolas, monospace !important;">' + escapeHtml(item.permisos) + '</td>' +
                            '<td class="align-middle pr-4 text-center">' +
                                '<div class="gst-actions-row">' +
                                    '<button type="button" class="btn btn-issabel-teal btn-tab-size btn-abrir-carpeta" data-path="' + rutaEsc + '">' +
                                        '<i class="fas fa-folder-open"></i> ' + escapeHtml(t("btn_open")) +
                                    '</button>' +
                                    btnRenombrarDir +
                                    btnBorrarCarpeta +
                                '</div>' +
                            '</td>' +
                        '</tr>';
                    } else {
                        var btnVerEditarLabel = item.escribible ? t("btn_view_edit") : t("btn_view");
                        var btnVerEditarIcon  = item.escribible ? 'fa-edit' : 'fa-eye';

                        var btnBackup = (currentDirWritable && item.legible) ?
                            '<button type="button" class="btn btn-issabel-backup btn-tab-size btn-backup-archivo" title="' + escapeHtml(t("title_backup")) + '" data-path="' + rutaEsc + '" data-name="' + nombreEsc + '"><i class="fas fa-copy"></i> ' + escapeHtml(t("btn_backup")) + '</button>' : '';

                        var btnRenombrarArchivo = item.renombrable ?
                            '<button type="button" class="btn btn-issabel-amber btn-tab-size btn-renombrar-item" title="' + escapeHtml(t("title_rename")) + '" data-path="' + rutaEsc + '" data-name="' + nombreEsc + '"><i class="fas fa-pen"></i></button>' : '';

                        var btnBorrarArchivo = item.borrable ?
                            '<button type="button" class="btn btn-danger btn-tab-size btn-borrar-item" title="' + escapeHtml(t("title_delete_file")) + '" data-type="archivo" data-path="' + rutaEsc + '" data-name="' + nombreEsc + '"><i class="fas fa-trash-alt"></i></button>' : '';

                        html += '<tr data-asterisk="' + dataAst + '">' +
                            '<td class="align-middle pl-4">' +
                                '<a href="javascript:void(0);" class="btn-editar-archivo text-dark font-weight-bold" data-path="' + rutaEsc + '">' +
                                    '<i class="fas fa-file-alt text-secondary mr-2"></i>' + nombreEsc +
                                '</a>' +
                            '</td>' +
                            '<td class="align-middle"><span class="badge badge-light border text-secondary font-weight-bold">' + escapeHtml(item.tamano) + '</span></td>' +
                            '<td class="align-middle"><span class="' + ownerClass + '">' + propEsc + '</span></td>' +
                            '<td class="align-middle text-secondary small"><i class="far fa-calendar-alt text-muted mr-1"></i> ' + escapeHtml(item.fecha) + '</td>' +
                            '<td class="align-middle text-muted font-italic small" style="font-family: Consolas, monospace !important;">' + escapeHtml(item.permisos) + '</td>' +
                            '<td class="align-middle pr-4 text-center">' +
                                '<div class="gst-actions-row">' +
                                    '<button type="button" class="btn btn-issabel-purple btn-tab-size btn-editar-archivo" data-path="' + rutaEsc + '"><i class="fas ' + btnVerEditarIcon + '"></i> ' + escapeHtml(btnVerEditarLabel) + '</button>' +
                                    btnBackup +
                                    btnRenombrarArchivo +
                                    btnBorrarArchivo +
                                '</div>' +
                            '</td>' +
                        '</tr>';
                    }
                });

                $("#gst_table_body").html(html);
                aplicarFiltrosTabla();
            },
            error: function() {
                mostrarNotificacion(t("notify_comm_error"), escapeHtml(t("notify_read_dir_err")), true);
            }
        });
    }

    $(document).on("click", ".btn-abrir-carpeta", function(e) {
        e.preventDefault();
        cargarDirectorio($(this).attr("data-path"));
    });

    $("#btnSubirNivel").on("click", function(e) {
        e.preventDefault();
        if (parentPath && parentPath !== "") {
            cargarDirectorio(parentPath);
        }
    });

    $(".btn-quick-path").on("click", function(e) {
        e.preventDefault();
        cargarDirectorio($(this).attr("data-path"));
    });

    $("#btnIrRuta").on("click", function(e) {
        e.preventDefault();
        var rutaInput = ($("#txtIrRuta").val() || "").trim();
        if (rutaInput === "") rutaInput = "/";
        cargarDirectorio(rutaInput);
    });

    $("#txtIrRuta").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode === 13) {
            e.preventDefault();
            $("#btnIrRuta").trigger("click");
        }
    });

    // =========================================================================
    // CREATE NEW FILE (.conf, .php, .html, .css, .js, .tpl)
    // =========================================================================
    $("#btnNuevoArchivo").on("click", function(e) {
        e.preventDefault();
        if (!currentDirWritable) {
            mostrarNotificacion(t("notify_readonly_folder"), t("notify_readonly_msg", { path: escapeHtml(currentPath) }), true);
            return;
        }
        $("#lblNewFileRutaBase").text(currentPath);
        $("#txtNuevoArchivoNombre").val("");
        $("#txtNuevoArchivoContenido").val("");
        $("#selNuevoArchivoExt").val("conf");
        $(".gst-ext-pill").removeClass("active");
        $(".gst-ext-pill[data-ext='conf']").addClass("active");
        $("#chkAbrirEnEditor").prop("checked", true);
        abrirModal("#gestorNewFileModal");
        setTimeout(function() { $("#txtNuevoArchivoNombre").focus(); }, 100);
    });

    $(document).on("click", ".gst-ext-pill", function(e) {
        e.preventDefault();
        var ext = $(this).attr("data-ext");
        $(".gst-ext-pill").removeClass("active");
        $(this).addClass("active");
        $("#selNuevoArchivoExt").val(ext);
    });

    $("#selNuevoArchivoExt").on("change", function() {
        var ext = $(this).val();
        $(".gst-ext-pill").removeClass("active");
        $(".gst-ext-pill[data-ext='" + ext + "']").addClass("active");
    });

    $("#txtNuevoArchivoNombre").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode === 13) {
            e.preventDefault();
            $("#btnConfirmarCrearArchivo").trigger("click");
        }
    });

    $("#btnConfirmarCrearArchivo").on("click", function(e) {
        e.preventDefault();
        var nombre = ($("#txtNuevoArchivoNombre").val() || "").trim();
        var ext = $("#selNuevoArchivoExt").val();
        var contenido = $("#txtNuevoArchivoContenido").val();
        var abrirDespues = $("#chkAbrirEnEditor").is(":checked");

        if (nombre === "") {
            mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_enter_filename")), true);
            return;
        }

        var $btn = $(this);
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_creating")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "crear_archivo",
                ruta_base: currentPath,
                nombre_archivo: nombre,
                extension: ext,
                contenido: contenido
            },
            success: function(resp) {
                $btn.prop("disabled", false).html('<i class="fas fa-plus mr-1"></i> ' + escapeHtml(t("btn_create_file")));
                if (resp.status === "success") {
                    cerrarModal("#gestorNewFileModal");
                    cargarDirectorio(currentPath);
                    if (abrirDespues && resp.ruta) {
                        abrirArchivoEnEditor(resp.ruta);
                    } else {
                        mostrarNotificacion(t("notify_success"), escapeHtml(resp.message), false);
                    }
                } else {
                    mostrarNotificacion(t("notify_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html('<i class="fas fa-plus mr-1"></i> ' + escapeHtml(t("btn_create_file")));
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_create_file_err")), true);
            }
        });
    });

    // =========================================================================
    // RENAME FILE OR FOLDER
    // =========================================================================
    $(document).on("click", ".btn-renombrar-item", function(e) {
        e.preventDefault();
        targetToRename = $(this).attr("data-path");
        var nombreActual = $(this).attr("data-name");

        $("#lblRenameRutaActual").text(targetToRename);
        $("#txtNuevoNombreElemento").val(nombreActual);
        abrirModal("#gestorRenameModal");
        setTimeout(function() {
            var input = document.getElementById("txtNuevoNombreElemento");
            if (input) {
                input.focus();
                input.select();
            }
        }, 100);
    });

    $("#txtNuevoNombreElemento").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode === 13) {
            e.preventDefault();
            $("#btnConfirmarRenombrar").trigger("click");
        }
    });

    $("#btnConfirmarRenombrar").on("click", function(e) {
        e.preventDefault();
        var nuevoNombre = ($("#txtNuevoNombreElemento").val() || "").trim();
        if (!targetToRename || nuevoNombre === "") {
            mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_enter_new_name")), true);
            return;
        }

        var $btn = $(this);
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_saving")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "renombrar_elemento",
                ruta_actual: targetToRename,
                nuevo_nombre: nuevoNombre
            },
            success: function(resp) {
                $btn.prop("disabled", false).html('<i class="fas fa-check mr-1"></i> ' + escapeHtml(t("btn_save_name")));
                if (resp.status === "success") {
                    cerrarModal("#gestorRenameModal");
                    mostrarNotificacion(t("notify_rename_success"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_rename_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html('<i class="fas fa-check mr-1"></i> ' + escapeHtml(t("btn_save_name")));
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_rename_fail")), true);
            }
        });
    });

    // =========================================================================
    // CREATE FILE BACKUP
    // =========================================================================
    $(document).on("click", ".btn-backup-archivo", function(e) {
        e.preventDefault();
        var ruta = $(this).attr("data-path");
        var $btn = $(this);
        var origHtml = $btn.html();

        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin"></i>');

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "crear_backup",
                ruta: ruta
            },
            success: function(resp) {
                $btn.prop("disabled", false).html(origHtml);
                if (resp.status === "success") {
                    mostrarNotificacion(t("notify_backup_created"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_backup_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html(origHtml);
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_backup_fail")), true);
            }
        });
    });

    // =========================================================================
    // CREATE NEW FOLDER
    // =========================================================================
    $("#btnNuevaCarpeta").on("click", function(e) {
        e.preventDefault();
        if (!currentDirWritable) {
            mostrarNotificacion(t("notify_readonly_folder"), t("notify_readonly_msg", { path: escapeHtml(currentPath) }), true);
            return;
        }
        $("#lblFolderRutaBase").text(currentPath);
        $("#txtNombreCarpeta").val("");
        abrirModal("#gestorFolderModal");
        setTimeout(function() { $("#txtNombreCarpeta").focus(); }, 100);
    });

    $("#txtNombreCarpeta").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode === 13) {
            e.preventDefault();
            $("#btnConfirmarCrearCarpeta").trigger("click");
        }
    });

    $("#btnConfirmarCrearCarpeta").on("click", function(e) {
        e.preventDefault();
        var nombre = ($("#txtNombreCarpeta").val() || "").trim();
        if (nombre === "") {
            mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_enter_foldername")), true);
            return;
        }

        var $btn = $(this);
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_creating")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "crear_carpeta",
                ruta_base: currentPath,
                nombre_carpeta: nombre
            },
            success: function(resp) {
                $btn.prop("disabled", false).text(t("btn_create_folder"));
                if (resp.status === "success") {
                    cerrarModal("#gestorFolderModal");
                    mostrarNotificacion(t("notify_success"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).text(t("btn_create_folder"));
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_create_folder_err")), true);
            }
        });
    });

    // =========================================================================
    // MULTI-FILE, FOLDER UPLOAD & DRAG & DROP
    // =========================================================================
    function renderizarColaSubida() {
        var $summary = $("#gstUploadQueueSummary");
        var $list = $("#gstUploadQueueList");
        var $btnClear = $("#btnLimpiarColaSubida");

        if (uploadQueue.length === 0) {
            $summary.hide().text("");
            $list.hide().empty();
            $btnClear.hide();
            return;
        }

        var totalBytes = 0;
        uploadQueue.forEach(function(item) { totalBytes += (item.file.size || 0); });

        $summary.text(t("queue_summary", { count: uploadQueue.length, size: formatearBytesJS(totalBytes) })).show();
        $btnClear.show();

        var maxMostrar = 100;
        var html = "";
        for (var i = 0; i < Math.min(uploadQueue.length, maxMostrar); i++) {
            var q = uploadQueue[i];
            html += '<div class="gst-queue-item">' +
                '<span class="gst-queue-path"><i class="fas fa-file text-secondary mr-1"></i>' + escapeHtml(q.relativePath) + '</span>' +
                '<span class="badge badge-light border text-muted">' + formatearBytesJS(q.file.size || 0) + '</span>' +
                '<button type="button" class="btn btn-sm btn-link text-danger p-0 ml-1 btn-quitar-cola" data-idx="' + i + '" title="' + escapeHtml(t("btn_remove")) + '"><i class="fas fa-times"></i></button>' +
            '</div>';
        }
        if (uploadQueue.length > maxMostrar) {
            html += '<div class="gst-queue-item text-muted font-italic">' + escapeHtml(t("queue_more", { count: uploadQueue.length - maxMostrar })) + '</div>';
        }

        $list.html(html).show();
    }

    function agregarArchivosACola(lista) {
        if (!lista || !lista.length) return;
        lista.forEach(function(entry) {
            var rel = (entry.relativePath || entry.file.webkitRelativePath || entry.file.name || "").replace(/^\/+/, "");
            if (!rel) return;
            var existe = uploadQueue.some(function(x) { return x.relativePath === rel; });
            if (!existe) {
                uploadQueue.push({ file: entry.file, relativePath: rel });
            }
        });
        renderizarColaSubida();
    }

    function leerEntradaRecursiva(entry, prefijo) {
        return new Promise(function(resolve) {
            if (!entry) {
                resolve([]);
                return;
            }
            if (entry.isFile) {
                entry.file(function(file) {
                    var rel = prefijo ? (prefijo + "/" + file.name) : file.name;
                    resolve([{ file: file, relativePath: rel }]);
                }, function() {
                    resolve([]);
                });
            } else if (entry.isDirectory) {
                var dirReader = entry.createReader();
                var todasLasEntradas = [];
                var nuevoPrefijo = prefijo ? (prefijo + "/" + entry.name) : entry.name;

                function leerLote() {
                    dirReader.readEntries(function(entries) {
                        if (!entries.length) {
                            Promise.all(todasLasEntradas.map(function(ent) {
                                return leerEntradaRecursiva(ent, nuevoPrefijo);
                            })).then(function(resultados) {
                                var plano = [];
                                resultados.forEach(function(arr) { plano = plano.concat(arr); });
                                resolve(plano);
                            });
                        } else {
                            for (var i = 0; i < entries.length; i++) {
                                todasLasEntradas.push(entries[i]);
                            }
                            leerLote();
                        }
                    }, function() {
                        resolve([]);
                    });
                }
                leerLote();
            } else {
                resolve([]);
            }
        });
    }

    function extraerArchivosDeDataTransfer(dataTransfer) {
        return new Promise(function(resolve) {
            var items = dataTransfer.items;
            if (items && items.length && typeof items[0].webkitGetAsEntry === "function") {
                var promesas = [];
                for (var i = 0; i < items.length; i++) {
                    var entry = items[i].webkitGetAsEntry();
                    if (entry) {
                        promesas.push(leerEntradaRecursiva(entry, ""));
                    }
                }
                Promise.all(promesas).then(function(resultados) {
                    var plano = [];
                    resultados.forEach(function(arr) { plano = plano.concat(arr); });
                    resolve(plano);
                });
            } else if (dataTransfer.files && dataTransfer.files.length) {
                var lista = [];
                for (var j = 0; j < dataTransfer.files.length; j++) {
                    var f = dataTransfer.files[j];
                    lista.push({ file: f, relativePath: f.webkitRelativePath || f.name });
                }
                resolve(lista);
            } else {
                resolve([]);
            }
        });
    }

    function abrirModalSubidaConCola(mantenerCola) {
        if (!currentDirWritable) {
            mostrarNotificacion(t("notify_readonly_folder"), t("notify_readonly_msg", { path: escapeHtml(currentPath) }), true);
            return;
        }
        if (!mantenerCola) {
            uploadQueue = [];
        }
        $("#lblUploadRutaDestino").text(currentPath);
        $("#fileUploadInput").val("");
        $("#folderUploadInput").val("");
        $("#gstUploadProgressWrap").hide();
        $("#gstUploadProgressBar").css("width", "0%");
        renderizarColaSubida();
        abrirModal("#gestorUploadModal");
    }

    $("#btnSubirArchivo").on("click", function(e) {
        e.preventDefault();
        abrirModalSubidaConCola(false);
    });

    $("#btnElegirArchivos").on("click", function(e) {
        e.preventDefault();
        $("#fileUploadInput").trigger("click");
    });

    $("#btnElegirCarpeta").on("click", function(e) {
        e.preventDefault();
        $("#folderUploadInput").trigger("click");
    });

    $("#btnLimpiarColaSubida").on("click", function(e) {
        e.preventDefault();
        if (isUploading) return;
        uploadQueue = [];
        renderizarColaSubida();
    });

    $(document).on("click", ".btn-quitar-cola", function(e) {
        e.preventDefault();
        if (isUploading) return;
        var idx = parseInt($(this).attr("data-idx"), 10);
        if (!isNaN(idx) && idx >= 0 && idx < uploadQueue.length) {
            uploadQueue.splice(idx, 1);
            renderizarColaSubida();
        }
    });

    $("#fileUploadInput").on("change", function() {
        var files = this.files;
        var arr = [];
        for (var i = 0; i < files.length; i++) {
            arr.push({ file: files[i], relativePath: files[i].name });
        }
        agregarArchivosACola(arr);
        $(this).val("");
    });

    $("#folderUploadInput").on("change", function() {
        var files = this.files;
        var arr = [];
        for (var i = 0; i < files.length; i++) {
            arr.push({ file: files[i], relativePath: files[i].webkitRelativePath || files[i].name });
        }
        agregarArchivosACola(arr);
        $(this).val("");
    });

    var modalDropZone = document.getElementById("gstModalDropZone");
    if (modalDropZone) {
        ["dragenter", "dragover"].forEach(function(evtName) {
            modalDropZone.addEventListener(evtName, function(e) {
                e.preventDefault();
                e.stopPropagation();
                modalDropZone.classList.add("gst-drag-over");
            }, false);
        });
        ["dragleave", "drop"].forEach(function(evtName) {
            modalDropZone.addEventListener(evtName, function(e) {
                e.preventDefault();
                e.stopPropagation();
                modalDropZone.classList.remove("gst-drag-over");
            }, false);
        });
        modalDropZone.addEventListener("drop", function(e) {
            if (isUploading) return;
            extraerArchivosDeDataTransfer(e.dataTransfer).then(function(lista) {
                agregarArchivosACola(lista);
            });
        }, false);
    }

    var explorerDropZone = document.getElementById("gstDropZoneExplorer");
    if (explorerDropZone) {
        explorerDropZone.addEventListener("dragenter", function(e) {
            e.preventDefault();
            e.stopPropagation();
            dragCounterExplorer++;
            explorerDropZone.classList.add("gst-drag-active");
        }, false);

        explorerDropZone.addEventListener("dragover", function(e) {
            e.preventDefault();
            e.stopPropagation();
        }, false);

        explorerDropZone.addEventListener("dragleave", function(e) {
            e.preventDefault();
            e.stopPropagation();
            dragCounterExplorer--;
            if (dragCounterExplorer <= 0) {
                dragCounterExplorer = 0;
                explorerDropZone.classList.remove("gst-drag-active");
            }
        }, false);

        explorerDropZone.addEventListener("drop", function(e) {
            e.preventDefault();
            e.stopPropagation();
            dragCounterExplorer = 0;
            explorerDropZone.classList.remove("gst-drag-active");

            if (!currentDirWritable) {
                mostrarNotificacion(t("notify_readonly_folder"), t("notify_readonly_upload_msg", { path: escapeHtml(currentPath) }), true);
                return;
            }

            extraerArchivosDeDataTransfer(e.dataTransfer).then(function(lista) {
                if (!lista.length) {
                    mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_no_valid_drop")), true);
                    return;
                }
                uploadQueue = [];
                agregarArchivosACola(lista);
                abrirModalSubidaConCola(true);
            });
        }, false);
    }

    $("#formSubirArchivo").on("submit", function(e) {
        e.preventDefault();
        if (isUploading) return;

        if (!uploadQueue.length) {
            mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_select_upload")), true);
            return;
        }

        isUploading = true;
        var $btn = $("#btnConfirmarSubirArchivo");
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_uploading")));
        $("#gstUploadProgressWrap").show();

        var total = uploadQueue.length;
        var exitosos = 0;
        var errores = [];
        var indice = 0;

        function subirSiguiente() {
            if (indice >= total) {
                isUploading = false;
                $btn.prop("disabled", false).html('<i class="fas fa-upload mr-1"></i> ' + escapeHtml(t("btn_upload_server")));
                $("#gstUploadProgressBar").css("width", "100%");
                uploadQueue = [];
                renderizarColaSubida();
                cerrarModal("#gestorUploadModal");
                cargarDirectorio(currentPath);

                if (errores.length === 0) {
                    mostrarNotificacion(
                        t("notify_upload_success"),
                        t("notify_upload_success_msg", { count: exitosos, path: escapeHtml(currentPath) }),
                        false
                    );
                } else {
                    var msgErr = t("notify_upload_partial_msg", { ok: exitosos, total: total }) +
                                 "<br><br><small class='text-danger'>" +
                                 errores.slice(0, 8).map(escapeHtml).join("<br>") +
                                 (errores.length > 8 ? "<br>" + escapeHtml(t("notify_and_more", { count: errores.length - 8 })) : "") + "</small>";
                    mostrarNotificacion(t("notify_upload_partial"), msgErr, exitosos === 0);
                }
                return;
            }

            var item = uploadQueue[indice];
            var pct = Math.round((indice / total) * 100);
            $("#gstUploadProgressBar").css("width", pct + "%");
            $("#gstUploadProgressText").text(t("uploading_progress", { current: indice + 1, total: total, path: item.relativePath }));

            var formData = new FormData();
            formData.append("action_gestor", "subir_archivo");
            formData.append("ruta_destino", currentPath);
            formData.append("ruta_relativa", item.relativePath);
            formData.append("archivo_subida", item.file);

            $.ajax({
                url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
                type: "POST",
                dataType: "json",
                data: formData,
                processData: false,
                contentType: false,
                success: function(resp) {
                    if (resp && resp.status === "success") {
                        exitosos++;
                    } else {
                        errores.push(item.relativePath + ": " + (resp && resp.message ? resp.message : t("notify_unknown_error")));
                    }
                    indice++;
                    subirSiguiente();
                },
                error: function() {
                    errores.push(item.relativePath + ": " + t("notify_network_or_size"));
                    indice++;
                    subirSiguiente();
                }
            });
        }

        subirSiguiente();
    });

    // =========================================================================
    // FILE EDITOR
    // =========================================================================
    function abrirArchivoEnEditor(ruta) {
        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: { action_gestor: "leer_archivo", ruta: ruta },
            success: function(resp) {
                if (resp.status !== "success") {
                    mostrarNotificacion(t("notify_read_error"), escapeHtml(resp.message), true);
                    return;
                }

                $("#lblEditorNombreArchivo").text(resp.nombre);
                $("#lblEditorRutaCompleta").text(resp.ruta).attr("data-ruta", resp.ruta);
                $("#txtEditorContenido").val(resp.contenido);

                var badges = '';
                if (resp.propietario) {
                    badges += '<span class="badge badge-light border text-dark mr-1"><i class="fas fa-user mr-1"></i>' + escapeHtml(resp.propietario) + '</span>';
                }

                if (!resp.escribible) {
                    badges += '<span class="badge badge-secondary text-white"><i class="fas fa-eye mr-1"></i> ' + escapeHtml(t("badge_readonly")) + '</span>';
                    $("#txtEditorContenido").prop("readonly", true);
                    $("#btnGuardarArchivo").prop("disabled", true).hide();
                } else {
                    $("#txtEditorContenido").prop("readonly", false);
                    $("#btnGuardarArchivo").prop("disabled", false).show();
                    if (resp.borrable) {
                        badges += '<span class="badge badge-warning text-dark"><i class="fas fa-edit mr-1"></i> ' + escapeHtml(t("badge_editable_deletable")) + '</span>';
                    } else {
                        badges += '<span class="badge badge-success text-white"><i class="fas fa-lock mr-1"></i> ' + escapeHtml(t("badge_protected_pbx")) + '</span>';
                    }
                }

                $("#lblEditorEstadoBorrable").html(badges);
                abrirModal("#gestorEditorModal");
            },
            error: function() {
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_load_file_err")), true);
            }
        });
    }

    $(document).on("click", ".btn-editar-archivo", function(e) {
        e.preventDefault();
        abrirArchivoEnEditor($(this).attr("data-path"));
    });

    $("#btnGuardarArchivo").on("click", function(e) {
        e.preventDefault();
        var ruta = $("#lblEditorRutaCompleta").attr("data-ruta");
        var contenido = $("#txtEditorContenido").val();
        var $btn = $(this);

        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_saving")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "guardar_archivo",
                ruta: ruta,
                contenido: contenido
            },
            success: function(resp) {
                $btn.prop("disabled", false).html('<i class="fas fa-save mr-1"></i> ' + escapeHtml(t("btn_save_changes")));
                if (resp.status === "success") {
                    cerrarModal("#gestorEditorModal");
                    mostrarNotificacion(t("notify_op_success"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_save_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html('<i class="fas fa-save mr-1"></i> ' + escapeHtml(t("btn_save_changes")));
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_save_file_err")), true);
            }
        });
    });

    // =========================================================================
    // DELETE FILE OR FOLDER
    // =========================================================================
    $(document).on("click", ".btn-borrar-item", function(e) {
        e.preventDefault();
        targetToDelete = $(this).attr("data-path");
        deleteType = $(this).attr("data-type") || "archivo";
        var nombre = $(this).attr("data-name");

        if (deleteType === "carpeta") {
            $("#txtConfirmPregunta").html(t("confirm_delete_folder", { name: escapeHtml(nombre) }));
        } else {
            $("#txtConfirmPregunta").html(t("confirm_delete_file", { name: escapeHtml(nombre) }));
        }
        abrirModal("#gestorConfirmModal");
    });

    $("#btnAceptarEliminar").on("click", function(e) {
        e.preventDefault();
        if (!targetToDelete) return;

        cerrarModal("#gestorConfirmModal");
        var endpointAction = (deleteType === "carpeta") ? "eliminar_carpeta" : "eliminar_archivo";

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: endpointAction,
                ruta: targetToDelete
            },
            success: function(resp) {
                targetToDelete = "";
                if (resp.status === "success") {
                    mostrarNotificacion(t("notify_delete_success"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                targetToDelete = "";
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_delete_fail")), true);
            }
        });
    });

    // =========================================================================
    // RELOAD DIALPLAN
    // =========================================================================
    $("#btnRecargarDialplan").on("click", function(e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_reloading")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: { action_gestor: "recargar_dialplan" },
            success: function(resp) {
                $btn.prop("disabled", false).html('<i class="fas fa-sync-alt mr-1"></i> ' + escapeHtml(t("btn_reload_dialplan")));
                if (resp.status === "success") {
                    mostrarNotificacion(t("notify_dialplan_reloaded"), escapeHtml(resp.message) + (resp.output ? "<br><br><pre class='small text-left p-2 bg-light'>" + escapeHtml(resp.output) + "</pre>" : ""), false);
                } else {
                    mostrarNotificacion(t("notify_error"), escapeHtml(resp.message), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html('<i class="fas fa-sync-alt mr-1"></i> ' + escapeHtml(t("btn_reload_dialplan")));
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_reload_err")), true);
            }
        });
    });

    // =========================================================================
    // AUDIT LOG (PAGINATED + SERVER-SIDE SEARCH)
    // =========================================================================
    var auditPage = 1;
    var auditPerPage = 30;
    var auditTotalPages = 1;
    var auditSearch = "";
    var auditSearchTimer = null;

    function actualizarControlesPaginacionAudit(total, pagina, porPagina, totalPaginas) {
        var $bar = $("#gstAuditPaginationBar");
        if (!total || total <= 0) {
            $bar.hide();
            return;
        }

        var from = ((pagina - 1) * porPagina) + 1;
        var to = Math.min(pagina * porPagina, total);

        $("#gstAuditPaginationInfo").text(t("audit_showing_range", { from: from, to: to, total: total }));
        $("#gstAuditPageIndicator").text(t("audit_page_of", { page: pagina, pages: totalPaginas }));

        $("#btnAuditFirst, #btnAuditPrev").prop("disabled", pagina <= 1);
        $("#btnAuditNext, #btnAuditLast").prop("disabled", pagina >= totalPaginas);

        $bar.show();
    }

    function cargarBitacora(paginaSolicitada) {
        if (typeof paginaSolicitada === "number" && paginaSolicitada >= 1) {
            auditPage = paginaSolicitada;
        }
        auditPerPage = parseInt($("#gst_audit_per_page").val(), 10) || 30;
        auditSearch = ($("#gst_search_bitacora").val() || "").trim();

        $("#gst_bitacora_body").html('<tr><td colspan="7" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x mb-2 text-secondary"></i><p class="mb-0">' + escapeHtml(t("loading_audit")) + '</p></td></tr>');

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "listar_bitacora",
                pagina: auditPage,
                por_pagina: auditPerPage,
                busqueda: auditSearch
            },
            success: function(resp) {
                if (resp.status !== "success" || !resp.eventos || resp.eventos.length === 0) {
                    var emptyMsg = auditSearch !== "" ? t("audit_no_matches") : t("audit_empty");
                    $("#gst_bitacora_body").html('<tr><td colspan="7" class="text-center text-muted py-4">' + escapeHtml(emptyMsg) + '</td></tr>');
                    auditPage = 1;
                    auditTotalPages = 1;
                    actualizarControlesPaginacionAudit(0, 1, auditPerPage, 1);
                    return;
                }

                auditPage = resp.pagina || 1;
                auditPerPage = resp.por_pagina || auditPerPage;
                auditTotalPages = resp.total_paginas || 1;

                var html = "";
                resp.eventos.forEach(function(ev) {
                    var badgeClass = "badge-secondary";
                    if (ev.accion === "LECTURA") badgeClass = "badge-accion-lectura";
                    if (ev.accion === "EDICION") badgeClass = "badge-accion-edicion";
                    if (ev.accion === "ELIMINACION" || ev.accion === "ELIMINAR_DIR") badgeClass = "badge-accion-eliminacion";
                    if (ev.accion === "SUBIDA") badgeClass = "badge-success";
                    if (ev.accion === "CREAR_DIR") badgeClass = "badge-info";
                    if (ev.accion === "CREAR_ARCHIVO") badgeClass = "badge-accion-crear";
                    if (ev.accion === "RENOMBRAR") badgeClass = "badge-accion-renombrar";
                    if (ev.accion === "BACKUP") badgeClass = "badge-accion-backup";
                    if (ev.accion === "RELOAD") badgeClass = "badge-accion-reload";
                    if (ev.accion === "ROOT_LOGIN" || ev.accion === "ROOT_LOGOUT") badgeClass = "badge-accion-root-ok";
                    if (ev.accion === "ROOT_FAIL") badgeClass = "badge-accion-root-fail";

                    var btnDiff = (ev.accion === "EDICION" && ev.resumen_diff) ?
                        '<button type="button" class="btn btn-issabel-purple btn-tab-size btn-ver-diff" data-id="' + ev.id + '"><i class="fas fa-exchange-alt"></i> ' + escapeHtml(t("btn_view_diff")) + '</button>' :
                        '<span class="text-muted small">-</span>';

                    var macTxt = (ev.mac_cliente && ev.mac_cliente !== "No disponible") ? ev.mac_cliente : t("not_available");

                    html += '<tr>' +
                        '<td class="align-middle pl-4 font-weight-bold text-secondary">#' + ev.id + '</td>' +
                        '<td class="align-middle text-dark small font-weight-bold"><i class="far fa-calendar-alt text-muted mr-1"></i> ' + escapeHtml(ev.fecha_fmt) + '</td>' +
                        '<td class="align-middle text-dark font-weight-bold small"><i class="fas fa-user-circle mr-1 text-muted"></i>' + escapeHtml(ev.usuario) + '</td>' +
                        '<td class="align-middle">' +
                            '<div class="d-flex flex-column align-items-start">' +
                                '<div class="d-inline-flex align-items-center mb-1">' +
                                    '<span class="gst-badge-pc mr-1"><i class="fas fa-desktop text-success mr-1"></i> ' + escapeHtml(ev.dispositivo || 'PC') + '</span>' +
                                    '<span class="gst-badge-ip">' + escapeHtml(ev.ip_remota) + '</span>' +
                                '</div>' +
                                '<span class="gst-badge-mac"><i class="fas fa-network-wired mr-1"></i>MAC: ' + escapeHtml(macTxt) + '</span>' +
                            '</div>' +
                        '</td>' +
                        '<td class="align-middle"><span class="badge ' + badgeClass + ' p-1 px-2" style="font-size: 11px;">' + escapeHtml(translateAction(ev.accion)) + '</span></td>' +
                        '<td class="align-middle text-secondary small font-italic" style="word-break: break-all;">' + escapeHtml(ev.ruta_archivo) + '</td>' +
                        '<td class="align-middle pr-4 text-center">' +
                            '<div class="gst-actions-row">' + btnDiff + '</div>' +
                        '</td>' +
                    '</tr>';
                });

                $("#gst_bitacora_body").html(html);
                actualizarControlesPaginacionAudit(resp.total || resp.eventos.length, auditPage, auditPerPage, auditTotalPages);
            },
            error: function(xhr, status, error) {
                $("#gst_bitacora_body").html('<tr><td colspan="7" class="text-center text-danger py-4">' + escapeHtml(t("audit_load_error", { error: error || t("connection_refused") })) + '</td></tr>');
                actualizarControlesPaginacionAudit(0, 1, auditPerPage, 1);
            }
        });
    }

    $("#btnActualizarBitacora").on("click", function(e) {
        e.preventDefault();
        cargarBitacora(auditPage);
    });

    $("#gst_audit_per_page").on("change", function() {
        cargarBitacora(1);
    });

    $("#btnAuditFirst").on("click", function(e) {
        e.preventDefault();
        if (auditPage > 1) cargarBitacora(1);
    });

    $("#btnAuditPrev").on("click", function(e) {
        e.preventDefault();
        if (auditPage > 1) cargarBitacora(auditPage - 1);
    });

    $("#btnAuditNext").on("click", function(e) {
        e.preventDefault();
        if (auditPage < auditTotalPages) cargarBitacora(auditPage + 1);
    });

    $("#btnAuditLast").on("click", function(e) {
        e.preventDefault();
        if (auditPage < auditTotalPages) cargarBitacora(auditTotalPages);
    });

    $(document).on("click", ".btn-ver-diff", function(e) {
        e.preventDefault();
        var id = $(this).attr("data-id");

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: { action_gestor: "detalle_diff", id: id },
            success: function(resp) {
                if (resp.status !== "success" || !resp.detalle) {
                    mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_diff_not_found")), true);
                    return;
                }

                var d = resp.detalle;
                $("#diffBadgeAccion").text(translateAction(d.accion));
                $("#diffRutaArchivo").text(d.ruta_archivo);
                $("#diffInfoMeta").html(t("diff_meta", {
                    user: escapeHtml(d.usuario),
                    ip: escapeHtml(d.ip_remota),
                    mac: escapeHtml((d.mac_cliente && d.mac_cliente !== "No disponible") ? d.mac_cliente : t("not_available")),
                    date: escapeHtml(d.fecha_fmt)
                }));

                var lines = (d.resumen_diff || "").split("\n");
                var diffHtml = "";

                lines.forEach(function(l) {
                    if (l.indexOf("+") === 0) {
                        diffHtml += '<span class="diff-line-add">' + escapeHtml(l) + '</span>';
                    } else if (l.indexOf("-") === 0) {
                        diffHtml += '<span class="diff-line-del">' + escapeHtml(l) + '</span>';
                    } else {
                        diffHtml += '<span class="diff-line-info">' + escapeHtml(l) + '</span>';
                    }
                });

                $("#diffContenedorLineas").html(diffHtml);
                abrirModal("#gestorDiffModal");
            },
            error: function() {
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_diff_err")), true);
            }
        });
    });

    // =========================================================================
    // REAL-TIME FILTERS
    // =========================================================================
    $("#gst_search_files").on("keyup input", aplicarFiltrosTabla);
    $("#chkSoloAsterisk").on("change", aplicarFiltrosTabla);

    $("#gst_search_bitacora").on("input", function() {
        clearTimeout(auditSearchTimer);
        auditSearchTimer = setTimeout(function() {
            cargarBitacora(1);
        }, 300);
    });

    $("#gst_search_bitacora").on("keydown", function(e) {
        if (e.key === "Enter" || e.keyCode === 13) {
            e.preventDefault();
            clearTimeout(auditSearchTimer);
            cargarBitacora(1);
        }
    });

    // =========================================================================
    // ROOT MODE (LOGIN / LOGOUT)
    // =========================================================================
    function actualizarBotonRoot() {
        var $btn = $("#btnToggleRoot");
        if (!$btn.length) return;
        if (isRootActive) {
            $btn.addClass("gst-root-active");
            $("#lblBtnRoot").text(t("btn_logout_root"));
            $btn.find("i").removeClass("fa-user-shield").addClass("fa-shield-alt");
        } else {
            $btn.removeClass("gst-root-active");
            $("#lblBtnRoot").text(t("btn_login_root"));
            $btn.find("i").removeClass("fa-shield-alt").addClass("fa-user-shield");
        }
    }

    $("#btnToggleRoot").on("click", function(e) {
        e.preventDefault();
        if (!isRootActive) {
            $("#txtRootPassword").val("").attr("type", "password");
            $("#btnToggleRootPassEye i").removeClass("fa-eye-slash").addClass("fa-eye");
            abrirModal("#gestorRootModal");
            setTimeout(function() { $("#txtRootPassword").focus(); }, 100);
            return;
        }

        var $btn = $(this);
        $btn.prop("disabled", true);
        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: { action_gestor: "cerrar_root" },
            success: function(resp) {
                $btn.prop("disabled", false);
                isRootActive = false;
                actualizarBotonRoot();
                mostrarNotificacion(t("notify_root_disabled"), escapeHtml(resp.message || t("msg_root_logout_ok")), false);
                if (currentPath === "/root" || currentPath.indexOf("/root/") === 0) {
                    currentPath = "/";
                }
                cargarDirectorio(currentPath);
            },
            error: function() {
                $btn.prop("disabled", false);
                mostrarNotificacion(t("notify_error"), escapeHtml(t("notify_root_comm_err")), true);
            }
        });
    });

    $("#btnToggleRootPassEye").on("click", function(e) {
        e.preventDefault();
        var $inp = $("#txtRootPassword");
        var $ico = $(this).find("i");
        if ($inp.attr("type") === "password") {
            $inp.attr("type", "text");
            $ico.removeClass("fa-eye").addClass("fa-eye-slash");
        } else {
            $inp.attr("type", "password");
            $ico.removeClass("fa-eye-slash").addClass("fa-eye");
        }
    });

    $("#formLoginRoot").on("submit", function(e) {
        e.preventDefault();
        var pass = $("#txtRootPassword").val() || "";
        if (pass.trim() === "") {
            mostrarNotificacion(t("notify_attention"), escapeHtml(t("notify_enter_root_pass")), true);
            return;
        }

        var $btn = $("#btnConfirmarLoginRoot");
        $btn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin mr-1"></i> ' + escapeHtml(t("status_verifying")));

        $.ajax({
            url: "index.php?menu=" + encodeURIComponent("gestordearchivos"),
            type: "POST",
            dataType: "json",
            data: {
                action_gestor: "iniciar_root",
                password: pass
            },
            success: function(resp) {
                $btn.prop("disabled", false).html('<i class="fas fa-unlock-alt mr-1"></i> ' + escapeHtml(t("btn_confirm_root")));
                $("#txtRootPassword").val("");
                if (resp && resp.status === "success") {
                    isRootActive = true;
                    actualizarBotonRoot();
                    cerrarModal("#gestorRootModal");
                    mostrarNotificacion(t("notify_root_enabled"), escapeHtml(resp.message), false);
                    cargarDirectorio(currentPath);
                } else {
                    mostrarNotificacion(t("notify_root_error"), escapeHtml((resp && resp.message) ? resp.message : t("err_root_auth_failed")), true);
                }
            },
            error: function() {
                $btn.prop("disabled", false).html('<i class="fas fa-unlock-alt mr-1"></i> ' + escapeHtml(t("btn_confirm_root")));
                $("#txtRootPassword").val("");
                mostrarNotificacion(t("notify_root_error"), escapeHtml(t("notify_root_comm_err")), true);
            }
        });
    });

    actualizarBotonRoot();

    // Start at root "/" in WinSCP style
    cargarDirectorio(currentPath);
});
