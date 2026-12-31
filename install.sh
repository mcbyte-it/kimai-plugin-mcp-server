#!/usr/bin/env bash
# Unpacks McpBundle.zip into the current directory and gives it to the web server user.
# Put this script and McpBundle.zip in Kimai's plugins/McpBundle directory, then run there:
#   sudo bash install.sh
# Use another owner with: sudo OWNER=user:group bash install.sh
set -euo pipefail

ZIP="McpBundle.zip"
OWNER="${OWNER:-www-data:www-data}"

fail() { echo "Error: $*" >&2; exit 1; }

# Ownership is changed recursively, so never run in the wrong directory.
[ "$(basename "$PWD")" = "McpBundle" ] || fail "run this inside the McpBundle directory, not $PWD."
[ "$(id -u)" -eq 0 ] || fail "run this as root (sudo), otherwise the owner cannot be changed."
[ -f "$ZIP" ] || fail "$ZIP not found in $PWD."
command -v unzip >/dev/null || fail "unzip is not installed (apt install unzip)."
unzip -tq "$ZIP" >/dev/null || fail "$ZIP is damaged."

# Existing files are overwritten; files that are not in the zip are left alone.
unzip -oq "$ZIP"

chown -R "$OWNER" .
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +

echo "Installed to $PWD (owner $OWNER)."
echo "Now reload Kimai, from its root directory or inside its container:"
echo "  bin/console kimai:reload --env=prod"
