# -*- coding: utf-8 -*-
"""Restore ERD placeholder tokens in the report so build_erd.py can re-inject."""
import re, io, os

BASE = os.path.dirname(os.path.abspath(__file__))
HTML_PATH = os.path.join(BASE, "EPINDO-Audit-Laporan.html")
tokens = ["<!--ERD1-->", "<!--ERD2-->", "<!--ERD3-->", "<!--ERD4-->", "<!--ERD5-->", "<!--ERD6-->"]

with io.open(HTML_PATH, "r", encoding="utf-8") as f:
    content = f.read()

parts = re.split(r"<svg\b.*?</svg>", content, flags=re.S)
if len(parts) != len(tokens) + 1:
    raise SystemExit(f"Expected {len(tokens)} svg blocks, found {len(parts)-1}")

new = parts[0]
for i, tok in enumerate(tokens):
    new += tok + parts[i + 1]

with io.open(HTML_PATH, "w", encoding="utf-8") as f:
    f.write(new)

print("Reset tokens:", len(tokens))
