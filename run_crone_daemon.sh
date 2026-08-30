#!/bin/bash
# Run crone.php in background as a daemon
# Usage: ./run_crone_daemon.sh

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PID_FILE="$SCRIPT_DIR/crone.pid"
LOG_FILE="$SCRIPT_DIR/crone.log"

if [ -f "$PID_FILE" ] && kill -0 $(cat "$PID_FILE") 2>/dev/null; then
    echo "❌ crone.php is already running (PID: $(cat $PID_FILE))"
    exit 1
fi

echo "🔄 Starting crone.php as daemon..."
cd "$SCRIPT_DIR"
nohup php crone.php >> "$LOG_FILE" 2>&1 &
echo $! > "$PID_FILE"
echo "✅ crone.php started (PID: $!)"
echo "📝 Logs: tail -f $LOG_FILE"