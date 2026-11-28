#!/usr/bin/env python3
"""
Root filesystem worker executed via /bin/su by root_pty.py.
Reads JSON request from argv[1] and writes JSON response to argv[2].
"""
import base64
import grp
import io
import json
import os
import pwd
import shutil
import stat
import sys
import time


BLOCKED_ROOT_PREFIXES = ("/proc", "/sys", "/dev", "/boot")


def is_blocked(path):
    norm = "/" if path == "/" else path.rstrip("/")
    for prefix in BLOCKED_ROOT_PREFIXES:
        if norm == prefix or norm.startswith(prefix + "/"):
            return True
    return False


def format_size(size_bytes):
    if size_bytes >= 1073741824:
        return "%.2f GB" % (size_bytes / 1073741824.0)
    if size_bytes >= 1048576:
        return "%.2f MB" % (size_bytes / 1048576.0)
    if size_bytes >= 1024:
        return "%.1f KB" % (size_bytes / 1024.0)
    if size_bytes > 1:
        return "%d bytes" % size_bytes
    if size_bytes == 1:
        return "1 byte"
    return "0 bytes"


def symbolic_perms(mode):
    perms = stat.S_IMODE(mode)
    out = []
    out.append("r" if (perms & 0o400) else "-")
    out.append("w" if (perms & 0o200) else "-")
    if perms & 0o100:
        out.append("s" if (perms & 0o4000) else "x")
    else:
        out.append("S" if (perms & 0o4000) else "-")
    out.append("r" if (perms & 0o040) else "-")
    out.append("w" if (perms & 0o020) else "-")
    if perms & 0o010:
        out.append("s" if (perms & 0o2000) else "x")
    else:
        out.append("S" if (perms & 0o2000) else "-")
    out.append("r" if (perms & 0o004) else "-")
    out.append("w" if (perms & 0o002) else "-")
    if perms & 0o001:
        out.append("t" if (perms & 0o1000) else "x")
    else:
        out.append("T" if (perms & 0o1000) else "-")
    return "".join(out)


def owner_string(st):
    try:
        user = pwd.getpwuid(st.st_uid).pw_name
    except Exception:
        user = str(st.st_uid)
    try:
        group = grp.getgrgid(st.st_gid).gr_name
    except Exception:
        group = str(st.st_gid)
    return "%s:%s" % (user, group)


def is_binary_file(path):
    try:
        with open(path, "rb") as f:
            sample = f.read(8192)
        return b"\x00" in sample
    except Exception:
        return False


def match_parent_owner(target_path, parent_dir, is_dir=False):
    try:
        pst = os.stat(parent_dir)
        os.chown(target_path, pst.st_uid, pst.st_gid)
        os.chmod(target_path, 0o775 if is_dir else 0o664 if pst.st_uid != 0 else 0o644)
    except Exception:
        pass


def handle_action(req):
    op = req.get("op", "")

    if op == "ping":
        return {"status": "success", "uid": os.geteuid()}

    if op == "list_dir":
        path = req.get("path", "/") or "/"
        real = os.path.realpath(path)
        if not os.path.isdir(real) or is_blocked(real):
            return {"status": "error", "code": "err_invalid_path"}

        try:
            names = os.listdir(real)
        except Exception:
            return {"status": "error", "code": "err_no_read_dir", "path": real}

        folders = []
        files = []
        for name in names:
            full = "/" + name if real == "/" else real.rstrip("/") + "/" + name
            if is_blocked(full):
                continue
            try:
                st = os.lstat(full)
                is_dir = stat.S_ISDIR(st.st_mode)
                if stat.S_ISLNK(st.st_mode):
                    try:
                        st_target = os.stat(full)
                        is_dir = stat.S_ISDIR(st_target.st_mode)
                        st = st_target
                    except Exception:
                        pass
                mtime = time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(st.st_mtime))
                perms = symbolic_perms(st.st_mode)
                owner = owner_string(st)
                size_bytes = st.st_size
            except Exception:
                is_dir = False
                mtime = ""
                perms = "---------"
                owner = "unknown"
                size_bytes = 0

            entry = {
                "nombre": name,
                "ruta": full,
                "es_directorio": is_dir,
                "tamano": "-" if is_dir else format_size(size_bytes),
                "tamano_bytes": 0 if is_dir else size_bytes,
                "fecha": mtime,
                "permisos": perms,
                "propietario": owner,
                "es_asterisk": owner.startswith("asterisk:"),
                "legible": True,
                "escribible": True,
            }
            if is_dir:
                folders.append(entry)
            else:
                files.append(entry)

        folders.sort(key=lambda x: x["nombre"].lower())
        files.sort(key=lambda x: x["nombre"].lower())

        try:
            cur_owner = owner_string(os.stat(real))
        except Exception:
            cur_owner = "root:root"

        return {
            "status": "success",
            "ruta_actual": real,
            "propietario_actual": cur_owner,
            "es_escribible_actual": True,
            "elementos": folders + files,
        }

    if op == "read_file":
        path = req.get("path", "")
        real = os.path.realpath(path)
        if not os.path.isfile(real) or is_blocked(real):
            return {"status": "error", "code": "err_file_inaccessible"}
        size = os.path.getsize(real)
        if size > 2097152:
            return {"status": "error", "code": "err_file_too_large", "size": format_size(size)}
        if is_binary_file(real):
            return {"status": "error", "code": "err_binary_file"}
        with open(real, "rb") as f:
            raw = f.read()
        owner = owner_string(os.stat(real))
        return {
            "status": "success",
            "ruta": real,
            "nombre": os.path.basename(real),
            "content_b64": base64.b64encode(raw).decode("ascii"),
            "propietario": owner,
        }

    if op == "write_file":
        path = req.get("path", "")
        real = os.path.realpath(path)
        if not os.path.isfile(real) or is_blocked(real):
            return {"status": "error", "code": "err_save_unauthorized"}
        prev_b64 = ""
        try:
            if os.path.getsize(real) <= 2097152:
                with open(real, "rb") as f:
                    prev_b64 = base64.b64encode(f.read()).decode("ascii")
        except Exception:
            pass
        new_bytes = base64.b64decode(req.get("content_b64", ""))
        with open(real, "wb") as f:
            f.write(new_bytes)
        return {"status": "success", "ruta": real, "prev_b64": prev_b64}

    if op == "create_file":
        base_dir = os.path.realpath(req.get("base_dir", ""))
        filename = req.get("filename", "")
        if not os.path.isdir(base_dir) or is_blocked(base_dir):
            return {"status": "error", "code": "err_invalid_base_dir"}
        target = "/" + filename if base_dir == "/" else base_dir.rstrip("/") + "/" + filename
        if os.path.exists(target):
            return {"status": "error", "code": "err_file_exists"}
        new_bytes = base64.b64decode(req.get("content_b64", ""))
        with open(target, "wb") as f:
            f.write(new_bytes)
        match_parent_owner(target, base_dir, is_dir=False)
        return {"status": "success", "ruta": target}

    if op == "create_dir":
        base_dir = os.path.realpath(req.get("base_dir", ""))
        rel = req.get("rel_path", "").strip("/")
        if not os.path.isdir(base_dir) or is_blocked(base_dir) or not rel:
            return {"status": "error", "code": "err_base_dir_invalid"}
        cur = base_dir
        for seg in rel.split("/"):
            if not seg or seg in (".", ".."):
                return {"status": "error", "code": "err_invalid_foldername"}
            cur = "/" + seg if cur == "/" else cur.rstrip("/") + "/" + seg
            if not os.path.isdir(cur):
                os.mkdir(cur, 0o755)
                match_parent_owner(cur, base_dir, is_dir=True)
        return {"status": "success", "ruta": cur}

    if op == "rename":
        src = os.path.realpath(req.get("src", ""))
        dst = req.get("dst", "")
        if not os.path.exists(src) or is_blocked(src):
            return {"status": "error", "code": "err_item_not_found"}
        if os.path.exists(dst):
            return {"status": "error", "code": "err_target_exists"}
        os.rename(src, dst)
        return {"status": "success", "nueva_ruta": dst}

    if op == "backup":
        src = os.path.realpath(req.get("src", ""))
        dst = req.get("dst", "")
        if not os.path.isfile(src) or is_blocked(src):
            return {"status": "error", "code": "err_backup_invalid"}
        shutil.copy2(src, dst)
        try:
            st = os.stat(src)
            os.chown(dst, st.st_uid, st.st_gid)
        except Exception:
            pass
        return {"status": "success", "backup_ruta": dst}

    if op == "move_upload":
        tmp_src = req.get("tmp_src", "")
        dest_dir = os.path.realpath(req.get("dest_dir", ""))
        rel_parts = req.get("rel_parts", [])
        filename = req.get("filename", "")
        if not os.path.isfile(tmp_src) or not os.path.isdir(dest_dir) or is_blocked(dest_dir):
            return {"status": "error", "code": "err_upload_dest_invalid"}

        cur = dest_dir
        for seg in rel_parts:
            if not seg or seg in (".", ".."):
                return {"status": "error", "code": "err_invalid_relpath"}
            cur = "/" + seg if cur == "/" else cur.rstrip("/") + "/" + seg
            if not os.path.isdir(cur):
                os.mkdir(cur, 0o755)
                match_parent_owner(cur, dest_dir, is_dir=True)

        target = "/" + filename if cur == "/" else cur.rstrip("/") + "/" + filename
        existed = os.path.exists(target)
        prev_b64 = None
        if existed and os.path.isfile(target) and os.path.getsize(target) <= 524288 and not is_binary_file(target):
            try:
                with open(target, "rb") as f:
                    prev_b64 = base64.b64encode(f.read()).decode("ascii")
            except Exception:
                pass

        shutil.copyfile(tmp_src, target)
        try:
            os.unlink(tmp_src)
        except Exception:
            pass
        match_parent_owner(target, dest_dir, is_dir=False)

        new_b64 = None
        if os.path.getsize(target) <= 524288 and not is_binary_file(target):
            try:
                with open(target, "rb") as f:
                    new_b64 = base64.b64encode(f.read()).decode("ascii")
            except Exception:
                pass

        return {
            "status": "success",
            "ruta": target,
            "existed": existed,
            "prev_b64": prev_b64,
            "new_b64": new_b64,
        }

    if op == "delete_file":
        path = os.path.realpath(req.get("path", ""))
        if not os.path.isfile(path) or is_blocked(path):
            return {"status": "error", "code": "err_delete_file_invalid"}
        prev_b64 = None
        if os.path.getsize(path) <= 524288 and not is_binary_file(path):
            try:
                with open(path, "rb") as f:
                    prev_b64 = base64.b64encode(f.read()).decode("ascii")
            except Exception:
                pass
        os.unlink(path)
        return {"status": "success", "ruta": path, "prev_b64": prev_b64}

    if op == "delete_dir":
        path = os.path.realpath(req.get("path", ""))
        if not os.path.isdir(path) or is_blocked(path):
            return {"status": "error", "code": "err_delete_folder_invalid"}
        shutil.rmtree(path)
        return {"status": "success", "ruta": path}

    return {"status": "error", "code": "err_unknown_action"}


def main():
    if len(sys.argv) < 3:
        sys.exit(2)
    req_path = sys.argv[1]
    res_path = sys.argv[2]

    try:
        with open(req_path, "rb") as f:
            req = json.loads(f.read().decode("utf-8"))
        result = handle_action(req)
    except Exception as e:
        result = {"status": "error", "message": str(e)}

    out = json.dumps(result, ensure_ascii=False)
    if not isinstance(out, bytes):
        out = out.encode("utf-8")
    with open(res_path, "wb") as f:
        f.write(out)
    try:
        os.chmod(res_path, 0o644)
    except Exception:
        pass


if __name__ == "__main__":
    main()
