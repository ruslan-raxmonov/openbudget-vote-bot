#!/bin/bash
# Run crone.php (cron job for notifications and background tasks)
# Usage: ./run_crone.sh

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "🔄 Starting crone.php (background tasks)..."
cd "$SCRIPT_DIR"
php crone.php