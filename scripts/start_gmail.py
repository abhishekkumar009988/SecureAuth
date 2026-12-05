"""Start the app with Gmail delivery in a Codespace or on a local Docker host."""
import getpass
import os
from pathlib import Path
import smtplib
import ssl
import subprocess
import sys
import time
from urllib.error import URLError
from urllib.request import urlopen


def main():
    root = Path(__file__).resolve().parents[1]
    env = os.environ.copy()
    codespace = env.get("CODESPACE_NAME")
    address = env.get("GMAIL_ADDRESS", "").strip()
    password = env.get("GMAIL_APP_PASSWORD", "")
    if not codespace and sys.stdin.isatty():
        address = address or input("Sender Gmail address: ").strip()
        password = password or getpass.getpass("Google App Password: ")
    password = "".join(password.split())
    if not address or not password:
        sys.exit("Set GMAIL_ADDRESS and GMAIL_APP_PASSWORD in Codespaces secrets and restart, or run this command in a local terminal.")
    try:
        with smtplib.SMTP_SSL("smtp.gmail.com", 465, timeout=15,
                              context=ssl.create_default_context()) as smtp:
            smtp.login(address, password)
    except smtplib.SMTPAuthenticationError:
        sys.exit("Gmail rejected the sender address or App Password. Update the sender settings and try again.")
    except (OSError, smtplib.SMTPException):
        sys.exit("Could not reach Gmail over a secure SMTP connection. Check network access and try again.")

    port = 8080
    origin = f"http://localhost:{port}"
    if codespace:
        domain = env.get("GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN") or "app.github.dev"
        origin = f"https://{codespace}-{port}.{domain}"
    env.update(GMAIL_ADDRESS=address, GMAIL_APP_PASSWORD=password,
               APP_PORT=str(port), FRONTEND_URL=origin,
               AUTH_COOKIE_SECURE="true" if codespace else "false")
    subprocess.run([sys.executable, "scripts/setup.py"], cwd=root, check=True)
    subprocess.run(["docker", "compose", "-f", "docker-compose.yml", "-f",
                    "docker-compose.gmail.yml", "up", "--build", "-d"],
                   cwd=root, env=env, check=True)
    for _ in range(45):
        try:
            with urlopen(f"http://127.0.0.1:{port}/health/ready", timeout=2) as response:
                if response.status == 200:
                    print(f"SecureAuth is ready. Open {origin}", flush=True)
                    return
        except (OSError, URLError):
            pass
        time.sleep(2)
    sys.exit("The app did not become ready. Check the Docker Compose service logs.")


if __name__ == "__main__":
    main()
