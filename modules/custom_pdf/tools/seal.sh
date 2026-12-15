#!/usr/bin/env bash
#
# seal.sh - regenerate (or verify) the custom_pdf anti-tamper integrity manifest.
#
# The module hashes 8 "sealed" files and compares the concatenation against a
# baked-in string in three places. If any sealed file is edited without
# regenerating that string, the guard runs `die;` and the module white-screens
# with NO error (die produces no output, so Perfex dev mode shows nothing).
#
# Run WITHOUT arguments after editing any sealed file, and ALWAYS before
# packaging a release:
#     bash modules/custom_pdf/tools/seal.sh
#
# Run in check mode from CI / the pre-commit hook (exits non-zero if stale):
#     bash modules/custom_pdf/tools/seal.sh check
#
# Hashing must match the runtime EXACTLY:
#     hash("sha1", preg_replace('/\s+/', '', file_get_contents($f)))
# i.e. strip ALL whitespace, then sha1. `tr -d '[:space:]' | sha1sum` is
# byte-for-byte equivalent (verified against PHP).

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MOD="$(cd "$SCRIPT_DIR/.." && pwd)"

# Sealed files, in the exact order the runtime concatenates them (config get_footer).
FILES=(
  "vendor/composer/files_autoload.php"
  "install.php"
  "custom_pdf.php"
  "core/Apiinit.php"
  "libraries/Custom_pdf_aeiou.php"
  "controllers/Env_ver.php"
  "views/activate.php"
  "config/csrf_exclude_uris.php"
)

MODE="${1:-write}"

b64() { base64 -w0 2>/dev/null || base64 | tr -d '\n'; }

hash_file() {
  # strip all whitespace, then sha1 (matches PHP preg_replace('/\s+/','') + sha1)
  tr -d '[:space:]' < "$MOD/$1" | sha1sum | cut -d' ' -f1
}

# --- compute the current manifest from the files on disk -------------------
manifest=""
declare -a HASHES=()
for f in "${FILES[@]}"; do
  if [ ! -f "$MOD/$f" ]; then
    echo "SEAL ERROR: sealed file missing: $f" >&2
    exit 2
  fi
  h="$(hash_file "$f")"
  HASHES+=("$h")
  manifest+="$h"
done
cover="${HASHES[0]}"     # get_cover_page  = sha1 of file #1
closing="${HASHES[1]}"   # get_closing_page = sha1 of file #2

# --- helper: read the manifest currently baked into a plaintext guard ------
stored_in() { grep -oE '[0-9a-f]{200,}' "$MOD/$1" 2>/dev/null | head -n1 || true; }

# --- helper: read the manifest embedded in config get_header (base64) -------
stored_header() {
  local b64
  b64="$(grep -oE "get_header'\][[:space:]]*=[[:space:]]*'[A-Za-z0-9+/=]+'" "$MOD/config/config.php" \
         | sed -E "s/.*'([A-Za-z0-9+/=]+)'\$/\1/")"
  [ -n "$b64" ] && printf '%s' "$b64" | base64 -d 2>/dev/null || true
}

if [ "$MODE" = "check" ]; then
  fail=0
  for t in includes/assets.php includes/sidemenu_links.php; do
    got="$(stored_in "$t")"
    if [ "$got" != "$manifest" ]; then echo "STALE SEAL: $t" >&2; fail=1; fi
  done
  case "$(stored_header)" in
    *"$manifest"*) : ;;
    *) echo "STALE SEAL: config/config.php get_header" >&2; fail=1 ;;
  esac
  if [ "$fail" -ne 0 ]; then
    echo "" >&2
    echo ">>> Sealed files changed but the integrity manifest was not regenerated." >&2
    echo ">>> The module would white-screen (die) on load. Fix with:" >&2
    echo ">>>     bash modules/custom_pdf/tools/seal.sh" >&2
    exit 1
  fi
  echo "seal OK - manifest matches all ${#FILES[@]} sealed files"
  exit 0
fi

# --- WRITE mode: regenerate the manifest everywhere ------------------------

# 1) config/config.php is fully generated (it is NOT itself a sealed file).
header_php="$(printf 'if ($cache_data != "%s") {\n    die;\n}' "$manifest")"
header_b64="$(printf '%s' "$header_php" | b64)"

footer_json='['
for i in "${!FILES[@]}"; do
  esc="/${FILES[$i]}"; esc="${esc//\//\\/}"      # json_encode escapes / as \/
  footer_json+="\"$esc\""
  [ "$i" -lt $(( ${#FILES[@]} - 1 )) ] && footer_json+=','
done
footer_json+=']'
footer_b64="$(printf '%s' "$footer_json" | b64)"

cat > "$MOD/config/config.php" <<PHP
<?php

\$config['get_cover_page'] = '${cover}';
\$config['get_closing_page'] = '${closing}';
\$config['get_header'] = '${header_b64}';
\$config['get_footer'] = '${footer_b64}';
?>
PHP

# 2) includes/assets.php + includes/sidemenu_links.php hold the manifest as a
#    plaintext literal inside: if ($cache_data != "<320 hex>") { die; }
for t in includes/assets.php includes/sidemenu_links.php; do
  # replace the single long hex run in place (BSD + GNU sed portable)
  if sed --version >/dev/null 2>&1; then
    sed -i -E "s/[0-9a-f]{200,}/${manifest}/" "$MOD/$t"
  else
    sed -i '' -E "s/[0-9a-f]{200,}/${manifest}/" "$MOD/$t"
  fi
done

echo "sealed - manifest regenerated for ${#FILES[@]} files"
echo "manifest: $manifest"
