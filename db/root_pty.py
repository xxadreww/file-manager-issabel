#!/usr/bin/env python3
"""
PTY bridge to authenticate as Linux root via su without exposing the
password in process arguments or on disk.
Reads a single JSON line from stdin: {"password": "...", "req": "...", "res": "..."}
"""
import json
import os
import pty
import select
import sys
import time

try:
    from shlex import quote as sh_quote
except ImportError:
    from pipes import quote as sh_quote


def find_su():
    for path in ("/bin/su", "/usr/bin/su"):
        if os.path.exists(path) and os.access(path, os.X_OK):
            return path
    return "/bin/su"


def main():
    raw = sys.stdin.readline()
    if not raw:
        sys.stderr.write("No input provided to PTY bridge\n")
        sys.exit(2)

    try:
        cfg = json.loads(raw)
    except Exception as e:
        sys.stderr.write("Invalid JSON input: %s\n" % e)
        sys.exit(2)

    password = cfg.get("password", "")
    req_path = cfg.get("req", "")
    res_path = cfg.get("res", "")

    if not password or not req_path or not res_path:
        sys.stderr.write("Missing required fields\n")
        sys.exit(2)

    worker_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), "root_worker.py")
    py_exec = sys.executable or "/usr/bin/python3"
    su_bin = find_su()
    cmd = "%s %s %s %s" % (
        sh_quote(py_exec),
        sh_quote(worker_path),
        sh_quote(req_path),
        sh_quote(res_path),
    )

    pid, master_fd = pty.fork()
    if pid == 0:
        env = os.environ.copy()
        env["LC_ALL"] = "C"
        env["LANG"] = "C"
        env["TERM"] = "dumb"
        try:
            os.execvpe(su_bin, [su_bin, "-s", "/bin/sh", "root", "-c", cmd], env)
        except Exception as e:
            sys.stderr.write("exec su failed: %s\n" % e)
            os._exit(127)

    sent_password = False
    buf = b""
    deadline = time.time() + 20.0
    exit_code = None

    try:
        while time.time() < deadline:
            rlist, _, _ = select.select([master_fd], [], [], 0.2)
            if rlist:
                try:
                    chunk = os.read(master_fd, 4096)
                except OSError:
                    break
                if not chunk:
                    break
                buf += chunk
                lower_buf = buf.lower()
                if (not sent_password) and (b"password:" in lower_buf):
                    time.sleep(0.08)
                    os.write(master_fd, (password + "\n").encode("utf-8"))
                    sent_password = True
            else:
                wpid, status = os.waitpid(pid, os.WNOHANG)
                if wpid == pid:
                    exit_code = os.waitstatus_to_exitcode(status) if hasattr(os, "waitstatus_to_exitcode") else (status >> 8)
                    break
    finally:
        try:
            os.close(master_fd)
        except OSError:
            pass

    if exit_code is None:
        try:
            _, status = os.waitpid(pid, 0)
            exit_code = os.waitstatus_to_exitcode(status) if hasattr(os, "waitstatus_to_exitcode") else (status >> 8)
        except Exception:
            exit_code = 1

    if exit_code != 0:
        text = buf.decode("utf-8", "replace")
        if password:
            text = text.replace(password, "***")
        text = text.replace("\r", "").strip()
        if text:
            try:
                sys.stderr.write(text + "\n")
            except UnicodeEncodeError:
                sys.stderr.write(text.encode("utf-8", "replace") + b"\n")

    sys.exit(exit_code)


if __name__ == "__main__":
    main()
