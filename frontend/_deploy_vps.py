import io
import os
import tarfile
from pathlib import Path

import paramiko

host = "213.156.134.72"
pwd = "Z4Y7e3J94"
local = Path(r"C:\Users\MICHAEL STORE\Desktop\Project Perso\rdc-news-intelligence\frontend")
remote_root = "/home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/rdc-news-intelligence"
remote_fe = f"{remote_root}/frontend"

exclude_dirs = {".next", "node_modules", ".git", ".turbo"}
exclude_files = {".env.local", ".env"}

buf = io.BytesIO()
with tarfile.open(fileobj=buf, mode="w:gz") as tar:
    for root, dirs, files in os.walk(local):
        dirs[:] = [d for d in dirs if d not in exclude_dirs]
        for name in files:
            if name in exclude_files:
                continue
            path = Path(root) / name
            arc = path.relative_to(local).as_posix()
            tar.add(path, arcname="frontend/" + arc)
buf.seek(0)
print(f"TAR_BYTES={buf.getbuffer().nbytes}")

c = paramiko.SSHClient()
c.set_missing_host_key_policy(paramiko.AutoAddPolicy())
c.connect(
    host,
    username="root",
    password=pwd,
    timeout=25,
    allow_agent=False,
    look_for_keys=False,
)


def run(cmd: str, timeout: int = 600) -> int:
    print(">>>", cmd[:220])
    _stdin, stdout, stderr = c.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode("utf-8", "replace")
    err = stderr.read().decode("utf-8", "replace")
    code = stdout.channel.recv_exit_status()
    if out.strip():
        print(out[-4000:])
    if err.strip():
        print("STDERR:", err[-2000:])
    print("EXIT", code)
    return code


sftp = c.open_sftp()
remote_tar = "/tmp/rdc-frontend-deploy.tgz"
with sftp.file(remote_tar, "wb") as rf:
    rf.write(buf.read())
sftp.close()
print("UPLOADED")

run(f"chown rooney:rooney {remote_tar}")
run(f"sudo -u rooney bash -lc 'cd {remote_root} && tar -xzf {remote_tar} && rm -f {remote_tar}'")
run(f"chown -R rooney:rooney {remote_fe}")
code = run(
    f"sudo -u rooney bash -lc 'set -e; cd {remote_fe}; rm -rf .next; npm install --prefer-offline --no-audit --no-fund; npm run build'",
    timeout=900,
)
if code != 0:
    raise SystemExit("BUILD_FAILED")
run("sudo -u rooney bash -lc 'pm2 restart rdc-frontend; pm2 list'")
run('curl -sS -m 15 -o /dev/null -w "local3001:%{http_code}\\n" http://127.0.0.1:3001/ || true')
run('curl -sS -m 15 -o /dev/null -w "domain:%{http_code}\\n" https://rooney-rdc.rooneykalumba.tech/ || true')
c.close()
print("DEPLOY_DONE")
