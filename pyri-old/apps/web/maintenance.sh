#!/bin/bash

# Maintenance Mode Management Script for Pyri
# Usage: ./maintenance.sh [enable|disable|status]

MAINTENANCE_FLAG="maintenance.flag"
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
FLAG_PATH="$SCRIPT_DIR/$MAINTENANCE_FLAG"

case "$1" in
    "enable")
        if [ -f "$FLAG_PATH" ]; then
            echo "Maintenance mode is already enabled."
        else
            touch "$FLAG_PATH"
            echo "$(date)" > "$FLAG_PATH"
            echo "Maintenance mode enabled at $(date)"
            echo "Flag file created at: $FLAG_PATH"
        fi
        ;;
    "disable")
        if [ -f "$FLAG_PATH" ]; then
            rm "$FLAG_PATH"
            echo "Maintenance mode disabled at $(date)"
        else
            echo "Maintenance mode is already disabled."
        fi
        ;;
    "status")
        if [ -f "$FLAG_PATH" ]; then
            echo "Maintenance mode is ENABLED"
            echo "Enabled since: $(cat "$FLAG_PATH")"
            echo "Flag file location: $FLAG_PATH"
        else
            echo "Maintenance mode is DISABLED"
        fi
        ;;
    *)
        echo "Usage: $0 [enable|disable|status]"
        echo ""
        echo "Commands:"
        echo "  enable  - Enable maintenance mode"
        echo "  disable - Disable maintenance mode"
        echo "  status  - Check current maintenance mode status"
        echo ""
        echo "When enabled, all requests will be redirected to the maintenance page."
        exit 1
        ;;
esac