"""Build a clean InfinityFree deployment bundle from the current tree."""
from datetime import date
from pathlib import Path
import argparse
import hashlib
import json
import re
import shutil
import zipfile

ROOT = Path(__file__).resolve().parents[1]
BUILD = "2026-11-25-auth-email"

def selected_database_sql(source):
    return re.sub(
        r"^CREATE DATABASE[^\n]*\n|^USE bella_vista_spa;[ \t]*$",
        "", source.read_text(encoding="utf-8"), flags=re.MULTILINE,
    )

def build(release):
    release.mkdir(parents=True, exist_ok=False)
    htdocs = release / "htdocs"
    htdocs.mkdir()
    for folder in ("app", "public"):
        shutil.copytree(ROOT / folder, htdocs / folder)
    (htdocs / "config").mkdir()
    for name in ("config.php", "payments.php"):
        shutil.copy2(ROOT / "config" / name, htdocs / "config" / name)
    for name in ("index.php", ".htaccess"):
        shutil.copy2(ROOT / name, htdocs / name)
    for folder in ("app", "config"):
        (htdocs / folder / ".htaccess").write_text("Require all denied\n", encoding="utf-8")

    files = {
        path.relative_to(htdocs).as_posix(): hashlib.sha256(path.read_bytes()).hexdigest()
        for path in sorted(htdocs.rglob("*")) if path.is_file()
    }
    (htdocs / "config" / "deployment-manifest.json").write_text(
        json.dumps({"build": BUILD, "files": files}, indent=2) + "\n", encoding="utf-8",
    )
    (htdocs / "config" / "local.example.php").write_text("""<?php
declare(strict_types=1);
return [
    'hosting_profile' => 'infinityfree',
    'db_host' => 'REPLACE_WITH_MYSQL_HOSTNAME',
    'db_port' => '3306',
    'db_name' => 'REPLACE_WITH_FULL_DATABASE_NAME',
    'db_user' => 'REPLACE_WITH_DATABASE_USERNAME',
    'db_password' => 'REPLACE_WITH_HOSTING_ACCOUNT_PASSWORD',
    'db_connect_timeout' => 5,
    'development_mode' => false,
    'installation_key' => '',
    'auth_timing_log' => false,
    'recovery_mail_enabled' => false,
    'recovery_public_url' => '',
    'recovery_mail_from' => '',
    'recovery_resend_key' => '',
];
""", encoding="utf-8")
    database = release / "database"
    upgrades = database / "upgrades"
    upgrades.mkdir(parents=True)
    (database / "import-fresh.sql").write_text(
        "-- EMPTY DATABASE ONLY. Select the target database in phpMyAdmin.\n"
        + selected_database_sql(ROOT / "database" / "schema.sql"), encoding="utf-8",
    )
    for source in sorted((ROOT / "database" / "migrations").glob("*.sql")):
        (upgrades / source.name).write_text(selected_database_sql(source), encoding="utf-8")
    (database / "promote-first-admin.sql").write_text("""-- Fresh install only. Register the chosen account and sign out first.
UPDATE users AS customer
LEFT JOIN (SELECT id FROM users WHERE role='admin' LIMIT 1) AS existing_admin ON 1=1
SET customer.role='admin', customer.session_version=customer.session_version+1
WHERE existing_admin.id IS NULL AND customer.role='customer'
  AND customer.email='REPLACE_WITH_YOUR_REGISTERED_EMAIL' AND customer.account_status='active';
""", encoding="utf-8")
    (release / "UPLOAD-CHECKLIST.txt").write_text(
        "\n".join(files) + "\nconfig/deployment-manifest.json\nconfig/local.php (your private copy)\n", encoding="utf-8",
    )
    for source, target in (
        ("INFINITYFREE-DEPLOY.md", "README-DEPLOY.md"),
        ("AUTH-VALIDATION.md", "VERIFICATION.md"),
    ):
        shutil.copy2(ROOT / "docs" / source, release / target)

    archive = release.with_suffix(".zip")
    with zipfile.ZipFile(archive, "x", zipfile.ZIP_DEFLATED) as output:
        for path in sorted(release.rglob("*")):
            if path.is_file():
                output.write(path, path.relative_to(release).as_posix())
    with zipfile.ZipFile(archive) as output:
        if output.testzip() is not None:
            raise RuntimeError("ZIP integrity check failed.")
    print(json.dumps({"archive": str(archive), "manifest_files": len(files), "bytes": archive.stat().st_size}))

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=ROOT / "var" / "bella-vista-infinityfree-auth")
    build(parser.parse_args().output.resolve())
