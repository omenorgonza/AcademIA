#!/usr/bin/env python3
"""SPEC-042: encrypt-then-MAC for demo backups (AES-256-CBC via openssl, HMAC-SHA256).

Usage: demo-backup-crypto.py seal|open KEY_FILE INPUT OUTPUT  (INPUT may be - for stdin).
The key is read from KEY_FILE and never appears in argv; openssl gets it with -pass file:.
"""
import hashlib
import hmac
import os
import re
import subprocess
import sys

MAGIC = b"ACADEMIA-BACKUP1"
TAG = 32
CHUNK = 1 << 16
ENC = ["openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-iter", "200000", "-md", "sha256", "-salt"]


def die(message, code):
    print(f"DEMO BACKUP: {message}.", file=sys.stderr)
    sys.exit(code)


def mac_key(key_file):
    """Reads the 32-byte hex key and derives a separate HMAC key from it."""
    try:
        with open(key_file, "rb") as handle:
            raw = handle.read()
    except OSError:
        die("backup key not found or unreadable; an encrypted backup cannot be restored without it", 2)
    # openssl -pass file: uses only the first line, so the whole key must be exactly that line.
    if not re.fullmatch(rb"[0-9a-fA-F]{64}\n?", raw):
        die("backup key must be 64 hexadecimal characters on a single line", 2)
    return hmac.new(bytes.fromhex(raw.decode()), b"academia-demo-backup-mac-v1", hashlib.sha256).digest()


def seal(key_file, source, target):
    mac = hmac.new(mac_key(key_file), digestmod=hashlib.sha256)
    partial = target + ".partial"
    stdin = sys.stdin.buffer if source == "-" else open(source, "rb")
    with stdin, open(partial, "wb") as out:
        proc = subprocess.Popen([*ENC, "-pass", f"file:{key_file}"], stdin=stdin, stdout=subprocess.PIPE)
        out.write(MAGIC)
        mac.update(MAGIC)
        while chunk := proc.stdout.read(CHUNK):
            out.write(chunk)
            mac.update(chunk)
        out.write(mac.digest())
    if proc.wait() != 0:
        os.unlink(partial)
        die("encryption failed", 4)
    os.replace(partial, target)


def open_backup(key_file, source, target):
    key = mac_key(key_file)
    size = os.path.getsize(source)
    with open(source, "rb") as handle:
        if size < len(MAGIC) + TAG or handle.read(len(MAGIC)) != MAGIC:
            die("not an encrypted AcademIA demo backup", 3)
        mac = hmac.new(key, MAGIC, hashlib.sha256)
        left = size - len(MAGIC) - TAG
        while left:
            chunk = handle.read(min(CHUNK, left))
            mac.update(chunk)
            left -= len(chunk)
        if not hmac.compare_digest(mac.digest(), handle.read(TAG)):
            die("backup cannot be authenticated with this key (wrong key or tampered copy)", 3)
        # Verified first; only then is the ciphertext decrypted.
        handle.seek(len(MAGIC))
        proc = subprocess.Popen([*ENC, "-d", "-pass", f"file:{key_file}", "-out", target],
                                stdin=subprocess.PIPE)
        left = size - len(MAGIC) - TAG
        try:
            while left:
                chunk = handle.read(min(CHUNK, left))
                proc.stdin.write(chunk)
                left -= len(chunk)
            proc.stdin.close()
        except BrokenPipeError:
            pass
    if proc.wait() != 0:
        die("backup could not be decrypted", 4)


if __name__ == "__main__":
    if len(sys.argv) != 5 or sys.argv[1] not in ("seal", "open"):
        die("usage: demo-backup-crypto.py seal|open KEY_FILE INPUT OUTPUT", 64)
    (seal if sys.argv[1] == "seal" else open_backup)(*sys.argv[2:])
