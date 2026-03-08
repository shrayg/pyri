#!/bin/bash
set -e

echo "=== Pyri Server Optimization: Swap Space Setup ==="

# Check if running as root
if [ "$EUID" -ne 0 ]; then
    echo "❌ Please run as root: sudo ./setup-swap.sh"
    exit 1
fi

# Check current memory
TOTAL_MEM=$(free -m | awk 'NR==2{printf "%.0f", $2}')
SWAP_SIZE="2G"

echo "Current memory: ${TOTAL_MEM}MB"
echo "Planned swap size: $SWAP_SIZE"

# Check if swap already exists
if [ $(swapon --show | wc -l) -gt 0 ]; then
    echo "⚠️  Swap already configured:"
    swapon --show
    echo ""
    echo "Continue anyway? (y/N)"
    read -r response
    if [[ ! "$response" =~ ^[Yy]$ ]]; then
        echo "Exiting..."
        exit 0
    fi
fi

# Create swap file
echo "Creating ${SWAP_SIZE} swap file..."
fallocate -l $SWAP_SIZE /swapfile

# Set permissions
chmod 600 /swapfile

# Make swap
mkswap /swapfile

# Enable swap
swapon /swapfile

# Make permanent
if ! grep -q '/swapfile' /etc/fstab; then
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
    echo "✅ Added swap to /etc/fstab for persistence"
fi

# Optimize swap settings for servers
echo "vm.swappiness=10" >> /etc/sysctl.conf
echo "vm.vfs_cache_pressure=50" >> /etc/sysctl.conf

# Apply settings
sysctl vm.swappiness=10
sysctl vm.vfs_cache_pressure=50

echo ""
echo "✅ Swap setup complete!"
echo "Current swap status:"
swapon --show
echo ""
echo "Memory summary:"
free -h
echo ""
echo "💡 Swap is now configured with low swappiness (10) for better performance"
echo "   Server should handle Docker builds much better now."