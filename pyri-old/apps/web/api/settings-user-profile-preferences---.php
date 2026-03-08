<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once('../vendor/autoload.php');

use libphonenumber\PhoneNumberUtil;
use libphonenumber\NumberParseException;

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get comprehensive user profile data for the settings page
        $user = sqlSelect1("SELECT id, first_name, last_name, email, avatar, sso_provider, sso_account FROM users WHERE id = ?", 'i', [$userId]);
        
        if (!$user) {
            throw new Exception('User not found');
        }
        
        // Get user profile details
        $profile = sqlSelect1("SELECT phone, address, city, state, postal_code, country, location_id FROM user_profiles WHERE user_id = ?", 'i', [$userId]);
        
        // Get cognitive preferences
        $cognitivePrefs = sqlSelect1("SELECT preferences_flags FROM user_cognitive_preferences WHERE user_id = ?", 'i', [$userId]);
        
        // Get location name if available
        $locationName = null;
        if ($profile && $profile['location_id']) {
            $location = sqlSelect1("SELECT country_name FROM locations WHERE id = ?", 'i', [$profile['location_id']]);
            if ($location) {
                $locationName = $location['country_name'];
            }
        }
        
        // Get all locations for dropdown
        $locations = sqlSelect("SELECT id, country_name FROM locations ORDER BY country_name");
        
        // Get cognitive preference flags
        $cognitiveFlags = sqlSelect("SELECT flag_name, bit_value, description FROM cognitive_preference_flags ORDER BY bit_value");
        
        $response = array(
            'user' => array(
                'id' => $user['id'],
                'firstName' => $user['first_name'],
                'lastName' => $user['last_name'],
                'fullName' => $user['first_name'] . ' ' . $user['last_name'],
                'email' => $user['email'],
                'avatar' => $user['avatar'] ? '/api/_user-avatar?user_id=' . $userId : 'assets/images/profile/user.png',
                'hasSso' => !empty($user['sso_provider']),
                'ssoProvider' => $user['sso_provider'],
                'ssoAccount' => $user['sso_account']
            ),
            'profile' => array(
                'phone' => $profile ? $profile['phone'] : '',
                'address' => $profile ? $profile['address'] : '',
                'city' => $profile ? $profile['city'] : '',
                'state' => $profile ? $profile['state'] : '',
                'postalCode' => $profile ? $profile['postal_code'] : '',
                'country' => $profile ? $profile['country'] : '',
                'locationId' => $profile ? $profile['location_id'] : null,
                'locationName' => $locationName
            ),
            'cognitivePreferences' => array(
                'flags' => $cognitivePrefs ? (int)$cognitivePrefs['preferences_flags'] : 0
            ),
            'options' => array(
                'locations' => $locations,
                'cognitiveFlags' => $cognitiveFlags
            )
        );

        // Log the API request
        if (defined('DEBUG') && DEBUG) {
            flog(LEVEL_DEBUG, 'API Request: GET /api/settings-user-profile-preferences - User ID: ' . $userId, 'API');
        }

        http_response_code(200);
        echo json_encode($response);
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Handle different types of POST requests based on action parameter
        $action = $_GET['action'] ?? 'update-profile';
        
        if ($action === 'export-data') {
            // Handle data export
            $input = json_decode(file_get_contents('php://input'), true);
            
            $format = $input['format'] ?? 'json';
            $scope = $input['scope'] ?? array('highlights', 'notes', 'insights');
            
            // Mock data for now as per requirements
            $exportData = array(
                'user' => array(
                    'name' => 'John Doe',
                    'email' => 'john.doe@example.com',
                    'exportDate' => date('Y-m-d H:i:s')
                ),
                'highlights' => array(
                    array('book' => 'Sample Book 1', 'text' => 'This is a sample highlight', 'date' => '2024-01-15'),
                    array('book' => 'Sample Book 2', 'text' => 'Another sample highlight', 'date' => '2024-01-20')
                ),
                'notes' => array(
                    array('book' => 'Sample Book 1', 'note' => 'This is a sample note', 'date' => '2024-01-16'),
                    array('book' => 'Sample Book 2', 'note' => 'Another sample note', 'date' => '2024-01-21')
                ),
                'insights' => array(
                    array('book' => 'Sample Book 1', 'insight' => 'AI-generated insight about the content', 'date' => '2024-01-17'),
                    array('book' => 'Sample Book 2', 'insight' => 'Another AI-generated insight', 'date' => '2024-01-22')
                )
            );
            
            // Filter data based on scope
            $filteredData = array('user' => $exportData['user']);
            foreach ($scope as $dataType) {
                if (isset($exportData[$dataType])) {
                    $filteredData[$dataType] = $exportData[$dataType];
                }
            }
            
            // Format data based on requested format
            if ($format === 'json') {
                header('Content-Type: application/json');
                header('Content-Disposition: attachment; filename="pyri_export_' . date('Y-m-d') . '.json"');
                echo json_encode($filteredData, JSON_PRETTY_PRINT);
            } elseif ($format === 'csv') {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment; filename="pyri_export_' . date('Y-m-d') . '.csv"');
                
                $output = fopen('php://output', 'w');
                fputcsv($output, array('Type', 'Book', 'Content', 'Date'));
                
                foreach ($filteredData as $type => $items) {
                    if ($type === 'user') continue;
                    foreach ($items as $item) {
                        fputcsv($output, array($type, $item['book'], $item['text'] ?? $item['note'] ?? $item['insight'], $item['date']));
                    }
                }
                fclose($output);
            } elseif ($format === 'markdown') {
                header('Content-Type: text/markdown');
                header('Content-Disposition: attachment; filename="pyri_export_' . date('Y-m-d') . '.md"');
                
                echo "# Pyri Data Export\n\n";
                echo "**User:** " . $filteredData['user']['name'] . "\n";
                echo "**Email:** " . $filteredData['user']['email'] . "\n";
                echo "**Export Date:** " . $filteredData['user']['exportDate'] . "\n\n";
                
                foreach ($filteredData as $type => $items) {
                    if ($type === 'user') continue;
                    echo "## " . ucfirst($type) . "\n\n";
                    foreach ($items as $item) {
                        echo "### " . $item['book'] . "\n";
                        echo ($item['text'] ?? $item['note'] ?? $item['insight']) . "\n";
                        echo "*Date: " . $item['date'] . "*\n\n";
                    }
                }
            }
            
        } elseif ($action === 'reset-avatar') {
            // Handle avatar reset
            $user = sqlSelect1("SELECT id, first_name, last_name FROM users WHERE id = ?", 'i', [$userId]);
            
            if (!$user) {
                throw new Exception('User not found');
            }
            
            // Reset avatar to default
            sqlQuery("UPDATE users SET avatar = NULL WHERE id = ?", 'i', [$userId]);
            
            // Log the action
            if (defined('DEBUG') && DEBUG) {
                flog(LEVEL_DEBUG, 'API Request: POST /api/settings-user-profile-preferences?action=reset-avatar - User ID: ' . $userId, 'API');
            }
            
            http_response_code(200);
            echo json_encode(array(
                'success' => true,
                'message' => 'Avatar reset to default successfully',
                'avatar' => 'assets/images/profile/user.png'
            ));
            
        } elseif ($action === 'change-password') {
            // Handle password change
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true);
            
            if ($input === null) {
                throw new Exception('Invalid JSON input');
            }
            
            $user = sqlSelect1("SELECT id, password_hash, sso_provider FROM users WHERE id = ?", 'i', [$userId]);
            
            if (!$user) {
                throw new Exception('User not found');
            }
            
            // Check if user has SSO - they cannot change password
            if (!empty($user['sso_provider'])) {
                http_response_code(400);
                echo json_encode(array(
                    'error' => 'Password change not allowed',
                    'message' => 'Users with SSO authentication cannot change their password'
                ));
                return;
            }
            
            $errors = array();
            
            // Validate required fields
            if (empty($input['currentPassword'])) {
                $errors[] = array('field' => 'currentPassword', 'message' => 'Current password is required');
            }
            if (empty($input['newPassword'])) {
                $errors[] = array('field' => 'newPassword', 'message' => 'New password is required');
            }
            if (empty($input['confirmPassword'])) {
                $errors[] = array('field' => 'confirmPassword', 'message' => 'Password confirmation is required');
            }
            
            // Validate password match
            if (!empty($input['newPassword']) && !empty($input['confirmPassword'])) {
                if ($input['newPassword'] !== $input['confirmPassword']) {
                    $errors[] = array('field' => 'confirmPassword', 'message' => 'Passwords do not match');
                }
            }
            
            // Validate password strength
            if (!empty($input['newPassword'])) {
                $password = $input['newPassword'];
                if (strlen($password) < 8) {
                    $errors[] = array('field' => 'newPassword', 'message' => 'Password must be at least 8 characters long');
                } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]+$/', $password)) {
                    $errors[] = array('field' => 'newPassword', 'message' => 'Password must contain uppercase, lowercase, number, and special character');
                }
            }
            
            // Verify current password
            if (!empty($input['currentPassword']) && !empty($user['password_hash'])) {
                if (!password_verify($input['currentPassword'], $user['password_hash'])) {
                    $errors[] = array('field' => 'currentPassword', 'message' => 'Current password is incorrect');
                }
            }
            
            if (!empty($errors)) {
                http_response_code(400);
                echo json_encode(array(
                    'error' => 'Validation failed',
                    'errors' => $errors
                ));
                return;
            }
            
            // Hash new password
            $newPasswordHash = password_hash($input['newPassword'], PASSWORD_DEFAULT);
            
            // Update password in database
            sqlQuery("UPDATE users SET password_hash = ? WHERE id = ?", 'si', [$newPasswordHash, $userId]);
            
            // Log the action
            if (defined('DEBUG') && DEBUG) {
                flog(LEVEL_DEBUG, 'API Request: POST /api/settings-user-profile-preferences?action=change-password - Password changed for User ID: ' . $userId, 'API');
            }
            
            http_response_code(200);
            echo json_encode(array(
                'success' => true,
                'message' => 'Password changed successfully'
            ));
            
        } elseif ($action === 'upload-avatar') {
            // Handle avatar upload
            if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('No file uploaded or upload error');
            }
            
            $file = $_FILES['avatar'];
            
            // Validate file type
            $allowedTypes = array('image/jpeg', 'image/png', 'image/gif');
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, $allowedTypes)) {
                throw new Exception('Invalid file type. Only JPEG, PNG, and GIF are allowed.');
            }
            
            // Validate file size (max 5MB)
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new Exception('File too large. Maximum size is 5MB.');
            }
            
            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $userId . '_' . time() . '.' . $extension;
            $uploadPath = '../uploads/avatars/' . $filename;
            
            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
                throw new Exception('Failed to save uploaded file');
            }
            
            // Update database with new avatar path
            sqlQuery("UPDATE users SET avatar = ? WHERE id = ?", 'si', ['uploads/avatars/' . $filename, $userId]);
            
            // Log the action
            if (defined('DEBUG') && DEBUG) {
                flog(LEVEL_DEBUG, 'API Request: POST /api/settings-user-profile-preferences?action=upload-avatar - User ID: ' . $userId . ' - File: ' . $filename, 'API');
            }
            
            http_response_code(200);
            echo json_encode(array(
                'success' => true,
                'message' => 'Avatar uploaded successfully',
                'avatar' => '/api/_user-profile?avatar=' . $filename,
                'filename' => $filename
            ));
            
        } else {
            // Default action: update profile
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!$input) {
                throw new Exception('Invalid JSON input');
            }
            
            $user = sqlSelect1("SELECT id, first_name, last_name FROM users WHERE id = ?", 'i', [$userId]);
            
            if (!$user) {
                throw new Exception('User not found');
            }
            
            $errors = array();
            
            // Validate required fields
            if (empty($input['firstName'])) {
                $errors[] = array('field' => 'firstName', 'message' => 'First name is required');
            }
            if (empty($input['lastName'])) {
                $errors[] = array('field' => 'lastName', 'message' => 'Last name is required');
            }
            if (empty($input['email'])) {
                $errors[] = array('field' => 'email', 'message' => 'Email is required');
            } elseif (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = array('field' => 'email', 'message' => 'Please enter a valid email address');
            }
            
            // Validate phone number if provided using libphonenumber
            if (!empty($input['profile']['phone'])) {
                $phone = $input['profile']['phone'];
                $phoneUtil = PhoneNumberUtil::getInstance();
                
                try {
                    // Try to parse with US as default region, but also try without region for international numbers
                    $parsedNumber = null;
                    
                    // First try to parse as-is (for international numbers with country code)
                    try {
                        $parsedNumber = $phoneUtil->parse($phone, null);
                    } catch (NumberParseException $e) {
                        // If that fails, try with US as default region
                        $parsedNumber = $phoneUtil->parse($phone, 'US');
                    }
                    
                    // Check if the parsed number is valid
                    if (!$phoneUtil->isValidNumber($parsedNumber)) {
                        $errors[] = array('field' => 'phone', 'message' => 'Please enter a valid phone number');
                    }
                } catch (NumberParseException $e) {
                    $errors[] = array('field' => 'phone', 'message' => 'Please enter a valid phone number');
                }
            }
            
            if (!empty($errors)) {
                http_response_code(400);
                echo json_encode(array(
                    'error' => 'Validation failed',
                    'errors' => $errors
                ));
                return;
            }
            
            // Begin transaction for profile update operations
            mysqli_begin_transaction($dblink);
            
            try {
                // Update user basic info
                sqlQuery("UPDATE users SET first_name = ?, last_name = ?, email = ? WHERE id = ?", 
                    'sssi', [$input['firstName'], $input['lastName'], $input['email'], $userId]);
                
                // Update or insert user profile
                $profile = $input['profile'] ?? array();
                $existingProfile = sqlSelect1("SELECT user_id FROM user_profiles WHERE user_id = ?", 'i', [$userId]);
                
                if ($existingProfile) {
                    // Update existing profile
                    sqlQuery("UPDATE user_profiles SET phone = ?, city = ?, state = ?, postal_code = ?, address = ?, location_id = ? WHERE user_id = ?",
                        'sssssii', [
                            $profile['phone'] ?? '',
                            $profile['city'] ?? '',
                            $profile['state'] ?? '',
                            $profile['postalCode'] ?? '',
                            $profile['address'] ?? '',
                            isset($profile['locationId']) ? $profile['locationId'] ?: null : null,
                            $userId
                        ]);
                } else {
                    // Insert new profile
                    sqlQuery("INSERT INTO user_profiles (user_id, phone, city, state, postal_code, address, location_id) VALUES (?, ?, ?, ?, ?, ?, ?)",
                        'isssssi', [
                            $userId,
                            $profile['phone'] ?? '',
                            $profile['city'] ?? '',
                            $profile['state'] ?? '',
                            $profile['postalCode'] ?? '',
                            $profile['address'] ?? '',
                            isset($profile['locationId']) ? $profile['locationId'] ?: null : null
                        ]);
                }
                
                // Update cognitive preferences
                $cognitiveFlags = $input['cognitivePreferences'] ?? 0;
                $existingCognitive = sqlSelect1("SELECT user_id FROM user_cognitive_preferences WHERE user_id = ?", 'i', [$userId]);
                
                if ($existingCognitive) {
                    // Update existing cognitive preferences
                    sqlQuery("UPDATE user_cognitive_preferences SET preferences_flags = ? WHERE user_id = ?",
                        'ii', [$cognitiveFlags, $userId]);
                } else {
                    // Insert new cognitive preferences
                    sqlQuery("INSERT INTO user_cognitive_preferences (user_id, preferences_flags) VALUES (?, ?)",
                        'ii', [$userId, $cognitiveFlags]);
                }
                
                // Commit transaction if all operations succeeded
                mysqli_commit($dblink);
                
            } catch (Exception $e) {
                // Rollback transaction on any error
                mysqli_rollback($dblink);
                flog(LEVEL_ERROR, "Profile update transaction failed for user: $userId - " . $e->getMessage(), 'api');
                http_response_code(500);
                echo json_encode(['error' => 'Failed to update profile']);
                return;
            }
            
            // Log the action
            if (defined('DEBUG') && DEBUG) {
                flog(LEVEL_DEBUG, 'API Request: POST /api/settings-user-profile-preferences - Profile updated for User ID: ' . $userId, 'API');
            }
            
            http_response_code(200);
            echo json_encode(array(
                'success' => true,
                'message' => 'Profile updated successfully'
            ));
        }
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        // Handle DELETE requests for avatar reset
        $action = $_GET['action'] ?? '';
        
        if ($action === 'reset-avatar') {
            // Handle avatar reset
            $user = sqlSelect1("SELECT id, first_name, last_name FROM users WHERE id = ?", 'i', [$userId]);
            
            if (!$user) {
                throw new Exception('User not found');
            }
            
            // Reset avatar to default
            sqlQuery("UPDATE users SET avatar = NULL WHERE id = ?", 'i', [$userId]);
            
            // Log the action
            if (defined('DEBUG') && DEBUG) {
                flog(LEVEL_DEBUG, 'API Request: DELETE /api/settings-user-profile-preferences?action=reset-avatar - User ID: ' . $userId, 'API');
            }
            
            http_response_code(200);
            echo json_encode(array(
                'success' => true,
                'message' => 'Avatar reset to default successfully',
                'avatarPath' => 'assets/images/profile/user.png'
            ));
        } else {
            throw new Exception('Invalid action for DELETE method');
        }
        
    } else {
        throw new Exception('Method not allowed');
    }

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in settings-user-profile-preferences: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'error' => 'Internal server error',
        'message' => 'Could not process request'
    ));
}
?>