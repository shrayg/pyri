#!/bin/bash
# Start Claude Code Docker containers
cd "$(dirname "$0")"
docker compose -p pyri-claude up -d "$@"
