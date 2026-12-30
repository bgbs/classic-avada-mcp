"""CI-only generation outside the disposable WP web root.

Rotation deliberately rewrites the same locked inode; a partial/invalid
generation fails closed. The restore operator must quiesce writes, rotate
before restoring/resuming, and never restore this file with the database.
"""
import fcntl
import os
import secrets
import sys

mode, path = sys.argv[1:]
if mode == "init":
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(fd, "wb") as file:
        file.write((secrets.token_hex(32) + "\n").encode())
        file.flush()
        os.fsync(file.fileno())
elif mode == "rotate":
    with open(path, "r+b") as file:
        fcntl.flock(file, fcntl.LOCK_EX)
        assert os.fstat(file.fileno()).st_mode & 0o777 == 0o600
        file.seek(0)
        file.write((secrets.token_hex(32) + "\n").encode())
        file.truncate()
        file.flush()
        os.fsync(file.fileno())
else:
    raise ValueError("Unsupported generation command")
