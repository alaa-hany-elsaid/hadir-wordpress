#!/usr/bin/env bash
# Builds the plugin zip: the hadir-chat/ folder only (WordPress installs it as
# wp-content/plugins/hadir-chat). Compiles the Arabic .mo first when msgfmt is
# available, and refuses to pack a PHP file with a syntax error.
#
#   bin/build-zip.sh           dist/hadir-chat.zip, the hadir.chat build: it
#                              updates itself from ota.hadir.chat
#                              (includes/class-hadir-chat-updater.php).
#   bin/build-zip.sh --wporg   dist/hadir-chat-wporg.zip, the WordPress.org
#                              build: no updater, no `Update URI:` header and
#                              no mention of ota.hadir.chat, so WordPress.org
#                              serves its updates.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
mode=ota
case "${1:-}" in
  '') ;;
  --wporg) mode=wporg ;;
  *) echo "usage: bin/build-zip.sh [--wporg]" >&2; exit 2 ;;
esac
if command -v msgfmt >/dev/null 2>&1; then
  msgfmt -c -o hadir-chat/languages/hadir-chat-ar.mo hadir-chat/languages/hadir-chat-ar.po
fi
if command -v php >/dev/null 2>&1; then
  find hadir-chat -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
fi
version="$(sed -n 's/^ \* Version: *//p' hadir-chat/hadir-chat.php | head -1)"
stable="$(sed -n 's/^Stable tag: *//p' hadir-chat/readme.txt | head -1)"
if [ "$version" != "$stable" ]; then
  echo "version $version in hadir-chat.php but Stable tag $stable in readme.txt" >&2
  exit 1
fi
mkdir -p dist
if [ "$mode" = ota ]; then
  rm -f dist/hadir-chat.zip
  zip -qr -X dist/hadir-chat.zip hadir-chat -x '*.DS_Store'
  echo "dist/hadir-chat.zip (Hadir Chat $version)"
  exit 0
fi

# WordPress.org: a staged copy without anything about updates from another
# server (WordPress.org forbids them): no updater file, no `Update URI:`
# header, no updater block in hadir-chat.php, no "Updates" section and no
# ota.hadir.chat line in readme.txt, no updater references in the translations.
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
rsync -a --exclude '.DS_Store' hadir-chat/ "$stage/hadir-chat/"
s="$stage/hadir-chat"
rm -f "$s/includes/class-hadir-chat-updater.php"
grep -v '^ \* Update URI:' hadir-chat/hadir-chat.php \
  | awk '/^\/\/ hadir-download-build-start/ {skip=1; next} skip && /^\/\/ hadir-download-build-end/ {skip=0; eat=1; next} skip {next} eat && /^$/ {eat=0; next} {eat=0; print}' > "$s/hadir-chat.php"
awk '/^= Updates =$/ {skip=1; next} skip && /^=/ {skip=0} !skip' hadir-chat/readme.txt \
  | grep -v 'ota\.hadir\.chat' | cat -s > "$s/readme.txt"
for f in "$s"/languages/*.po "$s"/languages/*.pot; do
  sed -i.bak '/^#: includes\/class-hadir-chat-updater\.php$/d' "$f" && rm -f "$f.bak"
done
if command -v msgfmt >/dev/null 2>&1; then
  msgfmt -c -o "$s/languages/hadir-chat-ar.mo" "$s/languages/hadir-chat-ar.po"
fi
if grep -rIlE 'Update URI|ota\.hadir\.chat|class-hadir-chat-updater|Hadir_Chat_Updater|hadir-download-build' "$s"; then
  echo "update-server traces still in the WordPress.org build (files above)" >&2
  exit 1
fi
if command -v php >/dev/null 2>&1; then
  php -l "$stage/hadir-chat/hadir-chat.php" >/dev/null
fi
rm -f dist/hadir-chat-wporg.zip
(cd "$stage" && zip -qr -X "$root/dist/hadir-chat-wporg.zip" hadir-chat)
echo "dist/hadir-chat-wporg.zip (Hadir Chat $version, WordPress.org build)"
