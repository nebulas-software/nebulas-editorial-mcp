"""Build the installable plugin without copying repository or deployment data."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED


def build():
    root = Path(__file__).parent
    target = root / "dist/nebulas-editorial-mcp-0.5.2.zip"
    target.parent.mkdir(exist_ok=True)
    with ZipFile(target, "w") as archive:
        for name in ("nebulas-editorial-mcp.php", "workflow.php", "editorial.php", "oauth.php", "connect.php", "setup.php", "review.php", "mcp.php", "README.md", "LICENSE", "readme.txt",
                     "languages/nebulas-editorial-mcp-it_IT.po", "languages/nebulas-editorial-mcp-it_IT.mo",
                     "languages/nebulas-editorial-mcp.pot"):
            path = root / "plugin/nebulas-editorial-mcp" / name
            info = ZipInfo("nebulas-editorial-mcp/" + name)
            info.external_attr = 0o100644 << 16
            archive.writestr(info, path.read_bytes(), compress_type=ZIP_DEFLATED)
    with ZipFile(target) as archive:
        if archive.testzip() is not None:
            raise ValueError("Invalid archive")
    return target


if __name__ == "__main__":
    print(build())
