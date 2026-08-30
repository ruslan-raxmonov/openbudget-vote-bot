#!/bin/bash
# Run hook.php with PHP built-in server and cloudflared tunnel
# Usage: ./run_webhook.sh

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="$SCRIPT_DIR/.env"

if [ ! -f "$ENV_FILE" ]; then
    echo "❌ .env file not found. Run ./setup.sh first."
    exit 1
fi

# Load .env - use source to handle values with spaces/newlines
set -a
source "$ENV_FILE"
set +a

if [ -z "$WEBHOOK_URL" ] || [ "$WEBHOOK_URL" = "https://your-tunnel.trycloudflare.com" ]; then
    echo "🔄 Starting PHP server and cloudflared tunnel..."
    
    # Start PHP server in background
    cd "$SCRIPT_DIR"
    php -S 0.0.0.0:8080 -t . > /tmp/php-server.log 2>&1 &
    PHP_PID=$!
    echo "PHP server started on port 8080 (PID: $PHP_PID)"
    
    # Start cloudflared and capture URL
    echo "Starting cloudflared tunnel..."
    ./cloudflared tunnel --url http://localhost:8080 2>&1 | tee /tmp/cloudflared.log &
    CLOUDFLARED_PID=$!
    
    echo "Waiting for tunnel URL..."
    sleep 5
    
    # Extract tunnel URL
    TUNNEL_URL=$(grep -o 'https://[a-zA-Z0-9-]*\.trycloudflare\.com' /tmp/cloudflared.log | head -1)
    
    if [ -z "$TUNNEL_URL" ]; then
        echo "❌ Could not get tunnel URL. Check /tmp/cloudflared.log"
        kill $PHP_PID $CLOUDFLARED_PID 2>/dev/null
        exit 1
    fi
    
    echo "✅ Tunnel URL: $TUNNEL_URL"
    echo ""
    echo "🔗 Setting webhook..."
    WEBHOOK_FULL_URL="$TUNNEL_URL/hook.php"
    php -r "
    require '$SCRIPT_DIR/Telegram.php';
    \$tg = new Telegram(['token' => '$BOT_TOKEN']);
    \$result = \$tg->set_webhook('$WEBHOOK_FULL_URL');
    echo 'Webhook result: ' . json_encode(\$result->result(), JSON_PRETTY_PRINT) . PHP_EOL;
    "
    
    echo ""
    echo "✅ Webhook set to: $WEBHOOK_FULL_URL"
    echo ""
    echo "Press Ctrl+C to stop..."
    
    # Wait for interrupt
    trap "kill $PHP_PID $CLOUDFLARED_PID 2>/dev/null; exit" INT TERM
    wait $PHP_PID $CLOUDFLARED_PID
else
    echo "✅ Using existing WEBHOOK_URL: $WEBHOOK_URL"
    echo "Starting PHP server only..."
    cd "$SCRIPT_DIR"
    php -S 0.0.0.0:8080 -t .
fi