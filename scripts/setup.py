"""Prepare local Compose configuration. Existing keys survive repeated runs."""
from pathlib import Path
import base64
import os
import secrets
from shutil import copyfile

root = Path(__file__).resolve().parents[1]
for path, values in (
    (root / ".env", {name: secrets.token_hex(32) for name in ("MYSQL_PASSWORD", "MYSQL_ROOT_PASSWORD", "REDIS_PASSWORD")}),
    (root / "backend/.env", {"APP_KEY": "base64:" + base64.b64encode(secrets.token_bytes(32)).decode(), "JWT_SECRET": base64.b64encode(secrets.token_bytes(48)).decode()}),
):
    if not path.exists():
        path.touch(mode=0o600)
        copyfile(path.with_name(".env.example"), path)
    lines = path.read_text().splitlines()
    for name, value in values.items():
        positions = [i for i, line in enumerate(lines) if line.startswith(name + "=")]
        if not positions:
            lines.append(name + "=" + value)
        elif lines[positions[0]] == name + "=":
            lines[positions[0]] += value
    path.write_text("\n".join(lines) + "\n")
    os.chmod(path, 0o600)
print("Local configuration is ready.")
