#!/usr/bin/env bash
# Publishes the Hadir Chat plugin (the hadir.chat build) to ota.hadir.chat
# (Cloudflare R2 bucket hadir-ota, prefix wordpress/), where the plugin's
# updater (hadir-chat/includes/class-hadir-chat-updater.php) finds it.
#
#   scripts/release-wordpress-plugin.sh release                    [--dry-run]
#   scripts/release-wordpress-plugin.sh point-latest <version>     [--dry-run]
#   scripts/release-wordpress-plugin.sh delete-version <version>   [--dry-run]
#
# Objects (under wordpress/):
#   hadir-chat-<v>.zip, .zip.sha256, .json   immutable, never overwritten
#   hadir-chat.zip, hadir-chat.json          "latest", max-age=300
#
# Credentials come from ~/hadir-secrets/ota-r2.env (R2_ACCOUNT_ID
# R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY R2_BUCKET R2_ENDPOINT
# OTA_PUBLIC_BASE_URL). They are never printed. --dry-run builds and hashes,
# prints what would happen, and makes no remote call at all (it also works
# without the env file).
set -euo pipefail
set +x

root="$(cd "$(dirname "$0")/.." && pwd)"
env_file="${HADIR_OTA_ENV_FILE:-$HOME/hadir-secrets/ota-r2.env}"
aws_bin="${AWS_BIN:-/opt/homebrew/bin/aws}"
prefix="wordpress"
immutable="public, max-age=31536000, immutable"
short="public, max-age=300"

usage() {
  sed -n '6,8p' "$0" | sed 's/^# *//' >&2
  exit 2
}

dry_run=0
args=()
for arg in "$@"; do
  case "$arg" in
    --dry-run) dry_run=1 ;;
    -h|--help) usage ;;
    *) args+=("$arg") ;;
  esac
done
[ "${#args[@]}" -ge 1 ] || usage
command="${args[0]}"
target="${args[1]:-}"

valid_version() {
  [[ "$1" =~ ^[0-9]+(\.[0-9]+){1,3}$ ]]
}

# Credentials: sourced quietly, never echoed.
R2_BUCKET="" R2_ENDPOINT="" OTA_PUBLIC_BASE_URL=""
if [ -r "$env_file" ]; then
  set +x
  set -a
  # shellcheck disable=SC1090
  . "$env_file" >/dev/null 2>&1
  set +a
elif [ "$dry_run" -eq 0 ]; then
  echo "cannot read $env_file" >&2
  exit 1
fi
bucket="${R2_BUCKET:-hadir-ota}"
public_base="${OTA_PUBLIC_BASE_URL:-https://ota.hadir.chat}"
public_base="${public_base%/}"
if [ "$dry_run" -eq 0 ]; then
  for name in R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY R2_ENDPOINT; do
    if [ -z "${!name:-}" ]; then
      echo "$name is empty in $env_file" >&2
      exit 1
    fi
  done
  export AWS_ACCESS_KEY_ID="$R2_ACCESS_KEY_ID"
  export AWS_SECRET_ACCESS_KEY="$R2_SECRET_ACCESS_KEY"
  export AWS_DEFAULT_REGION=auto AWS_REGION=auto AWS_PAGER=""
  unset AWS_PROFILE AWS_SESSION_TOKEN
fi
unset R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

s3() {
  "$aws_bin" s3api --endpoint-url "$R2_ENDPOINT" --region auto "$@"
}

sha256_of() {
  shasum -a 256 "$1" | cut -d' ' -f1
}

# 0 = exists, 1 = missing, exits on any other error.
exists() {
  local err
  if err="$(s3 head-object --bucket "$bucket" --key "$1" 2>&1 >/dev/null)"; then
    return 0
  fi
  if grep -qE '\(404\)|Not Found|NoSuchKey' <<<"$err"; then
    return 1
  fi
  echo "could not check $1 (R2 refused the request)" >&2
  exit 1
}

# put <file> <key> <content-type> <cache-control>
put() {
  if [ "$dry_run" -eq 1 ]; then
    echo "  would put  $2  ($3; $4)"
    return
  fi
  s3 put-object --bucket "$bucket" --key "$2" --body "$1" \
    --content-type "$3" --cache-control "$4" >/dev/null
  echo "  put        $2"
}

get() {
  s3 get-object --bucket "$bucket" --key "$1" "$2" >/dev/null
}

# The public file's SHA-256 must be $2.
verify_public_zip() {
  local url="$1" expected="$2" got
  if [ "$dry_run" -eq 1 ]; then
    echo "  would verify $url = $expected"
    return
  fi
  curl -fsS --proto '=https' --retry 3 -o "$work/public.zip" "$url?verify=$(date +%s)"
  got="$(sha256_of "$work/public.zip")"
  if [ "$got" != "$expected" ]; then
    echo "public zip $url has sha256 $got, expected $expected; latest not touched" >&2
    exit 1
  fi
  echo "  verified   $url"
}

verify_public_json() {
  local url="$public_base/$prefix/hadir-chat.json" expected="$1" got
  if [ "$dry_run" -eq 1 ]; then
    echo "  would verify $url version = $expected"
    return
  fi
  got="$(curl -fsS --proto '=https' --retry 3 "$url?verify=$(date +%s)" | python3 -I -c 'import json,sys; print(json.load(sys.stdin).get("version",""))')"
  if [ "$got" != "$expected" ]; then
    echo "public $url says version '$got', expected $expected" >&2
    exit 1
  fi
  echo "  verified   $url (version $got)"
}

# The release JSON for the built zip (contract of Hadir_Chat_Updater).
release_json() {
  local version="$1" sha="$2" out="$3"
  python3 -I - "$root/hadir-chat/hadir-chat.php" "$root/hadir-chat/readme.txt" "$version" "$sha" "$public_base/$prefix" > "$out" <<'PY'
import json, re, sys, datetime
main, readme, version, sha, base = sys.argv[1:6]
php = open(main, encoding="utf-8").read()
txt = open(readme, encoding="utf-8").read()
def header(name, text):
    m = re.search(r"^[ \t/*#@]*" + re.escape(name) + r":[ \t]*(.+)$", text, re.M)
    return m.group(1).strip() if m else ""
lines = txt.splitlines()
desc = ""
for line in lines[1:]:
    if line.startswith("=="):
        break
    if line.strip() and not re.match(r"^[A-Za-z ]+:\s", line):
        desc = line.strip()
        break
changelog = ""
m = re.search(r"^== Changelog ==\s*$(.*?)(?=^== |\Z)", txt, re.M | re.S)
if m:
    v = re.search(r"^= " + re.escape(version) + r" =\s*$(.*?)(?=^= |\Z)", m.group(1), re.M | re.S)
    if v:
        changelog = "\n".join(l.rstrip() for l in v.group(1).strip().splitlines())
if not changelog:
    sys.exit("no changelog for %s in readme.txt" % version)
data = {
    "name": "Hadir Chat",
    "slug": "hadir-chat",
    "version": version,
    "download_url": "%s/hadir-chat-%s.zip" % (base, version),
    "sha256": sha,
    "requires": header("Requires at least", php) or header("Requires at least", txt),
    "requires_php": header("Requires PHP", php) or header("Requires PHP", txt),
    "tested": header("Tested up to", txt) or "6.7",
    "last_updated": datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d"),
    "homepage": "https://hadir.chat",
    "sections": {"description": desc, "changelog": changelog},
}
print(json.dumps(data, ensure_ascii=False, indent=2))
PY
}

zip_key()  { echo "$prefix/hadir-chat-$1.zip"; }
json_key() { echo "$prefix/hadir-chat-$1.json"; }
sha_key()  { echo "$prefix/hadir-chat-$1.zip.sha256"; }

publish_latest() {
  local zip="$1" json="$2" version="$3"
  put "$zip" "$prefix/hadir-chat.zip" application/zip "$short"
  put "$json" "$prefix/hadir-chat.json" application/json "$short"
  verify_public_json "$version"
}

cmd_release() {
  "$root/bin/build-zip.sh" >/dev/null
  local zip="$root/dist/hadir-chat.zip" version sha
  version="$(sed -n 's/^ \* Version: *//p' "$root/hadir-chat/hadir-chat.php" | head -1 | tr -d '[:space:]')"
  valid_version "$version" || { echo "unreadable version '$version'" >&2; exit 1; }
  unzip -l "$zip" > "$work/listing"
  if ! grep -q 'hadir-chat/includes/class-hadir-chat-updater.php' "$work/listing"; then
    echo "the zip has no updater: not the hadir.chat build" >&2
    exit 1
  fi
  sha="$(sha256_of "$zip")"
  cp "$zip" "$work/hadir-chat-$version.zip"
  printf '%s  %s\n' "$sha" "hadir-chat-$version.zip" > "$work/hadir-chat-$version.zip.sha256"
  release_json "$version" "$sha" "$work/hadir-chat-$version.json"

  echo "Hadir Chat $version"
  echo "sha256 $sha"
  if [ "$dry_run" -eq 1 ]; then
    echo "(dry run: nothing remote is read or written)"
    echo "  would refuse if $(zip_key "$version") already exists"
  elif exists "$(zip_key "$version")"; then
    echo "$(zip_key "$version") already exists: a versioned zip is never overwritten" >&2
    exit 1
  fi
  put "$work/hadir-chat-$version.zip" "$(zip_key "$version")" application/zip "$immutable"
  put "$work/hadir-chat-$version.zip.sha256" "$(sha_key "$version")" "text/plain; charset=utf-8" "$immutable"
  put "$work/hadir-chat-$version.json" "$(json_key "$version")" application/json "$immutable"
  verify_public_zip "$public_base/$(zip_key "$version")" "$sha"
  publish_latest "$work/hadir-chat-$version.zip" "$work/hadir-chat-$version.json" "$version"
  echo "public:"
  echo "  $public_base/$(zip_key "$version")"
  echo "  $public_base/$(sha_key "$version")"
  echo "  $public_base/$(json_key "$version")"
  echo "  $public_base/$prefix/hadir-chat.zip"
  echo "  $public_base/$prefix/hadir-chat.json"
  if [ "$dry_run" -eq 1 ]; then
    echo "json:"
    cat "$work/hadir-chat-$version.json"
  fi
}

cmd_point_latest() {
  local version="$1" sha
  valid_version "$version" || { echo "usage: point-latest <version>" >&2; exit 2; }
  echo "Hadir Chat $version -> latest"
  if [ "$dry_run" -eq 1 ]; then
    echo "(dry run: nothing remote is read or written)"
    echo "  would require $(zip_key "$version"), $(sha_key "$version") and $(json_key "$version")"
    echo "  would verify $public_base/$(zip_key "$version") against its .sha256"
    put "hadir-chat-$version.zip" "$prefix/hadir-chat.zip" application/zip "$short"
    put "hadir-chat-$version.json" "$prefix/hadir-chat.json" application/json "$short"
    verify_public_json "$version"
    return
  fi
  for key in "$(zip_key "$version")" "$(json_key "$version")" "$(sha_key "$version")"; do
    exists "$key" || { echo "$key does not exist" >&2; exit 1; }
  done
  get "$(zip_key "$version")" "$work/v.zip"
  get "$(sha_key "$version")" "$work/v.sha256"
  get "$(json_key "$version")" "$work/v.json"
  sha="$(cut -d' ' -f1 < "$work/v.sha256")"
  [[ "$sha" =~ ^[0-9a-f]{64}$ ]] || { echo "unreadable $(sha_key "$version")" >&2; exit 1; }
  if [ "$(sha256_of "$work/v.zip")" != "$sha" ]; then
    echo "stored $(zip_key "$version") does not match its .sha256" >&2
    exit 1
  fi
  verify_public_zip "$public_base/$(zip_key "$version")" "$sha"
  publish_latest "$work/v.zip" "$work/v.json" "$version"
  echo "sha256 $sha"
  echo "public: $public_base/$prefix/hadir-chat.json"
}

cmd_delete_version() {
  local version="$1" current
  valid_version "$version" || { echo "usage: delete-version <version>" >&2; exit 2; }
  if [ "$dry_run" -eq 1 ]; then
    echo "(dry run: nothing remote is read or written)"
    echo "  would refuse if $prefix/hadir-chat.json points to $version"
    for key in "$(zip_key "$version")" "$(sha_key "$version")" "$(json_key "$version")"; do
      echo "  would delete $key"
    done
    return
  fi
  if exists "$prefix/hadir-chat.json"; then
    get "$prefix/hadir-chat.json" "$work/latest.json"
    current="$(python3 -I -c 'import json,sys; print(json.load(open(sys.argv[1])).get("version",""))' "$work/latest.json")"
    if [ "$current" = "$version" ]; then
      echo "$version is the current latest (hadir-chat.json): point latest elsewhere first" >&2
      exit 1
    fi
  fi
  for key in "$(zip_key "$version")" "$(sha_key "$version")" "$(json_key "$version")"; do
    if exists "$key"; then
      s3 delete-object --bucket "$bucket" --key "$key" >/dev/null
      echo "  deleted    $key"
    else
      echo "  absent     $key"
    fi
  done
}

case "$command" in
  release) cmd_release ;;
  point-latest) cmd_point_latest "$target" ;;
  delete-version) cmd_delete_version "$target" ;;
  *) usage ;;
esac
