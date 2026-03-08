-- Pyri Database Structure DDL

CREATE DATABASE IF NOT EXISTS pyri;
USE pyri;

-- Early access email submissions
CREATE TABLE IF NOT EXISTS early_access (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email_address VARCHAR(255) NOT NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) NOT NULL,
    browser_identification TEXT,
    INDEX idx_email (email_address),
    INDEX idx_timestamp (timestamp)
);

-- User roles table
CREATE TABLE IF NOT EXISTS user_roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) DEFAULT NULL,
    sso_provider VARCHAR(50) DEFAULT NULL,
    sso_account VARCHAR(255) DEFAULT NULL,
    role_id INT NOT NULL,
    status ENUM('active', 'suspended', 'pending') DEFAULT 'pending',
    profile_completion INT DEFAULT 0,
    avatar VARCHAR(255) DEFAULT NULL,
    theme ENUM('light', 'dark') DEFAULT 'light',
    notifications BOOLEAN DEFAULT TRUE,
    newsletter BOOLEAN DEFAULT FALSE,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES user_roles(id),
    INDEX idx_email (email),
    INDEX idx_status (status),
    INDEX idx_role (role_id),
    INDEX idx_sso (sso_provider, sso_account)
);

-- User activity audit log table
CREATE TABLE IF NOT EXISTS user_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_timestamp (created_at)
);

-- Book genres lookup table
CREATE TABLE IF NOT EXISTS genres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Books table
CREATE TABLE IF NOT EXISTS books (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255),
    isbn VARCHAR(20),
    format ENUM('epub', 'pdf', 'txt', 'article', 'mobi', 'azw3') NOT NULL,
    category ENUM('book', 'article', 'pdf') NOT NULL DEFAULT 'book',
    file_path VARCHAR(500),
    table_of_contents JSON COMMENT 'Table of contents data with chapter titles and metadata',
    cover_image VARCHAR(500),
    genre_id INT,
    rating DECIMAL(2,1) DEFAULT 0,
    total_pages INT DEFAULT 0,
    file_size BIGINT DEFAULT 0,
    description TEXT,
    book_type ENUM('user_uploaded', 'purchased', 'public_domain') NOT NULL,
    uploaded_by INT NULL,
    upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    has_drm BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (genre_id) REFERENCES genres(id),
    FOREIGN KEY (uploaded_by) REFERENCES users(id),
    INDEX idx_title (title),
    INDEX idx_author (author),
    INDEX idx_format (format),
    INDEX idx_category (category),
    INDEX idx_genre (genre_id),
    INDEX idx_book_type (book_type),
    INDEX idx_upload_date (upload_date),
    INDEX idx_uploaded_by (uploaded_by)
);

-- User book access (tracks which users can access which books)
CREATE TABLE IF NOT EXISTS user_book_access (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    access_type ENUM('owner', 'purchased', 'public') NOT NULL,
    purchase_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (book_id) REFERENCES books(id),
    UNIQUE KEY unique_user_book_access (user_id, book_id),
    INDEX idx_user_access (user_id, access_type),
    INDEX idx_book_access (book_id, access_type)
);

-- Global book tags (assigned by admin or system)
CREATE TABLE IF NOT EXISTS book_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    book_id INT NOT NULL,
    tag_type ENUM('recommended', 'new', 'featured', 'popular') NOT NULL,
    assigned_by INT NULL,
    assigned_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY (book_id) REFERENCES books(id),
    FOREIGN KEY (assigned_by) REFERENCES users(id),
    UNIQUE KEY unique_book_tag (book_id, tag_type),
    INDEX idx_book_tags (book_id, tag_type),
    INDEX idx_assigned_date (assigned_date)
);

-- User-specific book preferences (favorites, personal ratings)
CREATE TABLE IF NOT EXISTS user_book_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    is_favorite BOOLEAN DEFAULT FALSE,
    personal_rating DECIMAL(2,1) DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (book_id) REFERENCES books(id),
    UNIQUE KEY unique_user_book_pref (user_id, book_id),
    INDEX idx_user_favorites (user_id, is_favorite)
);

-- User reading progress
CREATE TABLE IF NOT EXISTS user_reading_progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    current_page INT DEFAULT 0,
    progress_percentage DECIMAL(5,2) DEFAULT 0,
    words_read INT DEFAULT 0 COMMENT 'Total words read by user in this book',
    current_chapter_id INT NULL COMMENT 'Current chapter being read',
    current_chapter_title VARCHAR(255) NULL COMMENT 'Title of current chapter',
    comprehension_score DECIMAL(3,2) NULL COMMENT 'Comprehension score 0-1',
    engagement_score DECIMAL(3,2) NULL COMMENT 'Engagement score 0-1',
    reading_speed_wpm INT NULL COMMENT 'Reading speed in words per minute',
    notes_count INT DEFAULT 0 COMMENT 'Number of notes taken',
    highlights_count INT DEFAULT 0 COMMENT 'Number of highlights made',
    reading_session_count INT DEFAULT 0 COMMENT 'Number of reading sessions',
    total_reading_time_minutes INT DEFAULT 0 COMMENT 'Total reading time in minutes',
    reading_theme_settings JSON NULL COMMENT 'User theme settings for reading interface',
    insight_level INT DEFAULT NULL COMMENT 'User insight level rating 1-10 for completed books',
    last_read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (book_id) REFERENCES books(id),
    UNIQUE KEY unique_user_book_progress (user_id, book_id),
    INDEX idx_user_progress (user_id, last_read_at),
    INDEX idx_completed_books (user_id, progress_percentage, insight_level)
);

-- Per-chapter reading progress tracking
CREATE TABLE IF NOT EXISTS user_chapter_progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    chapter_number INT NOT NULL,
    words_read INT DEFAULT 0 COMMENT 'Words read in this specific chapter',
    progress_percentage DECIMAL(5,2) DEFAULT 0 COMMENT 'Progress percentage for this chapter (0-100)',
    is_completed BOOLEAN DEFAULT FALSE COMMENT 'Whether this chapter is marked as completed (80% threshold)',
    reading_time_minutes INT DEFAULT 0 COMMENT 'Time spent reading this chapter',
    first_read_at TIMESTAMP NULL COMMENT 'When user first started reading this chapter',
    last_read_at TIMESTAMP NULL COMMENT 'When user last read this chapter',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (book_id) REFERENCES books(id),
    UNIQUE KEY unique_user_book_chapter (user_id, book_id, chapter_number),
    INDEX idx_user_chapter_progress (user_id, book_id, chapter_number),
    INDEX idx_completed_chapters (user_id, book_id, is_completed)
);

-- User profile preferences (stores user addresses and personal details)
CREATE TABLE IF NOT EXISTS user_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    postal_code VARCHAR(20),
    country VARCHAR(100),
    location_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    UNIQUE KEY unique_user_profile (user_id),
    INDEX idx_location (location_id)
);

-- Cognitive preferences table with bit flags
CREATE TABLE IF NOT EXISTS user_cognitive_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    preferences_flags INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    UNIQUE KEY unique_user_cognitive_pref (user_id)
);

-- Static table for cognitive preference flags
CREATE TABLE IF NOT EXISTS cognitive_preference_flags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    flag_name VARCHAR(50) NOT NULL UNIQUE,
    bit_value INT NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Locations lookup table
CREATE TABLE IF NOT EXISTS locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    country_name VARCHAR(100) NOT NULL,
    country_code VARCHAR(3) NOT NULL,
    region VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_country (country_name),
    INDEX idx_code (country_code)
);

-- Reminder frequency lookup table
CREATE TABLE IF NOT EXISTS reminder_frequencies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    frequency_key VARCHAR(50) NOT NULL UNIQUE,
    frequency_name VARCHAR(100) NOT NULL,
    description TEXT,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Prompt frequency lookup table
CREATE TABLE IF NOT EXISTS prompt_frequencies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    frequency_key VARCHAR(50) NOT NULL UNIQUE,
    frequency_name VARCHAR(100) NOT NULL,
    description TEXT,
    frequency_value INT NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insight frequency lookup table
CREATE TABLE IF NOT EXISTS insight_frequencies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    frequency_key VARCHAR(50) NOT NULL UNIQUE,
    frequency_name VARCHAR(100) NOT NULL,
    description TEXT,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Connection threshold lookup table
CREATE TABLE IF NOT EXISTS connection_thresholds (
    id INT AUTO_INCREMENT PRIMARY KEY,
    threshold_key VARCHAR(50) NOT NULL UNIQUE,
    threshold_name VARCHAR(100) NOT NULL,
    description TEXT,
    threshold_value INT NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Days of week flags lookup table
CREATE TABLE IF NOT EXISTS week_days_flags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    day_key VARCHAR(10) NOT NULL UNIQUE,
    day_name VARCHAR(20) NOT NULL,
    bit_value INT NOT NULL UNIQUE,
    short_name VARCHAR(3) NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Reflection prompt types flags lookup table
CREATE TABLE IF NOT EXISTS reflection_prompt_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type_key VARCHAR(50) NOT NULL UNIQUE,
    type_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User notification settings table
CREATE TABLE IF NOT EXISTS user_notification_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    
    -- Reading Reminders Settings
    reading_reminders_enabled BOOLEAN DEFAULT TRUE,
    reading_frequency_id INT DEFAULT 1,
    reading_time TIME DEFAULT '19:00:00',
    reading_days_flags INT DEFAULT 31,
    
    -- Reflection Prompts Settings
    reflection_prompts_enabled BOOLEAN DEFAULT TRUE,
    reflection_frequency_id INT DEFAULT 1,
    reflection_types_flags INT DEFAULT 7,
    reflection_delivery_time TIME DEFAULT '20:00:00',
    
    -- Insight Connection Settings
    insight_connections_enabled BOOLEAN DEFAULT FALSE,
    insight_connection_threshold_id INT DEFAULT 2,
    insight_frequency_id INT DEFAULT 2,
    insight_delivery_time TIME DEFAULT '09:00:00',
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reading_frequency_id) REFERENCES reminder_frequencies(id),
    FOREIGN KEY (reflection_frequency_id) REFERENCES prompt_frequencies(id),
    FOREIGN KEY (insight_frequency_id) REFERENCES insight_frequencies(id),
    FOREIGN KEY (insight_connection_threshold_id) REFERENCES connection_thresholds(id),
    
    UNIQUE KEY unique_user_notification_settings (user_id),
    INDEX idx_user_notifications (user_id),
    INDEX idx_reading_enabled (reading_reminders_enabled),
    INDEX idx_reflection_enabled (reflection_prompts_enabled),
    INDEX idx_insight_enabled (insight_connections_enabled)
);

-- Constants and bit values for cognitive preference flags
INSERT INTO cognitive_preference_flags (id, flag_name, bit_value, description) VALUES
(1, 'remembering', 1, 'Recalling facts and basic concepts'),
(2, 'understanding', 2, 'Explaining ideas or concepts'),
(3, 'applying', 4, 'Using information in new situations'),
(4, 'analyzing', 8, 'Drawing connections among ideas'),
(5, 'evaluating', 16, 'Justifying a position or decision'),
(6, 'creating', 32, 'Producing new or original work')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- Constants for notification settings lookup tables
INSERT INTO reminder_frequencies (id, frequency_key, frequency_name, description, sort_order) VALUES
(1, 'daily', 'Daily', 'Send reminders every day', 1),
(2, 'weekdays', 'Weekdays Only', 'Send reminders Monday through Friday', 2),
(3, 'weekly', 'Weekly', 'Send reminders once per week', 3),
(4, 'custom', 'Custom Schedule', 'Send reminders based on selected days', 4)
ON DUPLICATE KEY UPDATE frequency_name = VALUES(frequency_name), description = VALUES(description);

INSERT INTO prompt_frequencies (id, frequency_key, frequency_name, description, frequency_value, sort_order) VALUES
(1, 'completion', 'After Reading Completion', 'Send prompts when a book is completed', 1, 1),
(2, 'daily', 'Daily Summary', 'Send daily reading summary prompts', 2, 2),
(3, 'weekly', 'Weekly Digest', 'Send weekly reading digest prompts', 3, 3)
ON DUPLICATE KEY UPDATE frequency_name = VALUES(frequency_name), description = VALUES(description);

INSERT INTO insight_frequencies (id, frequency_key, frequency_name, description, sort_order) VALUES
(1, 'immediate', 'Immediate', 'Send insights as soon as connections are found', 1),
(2, 'daily', 'Daily Digest', 'Send insights in daily digest format', 2),
(3, 'weekly', 'Weekly Summary', 'Send insights in weekly summary format', 3)
ON DUPLICATE KEY UPDATE frequency_name = VALUES(frequency_name), description = VALUES(description);

INSERT INTO connection_thresholds (id, threshold_key, threshold_name, description, threshold_value, sort_order) VALUES
(1, 'high', 'High Relevance Only', 'Only show the most relevant connections', 3, 1),
(2, 'medium', 'Medium Relevance', 'Show moderately relevant connections', 2, 2),
(3, 'low', 'All Potential Connections', 'Show all potential connections found', 1, 3)
ON DUPLICATE KEY UPDATE threshold_name = VALUES(threshold_name), description = VALUES(description);

-- Bit value constants for week days (Monday=1, Tuesday=2, Wednesday=4, Thursday=8, Friday=16, Saturday=32, Sunday=64)
INSERT INTO week_days_flags (id, day_key, day_name, bit_value, short_name, sort_order) VALUES
(1, 'monday', 'Monday', 1, 'Mon', 1),
(2, 'tuesday', 'Tuesday', 2, 'Tue', 2),
(3, 'wednesday', 'Wednesday', 4, 'Wed', 3),
(4, 'thursday', 'Thursday', 8, 'Thu', 4),
(5, 'friday', 'Friday', 16, 'Fri', 5),
(6, 'saturday', 'Saturday', 32, 'Sat', 6),
(7, 'sunday', 'Sunday', 64, 'Sun', 7)
ON DUPLICATE KEY UPDATE day_name = VALUES(day_name), short_name = VALUES(short_name);

-- Bit value constants for reflection prompt types (Questions=1, Insights=2, Challenges=4)
INSERT INTO reflection_prompt_types (id, type_key, type_name, description, bit_value, sort_order) VALUES
(1, 'questions', 'Thought-provoking questions', 'Questions that help you think deeper about your reading', 1, 1),
(2, 'insights', 'Synthesized insights', 'AI-generated insights from your reading content', 2, 2),
(3, 'challenges', 'Challenge assumptions', 'Prompts that challenge your assumptions and beliefs', 4, 3)
ON DUPLICATE KEY UPDATE type_name = VALUES(type_name), description = VALUES(description);

-- Location constants
INSERT INTO locations (id, country_name, country_code, region) VALUES
(1, 'Afghanistan', 'AF', 'Asia'),
(2, 'Albania', 'AL', 'Europe'),
(3, 'Algeria', 'DZ', 'Africa'),
(4, 'Andorra', 'AD', 'Europe'),
(5, 'Angola', 'AO', 'Africa'),
(6, 'Antigua and Barbuda', 'AG', 'North America'),
(7, 'Argentina', 'AR', 'South America'),
(8, 'Armenia', 'AM', 'Asia'),
(9, 'Australia', 'AU', 'Oceania'),
(10, 'Austria', 'AT', 'Europe'),
(11, 'Azerbaijan', 'AZ', 'Asia'),
(12, 'Bahamas', 'BS', 'North America'),
(13, 'Bahrain', 'BH', 'Asia'),
(14, 'Bangladesh', 'BD', 'Asia'),
(15, 'Barbados', 'BB', 'North America'),
(16, 'Belarus', 'BY', 'Europe'),
(17, 'Belgium', 'BE', 'Europe'),
(18, 'Belize', 'BZ', 'North America'),
(19, 'Benin', 'BJ', 'Africa'),
(20, 'Bhutan', 'BT', 'Asia'),
(21, 'Bolivia', 'BO', 'South America'),
(22, 'Bosnia and Herzegovina', 'BA', 'Europe'),
(23, 'Botswana', 'BW', 'Africa'),
(24, 'Brazil', 'BR', 'South America'),
(25, 'Brunei', 'BN', 'Asia'),
(26, 'Bulgaria', 'BG', 'Europe'),
(27, 'Burkina Faso', 'BF', 'Africa'),
(28, 'Burundi', 'BI', 'Africa'),
(29, 'Cambodia', 'KH', 'Asia'),
(30, 'Cameroon', 'CM', 'Africa'),
(31, 'Canada', 'CA', 'North America'),
(32, 'Cape Verde', 'CV', 'Africa'),
(33, 'Central African Republic', 'CF', 'Africa'),
(34, 'Chad', 'TD', 'Africa'),
(35, 'Chile', 'CL', 'South America'),
(36, 'China', 'CN', 'Asia'),
(37, 'Colombia', 'CO', 'South America'),
(38, 'Comoros', 'KM', 'Africa'),
(39, 'Congo', 'CG', 'Africa'),
(40, 'Costa Rica', 'CR', 'North America'),
(41, 'Croatia', 'HR', 'Europe'),
(42, 'Cuba', 'CU', 'North America'),
(43, 'Cyprus', 'CY', 'Europe'),
(44, 'Czech Republic', 'CZ', 'Europe'),
(45, 'Democratic Republic of the Congo', 'CD', 'Africa'),
(46, 'Denmark', 'DK', 'Europe'),
(47, 'Djibouti', 'DJ', 'Africa'),
(48, 'Dominica', 'DM', 'North America'),
(49, 'Dominican Republic', 'DO', 'North America'),
(50, 'Ecuador', 'EC', 'South America'),
(51, 'Egypt', 'EG', 'Africa'),
(52, 'El Salvador', 'SV', 'North America'),
(53, 'Equatorial Guinea', 'GQ', 'Africa'),
(54, 'Eritrea', 'ER', 'Africa'),
(55, 'Estonia', 'EE', 'Europe'),
(56, 'Ethiopia', 'ET', 'Africa'),
(57, 'Fiji', 'FJ', 'Oceania'),
(58, 'Finland', 'FI', 'Europe'),
(59, 'France', 'FR', 'Europe'),
(60, 'Gabon', 'GA', 'Africa'),
(61, 'Gambia', 'GM', 'Africa'),
(62, 'Georgia', 'GE', 'Asia'),
(63, 'Germany', 'DE', 'Europe'),
(64, 'Ghana', 'GH', 'Africa'),
(65, 'Greece', 'GR', 'Europe'),
(66, 'Grenada', 'GD', 'North America'),
(67, 'Guatemala', 'GT', 'North America'),
(68, 'Guinea', 'GN', 'Africa'),
(69, 'Guinea-Bissau', 'GW', 'Africa'),
(70, 'Guyana', 'GY', 'South America'),
(71, 'Haiti', 'HT', 'North America'),
(72, 'Honduras', 'HN', 'North America'),
(73, 'Hungary', 'HU', 'Europe'),
(74, 'Iceland', 'IS', 'Europe'),
(75, 'India', 'IN', 'Asia'),
(76, 'Indonesia', 'ID', 'Asia'),
(77, 'Iran', 'IR', 'Asia'),
(78, 'Iraq', 'IQ', 'Asia'),
(79, 'Ireland', 'IE', 'Europe'),
(80, 'Israel', 'IL', 'Asia'),
(81, 'Italy', 'IT', 'Europe'),
(82, 'Ivory Coast', 'CI', 'Africa'),
(83, 'Jamaica', 'JM', 'North America'),
(84, 'Japan', 'JP', 'Asia'),
(85, 'Jordan', 'JO', 'Asia'),
(86, 'Kazakhstan', 'KZ', 'Asia'),
(87, 'Kenya', 'KE', 'Africa'),
(88, 'Kiribati', 'KI', 'Oceania'),
(89, 'Kuwait', 'KW', 'Asia'),
(90, 'Kyrgyzstan', 'KG', 'Asia'),
(91, 'Laos', 'LA', 'Asia'),
(92, 'Latvia', 'LV', 'Europe'),
(93, 'Lebanon', 'LB', 'Asia'),
(94, 'Lesotho', 'LS', 'Africa'),
(95, 'Liberia', 'LR', 'Africa'),
(96, 'Libya', 'LY', 'Africa'),
(97, 'Liechtenstein', 'LI', 'Europe'),
(98, 'Lithuania', 'LT', 'Europe'),
(99, 'Luxembourg', 'LU', 'Europe'),
(100, 'Madagascar', 'MG', 'Africa'),
(101, 'Malawi', 'MW', 'Africa'),
(102, 'Malaysia', 'MY', 'Asia'),
(103, 'Maldives', 'MV', 'Asia'),
(104, 'Mali', 'ML', 'Africa'),
(105, 'Malta', 'MT', 'Europe'),
(106, 'Marshall Islands', 'MH', 'Oceania'),
(107, 'Mauritania', 'MR', 'Africa'),
(108, 'Mauritius', 'MU', 'Africa'),
(109, 'Mexico', 'MX', 'North America'),
(110, 'Micronesia', 'FM', 'Oceania'),
(111, 'Moldova', 'MD', 'Europe'),
(112, 'Monaco', 'MC', 'Europe'),
(113, 'Mongolia', 'MN', 'Asia'),
(114, 'Montenegro', 'ME', 'Europe'),
(115, 'Morocco', 'MA', 'Africa'),
(116, 'Mozambique', 'MZ', 'Africa'),
(117, 'Myanmar', 'MM', 'Asia'),
(118, 'Namibia', 'NA', 'Africa'),
(119, 'Nauru', 'NR', 'Oceania'),
(120, 'Nepal', 'NP', 'Asia'),
(121, 'Netherlands', 'NL', 'Europe'),
(122, 'New Zealand', 'NZ', 'Oceania'),
(123, 'Nicaragua', 'NI', 'North America'),
(124, 'Niger', 'NE', 'Africa'),
(125, 'Nigeria', 'NG', 'Africa'),
(126, 'North Korea', 'KP', 'Asia'),
(127, 'North Macedonia', 'MK', 'Europe'),
(128, 'Norway', 'NO', 'Europe'),
(129, 'Oman', 'OM', 'Asia'),
(130, 'Pakistan', 'PK', 'Asia'),
(131, 'Palau', 'PW', 'Oceania'),
(132, 'Panama', 'PA', 'North America'),
(133, 'Papua New Guinea', 'PG', 'Oceania'),
(134, 'Paraguay', 'PY', 'South America'),
(135, 'Peru', 'PE', 'South America'),
(136, 'Philippines', 'PH', 'Asia'),
(137, 'Poland', 'PL', 'Europe'),
(138, 'Portugal', 'PT', 'Europe'),
(139, 'Qatar', 'QA', 'Asia'),
(140, 'Romania', 'RO', 'Europe'),
(141, 'Russia', 'RU', 'Europe'),
(142, 'Rwanda', 'RW', 'Africa'),
(143, 'Saint Kitts and Nevis', 'KN', 'North America'),
(144, 'Saint Lucia', 'LC', 'North America'),
(145, 'Saint Vincent and the Grenadines', 'VC', 'North America'),
(146, 'Samoa', 'WS', 'Oceania'),
(147, 'San Marino', 'SM', 'Europe'),
(148, 'Sao Tome and Principe', 'ST', 'Africa'),
(149, 'Saudi Arabia', 'SA', 'Asia'),
(150, 'Senegal', 'SN', 'Africa'),
(151, 'Serbia', 'RS', 'Europe'),
(152, 'Seychelles', 'SC', 'Africa'),
(153, 'Sierra Leone', 'SL', 'Africa'),
(154, 'Singapore', 'SG', 'Asia'),
(155, 'Slovakia', 'SK', 'Europe'),
(156, 'Slovenia', 'SI', 'Europe'),
(157, 'Solomon Islands', 'SB', 'Oceania'),
(158, 'Somalia', 'SO', 'Africa'),
(159, 'South Africa', 'ZA', 'Africa'),
(160, 'South Korea', 'KR', 'Asia'),
(161, 'South Sudan', 'SS', 'Africa'),
(162, 'Spain', 'ES', 'Europe'),
(163, 'Sri Lanka', 'LK', 'Asia'),
(164, 'Sudan', 'SD', 'Africa'),
(165, 'Suriname', 'SR', 'South America'),
(166, 'Sweden', 'SE', 'Europe'),
(167, 'Switzerland', 'CH', 'Europe'),
(168, 'Syria', 'SY', 'Asia'),
(169, 'Taiwan', 'TW', 'Asia'),
(170, 'Tajikistan', 'TJ', 'Asia'),
(171, 'Tanzania', 'TZ', 'Africa'),
(172, 'Thailand', 'TH', 'Asia'),
(173, 'Timor-Leste', 'TL', 'Asia'),
(174, 'Togo', 'TG', 'Africa'),
(175, 'Tonga', 'TO', 'Oceania'),
(176, 'Trinidad and Tobago', 'TT', 'North America'),
(177, 'Tunisia', 'TN', 'Africa'),
(178, 'Turkey', 'TR', 'Asia'),
(179, 'Turkmenistan', 'TM', 'Asia'),
(180, 'Tuvalu', 'TV', 'Oceania'),
(181, 'Uganda', 'UG', 'Africa'),
(182, 'Ukraine', 'UA', 'Europe'),
(183, 'United Arab Emirates', 'AE', 'Asia'),
(184, 'United Kingdom', 'GB', 'Europe'),
(185, 'United States', 'US', 'North America'),
(186, 'Uruguay', 'UY', 'South America'),
(187, 'Uzbekistan', 'UZ', 'Asia'),
(188, 'Vanuatu', 'VU', 'Oceania'),
(189, 'Vatican City', 'VA', 'Europe'),
(190, 'Venezuela', 'VE', 'South America'),
(191, 'Vietnam', 'VN', 'Asia'),
(192, 'Yemen', 'YE', 'Asia'),
(193, 'Zambia', 'ZM', 'Africa'),
(194, 'Zimbabwe', 'ZW', 'Africa')
ON DUPLICATE KEY UPDATE region = VALUES(region);

-- Goal types lookup table (reading and writing goals)
CREATE TABLE IF NOT EXISTS goal_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type_key VARCHAR(50) NOT NULL UNIQUE,
    type_name VARCHAR(100) NOT NULL,
    category ENUM('reading', 'writing') NOT NULL,
    description TEXT,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_category (category),
    INDEX idx_active (is_active)
);

-- Goal periods lookup table (daily, weekly, monthly, yearly)
CREATE TABLE IF NOT EXISTS goal_periods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_key VARCHAR(50) NOT NULL UNIQUE,
    period_name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
);

-- User goals table
CREATE TABLE IF NOT EXISTS user_goals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    goal_type_id INT NOT NULL,
    period_id INT NOT NULL,
    target_value INT NOT NULL,
    current_value INT DEFAULT 0,
    pace_level INT DEFAULT 3 COMMENT 'Reading pace: 1-5 scale, 1=very slow, 5=very fast',
    prompts_frequency INT DEFAULT 2 COMMENT 'Writing prompts: 1-5 scale, 1=rarely, 5=very often',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (goal_type_id) REFERENCES goal_types(id),
    FOREIGN KEY (period_id) REFERENCES goal_periods(id),
    INDEX idx_user_goals (user_id, is_active),
    INDEX idx_goal_type (goal_type_id),
    INDEX idx_period (period_id)
);

-- Default intellectual domains lookup table
CREATE TABLE IF NOT EXISTS default_intellectual_domains (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain_name VARCHAR(100) NOT NULL UNIQUE,
    domain_icon VARCHAR(50) DEFAULT NULL,
    description TEXT,
    gutenberg_search_mapping VARCHAR(100) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
);

-- Gutenberg topics table for standardized topic mapping
CREATE TABLE IF NOT EXISTS gutenberg_topics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    topic_key VARCHAR(100) NOT NULL UNIQUE,
    topic_name VARCHAR(200) NOT NULL,
    description TEXT,
    category ENUM('fiction', 'non-fiction', 'poetry', 'drama', 'reference', 'children', 'biography', 'history', 'science', 'philosophy', 'other') DEFAULT 'other',
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_topic_key (topic_key),
    INDEX idx_category (category),
    INDEX idx_active (is_active)
);

-- User intellectual domains table (both default and custom)
CREATE TABLE IF NOT EXISTS user_intellectual_domains (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    domain_name VARCHAR(100) NOT NULL,
    is_default TINYINT(1) DEFAULT 0,
    is_selected TINYINT(1) DEFAULT 1,
    gutenberg_topic_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (gutenberg_topic_id) REFERENCES gutenberg_topics(id) ON DELETE SET NULL,
    INDEX idx_user_domains (user_id, is_selected),
    INDEX idx_default_domains (is_default),
    INDEX idx_gutenberg_topic (gutenberg_topic_id),
    CONSTRAINT unique_user_domain UNIQUE (user_id, domain_name)
);

-- Essential default data for personal goal setup functionality

-- Insert goal types
INSERT INTO goal_types (type_key, type_name, category, description, sort_order) VALUES
('books_read', 'Books Read', 'reading', 'Track the number of books completed', 1),
('pages_read', 'Pages Read', 'reading', 'Track the number of pages read', 2),
('reading_time', 'Reading Time (minutes)', 'reading', 'Track time spent reading', 3),
('articles_read', 'Articles Read', 'reading', 'Track the number of articles read', 4),
('journal_entries', 'Journal Entries', 'writing', 'Track personal journal entries written', 1),
('blog_posts', 'Blog Posts', 'writing', 'Track blog posts or articles written', 2),
('notes_taken', 'Notes Taken', 'writing', 'Track reading notes and summaries', 3),
('creative_writing', 'Creative Writing Pieces', 'writing', 'Track creative writing projects', 4)
ON DUPLICATE KEY UPDATE type_name = VALUES(type_name);

-- Insert goal periods
INSERT INTO goal_periods (period_key, period_name, description, sort_order) VALUES
('daily', 'Daily', 'Daily goal tracking', 1),
('weekly', 'Weekly', 'Weekly goal tracking', 2),
('monthly', 'Monthly', 'Monthly goal tracking', 3),
('yearly', 'Yearly', 'Yearly goal tracking', 4)
ON DUPLICATE KEY UPDATE period_name = VALUES(period_name);


-- AI Companion Settings DDL
-- Create tables for AI companion interaction styles, proactivity levels, and knowledge areas

-- Table for AI interaction styles
CREATE TABLE IF NOT EXISTS ai_interaction_styles (
    id INT PRIMARY KEY AUTO_INCREMENT,
    style_key VARCHAR(50) NOT NULL UNIQUE,
    style_name VARCHAR(100) NOT NULL,
    description TEXT,
    example_text TEXT,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for AI proactivity levels
CREATE TABLE IF NOT EXISTS ai_proactivity_levels (
    id INT PRIMARY KEY AUTO_INCREMENT,
    level_key VARCHAR(50) NOT NULL UNIQUE,
    level_name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for AI knowledge areas
CREATE TABLE IF NOT EXISTS ai_knowledge_areas (
    id INT PRIMARY KEY AUTO_INCREMENT,
    area_key VARCHAR(50) NOT NULL UNIQUE,
    area_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_position INT NOT NULL UNIQUE COMMENT 'Position for bit flag calculation (0-31)',
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table for user AI companion settings
CREATE TABLE IF NOT EXISTS user_ai_companion_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    interaction_style_id INT,
    proactivity_level_id INT,
    knowledge_areas_flags INT DEFAULT 0 COMMENT 'Bit flags for selected knowledge areas',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_settings (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (interaction_style_id) REFERENCES ai_interaction_styles(id) ON DELETE SET NULL,
    FOREIGN KEY (proactivity_level_id) REFERENCES ai_proactivity_levels(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_interaction_style (interaction_style_id),
    INDEX idx_proactivity_level (proactivity_level_id)
);

-- Learning styles lookup table (for cognitive domain preferences)
CREATE TABLE IF NOT EXISTS learning_styles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    style_key VARCHAR(50) NOT NULL UNIQUE,
    style_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Engagement preferences lookup table (for cognitive domain preferences)
CREATE TABLE IF NOT EXISTS engagement_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    preference_key VARCHAR(50) NOT NULL UNIQUE,
    preference_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User cognitive domain preferences table
CREATE TABLE IF NOT EXISTS user_cognitive_domain_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    blooms_taxonomy_flags INT DEFAULT 0,
    complexity_level INT DEFAULT 3 COMMENT '1-5 scale: 1=Basic, 5=Advanced',
    learning_styles_flags INT DEFAULT 0,
    interaction_level INT DEFAULT 3 COMMENT '1-5 scale: 1=Independent, 5=Collaborative',
    engagement_preferences_flags INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_cognitive_domain_prefs (user_id),
    INDEX idx_user_cognitive_domain (user_id)
);

-- AI Companion personality traits lookup table
CREATE TABLE IF NOT EXISTS ai_companion_personality_traits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trait_key VARCHAR(50) NOT NULL UNIQUE,
    trait_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- AI Companion interaction methods lookup table
CREATE TABLE IF NOT EXISTS ai_companion_interaction_methods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    method_key VARCHAR(50) NOT NULL UNIQUE,
    method_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- AI Companion learning support types lookup table
CREATE TABLE IF NOT EXISTS ai_companion_learning_support_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type_key VARCHAR(50) NOT NULL UNIQUE,
    type_name VARCHAR(100) NOT NULL,
    description TEXT,
    bit_value INT NOT NULL UNIQUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User AI companion preferences table
CREATE TABLE IF NOT EXISTS user_ai_companion_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    personality_traits_flags INT DEFAULT 0,
    formality_level INT DEFAULT 3 COMMENT '1-5 scale: 1=Casual, 5=Formal',
    interaction_methods_flags INT DEFAULT 0,
    proactivity_level INT DEFAULT 3 COMMENT '1-5 scale: 1=Reactive, 5=Proactive',
    learning_support_types_flags INT DEFAULT 0,
    detail_level INT DEFAULT 3 COMMENT '1-5 scale: 1=Concise, 5=Detailed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_ai_companion_prefs (user_id),
    INDEX idx_user_ai_companion (user_id)
);

-- Research Creator Feature Tables

-- Research project templates table
CREATE TABLE IF NOT EXISTS research_project_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(100) NOT NULL,
    template_description TEXT,
    template_category VARCHAR(50) NOT NULL COMMENT 'Badge text displayed on template card',
    template_badge_class VARCHAR(50) NOT NULL COMMENT 'CSS class for badge styling (e.g., bg-green-light, concept, analysis, etc.)',
    estimated_timeline VARCHAR(50),
    created_by INT DEFAULT NULL,
    is_global BOOLEAN DEFAULT TRUE COMMENT 'TRUE for default templates visible to all users, FALSE for user-specific custom templates',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_template_name_per_user (template_name, created_by, is_global) COMMENT 'Ensure unique template names per user for custom templates and globally for default templates',
    INDEX idx_template_category (template_category),
    INDEX idx_is_global (is_global),
    INDEX idx_is_active (is_active),
    INDEX idx_created_by (created_by)
);

-- Research template sections table (for custom templates)
CREATE TABLE IF NOT EXISTS research_template_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_id INT NOT NULL,
    section_title VARCHAR(100) NOT NULL,
    section_description TEXT,
    section_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (template_id) REFERENCES research_project_templates(id) ON DELETE CASCADE,
    INDEX idx_template_id (template_id),
    INDEX idx_section_order (section_order)
);

-- Research domains flags table
CREATE TABLE IF NOT EXISTS research_domains_flags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    domain_name VARCHAR(50) NOT NULL UNIQUE,
    bit_value INT NOT NULL UNIQUE,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Priority levels lookup table
CREATE TABLE IF NOT EXISTS priority_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    priority_key VARCHAR(50) NOT NULL UNIQUE,
    priority_name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Visibility levels lookup table
CREATE TABLE IF NOT EXISTS visibility_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    visibility_key VARCHAR(50) NOT NULL UNIQUE,
    visibility_name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- AI research assistant preferences flags table
CREATE TABLE IF NOT EXISTS ai_research_assistant_flags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    flag_name VARCHAR(50) NOT NULL UNIQUE,
    flag_display_name VARCHAR(100) NOT NULL,
    bit_value INT NOT NULL UNIQUE,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User research projects table
CREATE TABLE IF NOT EXISTS user_research_projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    template_id INT DEFAULT NULL,
    project_title VARCHAR(255) NOT NULL,
    project_description TEXT,
    research_domains_flags INT DEFAULT 0,
    priority_level_id INT DEFAULT NULL,
    visibility_level_id INT DEFAULT NULL,
    ai_assistant_flags INT DEFAULT 0,
    start_date DATE DEFAULT NULL,
    target_end_date DATE DEFAULT NULL,
    is_draft BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (template_id) REFERENCES research_project_templates(id) ON DELETE SET NULL,
    FOREIGN KEY (priority_level_id) REFERENCES priority_levels(id) ON DELETE SET NULL,
    FOREIGN KEY (visibility_level_id) REFERENCES visibility_levels(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_template_id (template_id),
    INDEX idx_is_draft (is_draft),
    INDEX idx_priority_level (priority_level_id),
    INDEX idx_visibility_level (visibility_level_id)
);

-- Insert default research project templates (visible to all users)
INSERT INTO research_project_templates (template_name, template_description, template_category, template_badge_class, estimated_timeline, created_by, is_global) VALUES
('Academic Research', 'Structured template for formal academic paper or thesis with literature review sections.', 'Popular', 'badge-light bg-green-light', '8-12 week timeframe', NULL, TRUE),
('Market Research', 'Framework for competitive analysis, target market definition, and actionable insights.', 'Business', 'badge-notes concept', '4-6 week timeframe', NULL, TRUE),
('Book Research', 'Structure for researching topics for fiction or non-fiction book writing projects.', 'Creative', 'badge-notes analysis', 'Flexible timeline', NULL, TRUE),
('Personal Learning', 'Flexible framework to master a new subject for personal knowledge development.', 'Self-Growth', 'badge-light bg-orange-light', 'Self-paced', NULL, TRUE),
('Trend Analysis', 'Structure for tracking emerging trends and predicting future developments.', 'Strategic', 'badge-notes warning mb-0', 'Ongoing/Cyclical', NULL, TRUE)
ON DUPLICATE KEY UPDATE template_description = VALUES(template_description), template_badge_class = VALUES(template_badge_class);

-- Insert default research domains
INSERT INTO research_domains_flags (domain_name, bit_value, description, sort_order) VALUES
('Academic', 1, 'Academic research and scholarly work', 1),
('Business', 2, 'Business analysis and market research', 2),
('Scientific', 4, 'Scientific research and experimentation', 3),
('Technical', 8, 'Technical research and development', 4),
('Creative', 16, 'Creative and artistic research', 5),
('Other', 32, 'Other research domains', 6)
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- Insert default priority levels
INSERT INTO priority_levels (priority_key, priority_name, description, sort_order) VALUES
('high', 'High - Urgent deadline', 'Projects with urgent deadlines requiring immediate attention', 1),
('medium', 'Medium - Important but flexible', 'Important projects with some flexibility in timeline', 2),
('low', 'Low - Background project', 'Background projects that can be worked on when time permits', 3)
ON DUPLICATE KEY UPDATE priority_name = VALUES(priority_name);

-- Insert default visibility levels
INSERT INTO visibility_levels (visibility_key, visibility_name, description, sort_order) VALUES
('private', 'Private - Only you', 'Only visible to the project creator', 1),
('shared', 'Shared - Selected collaborators', 'Visible to selected collaborators', 2),
('public', 'Public - Entire organization', 'Visible to entire organization', 3)
ON DUPLICATE KEY UPDATE visibility_name = VALUES(visibility_name);

-- Insert default AI research assistant flags
INSERT INTO ai_research_assistant_flags (flag_name, flag_display_name, bit_value, description, sort_order) VALUES
('auto_paper_suggestions', 'Automatic paper suggestions', 1, 'AI suggests relevant papers and sources', 1),
('research_question_refinement', 'Research question refinement', 2, 'AI helps refine and improve research questions', 2),
('literature_gaps', 'Identify literature gaps', 4, 'AI identifies gaps in literature review', 3),
('methodology_suggestions', 'Methodology suggestions', 8, 'AI suggests appropriate research methodologies', 4),
('weekly_progress_summary', 'Weekly progress summaries', 16, 'AI provides weekly progress reports', 5),
('bias_detection', 'Bias detection in research', 32, 'AI detects potential biases in research approach', 6)
ON DUPLICATE KEY UPDATE flag_display_name = VALUES(flag_display_name);

-- Search Engine Tables for Library System
-- Tables for book content search and user notes functionality

-- Table for storing searchable book content
CREATE TABLE IF NOT EXISTS `book_content` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `book_id` INT(11) NOT NULL,
    `content_type` ENUM('text', 'metadata', 'chapter', 'section') NOT NULL DEFAULT 'text',
    `chapter_number` INT(11) NULL,
    `chapter_title` VARCHAR(255) NULL COMMENT 'Title of the chapter',
    `section_number` INT(11) NULL,
    `page_number` INT(11) NULL,
    `character_position` INT(11) NULL,
    `content_text` LONGTEXT NOT NULL,
    `html_content_path` VARCHAR(500) NULL COMMENT 'Path to HTML file for this chapter',
    `word_count` INT(11) NOT NULL DEFAULT 0,
    `indexed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`book_id`) REFERENCES `books`(`id`) ON DELETE CASCADE,
    INDEX `idx_book_content_book_id` (`book_id`),
    INDEX `idx_book_content_type` (`content_type`),
    INDEX `idx_book_content_chapter` (`chapter_number`),
    INDEX `idx_book_content_page` (`page_number`),
    INDEX `idx_book_content_html_path` (`html_content_path`),
    FULLTEXT KEY `ft_content_text` (`content_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for user notes on books
CREATE TABLE IF NOT EXISTS `user_notes` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `user_id` INT(11) NOT NULL,
    `book_id` INT(11) NOT NULL,
    `note_type` ENUM('highlight', 'note', 'bookmark', 'quote') NOT NULL DEFAULT 'note',
    `highlight_color` ENUM('yellow', 'green', 'blue', 'purple', 'orange', 'pink') NULL,
    `chapter_number` INT(11) NULL,
    `section_number` INT(11) NULL,
    `page_number` INT(11) NULL,
    `character_start` INT(11) NULL,
    `character_end` INT(11) NULL,
    `selected_text` TEXT NULL,
    `note_text` TEXT NULL,
    `before_text` TEXT NULL COMMENT 'Text before selection for context matching',
    `after_text` TEXT NULL COMMENT 'Text after selection for context matching',
    `is_private` BOOLEAN NOT NULL DEFAULT TRUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`book_id`) REFERENCES `books`(`id`) ON DELETE CASCADE,
    INDEX `idx_user_notes_user_id` (`user_id`),
    INDEX `idx_user_notes_book_id` (`book_id`),
    INDEX `idx_user_notes_type` (`note_type`),
    INDEX `idx_user_notes_chapter` (`chapter_number`),
    INDEX `idx_user_notes_page` (`page_number`),
    INDEX `idx_user_notes_created` (`created_at`),
    FULLTEXT KEY `ft_selected_text` (`selected_text`),
    FULLTEXT KEY `ft_note_text` (`note_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for search history and analytics
CREATE TABLE IF NOT EXISTS `search_history` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `user_id` INT(11) NULL,
    `search_query` VARCHAR(500) NOT NULL,
    `search_type` ENUM('content', 'notes', 'mixed') NOT NULL DEFAULT 'mixed',
    `results_count` INT(11) NOT NULL DEFAULT 0,
    `search_time_ms` INT(11) NOT NULL DEFAULT 0,
    `searched_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ip_address` VARCHAR(45) NULL,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_search_history_user_id` (`user_id`),
    INDEX `idx_search_history_searched_at` (`searched_at`),
    INDEX `idx_search_history_query` (`search_query`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for book parsing status and metadata
CREATE TABLE IF NOT EXISTS `book_parsing_status` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `book_id` INT(11) NOT NULL,
    `parsing_status` ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `parsing_method` VARCHAR(100) NULL,
    `total_pages` INT(11) NULL,
    `total_words` INT(11) NULL,
    `total_chapters` INT(11) NULL,
    `error_message` TEXT NULL,
    `started_at` TIMESTAMP NULL,
    `completed_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`book_id`) REFERENCES `books`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_book_parsing_status` (`book_id`),
    INDEX `idx_parsing_status` (`parsing_status`),
    INDEX `idx_parsing_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Writing Projects table for Research Creator 2.0
CREATE TABLE IF NOT EXISTS `writing_projects` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `user_id` INT(11) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `genre` VARCHAR(100) NULL,
    `category` ENUM('article', 'essay', 'research', 'creative', 'analysis', 'report', 'other') NOT NULL DEFAULT 'article',
    `content` LONGTEXT NULL,
    `content_plain` LONGTEXT NULL COMMENT 'Plain text version for search',
    `word_count` INT(11) NOT NULL DEFAULT 0,
    `status` ENUM('draft', 'active', 'completed', 'archived') NOT NULL DEFAULT 'draft',
    `start_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_date` DATETIME NULL,
    `last_modified` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `template_id` INT(11) NULL,
    `ai_assistant_settings` JSON NULL,
    `metadata` JSON NULL COMMENT 'Additional project metadata',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`template_id`) REFERENCES `research_project_templates`(`id`) ON DELETE SET NULL,
    INDEX `idx_writing_projects_user_id` (`user_id`),
    INDEX `idx_writing_projects_status` (`status`),
    INDEX `idx_writing_projects_category` (`category`),
    INDEX `idx_writing_projects_last_modified` (`last_modified`),
    INDEX `idx_writing_projects_word_count` (`word_count`),
    FULLTEXT KEY `ft_writing_content` (`content_plain`, `title`, `description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Writing Project Sections table for document structure
CREATE TABLE IF NOT EXISTS `writing_project_sections` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `project_id` INT(11) NOT NULL,
    `section_title` VARCHAR(255) NOT NULL,
    `section_content` LONGTEXT NULL,
    `section_order` INT(11) NOT NULL DEFAULT 0,
    `section_type` ENUM('introduction', 'body', 'conclusion', 'abstract', 'methodology', 'results', 'discussion', 'references', 'appendix', 'custom') NOT NULL DEFAULT 'custom',
    `word_count` INT(11) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`project_id`) REFERENCES `writing_projects`(`id`) ON DELETE CASCADE,
    INDEX `idx_writing_sections_project_id` (`project_id`),
    INDEX `idx_writing_sections_order` (`section_order`),
    INDEX `idx_writing_sections_type` (`section_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Writing Project Annotations table for comments, highlights, etc.
CREATE TABLE IF NOT EXISTS `writing_project_annotations` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `project_id` INT(11) NOT NULL,
    `section_id` INT(11) NULL,
    `annotation_type` ENUM('comment', 'highlight', 'note', 'suggestion', 'citation') NOT NULL DEFAULT 'comment',
    `annotation_text` TEXT NULL,
    `position_start` INT(11) NULL,
    `position_end` INT(11) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`project_id`) REFERENCES `writing_projects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`section_id`) REFERENCES `writing_project_sections`(`id`) ON DELETE CASCADE,
    INDEX `idx_writing_annotations_project_id` (`project_id`),
    INDEX `idx_writing_annotations_section_id` (`section_id`),
    INDEX `idx_writing_annotations_type` (`annotation_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Writing Categories lookup table
CREATE TABLE IF NOT EXISTS `writing_categories` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `category_name` VARCHAR(100) NOT NULL,
    `category_description` TEXT NULL,
    `badge_class` VARCHAR(50) NOT NULL DEFAULT 'badge-light',
    `sort_order` INT(11) NOT NULL DEFAULT 0,
    `is_active` BOOLEAN NOT NULL DEFAULT TRUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_category_name` (`category_name`),
    INDEX `idx_writing_categories_sort_order` (`sort_order`),
    INDEX `idx_writing_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

