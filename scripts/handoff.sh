#!/usr/bin/env bash
# Serah-terima pelaksana (Gemini) -> orkestrator (Claude).
#   scripts/handoff.sh <done|blocked|question> <TASK> "<pesan>"
# - done     : task selesai, siap direview
# - blocked  : tidak bisa lanjut (jelaskan penyebab)
# - question : butuh keputusan orkestrator (jelaskan pertanyaan + opsi)
# Menulis catatan ke .agents/handoff/ (tidak dilacak git) lalu membangunkan orkestrator.
# Selalu exit 0 supaya tidak menggagalkan pekerjaan pelaksana.
set -u
STATUS="${1:-}"; TASK="${2:-}"; shift 2 2>/dev/null; MSG="${*:-}"
case "$STATUS" in done|blocked|question) ;; *) echo "pakai: scripts/handoff.sh <done|blocked|question> <TASK> \"<pesan>\""; exit 0;; esac
[ -z "$TASK" ] && { echo "TASK wajib diisi"; exit 0; }
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; DIR="$ROOT/.agents/handoff"; mkdir -p "$DIR"
TS="$(date +%Y%m%d-%H%M%S)"; FILE="$DIR/$TASK.$STATUS.$TS.md"
{
  echo "# Handoff $TASK — $STATUS ($TS)"; echo; echo "$MSG"; echo
  echo "## git status (ringkas)"; (cd "$ROOT" && git status --short | head -80)
} > "$FILE"
SESSION="$(cat "$DIR/.session" 2>/dev/null || true)"
ONE="$(printf '%s' "$MSG" | tr '\n\r' '  ' | cut -c1-400)"
TEXT="[HANDOFF][$TASK][$STATUS] $ONE | catatan lengkap: .agents/handoff/$(basename "$FILE") | Lanjutkan alur di docs/ORCHESTRATION.md"
if [ -n "$SESSION" ] && command -v openclaw >/dev/null 2>&1; then
  if openclaw system event --mode now --session-key "$SESSION" --text "$TEXT" >/dev/null 2>&1; then
    echo "OK: orkestrator dibangunkan ($STATUS $TASK)."
  else
    echo "PERINGATAN: gagal membangunkan orkestrator; catatan tersimpan di $FILE (orkestrator tetap diberi tahu saat proses agy berakhir)."
  fi
else
  echo "PERINGATAN: sesi orkestrator tidak diketahui; catatan tersimpan di $FILE."
fi
exit 0
