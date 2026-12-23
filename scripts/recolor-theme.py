#!/usr/bin/env python3
"""Mewarnai ulang CSS tema hijau (aplikasi asli) menjadi tema coral.

Dijalankan SEKALI untuk menghasilkan resources/css/app.css dari salinan referensi _ref/.
  python3 -I scripts/recolor-theme.py _ref/frontend/src/styles/index.css resources/css/app.css

Aturan:
 - Warna di keluarga hue 135-180 (hijau/teal) dipetakan menurut PERANNYA, bukan sekadar memutar hue:
     * jenuh (S>=40)             -> merek coral (hue 7), lightness lewat tabel anchor (teks merek tetap kontras >= 4.5:1)
     * lembut (S>=25, L>=85)      -> tint coral lembut (latar terpilih/hover)
     * sisanya (abu kehijauan)    -> netral hangat (hue 14, saturasi dikecilkan)
 - Catatan: filter `hue-rotate` pada aset logo (mis. stempel lunas) harus dinetralkan manual setelah ganti warna merek.
 - Hijau BERMAKNA (sukses, WhatsApp) tidak diubah: aturan dengan selector yang cocok PRESERVE.
 - Token :root diganti eksplisit.
"""
import colorsys, re, sys, collections

SRC, DST = sys.argv[1], sys.argv[2]
PRESERVE = re.compile(r'whatsapp|\.wa-|success|tone-good|tone-success|status-selesai|status-diambil|status-lunas|status-approved|status-reviewed|choice-badge\.tone-good')
TOKENS = {
    '--c-brand: 13 107 79;': '--c-brand: 229 83 61;',
    '--c-brand-strong: 9 82 60;': '--c-brand-strong: 201 67 47;',
    '--c-brand-soft: 230 242 237;': '--c-brand-soft: 253 236 232;',
    '--c-fill-hover: var(--c-brand);': '--c-fill-hover: 179 58 40;',  # hover = lebih gelap (putih di atasnya 6.2:1)
    '--c-ink: 24 34 31;': '--c-ink: 34 26 24;',
}
ANCH = [(0, 24), (10, 30), (18, 46), (24, 49), (36, 62), (50, 72), (70, 84), (100, 96)]
stats = collections.Counter()

def interp(L):
    for (a, x), (b, y) in zip(ANCH, ANCH[1:]):
        if a <= L <= b:
            return x + (y - x) * (L - a) / (b - a)
    return L

def conv(r, g, b):
    h, l, s = colorsys.rgb_to_hls(r / 255, g / 255, b / 255)
    H, S, L = h * 360, s * 100, l * 100
    if not (135 <= H <= 180) or S < 3:
        return None
    if S >= 40:
        H2, S2, L2, kind = 7, 70 if L < 60 else 62, interp(L), 'brand'
    elif S >= 25 and L >= 85:
        H2, S2, L2, kind = 8, min(S * 1.7, 70), L, 'soft'
    else:
        H2, S2, L2, kind = 14, min(S * 0.7, 16), L, 'neutral'
    stats[kind] += 1
    rr, gg, bb = colorsys.hls_to_rgb(H2 / 360, L2 / 100, S2 / 100)
    return round(rr * 255), round(gg * 255), round(bb * 255)

def hex_sub(m):
    pre, hx = m.group(1), m.group(2)
    r, g, b = int(hx[0:2], 16), int(hx[2:4], 16), int(hx[4:6], 16)
    n = conv(r, g, b)
    return m.group(0) if n is None else f'{pre}{n[0]:02x}{n[1]:02x}{n[2]:02x}'

def rgb_space_sub(m):  # rgb(13 107 79 / 0.4)
    r, g, b = int(m.group(1)), int(m.group(2)), int(m.group(3))
    n = conv(r, g, b)
    return m.group(0) if n is None else f'rgb({n[0]} {n[1]} {n[2]}{m.group(4) or ""})'

def rgba_sub(m):  # rgba(13, 107, 79, 0.4)
    r, g, b = int(m.group(1)), int(m.group(2)), int(m.group(3))
    n = conv(r, g, b)
    return m.group(0) if n is None else f'rgba({n[0]}, {n[1]}, {n[2]},'

def recolor(body):
    body = re.sub(r'(#|%23)([0-9a-fA-F]{6})\b', hex_sub, body)
    body = re.sub(r'rgb\((\d+) (\d+) (\d+)( / [\d.]+)?\)', rgb_space_sub, body)
    body = re.sub(r'rgba\((\d+), ?(\d+), ?(\d+),', rgba_sub, body)
    return body

changed_semantic = []
def rule(m):
    sel, body = m.group(1), m.group(2)
    if PRESERVE.search(sel):
        if recolor(body) != body:
            stats['preserved_rules_with_green'] += 1
        return m.group(0)
    return f'{sel}{{{recolor(body)}}}'

src = open(SRC, encoding='utf-8').read()
for a, b in TOKENS.items():
    if a not in src:
        sys.exit(f'Token tidak ditemukan: {a}')
    src = src.replace(a, b)
out = re.sub(r'([^{}]+)\{([^{}]*)\}', rule, src)
header = ('/* E-Service TPWF — tema CORAL.\n'
          '   Dihasilkan dari tema hijau aplikasi asli oleh scripts/recolor-theme.py (jangan edit warna merek manual di banyak tempat:\n'
          '   ubah token --c-brand / --c-brand-strong / --c-brand-soft / --c-ink di :root). Hijau sukses & WhatsApp sengaja dipertahankan. */\n')
open(DST, 'w', encoding='utf-8').write(header + out)
print('dipetakan:', dict(stats))
