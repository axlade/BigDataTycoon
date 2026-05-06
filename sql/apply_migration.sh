#!/bin/bash
# Script to add competitor system to the database

echo "Applying migration_v4.sql..."
mysql -u root << 'EOF'
use datacenter_game;
source /xampp/htdocs/datacenter/sql/migration_v4.sql;
EOF

echo "Migration completed!"
