<?php

namespace Helper;

use Codeception\Module;

class Acceptance extends Module
{
    const E2E_USER_EMAIL = 'e2e-integration-test@pyri.local';
    const TEST_TOKEN = 'test-jwt-token-for-puppeteer';

    private static $e2eUserId;
    private static $originalTestUserId;

    public function _beforeSuite($settings = [])
    {
        // Get/create E2E user
        $db = $this->getModule('Db');

        try {
            $user = $db->grabFromDatabase('users', 'id', ['email' => self::E2E_USER_EMAIL]);
            self::$e2eUserId = $user;
        } catch (\Exception $e) {
            // User doesn't exist, create it
            $db->haveInDatabase('users', [
                'email' => self::E2E_USER_EMAIL,
                'first_name' => 'E2E',
                'last_name' => 'Integration Test',
                'cognito_sub' => 'e2e-integration-cognito-sub',
                'role_id' => 1,
                'status' => 'active',
                'is_test_user' => 1
            ]);
            self::$e2eUserId = $db->grabFromDatabase('users', 'id', ['email' => self::E2E_USER_EMAIL]);
        }

        // Backup and modify .env
        $envFile = '/var/www/html/.env';
        $envContent = file_get_contents($envFile);
        if (preg_match('/TEST_USER_ID=(\d+)/', $envContent, $matches)) {
            self::$originalTestUserId = $matches[1];
        }
        $envContent = preg_replace('/TEST_USER_ID=\d+/', 'TEST_USER_ID=' . self::$e2eUserId, $envContent);
        file_put_contents($envFile, $envContent);

        codecept_debug("E2E user ID: " . self::$e2eUserId);
        codecept_debug("Original TEST_USER_ID backed up: " . self::$originalTestUserId);

        // Ensure E2E user has at least one parsed book for reading interface tests
        $this->ensureParsedBookExists();
    }

    public function _afterSuite()
    {
        // Restore .env
        if (self::$originalTestUserId) {
            $envFile = '/var/www/html/.env';
            $envContent = file_get_contents($envFile);
            $envContent = preg_replace('/TEST_USER_ID=\d+/', 'TEST_USER_ID=' . self::$originalTestUserId, $envContent);
            file_put_contents($envFile, $envContent);
            codecept_debug("Restored TEST_USER_ID to: " . self::$originalTestUserId);
        }
    }

    public function getE2EUserId(): int
    {
        return self::$e2eUserId;
    }

    public function setAuthTokens()
    {
        $webDriver = $this->getModule('WebDriver');
        $webDriver->amOnPage('/');
        $webDriver->executeJS(sprintf(
            "localStorage.setItem('pyri_auth_token', '%s');
             localStorage.setItem('pyri_user_id', '%d');
             sessionStorage.setItem('pyri_auth_token', '%s');
             sessionStorage.setItem('pyri_user_id', '%d');",
            self::TEST_TOKEN, self::$e2eUserId,
            self::TEST_TOKEN, self::$e2eUserId
        ));
    }

    /**
     * Dismiss any open alerts (useful for handling error popups during tests)
     */
    public function dismissAlerts(): void
    {
        $webDriver = $this->getModule('WebDriver');
        try {
            $webDriver->acceptPopup();
        } catch (\Exception $e) {
            // No alert present, continue
        }
    }

    public function getBookCountForUser(): int
    {
        $db = $this->getModule('Db');
        return (int) $db->grabNumRecords('user_book_access', ['user_id' => self::$e2eUserId]);
    }

    public function getNoteCountForBook(int $bookId): int
    {
        $db = $this->getModule('Db');
        return (int) $db->grabNumRecords('user_notes', [
            'user_id' => self::$e2eUserId,
            'book_id' => $bookId
        ]);
    }

    public function getProjectCountForUser(): int
    {
        $db = $this->getModule('Db');
        return (int) $db->grabNumRecords('writing_projects', ['user_id' => self::$e2eUserId]);
    }

    public function getParsedBookId(): ?int
    {
        // Get a parsed book for this user
        try {
            $pdo = $this->getPdo();

            // Fixed: parsing_status is in book_parsing_status table, not books table
            $stmt = $pdo->prepare("
                SELECT uba.book_id
                FROM user_book_access uba
                JOIN books b ON uba.book_id = b.id
                JOIN book_parsing_status bps ON b.id = bps.book_id
                WHERE uba.user_id = ?
                AND bps.parsing_status = 'completed'
                AND uba.deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute([self::$e2eUserId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            return $result ? (int) $result['book_id'] : null;
        } catch (\Exception $e) {
            codecept_debug("Error getting parsed book: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get the latest writing project ID for the E2E user
     */
    public function grabLatestProjectId(): ?int
    {
        try {
            $pdo = $this->getPdo();

            $stmt = $pdo->prepare("
                SELECT id
                FROM writing_projects
                WHERE user_id = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([self::$e2eUserId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            return $result ? (int) $result['id'] : null;
        } catch (\Exception $e) {
            codecept_debug("Error getting latest project: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Wrapper for Db module's grabFromDatabase
     */
    public function grabFromDatabase(string $table, string $column, array $criteria)
    {
        $db = $this->getModule('Db');
        return $db->grabFromDatabase($table, $column, $criteria);
    }

    /**
     * Get PDO connection for custom queries
     */
    private function getPdo(): \PDO
    {
        return new \PDO(
            'mysql:host=mysql;dbname=pyri',
            'root',
            'pyri_root_pw'
        );
    }

    /**
     * Require DSPy microservice to be running - FAIL test if not
     * @throws \Exception if microservice is not running
     */
    public function requireDspyMicroservice(): void
    {
        $ch = curl_init('http://pyri-ai:8001/health');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 0 || $error) {
            throw new \Exception('DSPy microservice is NOT running! Start it with: docker-compose -f docker-compose.claude.yml up -d. Error: ' . $error);
        }
        codecept_debug("DSPy microservice is running (HTTP {$httpCode})");
    }

    /**
     * Call DSPy inspectional-read endpoint
     * @param array $request Request data
     * @return array Response data
     */
    public function callDspyInspectionalRead(array $request): array
    {
        return $this->callDspyEndpoint('/dspy/inspectional-read', $request);
    }

    /**
     * Call DSPy analytical-read endpoint
     * @param array $request Request data
     * @return array Response data
     */
    public function callDspyAnalyticalRead(array $request): array
    {
        return $this->callDspyEndpoint('/dspy/analytical-read', $request, 120);
    }

    /**
     * Call DSPy adlerian-preread endpoint
     * @param array $request Request data
     * @return array Response data
     */
    public function callDspyAdlerianPreread(array $request): array
    {
        return $this->callDspyEndpoint('/dspy/adlerian-preread', $request, 300);
    }

    /**
     * Generic DSPy endpoint caller
     * @param string $endpoint
     * @param array $request
     * @param int $timeout
     * @return array
     */
    private function callDspyEndpoint(string $endpoint, array $request, int $timeout = 60): array
    {
        $ch = curl_init('http://pyri-ai:8001' . $endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($request));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("DSPy endpoint {$endpoint} failed: {$error}");
        }

        if ($httpCode >= 400) {
            $data = json_decode($response, true) ?? [];
            $errorMsg = $data['error']['message'] ?? $data['detail'] ?? 'Unknown error';
            throw new \Exception("DSPy endpoint {$endpoint} returned HTTP {$httpCode}: {$errorMsg}");
        }

        return json_decode($response, true) ?? [];
    }

    /**
     * Get count of user's intellectual domains
     */
    public function getIntellectualDomainCount(): int
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM user_intellectual_domains
            WHERE user_id = ? AND is_selected = 1
        ");
        $stmt->execute([self::$e2eUserId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Check if book was soft deleted
     */
    public function isBookSoftDeleted(int $bookId): bool
    {
        $pdo = $this->getPdo();
        $stmt = $pdo->prepare("
            SELECT deleted_at FROM user_book_access
            WHERE user_id = ? AND book_id = ?
        ");
        $stmt->execute([self::$e2eUserId, $bookId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result && $result['deleted_at'] !== null;
    }

    /**
     * Check if user has a parsed book (direct PDO query for use in _beforeSuite)
     */
    private function getParsedBookIdDirect(\PDO $pdo, int $userId): ?int
    {
        try {
            $stmt = $pdo->prepare("
                SELECT uba.book_id
                FROM user_book_access uba
                JOIN books b ON uba.book_id = b.id
                JOIN book_parsing_status bps ON b.id = bps.book_id
                WHERE uba.user_id = ?
                AND bps.parsing_status = 'completed'
                AND uba.deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result ? (int) $result['book_id'] : null;
        } catch (\Exception $e) {
            codecept_debug("Error checking for parsed book: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Import a book from Gutenberg for E2E testing
     * Uses a small, reliable book that parses quickly
     */
    private function importGutenbergBookForUser(int $userId): void
    {
        // Use "The Yellow Wallpaper" by Charlotte Perkins Gilman - small, fast to parse
        $gutenbergId = 1952;

        codecept_debug("Importing Gutenberg book ID {$gutenbergId} for user {$userId}...");

        // Call API endpoint to import
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'http://localhost/api/library---gutenberg-import');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['book_id' => $gutenbergId]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . self::TEST_TOKEN
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120); // 2 minute timeout for download + parse
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        codecept_debug("Gutenberg import response (HTTP {$httpCode}): " . substr($response, 0, 500));

        // Wait for parsing to complete (max 90 seconds)
        $pdo = $this->getPdo();
        $maxWait = 90;
        $waited = 0;

        while ($waited < $maxWait) {
            $stmt = $pdo->prepare("
                SELECT bps.parsing_status
                FROM book_parsing_status bps
                JOIN user_book_access uba ON bps.book_id = uba.book_id
                WHERE uba.user_id = ?
                AND uba.deleted_at IS NULL
                ORDER BY bps.id DESC
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $status = $stmt->fetchColumn();

            if ($status === 'completed') {
                codecept_debug("Book parsing completed successfully!");
                return;
            }
            if ($status === 'failed') {
                codecept_debug("Book parsing failed!");
                return;
            }

            codecept_debug("Waiting for parsing... status: " . ($status ?: 'unknown') . " ({$waited}s)");
            sleep(3);
            $waited += 3;
        }

        codecept_debug("Timeout waiting for book parsing after {$maxWait} seconds");
    }

    /**
     * Ensure E2E user has at least one parsed book for reading interface tests
     */
    public function ensureParsedBookExists(): void
    {
        $pdo = $this->getPdo();
        $parsedBookId = $this->getParsedBookIdDirect($pdo, self::$e2eUserId);

        if (!$parsedBookId) {
            codecept_debug("No parsed book found for E2E user, importing from Gutenberg...");
            $this->importGutenbergBookForUser(self::$e2eUserId);
        } else {
            codecept_debug("E2E user already has parsed book ID: {$parsedBookId}");
        }
    }

    // =========================================================================
    // LATTICE GRAPH SERVICE HELPERS
    // =========================================================================

    /**
     * Require Persona microservice to be running - FAIL test if not
     * @throws \Exception if microservice is not running
     */
    public function requirePersonaMicroservice(): void
    {
        $ch = curl_init('http://pyri-ai:8001/lattice/health');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 0 || $error) {
            throw new \Exception('Persona microservice is NOT running! Start it with: docker-compose -f docker-compose.journey2.yml up persona neo4j. Error: ' . $error);
        }
        codecept_debug("Persona microservice is running (HTTP {$httpCode})");
    }

    /**
     * Call Lattice debug API endpoint
     *
     * @param string $method HTTP method (GET, POST, DELETE)
     * @param string $action API action
     * @param array $params Query params for GET/DELETE, or body for POST
     * @return array Response data
     * @throws \Exception on failure
     */
    public function callLatticeApi(string $method, string $action, array $params = []): array
    {
        // Build URL
        $baseUrl = 'http://localhost/api/_lattice.php';

        if ($method === 'GET' || $method === 'DELETE') {
            $params['action'] = $action;
            $url = $baseUrl . '?' . http_build_query($params);
            $body = null;
        } else {
            $url = $baseUrl . '?action=' . urlencode($action);
            $body = json_encode($params);
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . self::TEST_TOKEN,
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("Lattice API call failed: {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode >= 400) {
            $errorMsg = $data['message'] ?? $data['error'] ?? 'Unknown error';
            throw new \Exception("Lattice API error (HTTP {$httpCode}): {$errorMsg}");
        }

        return $data ?? [];
    }

    /**
     * Call Lattice API directly via Persona service (bypassing PHP proxy)
     *
     * @param string $method HTTP method
     * @param string $endpoint API endpoint path (e.g., /users/{user_id}/lattice)
     * @param array|null $body Request body for POST/PUT
     * @return array Response data
     */
    public function callLatticeApiDirect(string $method, string $endpoint, ?array $body = null): array
    {
        $url = 'http://pyri-ai:8001' . $endpoint;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        } elseif ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            if ($body) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("Direct Lattice API call failed: {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode >= 400) {
            $errorMsg = $data['detail'] ?? $data['message'] ?? 'Unknown error';
            throw new \Exception("Direct Lattice API error (HTTP {$httpCode}): {$errorMsg}");
        }

        return $data ?? [];
    }
}
