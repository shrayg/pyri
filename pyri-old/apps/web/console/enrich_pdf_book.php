#!/usr/bin/env php
<?php
/**
 * Enrich PDF books with fast metadata + cover generation (Poppler-based).
 *
 * This intentionally avoids smalot/pdfparser (which can OOM on large PDFs) and
 * focuses on what the UI needs: title/author + cover_image in `books`.
 *
 * Usage:
 *   php console/enrich_pdf_book.php --book-id=26
 *   php console/enrich_pdf_book.php --all-missing
 */
if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require_once __DIR__ . '/../config/config.inc.php';

$options = getopt('', ['book-id:', 'all-missing', 'help']);
if (isset($options['help']) || (!isset($options['book-id']) && !isset($options['all-missing']))) {
    echo "Usage:\n";
    echo "  php console/enrich_pdf_book.php --book-id=<id>\n";
    echo "  php console/enrich_pdf_book.php --all-missing\n";
    exit(0);
}

function pdo(): PDO {
    return new PDO(
        "mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE,
        MYSQL_USERNAME,
        MYSQL_PASSWORD,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function absBookPath(string $relativeOrAbs): string {
    if (isset($relativeOrAbs[0]) && $relativeOrAbs[0] === '/') {
        return $relativeOrAbs;
    }
    return realpath(__DIR__ . '/../' . $relativeOrAbs) ?: (__DIR__ . '/../' . $relativeOrAbs);
}

function hasCmd(string $cmd): bool {
    $out = shell_exec('which ' . escapeshellarg($cmd) . ' 2>/dev/null');
    return is_string($out) && trim($out) !== '';
}

function parsePdfInfo(string $filePath): array {
    $meta = ['title' => '', 'author' => '', 'pages' => null];
    if (!hasCmd('pdfinfo')) return $meta;

    $cmd = 'pdfinfo ' . escapeshellarg($filePath) . ' 2>/dev/null';
    $out = shell_exec($cmd);
    if (!is_string($out) || trim($out) === '') return $meta;

    foreach (explode("\n", $out) as $line) {
        if (preg_match('/^Title:\\s*(.*)$/i', $line, $m)) {
            $meta['title'] = trim($m[1]);
        } elseif (preg_match('/^Author:\\s*(.*)$/i', $line, $m)) {
            $meta['author'] = trim($m[1]);
        } elseif (preg_match('/^Pages:\\s*(\\d+)$/i', $line, $m)) {
            $meta['pages'] = (int)$m[1];
        }
    }
    return $meta;
}

function generateCover(string $filePath, int $bookId): ?string {
    if ($bookId <= 0) return null;
    if (!hasCmd('pdftoppm')) return null;

    $coversDir = BOOKS_BASE_DIR . '/covers';
    if (!is_dir($coversDir)) {
        if (!mkdir($coversDir, 0777, true)) {
            flog(LEVEL_WARNING, "Failed to create covers directory: $coversDir", 'PARSING');
            return null;
        }
        chmod($coversDir, 0777);
    }

    $tmpPrefix = rtrim(sys_get_temp_dir(), '/') . "/pyri_pdf_cover_{$bookId}_" . uniqid();
    $cmd = sprintf(
        'pdftoppm -f 1 -l 1 -singlefile -jpeg -scale-to-x 400 %s %s 2>/dev/null',
        escapeshellarg($filePath),
        escapeshellarg($tmpPrefix)
    );
    shell_exec($cmd);

    $jpgPath = $tmpPrefix . '.jpg';
    if (!file_exists($jpgPath) || filesize($jpgPath) <= 0) {
        return null;
    }

    $finalName = "book_{$bookId}_cover.jpg";
    $finalAbs = $coversDir . '/' . $finalName;
    $finalRel = "books/covers/{$finalName}";

    if (!rename($jpgPath, $finalAbs)) {
        // Cross-filesystem rename failed, fall back to copy+delete
        $data = file_get_contents($jpgPath);
        if (!unlink($jpgPath)) {
            flog(LEVEL_WARNING, "Failed to delete temp cover file: $jpgPath", 'PARSING');
        }
        if (!$data) {
            flog(LEVEL_WARNING, "Failed to read temp cover file: $jpgPath", 'PARSING');
            return null;
        }
        if (file_put_contents($finalAbs, $data) === false) {
            flog(LEVEL_WARNING, "Failed to write cover to: $finalAbs", 'PARSING');
            return null;
        }
    }

    if (!chmod($finalAbs, 0666)) {
        flog(LEVEL_WARNING, "Failed to chmod cover file: $finalAbs", 'PARSING');
    }
    return $finalRel;
}

function enrichOne(PDO $db, int $bookId): void {
    $stmt = $db->prepare("SELECT id, title, author, cover_image, format, file_path FROM books WHERE id = ?");
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();
    if (!$book) {
        echo "Book {$bookId}: not found\n";
        return;
    }
    if (($book['format'] ?? '') !== 'pdf') {
        echo "Book {$bookId}: skipped (format={$book['format']})\n";
        return;
    }

    $filePath = absBookPath((string)$book['file_path']);
    if (!file_exists($filePath)) {
        echo "Book {$bookId}: missing file {$filePath}\n";
        return;
    }

    $pdfInfo = parsePdfInfo($filePath);
    $newTitle = trim((string)$book['title']);
    $newAuthor = trim((string)$book['author']);
    $newCover = $book['cover_image'];

    if ($newTitle === '' && $pdfInfo['title'] !== '') {
        $newTitle = $pdfInfo['title'];
    }
    if (($newAuthor === '' || strtolower($newAuthor) === 'unknown author') && $pdfInfo['author'] !== '') {
        $newAuthor = $pdfInfo['author'];
    }
    if ($newAuthor === '') {
        $newAuthor = 'Unknown Author';
    }

    if (empty($newCover)) {
        $coverRel = generateCover($filePath, $bookId);
        if ($coverRel) {
            $newCover = $coverRel;
        }
    }

    $upd = $db->prepare("UPDATE books SET title = ?, author = ?, cover_image = COALESCE(?, cover_image) WHERE id = ?");
    $upd->execute([$newTitle, $newAuthor, $newCover, $bookId]);

    echo "Book {$bookId}: title=" . json_encode($newTitle) . " author=" . json_encode($newAuthor) . " cover=" . json_encode($newCover) . "\n";
}

$db = pdo();

if (isset($options['book-id'])) {
    enrichOne($db, (int)$options['book-id']);
    exit(0);
}

// all-missing
$stmt = $db->query("SELECT id FROM books WHERE format='pdf' AND (cover_image IS NULL OR cover_image = '' OR author IS NULL OR author = '') ORDER BY id DESC");
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
foreach ($ids as $id) {
    enrichOne($db, (int)$id);
}

