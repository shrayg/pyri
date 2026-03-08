#!/usr/bin/env php
<?php
/**
 * Cleanup Duplicate and Overlapping Highlights
 *
 * This script finds and removes duplicate or overlapping highlights from the database,
 * keeping only the longest highlight in each overlap group.
 *
 * Usage:
 *   php console/cleanup_duplicate_highlights.php [--user-id=N] [--book-id=N] [--dry-run] [--verbose]
 *
 * Options:
 *   --user-id=N    Only process highlights for specific user ID
 *   --book-id=N    Only process highlights for specific book ID
 *   --dry-run      Show what would be deleted without actually deleting
 *   --verbose      Show detailed output
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

// Parse command line arguments
$options = getopt('', ['user-id:', 'book-id:', 'dry-run', 'verbose', 'help']);

if (isset($options['help'])) {
    echo "Usage: php console/cleanup_duplicate_highlights.php [OPTIONS]\n\n";
    echo "Options:\n";
    echo "  --user-id=N    Only process highlights for specific user ID\n";
    echo "  --book-id=N    Only process highlights for specific book ID\n";
    echo "  --dry-run      Show what would be deleted without actually deleting\n";
    echo "  --verbose      Show detailed output\n";
    echo "  --help         Show this help message\n\n";
    echo "Example:\n";
    echo "  php console/cleanup_duplicate_highlights.php --user-id=18 --book-id=15 --dry-run\n";
    exit(0);
}

$userId = isset($options['user-id']) ? (int)$options['user-id'] : null;
$bookId = isset($options['book-id']) ? (int)$options['book-id'] : null;
$dryRun = isset($options['dry-run']);
$verbose = isset($options['verbose']);

// Setup PDO connection
global $dblink;
$pdo = new PDO(
    "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
    DB_USER,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

flog(LEVEL_INFO, "Starting cleanup of duplicate/overlapping highlights", 'CLEANUP');
echo "=== Cleanup Duplicate and Overlapping Highlights ===\n";
echo "Mode: " . ($dryRun ? "DRY RUN (no changes will be made)" : "LIVE (will delete duplicates)") . "\n";
if ($userId) echo "User ID filter: $userId\n";
if ($bookId) echo "Book ID filter: $bookId\n";
echo "\n";

// Build WHERE clause for filtering
$whereConditions = [];
$params = [];

if ($userId) {
    $whereConditions[] = "h1.user_id = ?";
    $params[] = $userId;
}
if ($bookId) {
    $whereConditions[] = "h1.book_id = ?";
    $params[] = $bookId;
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

// Step 1: Find all overlapping highlight groups
echo "Step 1: Finding overlapping highlights...\n";

$overlapQuery = "
    SELECT
        h1.id as id1,
        h1.user_id,
        h1.book_id,
        h1.chapter_number,
        h1.selected_text as text1,
        h1.character_start as start1,
        h1.character_end as end1,
        CHAR_LENGTH(h1.selected_text) as len1,
        h2.id as id2,
        h2.selected_text as text2,
        h2.character_start as start2,
        h2.character_end as end2,
        CHAR_LENGTH(h2.selected_text) as len2
    FROM highlights h1
    JOIN highlights h2 ON
        h1.user_id = h2.user_id AND
        h1.book_id = h2.book_id AND
        h1.chapter_number = h2.chapter_number AND
        h1.id < h2.id AND
        h1.character_start < h2.character_end AND
        h2.character_start < h1.character_end
    $whereClause
    ORDER BY h1.user_id, h1.book_id, h1.chapter_number, h1.character_start
";

$stmt = $pdo->prepare($overlapQuery);
$stmt->execute($params);
$overlaps = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Found " . count($overlaps) . " overlapping highlight pairs\n\n";

if (empty($overlaps)) {
    echo "No overlapping highlights found. Database is clean!\n";
    flog(LEVEL_INFO, "No overlapping highlights found", 'CLEANUP');
    exit(0);
}

// Step 2: Group overlaps and determine which to keep
$toDelete = [];
$toKeep = [];
$processedPairs = [];

foreach ($overlaps as $overlap) {
    // Create a unique key for this pair (order doesn't matter)
    $pairKey = min($overlap['id1'], $overlap['id2']) . '-' . max($overlap['id1'], $overlap['id2']);

    if (isset($processedPairs[$pairKey])) {
        continue; // Already processed this pair
    }
    $processedPairs[$pairKey] = true;

    // Determine which highlight to keep (longest one)
    if ($overlap['len1'] > $overlap['len2']) {
        // Keep id1, delete id2
        $keepId = $overlap['id1'];
        $deleteId = $overlap['id2'];
        $keepText = $overlap['text1'];
        $deleteText = $overlap['text2'];
        $keepLen = $overlap['len1'];
        $deleteLen = $overlap['len2'];
    } elseif ($overlap['len2'] > $overlap['len1']) {
        // Keep id2, delete id1
        $keepId = $overlap['id2'];
        $deleteId = $overlap['id1'];
        $keepText = $overlap['text2'];
        $deleteText = $overlap['text1'];
        $keepLen = $overlap['len2'];
        $deleteLen = $overlap['len1'];
    } else {
        // Same length, keep the older one (lower ID)
        $keepId = $overlap['id1'];
        $deleteId = $overlap['id2'];
        $keepText = $overlap['text1'];
        $deleteText = $overlap['text2'];
        $keepLen = $overlap['len1'];
        $deleteLen = $overlap['len2'];
    }

    $toDelete[$deleteId] = [
        'id' => $deleteId,
        'user_id' => $overlap['user_id'],
        'book_id' => $overlap['book_id'],
        'chapter' => $overlap['chapter_number'],
        'text' => $deleteText,
        'length' => $deleteLen,
        'replaced_by' => $keepId
    ];

    $toKeep[$keepId] = [
        'id' => $keepId,
        'text' => $keepText,
        'length' => $keepLen
    ];

    if ($verbose) {
        echo "Overlap in User {$overlap['user_id']}, Book {$overlap['book_id']}, Chapter {$overlap['chapter_number']}:\n";
        echo "  KEEP:   ID $keepId (length: $keepLen) - " . mb_substr($keepText, 0, 60) . "...\n";
        echo "  DELETE: ID $deleteId (length: $deleteLen) - " . mb_substr($deleteText, 0, 60) . "...\n";
        echo "\n";
    }
}

echo "\nStep 2: Summary\n";
echo "Total highlights to DELETE: " . count($toDelete) . "\n";
echo "Total highlights to KEEP:   " . count($toKeep) . "\n\n";

if ($dryRun) {
    echo "=== DRY RUN MODE - No changes will be made ===\n\n";

    if ($verbose && !empty($toDelete)) {
        echo "Highlights that WOULD BE deleted:\n";
        foreach ($toDelete as $highlight) {
            echo sprintf(
                "  ID %d (User %d, Book %d, Ch %d, %d chars) - %s... [replaced by ID %d]\n",
                $highlight['id'],
                $highlight['user_id'],
                $highlight['book_id'],
                $highlight['chapter'],
                $highlight['length'],
                mb_substr($highlight['text'], 0, 50),
                $highlight['replaced_by']
            );
        }
    }

    echo "\nTo actually delete these highlights, run without --dry-run flag\n";
    exit(0);
}

// Step 3: Delete overlapping highlights (keep longest)
echo "Step 3: Deleting shorter/duplicate highlights...\n";

$pdo->beginTransaction();

try {
    $deletedCount = 0;

    foreach ($toDelete as $highlight) {
        // Delete the highlight
        $deleteStmt = $pdo->prepare("DELETE FROM highlights WHERE id = ?");
        $deleteStmt->execute([$highlight['id']]);

        $deletedCount++;

        flog(LEVEL_INFO, "Deleted overlapping highlight {$highlight['id']} (replaced by {$highlight['replaced_by']})", 'CLEANUP');

        if ($verbose) {
            echo "  Deleted highlight {$highlight['id']} (replaced by {$highlight['replaced_by']})\n";
        }
    }

    $pdo->commit();

    echo "\n=== Cleanup Complete ===\n";
    echo "Successfully deleted $deletedCount overlapping highlights\n";
    flog(LEVEL_INFO, "Cleanup complete: deleted $deletedCount overlapping highlights", 'CLEANUP');

} catch (Exception $e) {
    $pdo->rollBack();
    echo "\nERROR: " . $e->getMessage() . "\n";
    flog(LEVEL_ERROR, "Cleanup failed: " . $e->getMessage(), 'CLEANUP');
    exit(1);
}

echo "\nDone!\n";
?>
