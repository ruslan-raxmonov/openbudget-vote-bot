#!/bin/bash
# Deploy opb.php to a remote server (for API calls to openbudget.uz)
# Usage: ./deploy_opb.sh user@server /path/on/server

set -e

if [ $# -ne 2 ]; then
    echo "Usage: $0 <user@server> <remote_path>"
    echo "Example: $0 root@myserver.com /var/www/html/opb.php"
    exit 1
fi

REMOTE_HOST="$1"
REMOTE_PATH="$2"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "📦 Deploying opb.php to $REMOTE_HOST:$REMOTE_PATH..."

# Copy opb.php
scp "$SCRIPT_DIR/opb.php" "$REMOTE_HOST:$REMOTE_PATH"

echo "✅ Deployed! Now update functions.php with the remote URL:"
echo "   Remote URL: https://your-server.com/opb.php (or whatever path)"
echo ""
echo "In functions.php, find the api() function call and update the base URL"
echo "or set the remote location where opb.php is accessible."