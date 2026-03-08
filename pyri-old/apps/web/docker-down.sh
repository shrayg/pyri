#!/bin/bash
# Stop Claude Code Docker containers
cd "$(dirname "$0")"
docker compose -p pyri-claude down "$@"
