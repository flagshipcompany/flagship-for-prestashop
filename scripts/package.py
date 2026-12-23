"""Build the uploadable PrestaShop module from tracked source files."""
from pathlib import Path
from subprocess import check_output
from zipfile import ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "flagshipshipping.zip"


def module_files():
    paths = check_output(
        ["git", "ls-files", "-z", "--", ":(glob)*.php", "controllers", "README.md", "logo.png", "views"],
        cwd=ROOT,
    )
    return filter(is_module_file, map(Path, sorted(paths.decode().split("\0"))))


def is_module_file(path):
    if any(part.startswith((".", "__MACOSX")) for part in path.parts):
        return False
    return path.suffix.lower() in {".php", ".tpl", ".md", ".jpg", ".png"}


def add_file(archive, path):
    source = ROOT / path
    if source.is_symlink():
        raise ValueError(f"Cannot package a symlink: {path}")

    # Fixed timestamps and uncompressed entries give identical bytes across builders.
    entry = ZipInfo("flagshipshipping/" + path.as_posix())
    entry.create_system = 3
    entry.external_attr = 0o100644 << 16
    archive.writestr(entry, source.read_bytes())


def write_files(archive):
    for path in module_files():
        add_file(archive, path)


def build():
    temporary = OUTPUT.with_suffix(".zip.tmp")
    with ZipFile(temporary, "w") as archive:
        write_files(archive)
    temporary.replace(OUTPUT)


if __name__ == "__main__":
    build()
