"""Build the installable plugin ZIP from distributable files only."""
from hashlib import sha256
from pathlib import Path
import re
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "riffside-3d-product-image-viewer"
FILES = [
    "riffside-3d-product-image-viewer.php", "manager.php", "microscope.php", "storefront.php",
    "assets/editor.css", "assets/editor.js", "assets/gallery.css", "assets/gallery.js",
    "assets/microscope.js", "assets/model-viewer.min.js", "assets/model-viewer-LICENSE.txt",
    "THIRD-PARTY-NOTICES.txt",
]


def main():
    header = (PLUGIN / "riffside-3d-product-image-viewer.php").read_text(encoding="utf-8")
    version = re.search(r"^ \* Version: ([\d.]+)$", header, re.MULTILINE).group(1)
    if f"const VERSION = '{version}';" not in header:
        raise ValueError("Plugin header and runtime version differ")

    dest = ROOT / "dist" / f"riffside-3d-product-image-viewer-{version}.zip"
    dest.parent.mkdir(exist_ok=True)
    files = {name: PLUGIN / name for name in FILES}
    for name in ["LICENSE", "README.md", "docs/fa.md", "docs/en.md", "CHANGELOG.md"]:
        files[name] = ROOT / name
    with ZipFile(dest, "w") as archive:
        for name, source in sorted(files.items()):
            entry = ZipInfo(f"{PLUGIN.name}/{name}", date_time=(2020, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, source.read_bytes(), compress_type=ZIP_DEFLATED)
    with ZipFile(dest) as archive:
        if archive.testzip() is not None:
            raise ValueError("ZIP integrity check failed")
    print(dest)
    print(sha256(dest.read_bytes()).hexdigest())


if __name__ == "__main__":
    main()
