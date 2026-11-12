#!/bin/bash

# Delete User Account Script
# Cleans up user data from all DirectSponsor ecosystem sites
# Usage: ./delete-user.sh <username>

set -e

USERNAME="$1"
if [ -z "$USERNAME" ]; then
    echo "Usage: $0 <username>"
    echo "Example: $0 evans"
    exit 1
fi

echo "🗑️  Deleting user: $USERNAME"
echo "================================"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

# Function to confirm
confirm() {
    read -p "$1 [y/N] " -n 1 -r
    echo
    if [[ ! $REPLY =~ ^[Yy]$ ]]; then
        echo "Cancelled."
        exit 1
    fi
}

# 1. DirectSponsor.net
echo -e "${YELLOW}DirectSponsor.net:${NC}"
echo "  - Checking for profile..."
if ssh RN1 "test -f /var/www/directsponsor.net/userdata/profiles/*-$USERNAME.txt" 2>/dev/null; then
    PROFILE_FILE=$(ssh RN1 "ls /var/www/directsponsor.net/userdata/profiles/*-$USERNAME.txt" 2>/dev/null | head -1)
    echo "  - Found profile: $(basename $PROFILE_FILE)"
    echo "  - Deleting projects directory..."
    ssh RN1 "rm -rf /var/www/directsponsor.net/userdata/projects/$USERNAME/" 2>/dev/null || true
    echo "  - Deleting profile file..."
    ssh RN1 "rm -f $PROFILE_FILE"
    echo "  - ✅ DirectSponsor data deleted"
else
    echo "  - No profile found"
fi

# 2. RoflFaucet (separate server, SSH alias: roflfaucet)
echo -e "${YELLOW}RoflFaucet:${NC}"
echo "  - Checking for profile..."
ROFL_FILES=$(ssh roflfaucet "ls /var/roflfaucet-data/userdata/profiles/*-$USERNAME.txt /var/roflfaucet-data/userdata/profiles/*-$USERNAME-r.txt /var/roflfaucet-data/userdata/profiles/*-$USERNAME.txt.backup 2>/dev/null")
if [ -n "$ROFL_FILES" ]; then
    echo "$ROFL_FILES" | while read f; do echo "  - Deleting: $(basename $f)"; done
    ssh roflfaucet "rm -f /var/roflfaucet-data/userdata/profiles/*-$USERNAME.txt /var/roflfaucet-data/userdata/profiles/*-$USERNAME-r.txt /var/roflfaucet-data/userdata/profiles/*-$USERNAME.txt.backup 2>/dev/null || true"
    echo "  - ✅ RoflFaucet data deleted"
else
    echo "  - No profile found"
fi

# 3. ClickForCharity
echo -e "${YELLOW}ClickForCharity:${NC}"
echo "  - Checking for profile..."
CFC_FILES=$(ssh clickforcharity "ls /var/clickforcharity-data/userdata/profiles/*-$USERNAME.txt 2>/dev/null" || true)
if [ -n "$CFC_FILES" ]; then
    echo "$CFC_FILES" | while read f; do echo "  - Deleting: $(basename $f)"; done
    ssh clickforcharity "rm -f /var/clickforcharity-data/userdata/profiles/*-$USERNAME.txt 2>/dev/null || true"
    echo "  - ✅ ClickForCharity data deleted"
else
    echo "  - No profile found"
fi

# 4. Auth Server
echo -e "${YELLOW}Auth Server:${NC}"
echo "  - Checking for user in auth database..."
# This will need to be implemented based on auth server's storage
echo "  - ⚠️  Manual deletion required from auth server"
echo "    - Access auth.directsponsor.org"
echo "    - Delete user '$USERNAME' from database"

echo ""
echo -e "${GREEN}Cleanup complete!${NC}"
echo ""
echo "Remaining manual steps:"
echo "1. Delete user from auth server database"
echo "2. Verify user cannot log in to any site"
echo "3. Check for any backup files that need removal"
