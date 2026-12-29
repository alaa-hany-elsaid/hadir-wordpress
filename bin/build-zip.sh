#!/usr/bin/env bash
# Builds the plugin zip: the hadir-chat/ folder only (WordPress installs it as
# wp-content/plugins/hadir-chat). Compiles the Arabic .mo first when msgfmt is
# available, and refuses to pack a PHP file with a syntax error.
#
#   bin/build-zip.sh           dist/hadir-chat.zip, the hadir.chat build: it
#                              updates itself from ota.hadir.chat
#                              (includes/class-hadir-chat-updater.php).
#   bin/build-zip.sh --wporg   dist/hadir-chat-wporg.zip, the WordPress.org
#                              build: no updater file and no `Update URI:`
#                              header, so WordPress.org serves its updates.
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

# WordPress.org: a staged copy without the updater and its header line.
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
rsync -a --exclude '.DS_Store' hadir-chat/ "$stage/hadir-chat/"
rm -f "$stage/hadir-chat/includes/class-hadir-chat-updater.php"
grep -v '^ \* Update URI:' hadir-chat/hadir-chat.php \
  | sed '/^\/\/ BEGIN hadir.chat build only/,/^\/\/ END hadir.chat build only/d' > "$stage/hadir-chat/hadir-chat.php"
grep -v 'ota\.hadir\.chat' hadir-chat/readme.txt > "$stage/hadir-chat/readme.txt"
if grep -rq 'ota\.hadir\.chat\|Hadir_Chat_Updater' "$stage/hadir-chat"; then
  echo "the self-updater is still referenced in the WordPress.org build" >&2
  exit 1
fi
if grep -q 'Update URI' "$stage/hadir-chat/hadir-chat.php"; then
  echo "Update URI still in the WordPress.org build" >&2
  exit 1
fi
if command -v php >/dev/null 2>&1; then
  php -l "$stage/hadir-chat/hadir-chat.php" >/dev/null
fi
rm -f dist/hadir-chat-wporg.zip
(cd "$stage" && zip -qr -X "$root/dist/hadir-chat-wporg.zip" hadir-chat)
echo "dist/hadir-chat-wporg.zip (Hadir Chat $version, WordPress.org build)"
