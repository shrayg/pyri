<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

// Function to generate Gutenberg mapping for custom intellectual domains using database
function generateGutenbergMapping($customDomain) {
    global $dblink;
    
    $domainLower = strtolower(trim($customDomain));
    
    try {
        // First, try to find direct matches in topic names or descriptions
        $query = "
            SELECT topic_key, topic_name, description, 
                   CASE 
                       WHEN LOWER(topic_name) LIKE ? THEN 3
                       WHEN LOWER(description) LIKE ? THEN 2
                       WHEN LOWER(topic_key) LIKE ? THEN 1
                       ELSE 0
                   END as relevance_score
            FROM gutenberg_topics 
            WHERE is_active = 1 
                AND (LOWER(topic_name) LIKE ? 
                     OR LOWER(description) LIKE ? 
                     OR LOWER(topic_key) LIKE ?)
            ORDER BY relevance_score DESC, sort_order ASC
            LIMIT 3
        ";
        
        $searchPattern = "%{$domainLower}%";
        $stmt = mysqli_prepare($dblink, $query);
        mysqli_stmt_bind_param($stmt, 'ssssss', 
            $searchPattern, $searchPattern, $searchPattern, 
            $searchPattern, $searchPattern, $searchPattern
        );
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $matches = [];
        while ($row = mysqli_fetch_assoc($result)) {
            if ($row['relevance_score'] > 0) {
                $matches[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
        
        // If we found good matches, return the best one
        if (!empty($matches)) {
            return $matches[0]['topic_key'];
        }
        
        // If no direct matches, try semantic matching based on keywords
        $keywordMappings = [
            // Technology and Engineering
            ['keywords' => ['engineering', 'computer', 'programming', 'software', 'tech', 'digital', 'coding', 'development', 'IT', 'cybersecurity', 'robotics', 'AI', 'artificial intelligence', 'machine learning', 'data science'], 'mapping' => 'technology'],
            
            // Natural Sciences  
            ['keywords' => ['biology', 'chemistry', 'physics', 'geology', 'astronomy', 'botany', 'zoology', 'genetics', 'ecology', 'biochemistry', 'quantum', 'molecular', 'organic', 'inorganic', 'environmental', 'environment', 'climate', 'nature', 'natural'], 'mapping' => 'science'],
            
            // Medical and Health
            ['keywords' => ['medicine', 'medical', 'health', 'nursing', 'pharmacy', 'anatomy', 'physiology', 'pathology', 'surgery', 'therapy', 'clinical', 'epidemiology'], 'mapping' => 'medicine'],
            
            // Arts and Creative
            ['keywords' => ['art', 'music', 'design', 'creative', 'painting', 'sculpture', 'drawing', 'photography', 'film', 'cinema', 'theater', 'dance', 'crafts', 'visual arts', 'fine arts'], 'mapping' => 'art'],
            
            // Literature and Language
            ['keywords' => ['literature', 'writing', 'poetry', 'novels', 'linguistics', 'language', 'grammar', 'rhetoric', 'creative writing', 'journalism', 'media'], 'mapping' => 'literature'],
            
            // Social Sciences
            ['keywords' => ['sociology', 'anthropology', 'social', 'culture', 'society', 'criminology', 'social work', 'gender studies', 'ethnic studies', 'cultural studies'], 'mapping' => 'sociology'],
            
            // Historical
            ['keywords' => ['archaeology', 'ancient', 'medieval', 'historical', 'civilization', 'heritage', 'antiquity', 'paleontology', 'genealogy', 'archives'], 'mapping' => 'history'],
            
            // Psychology
            ['keywords' => ['psychology', 'psychiatric', 'mental health', 'counseling', 'behavioral', 'cognitive', 'developmental', 'social psychology'], 'mapping' => 'psychology'],
            
            // Philosophy and Ethics
            ['keywords' => ['ethics', 'moral', 'ethical', 'philosophical', 'metaphysics', 'epistemology', 'logic', 'existential', 'spiritual', 'religious studies'], 'mapping' => 'philosophy'],
            
            // Business and Economics
            ['keywords' => ['business', 'economics', 'finance', 'marketing', 'management', 'entrepreneurship', 'accounting', 'commerce', 'trade', 'industry'], 'mapping' => 'economics'],
            
            // Education
            ['keywords' => ['education', 'teaching', 'pedagogy', 'curriculum', 'learning', 'academic', 'educational', 'instruction', 'training'], 'mapping' => 'education'],
            
            // Law
            ['keywords' => ['law', 'legal', 'jurisprudence', 'constitutional', 'criminal law', 'civil law', 'contract', 'tort', 'litigation', 'judicial'], 'mapping' => 'law']
        ];
        
        // Check each keyword mapping
        foreach ($keywordMappings as $mapping) {
            foreach ($mapping['keywords'] as $keyword) {
                if (strpos($domainLower, $keyword) !== false) {
                    // Verify this topic exists in our database
                    $verifyQuery = "SELECT topic_key FROM gutenberg_topics WHERE topic_key = ? AND is_active = 1 LIMIT 1";
                    $verifyStmt = mysqli_prepare($dblink, $verifyQuery);
                    mysqli_stmt_bind_param($verifyStmt, 's', $mapping['mapping']);
                    mysqli_stmt_execute($verifyStmt);
                    $verifyResult = mysqli_stmt_get_result($verifyStmt);
                    
                    if (mysqli_fetch_assoc($verifyResult)) {
                        mysqli_stmt_close($verifyStmt);
                        return $mapping['mapping'];
                    }
                    mysqli_stmt_close($verifyStmt);
                }
            }
        }
        
        // Fallback: return the most general topic that exists
        $fallbackQuery = "SELECT topic_key FROM gutenberg_topics WHERE topic_key IN ('philosophy', 'science', 'history', 'literature') AND is_active = 1 ORDER BY sort_order ASC LIMIT 1";
        $fallbackResult = mysqli_query($dblink, $fallbackQuery);
        if ($fallbackRow = mysqli_fetch_assoc($fallbackResult)) {
            return $fallbackRow['topic_key'];
        }
        
        // Ultimate fallback
        return 'philosophy';
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, 'Error in generateGutenbergMapping: ' . $e->getMessage(), 'API');
        // Fallback to a safe default
        return 'philosophy';
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // GET: Retrieve onboarding form data (default domains and user's current selections)
        
        // Load default intellectual domains with is_common flag
        $defaultDomains = sqlSelect("
            SELECT id, domain_name, domain_icon, description, gutenberg_topic_ids, is_common 
            FROM default_intellectual_domains 
            WHERE is_active = 1 
            ORDER BY sort_order, domain_name
        ");
        
        // Load user's existing selected domains with default_domain_id
        // Custom domains will have NULL default_domain_id
        $userDomains = sqlSelect("
            SELECT uid.domain_name, uid.is_default, uid.is_selected, 
                   dd.id as default_domain_id,
                   CASE WHEN dd.id IS NULL AND uid.is_default = 0 THEN 1 ELSE 0 END as is_custom
            FROM user_intellectual_domains uid
            LEFT JOIN default_intellectual_domains dd ON uid.domain_name = dd.domain_name
            WHERE uid.user_id = ? AND uid.is_selected = 1
            ORDER BY uid.is_default DESC, uid.domain_name
        ", 'i', [$userId]);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'default_domains' => $defaultDomains,
                'user_domains' => $userDomains
            ]
        ]);
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // POST: Complete onboarding by saving user's selected intellectual domains
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new Exception('Invalid JSON input');
        }
        
        // Validate required fields - support both formats
        $domains = [];
        if (isset($input['intellectual_domains']) && is_array($input['intellectual_domains'])) {
            // New format with detailed domain objects
            $domains = $input['intellectual_domains'];
        } elseif (isset($input['domains']) && is_array($input['domains'])) {
            // Old format with simple domain names
            foreach ($input['domains'] as $domain) {
                $domains[] = ['name' => $domain];
            }
        } else {
            throw new Exception('Domains array is required');
        }
        
        if (empty($domains)) {
            throw new Exception('At least one domain must be selected');
        }
        
        // Begin transaction for onboarding completion (domains + profile + activity log + mappings)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            $insertedDomains = 0;
            $validDomains = [];
            
            // Validate domains before processing
            foreach ($domains as $domain) {
                if (is_array($domain)) {
                    $domainName = trim($domain['name'] ?? '');
                } else {
                    $domainName = trim($domain);
                }
                
                if (empty($domainName)) {
                    continue;
                }
                
                if (strlen($domainName) > 100) {
                    throw new Exception('Domain name too long: ' . $domainName);
                }
                
                $validDomains[] = $domain;
            }
            
            if (empty($validDomains)) {
                throw new Exception('No valid domains provided');
            }
            
            // First, remove all existing user domains for this user
            $deletedCount = sqlQuery("DELETE FROM user_intellectual_domains WHERE user_id = ?", 'i', [$userId]);
            flog(LEVEL_DEBUG, "Removed $deletedCount existing domains for user $userId", 'onboarding');

            // Clear knowledge_areas_flags in AI companion settings to avoid duplicates
            // Onboarding domains will be the single source of truth
            sqlQuery("UPDATE user_ai_companion_settings SET knowledge_areas_flags = 0 WHERE user_id = ?", 'i', [$userId]);
            flog(LEVEL_DEBUG, "Cleared knowledge_areas_flags for user $userId", 'onboarding');
            
            // Get all default domains for validation and topic ID lookup
            $defaultDomainsData = sqlSelect("SELECT id, domain_name, gutenberg_topic_ids FROM default_intellectual_domains WHERE is_active = 1");
            $defaultDomainMap = [];
            foreach ($defaultDomainsData as $dd) {
                $defaultDomainMap[$dd['id']] = $dd;
                $defaultDomainMap[$dd['domain_name']] = $dd;
            }
            
            // Insert new user domains with validation
            foreach ($validDomains as $domain) {
                if (is_array($domain)) {
                    // New format with id and name
                    $domainId = isset($domain['id']) ? intval($domain['id']) : null;
                    $domainName = trim($domain['name']);
                    $isCustom = isset($domain['isCustom']) ? $domain['isCustom'] : false;
                } else {
                    // Old format - simple string
                    $domainName = trim($domain);
                    $domainId = null;
                    $isCustom = false;
                }
                
                // Determine if this is a default domain
                $isDefault = 0;
                if ($domainId && isset($defaultDomainMap[$domainId])) {
                    $isDefault = 1;
                } elseif (!$isCustom && isset($defaultDomainMap[$domainName])) {
                    $isDefault = 1;
                }
                
                $insertId = sqlQuery(
                    "INSERT INTO user_intellectual_domains (user_id, domain_name, is_default, is_selected, created_at, updated_at) VALUES (?, ?, ?, 1, NOW(), NOW())",
                    'isi',
                    [$userId, $domainName, $isDefault]
                );
                
                if ($insertId) {
                    $insertedDomains++;
                }
            }
            
            if ($insertedDomains === 0) {
                throw new Exception('Failed to save any intellectual domains');
            }
            
            // Update profile completion with validation
            $currentProfileResult = sqlSelect1("SELECT profile_completion FROM users WHERE id = ?", 'i', [$userId]);
            $currentCompletion = $currentProfileResult ? intval($currentProfileResult['profile_completion']) : 0;
            $newCompletion = min($currentCompletion + 20, 100);
            
            // Execute the UPDATE and check if user exists (not using sqlQuery return value for UPDATE)
            try {
                sqlQuery("UPDATE users SET profile_completion = ?, updated_at = NOW() WHERE id = ?", 'ii', [$newCompletion, $userId]);
                
                // Verify the update worked by checking if user still exists
                $userCheck = sqlSelect1("SELECT id FROM users WHERE id = ?", 'i', [$userId]);
                if (!$userCheck) {
                    throw new Exception('User not found - cannot update profile completion');
                }
            } catch (Exception $e) {
                throw new Exception('Failed to update profile completion: ' . $e->getMessage());
            }
            
            // Log activity with detailed information
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            $description = "User completed onboarding with $insertedDomains selected domains (profile: {$currentCompletion}% → {$newCompletion}%)";
            
            $activityId = sqlQuery(
                "INSERT INTO user_activity_log (user_id, action, description, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                'issss',
                [$userId, 'onboarding_completed', $description, $ipAddress, $userAgent]
            );
            
            if (!$activityId) {
                throw new Exception('Failed to log onboarding activity');
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
            flog(LEVEL_INFO, "Onboarding completed for user $userId: $insertedDomains domains, profile completion: {$newCompletion}%", 'onboarding');

            // Get Gutenberg mappings for all selected domains
            $selectedDomains = [];
            $gutenbergMappings = [];
            
            if (!empty($domains)) {
                foreach ($domains as $domain) {
                    if (is_array($domain)) {
                        $domainId = isset($domain['id']) ? $domain['id'] : null;
                        $domainName = trim($domain['name']);
                        $gutenbergTopicIds = isset($domain['gutenberg_topic_ids']) ? $domain['gutenberg_topic_ids'] : [];
                    } else {
                        $domainName = trim($domain);
                        $domainId = null;
                        $gutenbergTopicIds = [];
                    }
                    
                    if (empty($domainName)) continue;
                    
                    $selectedDomains[] = $domainName;
                    
                    // First check if we already have topic IDs from the frontend
                    if (!empty($gutenbergTopicIds)) {
                        // Use topic IDs provided by frontend - ensure it's an array
                        $topicIds = is_array($gutenbergTopicIds) ? $gutenbergTopicIds : (is_string($gutenbergTopicIds) ? json_decode($gutenbergTopicIds, true) : []);
                        if (is_array($topicIds)) {
                            foreach ($topicIds as $topicId) {
                                $topicData = sqlSelect1(
                                    "SELECT topic_key FROM gutenberg_topics WHERE id = ? AND is_active = 1",
                                    'i',
                                    [$topicId]
                                );
                                if ($topicData) {
                                    $gutenbergMappings[] = $topicData['topic_key'];
                                }
                            }
                        }
                    } elseif ($domainId && isset($defaultDomainMap[$domainId])) {
                        // Use topic IDs from default domain by ID
                        $topicIdsJson = $defaultDomainMap[$domainId]['gutenberg_topic_ids'];
                        $topicIds = is_string($topicIdsJson) ? json_decode($topicIdsJson, true) : $topicIdsJson;
                        if (is_array($topicIds)) {
                            foreach ($topicIds as $topicId) {
                                $topicData = sqlSelect1(
                                    "SELECT topic_key FROM gutenberg_topics WHERE id = ? AND is_active = 1",
                                    'i',
                                    [$topicId]
                                );
                                if ($topicData) {
                                    $gutenbergMappings[] = $topicData['topic_key'];
                                }
                            }
                        }
                    } elseif (isset($defaultDomainMap[$domainName])) {
                        // Use topic IDs from default domain by name
                        $topicIdsJson = $defaultDomainMap[$domainName]['gutenberg_topic_ids'];
                        $topicIds = is_string($topicIdsJson) ? json_decode($topicIdsJson, true) : $topicIdsJson;
                        if (is_array($topicIds)) {
                            foreach ($topicIds as $topicId) {
                                $topicData = sqlSelect1(
                                    "SELECT topic_key FROM gutenberg_topics WHERE id = ? AND is_active = 1",
                                    'i',
                                    [$topicId]
                                );
                                if ($topicData) {
                                    $gutenbergMappings[] = $topicData['topic_key'];
                                }
                            }
                        }
                    } else {
                        // Custom domain - generate intelligent mapping
                        $mapping = generateGutenbergMapping($domainName);
                        if (!empty($mapping)) {
                            $gutenbergMappings[] = $mapping;
                        }
                    }
                }
                
                // Remove duplicates and create search strategy
                $gutenbergMappings = array_unique($gutenbergMappings);
            }

            // User profile sync removed - pyri-chat is deprecated
            // MySQL is the system of record

            echo json_encode([
                'success' => true,
                'message' => 'Onboarding completed successfully',
                'selected_domains' => $selectedDomains,
                'gutenberg_mappings' => $gutenbergMappings,
                // Keep backward compatibility
                'selected_domain' => !empty($selectedDomains) ? $selectedDomains[0] : '',
                'gutenberg_search' => !empty($gutenbergMappings) ? $gutenbergMappings[0] : ''
            ]);
            
        } catch (Exception $e) {
            // Rollback transaction on any error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Failed to complete onboarding for user $userId: " . $e->getMessage(), 'onboarding');
            throw $e;
        }
    } else {
        throw new Exception('Method not allowed');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

?>