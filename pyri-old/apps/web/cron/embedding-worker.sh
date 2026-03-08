#!/bin/bash
# Embedding Queue Worker Cron Job
# Processes background embedding generation jobs every 2 minutes

# Set working directory
cd /var/www/html

# Set log file with timestamp
LOG_FILE="/var/log/cron-embedding-worker.log"

# Log start time
echo "[$(date '+%Y-%m-%d %H:%M:%S')] Embedding queue worker cron job started" >> "$LOG_FILE"

# Execute embedding worker with error handling
/usr/local/bin/php console/embedding-queue-worker.php --max-jobs=50 --max-time=120 >> "$LOG_FILE" 2>&1
EXIT_CODE=$?

# Log completion
if [ $EXIT_CODE -eq 0 ]; then
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Embedding queue worker cron job completed successfully" >> "$LOG_FILE"
else
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] Embedding queue worker cron job failed with exit code: $EXIT_CODE" >> "$LOG_FILE"
fi

exit $EXIT_CODE