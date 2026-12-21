"""Offline SQLite snapshots. Stop writers and queues first. Always restore to a new folder."""
import argparse
import hashlib
import json
import shutil
import sqlite3
from contextlib import closing
from pathlib import Path


def digest(path):
    checksum = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            checksum.update(chunk)
    return checksum.hexdigest()


def inventory(root):
    return {p.relative_to(root).as_posix(): digest(p)
            for p in root.rglob("*") if p.is_file() and p != root / "manifest.json"}


def check(root):
    expected = json.loads((root / "manifest.json").read_text())
    if inventory(root) != expected:
        raise ValueError("Berkas hilang atau berubah")
    with closing(sqlite3.connect((root / "database.sqlite").as_uri() + "?mode=ro", uri=True)) as db:
        if db.execute("PRAGMA integrity_check").fetchall() != [("ok",)] or db.execute("PRAGMA foreign_key_check").fetchone():
            raise ValueError("Integritas SQLite gagal")
        for path, in db.execute("""SELECT file_path FROM order_intakes
                                  UNION SELECT payment_proof_path FROM monthly_invoices
                                  UNION SELECT path FROM operational_evidence"""):
            if path and "private/" + path not in expected:
                raise ValueError("Dokumen privat tidak lengkap")


def backup(database, private, destination):
    if not private.is_dir() or destination.is_relative_to(private):
        raise ValueError("Periksa lokasi dokumen dan tujuan backup")
    destination.mkdir(parents=True, exist_ok=False)
    with closing(sqlite3.connect(database.as_uri() + "?mode=ro", uri=True)) as source:
        with closing(sqlite3.connect(destination / "database.sqlite")) as target:
            source.backup(target)
    shutil.copytree(private, destination / "private")
    (destination / "manifest.json").write_text(json.dumps(inventory(destination), sort_keys=True))
    check(destination)


def restore(snapshot, destination):
    if destination.is_relative_to(snapshot):
        raise ValueError("Gunakan direktori baru di luar backup")
    check(snapshot)
    shutil.copytree(snapshot, destination)
    check(destination)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="action", required=True)
    save = commands.add_parser("backup")
    save.add_argument("database", type=Path)
    save.add_argument("private", type=Path)
    load = commands.add_parser("restore")
    load.add_argument("snapshot", type=Path)
    for command in (save, load):
        command.add_argument("destination", type=Path)
    args = parser.parse_args()
    if args.action == "backup":
        backup(args.database.resolve(), args.private.resolve(), args.destination.resolve())
    else:
        restore(args.snapshot.resolve(), args.destination.resolve())
    print("Verifikasi selesai", args.destination)
