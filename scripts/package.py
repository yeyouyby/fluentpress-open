"""Build two reproducible WordPress installation packages from the public sources."""
from hashlib import sha256
from pathlib import Path
import re
import zipfile

ROOT = Path(__file__).resolve().parent.parent
DEST = ROOT / "dist"
PACKAGES = {
    "themes/fluentpress-open": "style.css",
    "plugins/fluentpress-writer": "fluentpress-writer.php",
}
TYPES = {".php", ".css", ".svg", ".js", ".ttf", ".woff", ".woff2", ".txt"}


def content(base):
    for path in sorted(base.rglob("*")):
        if path.is_symlink() or path.name.startswith("."):
            raise ValueError(f"Unexpected directory entry {path.name}")
        if path.is_dir():
            continue
        if (path.suffix not in TYPES and path.name != "LICENSE") or path.name == "wp-config.php":
            raise ValueError(f"Unexpected file {path.name}")
        yield path.relative_to(base).as_posix(), path.read_bytes()
    for name in ["LICENSE", "THIRD_PARTY.md", "LICENSES/GPL-3.0.txt", "docs/INSTALL.md"]:
        yield name, (ROOT / name).read_bytes()


def package(folder, header):
    root = ROOT / folder
    version = re.search(r"Version:\s+(\d+\.\d+\.\d+)", (root / header).read_text(encoding="utf-8"))[1]
    path = DEST / f"{root.name}-{version}.zip"
    files = {root.name + "/" + name: data for name, data in content(root)}
    with zipfile.ZipFile(path, "w") as archive:
        for name, data in sorted(files.items()):
            info = zipfile.ZipInfo(name, (2020, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(path) as archive:
        if archive.testzip() or any(archive.read(name) != data for name, data in files.items()):
            raise ValueError(f"ZIP verification failed for {path.name}")
    print(path.name, len(files), "files")
    return f"{sha256(path.read_bytes()).hexdigest()}  {path.name}\n"


if __name__ == "__main__":
    DEST.mkdir(exist_ok=True)
    checks = "".join(package(directory, entry) for directory, entry in PACKAGES.items())
    (DEST / "SHA256SUMS.txt").write_text(checks, encoding="utf-8")
