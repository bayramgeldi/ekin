"""Generate Ekin's app icon, adaptive icon and splash image: the brand asterisk, drawn with plain Python (no image libraries).

Usage: python scripts/make-icons.py      (writes mobile/assets/*.png)
"""
import math
import os
import struct
import zlib

GREEN = (53, 87, 61)
CREAM = (246, 247, 240)
WHITE = (255, 255, 255)
SIZE = 1024
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "mobile", "assets")


def asterisk_alpha(x, y, half_length, half_width):
    """Antialiased coverage of four crossing rounded spokes centred on the canvas, from signed distance."""
    cx = cy = SIZE / 2
    best = 1e9
    for angle in (0, 45, 90, 135):
        dx, dy = math.cos(math.radians(angle)), math.sin(math.radians(angle))
        t = (x - cx) * dx + (y - cy) * dy
        t = max(-half_length, min(half_length, t))
        px, py = cx + t * dx, cy + t * dy
        best = min(best, math.hypot(x - px, y - py))
    return max(0.0, min(1.0, half_width - best + 0.5))


def png(path, pixel):
    rows = []
    for y in range(SIZE):
        row = bytearray([0])
        for x in range(SIZE):
            row.extend(pixel(x + 0.5, y + 0.5))
        rows.append(bytes(row))
    raw = b"".join(rows)

    def chunk(kind, data):
        body = kind + data
        return struct.pack(">I", len(data)) + body + struct.pack(">I", zlib.crc32(body) & 0xFFFFFFFF)

    data = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", SIZE, SIZE, 8, 6, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(raw, 9)) + chunk(b"IEND", b"")
    with open(path, "wb") as f:
        f.write(data)
    print("wrote", os.path.normpath(path), len(data), "bytes")


def blend(background, foreground, alpha):
    return tuple(round(b * (1 - alpha) + f * alpha) for b, f in zip(background, foreground))


os.makedirs(OUT, exist_ok=True)
# iOS and store icon: opaque, full bleed (the system rounds the corners).
png(os.path.join(OUT, "icon.png"), lambda x, y: (*blend(GREEN, WHITE, asterisk_alpha(x, y, 270, 62)), 255))
# Android adaptive icon foreground: transparent, kept inside the central safe zone; the background colour is set in app.json.
png(os.path.join(OUT, "adaptive-icon.png"), lambda x, y: (*WHITE, round(255 * asterisk_alpha(x, y, 200, 46))))
# Splash: the mark in brand green on a transparent square, shown on the cream background colour set in app.json.
png(os.path.join(OUT, "splash.png"), lambda x, y: (*GREEN, round(255 * asterisk_alpha(x, y, 230, 54))))
