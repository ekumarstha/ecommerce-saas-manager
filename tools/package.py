#!/usr/bin/env python3
"""Reproducible release zips for Shopeyai Manager / child themes.

Usage:
    python3 tools/package.py
        -> ecommerce-saas-manager-<version>.zip in the cwd
           (version from the plugin header; whole repo tree
           minus .git, vendor, node_modules, nested zips)

    python3 tools/package.py --theme /path/to/shopeyai-book-org
        -> shopeyai-book-org-<version>.zip in the cwd
           (version from style.css; single top folder)

Auto pull (docs/auto-pull.md) is the normal deploy path;
these zips are the one-time bootstrap / manual fallback.
"""
import argparse
import os
import re
import sys
import zipfile

SKIP_DIRS = {".git", "vendor", "node_modules", "__pycache__", ".idea", ".vscode"}


def header_version(path, field="Version"):
    with open(path, encoding="utf-8", errors="ignore") as fh:
        head = fh.read(8192)
    match = re.search(rf"^[ \t/*#@]*{re.escape(field)}:[ \t]*(.+?)[ \t]*$", head, re.M)
    if not match:
        sys.exit(f"No {field} header in {path}")
    return match.group(1).strip()


def zip_tree(source_dir, top_folder, out_path):
    count = 0
    with zipfile.ZipFile(out_path, "w", zipfile.ZIP_DEFLATED) as zf:
        zf.writestr(top_folder + "/", "")
        for root, dirs, files in os.walk(source_dir):
            dirs[:] = sorted(d for d in dirs if d not in SKIP_DIRS)
            for name in sorted(files):
                if name.endswith(".zip") or name in (".DS_Store",):
                    continue
                full = os.path.join(root, name)
                rel = os.path.relpath(full, source_dir)
                zf.write(full, os.path.join(top_folder, rel))
                count += 1
    print(f"{out_path}: {count} files")
    return out_path


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--theme", help="path to a child theme folder")
    parser.add_argument("--out", default=".", help="output directory (default cwd)")
    args = parser.parse_args()
    os.makedirs(args.out, exist_ok=True)

    if args.theme:
        theme_dir = os.path.abspath(args.theme)
        slug = os.path.basename(theme_dir)
        version = header_version(os.path.join(theme_dir, "style.css"))
        zip_tree(theme_dir, slug, os.path.join(args.out, f"{slug}-{version}.zip"))
        return

    repo = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    version = header_version(os.path.join(repo, "ecommerce-saas-manager.php"))
    zip_tree(
        repo,
        "ecommerce-saas-manager",
        os.path.join(args.out, f"ecommerce-saas-manager-{version}.zip"),
    )


if __name__ == "__main__":
    main()
