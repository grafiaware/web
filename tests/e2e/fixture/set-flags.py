#!/usr/bin/env python3
"""Zapne nebo vypne přepínače v ConfigurationFeatures.php.

on/off mění jen vp.registrace-emailem a vp.prihlaseni-odkazem (vrstva B).
k1, k2 a k0 jsou kombinace vrstvy C.
d a d0 mění jen vp.losovani (vrstva D). Ostatní klíče nechá.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

B_KEYS = ("vp.registrace-emailem", "vp.prihlaseni-odkazem")
C_KEYS = (
    "vp.uklid-registraci",
    "vp.zakladani-uctu",
    "vp.osobni-jmeno",
    "vp.sprava-roli",
)
D_KEYS = ("vp.losovani",)
MODES = ("on", "off", "k1", "k2", "k0", "d", "d0")


def set_keys(text: str, keys: tuple[str, ...], enabled: bool) -> str:
    value = "true" if enabled else "false"
    for key in keys:
        pattern = re.compile(rf"('{re.escape(key)}'\s*=>\s*)(true|false)")
        text, count = pattern.subn(rf"\g<1>{value}", text, count=1)
        if count != 1:
            raise SystemExit(f"V ConfigurationFeatures.php chybí klíč {key}")
    return text


def set_flags(text: str, mode: str) -> str:
    if mode == "on":
        return set_keys(text, B_KEYS, True)
    if mode == "off":
        return set_keys(text, B_KEYS, False)
    if mode == "k1":
        text = set_keys(text, B_KEYS + C_KEYS[:3], True)
        return set_keys(text, ("vp.sprava-roli",), False)
    if mode == "k2":
        return set_keys(text, B_KEYS + C_KEYS, True)
    if mode == "k0":
        return set_keys(text, B_KEYS + C_KEYS, False)
    if mode == "d":
        return set_keys(text, D_KEYS, True)
    if mode == "d0":
        return set_keys(text, D_KEYS, False)
    raise SystemExit(f"neznámý režim {mode}")


def main(argv: list[str]) -> None:
    if len(argv) != 3 or argv[2] not in MODES:
        raise SystemExit("použití: set-flags.py <soubor> on|off|k1|k2|k0|d|d0")
    path = Path(argv[1])
    path.write_text(set_flags(path.read_text(encoding="utf-8"), argv[2]), encoding="utf-8")


if __name__ == "__main__":
    main(sys.argv)
