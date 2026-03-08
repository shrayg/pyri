-- Pyri Database Test Data
-- Development and testing data only - not for production use
-- This includes test users, test books, user preferences, and test research projects

USE pyri;

-- Insert test users (only for development/testing)
INSERT INTO users (first_name, last_name, email, password_hash, role_id, status, last_login) VALUES
('John', 'Doe', 'john.doe@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 'active', '2025-05-10 09:43:00'),
('Jane', 'Smith', 'jane.smith@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 'suspended', '2025-05-08 14:15:00'),
('Robert', 'Johnson', 'robert.johnson@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, 'active', '2025-05-10 07:22:00'),
('Alice', 'Brown', 'alice.brown@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 'active', '2025-05-09 11:30:00'),
('Michael', 'Davis', 'michael.davis@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 'active', '2025-05-11 16:45:00'),
('Emily', 'Wilson', 'emily.wilson@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, 'active', '2025-05-12 08:30:00'),
('David', 'Miller', 'david.miller@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, 'pending', NULL),
('Sarah', 'Garcia', 'sarah.garcia@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 'active', '2025-05-13 12:15:00'),
('James', 'Martinez', 'james.martinez@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, 'suspended', '2025-05-07 10:20:00'),
('Lisa', 'Anderson', 'lisa.anderson@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 'active', '2025-05-14 15:00:00'),
('Cognito', 'Test', 'test@pyri-cognito.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 'active', '2025-08-19 10:00:00')
ON DUPLICATE KEY UPDATE email = email;

-- Update test users with profile completion data and random preferences
UPDATE users SET 
    profile_completion = CASE 
        WHEN status = 'active' THEN FLOOR(RAND() * 40) + 60
        WHEN status = 'pending' THEN FLOOR(RAND() * 30) + 10
        WHEN status = 'suspended' THEN FLOOR(RAND() * 50) + 20
        ELSE 50
    END,
    avatar = NULL,
    theme = CASE 
        WHEN id % 4 = 0 THEN 'dark'
        ELSE 'light'
    END,
    notifications = CASE 
        WHEN id % 3 = 0 THEN FALSE
        ELSE TRUE
    END,
    newsletter = CASE 
        WHEN id % 5 = 0 THEN TRUE
        ELSE FALSE
    END
WHERE id > 0;

-- Truncate books table and related data to remove duplicates
-- Temporarily disable foreign key checks to allow truncation
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE user_reading_progress;
TRUNCATE TABLE user_book_preferences;
TRUNCATE TABLE user_book_access;
TRUNCATE TABLE book_tags;
TRUNCATE TABLE books;
SET FOREIGN_KEY_CHECKS = 1;

-- Insert test books (for development/testing only) - unique books with ISBN and varied categories
INSERT INTO books (title, author, isbn, format, category, file_path, genre_id, rating, total_pages, description, book_type, uploaded_by, has_drm) VALUES
('Sample Fiction Novel', 'Lorem Author', '978-0-123456-78-9', 'epub', 'book', 'books/public/sample-book-1.epub', 1, 4.5, 150, 'A sample fiction novel with Lorem Ipsum content for testing purposes.', 'public_domain', NULL, FALSE),
('Mystery Novel Edition', 'Ipsum Writer', '978-0-234567-89-0', 'epub', 'book', 'books/public/sample-book-2.epub', 5, 4.3, 200, 'A mystery novel with placeholder text content for demonstration.', 'public_domain', NULL, FALSE),
('Random Text Novel', 'Placeholder Author', '978-0-345678-90-1', 'epub', 'book', 'books/public/sample-book-3.epub', 1, 4.1, 180, 'A sample book with random text content for testing the library system.', 'public_domain', NULL, FALSE),
('Science Fiction Sample', 'Demo Writer', '978-0-456789-01-2', 'epub', 'book', 'books/public/sample-book-4.epub', 3, 4.4, 220, 'A science fiction novel with Lorem Ipsum placeholder content.', 'public_domain', NULL, FALSE),
('Romance Sample Book', 'Test Author', '978-0-567890-12-3', 'epub', 'book', 'books/public/sample-book-5.epub', 6, 4.2, 190, 'A romance novel using sample text for library testing.', 'public_domain', NULL, FALSE),
('Fantasy Adventure', 'Sample Writer', '978-0-678901-23-4', 'epub', 'book', 'books/public/sample-book-6.epub', 4, 4.6, 300, 'An epic fantasy adventure with placeholder text content.', 'public_domain', NULL, FALSE),
('Research Paper: AI Ethics', 'Dr. Sample Author', '978-0-789012-34-5', 'pdf', 'pdf', 'books/public/research-paper-1.pdf', 11, 4.3, 25, 'A research paper on AI ethics and implications for society.', 'public_domain', NULL, FALSE),
('Historical Fiction', 'Demo Author', '978-0-890123-45-6', 'epub', 'book', 'books/public/sample-book-8.epub', 9, 4.5, 280, 'A historical fiction novel with sample placeholder text.', 'public_domain', NULL, FALSE),
('Biography Sample', 'Test Writer', '978-0-901234-56-7', 'epub', 'book', 'books/public/sample-book-9.epub', 8, 4.0, 320, 'A sample biography book with Lorem Ipsum content.', 'public_domain', NULL, FALSE),
('Technical Manual: Programming', 'Tech Expert', '978-0-012345-67-8', 'pdf', 'pdf', 'books/public/tech-manual-1.pdf', 13, 3.9, 45, 'A technical manual on programming best practices.', 'public_domain', NULL, FALSE),
('Technology Book', 'Lorem Expert', '978-0-123456-78-0', 'epub', 'book', 'books/public/sample-book-11.epub', 11, 4.4, 240, 'A technology book with placeholder content for demonstration.', 'public_domain', NULL, FALSE),
('Philosophy Text', 'Sample Philosopher', '978-0-234567-89-1', 'epub', 'book', 'books/public/sample-book-12.epub', 18, 4.1, 200, 'A philosophy book with Lorem Ipsum content for testing.', 'public_domain', NULL, FALSE),
('Article: Climate Change', 'Environmental Researcher', '978-0-345678-90-2', 'article', 'article', 'books/public/climate-article-1.pdf', 14, 4.2, 12, 'An article discussing climate change impacts on ecosystems.', 'public_domain', NULL, FALSE),
('Article: Modern Literature', 'Literature Professor', '978-0-456789-01-3', 'article', 'article', 'books/public/literature-article-1.pdf', 1, 4.1, 8, 'An academic article on trends in modern literature.', 'public_domain', NULL, FALSE)
ON DUPLICATE KEY UPDATE title = title;

-- Give all test users access to the public domain books
INSERT INTO user_book_access (user_id, book_id, access_type)
SELECT u.id, b.id, 'public'
FROM users u
CROSS JOIN books b
WHERE b.book_type = 'public_domain'
ON DUPLICATE KEY UPDATE access_type = access_type;

-- Add test book tags (only for books that exist)
INSERT INTO book_tags (book_id, tag_type, assigned_by)
SELECT b.id, 'recommended', 1
FROM books b 
WHERE b.id IN (1, 2, 4, 9) AND EXISTS (SELECT 1 FROM users WHERE id = 1)
UNION ALL
SELECT b.id, 'featured', 1
FROM books b 
WHERE b.id IN (1, 3, 7, 13) AND EXISTS (SELECT 1 FROM users WHERE id = 1)
UNION ALL
SELECT b.id, 'new', 1
FROM books b 
WHERE b.id = 5 AND EXISTS (SELECT 1 FROM users WHERE id = 1)
UNION ALL
SELECT b.id, 'popular', 1
FROM books b 
WHERE b.id = 7 AND EXISTS (SELECT 1 FROM users WHERE id = 1)
ON DUPLICATE KEY UPDATE tag_type = tag_type;

-- Add test reading progress for realistic data with insight levels for completed books
INSERT INTO user_reading_progress (user_id, book_id, current_page, progress_percentage, insight_level, total_reading_time_minutes, last_read_at)
SELECT u.id, b.id, data.current_page, data.progress_percentage, data.insight_level, data.total_reading_time_minutes, data.last_read_at
FROM (
    SELECT 1 as user_id, 1 as book_id, 45 as current_page, 20.6 as progress_percentage, NULL as insight_level, 125 as total_reading_time_minutes, '2025-07-03 14:30:00' as last_read_at
    UNION ALL SELECT 1, 2, 123, 28.5, NULL, 95, '2025-07-02 09:15:00'
    UNION ALL SELECT 1, 3, 89, 27.1, NULL, 78, '2025-07-01 19:45:00'
    UNION ALL SELECT 1, 8, 280, 100.0, 9, 225, '2025-06-25 14:45:00'  -- Completed book with high insight
    UNION ALL SELECT 2, 1, 178, 81.7, NULL, 156, '2025-07-03 11:20:00'
    UNION ALL SELECT 2, 4, 67, 17.8, NULL, 45, '2025-06-30 16:30:00'
    UNION ALL SELECT 2, 6, 300, 100.0, 8, 315, '2025-06-20 16:30:00'  -- Completed book with high insight
    UNION ALL SELECT 3, 7, 345, 28.4, NULL, 189, '2025-07-03 20:15:00'
    UNION ALL SELECT 3, 2, 200, 100.0, 7, 235, '2025-06-28 12:45:00'  -- Completed book with medium insight
    UNION ALL SELECT 3, 5, 190, 100.0, 8, 165, '2025-06-15 18:20:00'  -- Completed book with high insight
    UNION ALL SELECT 4, 1, 12, 5.5, NULL, 25, '2025-07-04 08:30:00'
    UNION ALL SELECT 4, 9, 89, 29.0, NULL, 67, '2025-07-02 15:20:00'
    UNION ALL SELECT 4, 12, 200, 100.0, 6, 180, '2025-06-10 21:15:00'  -- Completed book with medium insight
) data
INNER JOIN users u ON u.id = data.user_id
INNER JOIN books b ON b.id = data.book_id
ON DUPLICATE KEY UPDATE progress_percentage = VALUES(progress_percentage), insight_level = VALUES(insight_level), total_reading_time_minutes = VALUES(total_reading_time_minutes);

-- Add test user book preferences (favorites)
INSERT INTO user_book_preferences (user_id, book_id, is_favorite, personal_rating)
SELECT u.id, b.id, data.is_favorite, data.personal_rating
FROM (
    SELECT 1 as user_id, 1 as book_id, TRUE as is_favorite, 4.5 as personal_rating
    UNION ALL SELECT 1, 2, TRUE, 5.0
    UNION ALL SELECT 1, 7, TRUE, 4.8
    UNION ALL SELECT 2, 1, FALSE, 4.0
    UNION ALL SELECT 2, 4, TRUE, 4.7
    UNION ALL SELECT 3, 2, TRUE, 4.9
    UNION ALL SELECT 3, 7, TRUE, 5.0
    UNION ALL SELECT 4, 9, TRUE, 4.3
) data
INNER JOIN users u ON u.id = data.user_id
INNER JOIN books b ON b.id = data.book_id
ON DUPLICATE KEY UPDATE is_favorite = VALUES(is_favorite);

-- Create default notification settings for test users
INSERT INTO user_notification_settings (user_id, reading_reminders_enabled, reading_frequency_id, reading_time, reading_days_flags, reflection_prompts_enabled, reflection_frequency_id, reflection_types_flags, reflection_delivery_time, insight_connections_enabled, insight_connection_threshold_id, insight_frequency_id, insight_delivery_time)
SELECT id, TRUE, 1, '19:00:00', 31, TRUE, 1, 7, '20:00:00', FALSE, 2, 2, '09:00:00'
FROM users 
WHERE id NOT IN (SELECT user_id FROM user_notification_settings)
ON DUPLICATE KEY UPDATE reading_reminders_enabled = VALUES(reading_reminders_enabled);

-- Insert test user goals (for user ID 1)
INSERT INTO user_goals (user_id, goal_type_id, period_id, target_value, current_value, pace_level, prompts_frequency) VALUES
(1, 1, 3, 4, 1, 3, 2),  -- 4 books per month, currently read 1, medium pace, medium prompts
(1, 2, 2, 350, 125, 4, 3),  -- 350 pages per week, currently read 125, fast pace, frequent prompts
(1, 5, 1, 1, 0, 3, 2),  -- 1 journal entry per day, none yet, medium pace, medium prompts
(1, 7, 2, 5, 2, 3, 4)   -- 5 notes per week, currently have 2, medium pace, very frequent prompts
ON DUPLICATE KEY UPDATE target_value = VALUES(target_value);

-- Insert default intellectual domains for test users (unselected by default)
INSERT INTO user_intellectual_domains (user_id, domain_name, is_default, is_selected)
SELECT u.id, d.domain_name, 1, 0
FROM users u
CROSS JOIN default_intellectual_domains d
WHERE u.id <= 5 AND u.id != 1  -- Only for test users 2-5, not user 1 (leave user 1 for onboarding)
ON DUPLICATE KEY UPDATE is_selected = is_selected;

-- User 1 gets no pre-selected domains (clean onboarding experience)
-- Custom domains removed for user 1 to test clean onboarding

-- AI Companion Settings Test Data for test users
INSERT INTO user_ai_companion_settings (user_id, interaction_style_id, proactivity_level_id, knowledge_areas_flags) VALUES
(1, 3, 2, 135), -- Test user: Analytical style, Medium proactivity, Philosophy+Literature+Psychology+Self-improvement selected
(2, 1, 1, 7),   -- Test user 2: Friendly style, Low proactivity, Philosophy+Literature+Psychology
(3, 4, 3, 504), -- Test user 3: Coaching style, High proactivity, Technology+Science+Business+Arts
(4, 2, 2, 0)    -- Test user 4: Formal style, Medium proactivity, no specific knowledge areas selected
ON DUPLICATE KEY UPDATE
    interaction_style_id = VALUES(interaction_style_id),
    proactivity_level_id = VALUES(proactivity_level_id),
    knowledge_areas_flags = VALUES(knowledge_areas_flags),
    updated_at = CURRENT_TIMESTAMP;

-- Cognitive Domain Preferences Test Data for test users
INSERT INTO user_cognitive_domain_preferences (user_id, blooms_taxonomy_flags, complexity_level, learning_styles_flags, interaction_level, engagement_preferences_flags) VALUES
(1, 15, 4, 35, 3, 25),    -- Test user 1: Remember+Understand+Apply+Analyze (15), Advanced (4), Visual+Auditory+Social (35), Balanced (3), Interactive+Multimedia+Structured (25)
(2, 3, 2, 12, 2, 68),     -- Test user 2: Remember+Understand (3), Beginner (2), Reading/Writing+Kinesthetic (12), Mostly Independent (2), Structured+Personalized (68)
(3, 48, 5, 192, 4, 15),   -- Test user 3: Evaluate+Create (48), Expert (5), Logical+Intuitive (192), Mostly Collaborative (4), Interactive+Multimedia+Gamified (15)
(4, 31, 3, 5, 3, 240),    -- Test user 4: Remember+Understand+Apply+Analyze+Evaluate (31), Intermediate (3), Visual+Kinesthetic (5), Balanced (3), Personalized+Challenge (240)
(5, 7, 2, 40, 2, 10)      -- Test user 5: Remember+Understand+Apply (7), Beginner (2), Solitary (40), Mostly Independent (2), Multimedia+Structured (10)
ON DUPLICATE KEY UPDATE
    blooms_taxonomy_flags = VALUES(blooms_taxonomy_flags),
    complexity_level = VALUES(complexity_level),
    learning_styles_flags = VALUES(learning_styles_flags),
    interaction_level = VALUES(interaction_level),
    engagement_preferences_flags = VALUES(engagement_preferences_flags),
    updated_at = CURRENT_TIMESTAMP;

-- Research Creator Test Data

-- Insert test custom templates for user 1
INSERT INTO research_project_templates (template_name, template_description, template_category, template_badge_class, estimated_timeline, created_by, is_global) VALUES
('PhD Dissertation', 'Comprehensive template for doctoral dissertation research with methodology and literature review sections.', 'Custom', 'badge-light bg-blue-light', '2-3 years', 1, FALSE),
('Competitive Analysis', 'Deep-dive template for analyzing market competitors and positioning strategies.', 'Custom', 'badge-light bg-purple-light', '6-8 weeks', 1, FALSE)
ON DUPLICATE KEY UPDATE template_description = VALUES(template_description);

-- Insert test template sections for custom templates
INSERT INTO research_template_sections (template_id, section_title, section_description, section_order) 
SELECT t.id, sections.title, sections.description, sections.section_order
FROM research_project_templates t
CROSS JOIN (
    SELECT 'Abstract' as title, 'Summary of the entire research project' as description, 1 as section_order
    UNION ALL SELECT 'Literature Review', 'Comprehensive review of existing research', 2
    UNION ALL SELECT 'Methodology', 'Research methods and approach', 3
    UNION ALL SELECT 'Data Analysis', 'Analysis of collected data', 4
    UNION ALL SELECT 'Results', 'Key findings and outcomes', 5
    UNION ALL SELECT 'Discussion', 'Interpretation and implications', 6
    UNION ALL SELECT 'Conclusion', 'Summary and future work', 7
) sections
WHERE t.template_name = 'PhD Dissertation' AND t.created_by = 1
ON DUPLICATE KEY UPDATE section_title = VALUES(section_title);

INSERT INTO research_template_sections (template_id, section_title, section_description, section_order) 
SELECT t.id, sections.title, sections.description, sections.section_order
FROM research_project_templates t
CROSS JOIN (
    SELECT 'Market Overview' as title, 'Current market landscape and trends' as description, 1 as section_order
    UNION ALL SELECT 'Competitor Identification', 'List and categorize key competitors', 2
    UNION ALL SELECT 'Feature Comparison', 'Side-by-side feature analysis', 3
    UNION ALL SELECT 'Pricing Analysis', 'Competitor pricing strategies', 4
    UNION ALL SELECT 'SWOT Analysis', 'Strengths, weaknesses, opportunities, threats', 5
    UNION ALL SELECT 'Strategic Recommendations', 'Actionable insights and recommendations', 6
) sections
WHERE t.template_name = 'Competitive Analysis' AND t.created_by = 1
ON DUPLICATE KEY UPDATE section_title = VALUES(section_title);

-- Insert test research projects for multiple users
INSERT INTO user_research_projects (user_id, template_id, project_title, project_description, research_domains_flags, priority_level_id, visibility_level_id, ai_assistant_flags, start_date, target_end_date, is_draft) VALUES
-- User 1 projects
(1, 1, 'AI Ethics in Healthcare', 'Exploring ethical implications of artificial intelligence in medical diagnosis and treatment decisions.', 5, 1, 1, 31, '2025-07-01', '2025-09-30', TRUE),
(1, 2, 'Consumer Behavior Analysis', 'Understanding purchase patterns in the post-pandemic retail environment.', 2, 2, 2, 15, '2025-06-15', '2025-08-15', FALSE),
(1, 3, 'Science Fiction Writing Research', 'Researching themes and worldbuilding techniques for my upcoming sci-fi novel.', 16, 3, 1, 7, '2025-05-01', NULL, TRUE),

-- User 2 projects  
(2, 1, 'Remote Work Productivity Study', 'Analyzing factors that impact productivity in remote work environments.', 3, 1, 2, 23, '2025-07-05', '2025-10-05', FALSE),
(2, 4, 'Learning Spanish Language', 'Personal project to achieve conversational fluency in Spanish.', 32, 3, 1, 3, '2025-06-01', '2025-12-31', TRUE),

-- User 3 projects
(3, 2, 'FinTech Market Analysis', 'Comprehensive analysis of emerging financial technology trends and opportunities.', 2, 1, 3, 19, '2025-07-10', '2025-09-10', FALSE),
(3, 5, 'Climate Change Impact Trends', 'Tracking and analyzing climate change impacts on agriculture and food security.', 4, 2, 2, 47, '2025-01-01', '2025-12-31', TRUE)
ON DUPLICATE KEY UPDATE project_title = VALUES(project_title);

-- Test data for Research Creator 2.0 - Writing Projects
INSERT INTO writing_projects (user_id, title, description, content, category, status, word_count, created_at, updated_at) VALUES
-- User 1 writing projects
(1, 'The Ethics of AI in Healthcare', 'A comprehensive research paper examining the ethical implications of artificial intelligence systems in medical diagnosis and patient care.', 
'<h1>Introduction</h1><p>Artificial intelligence has revolutionized many aspects of healthcare, from diagnostic imaging to drug discovery. However, with these advancements come significant ethical challenges that must be carefully considered...</p><h2>Literature Review</h2><p>Recent studies have highlighted several key ethical concerns regarding AI in healthcare...</p>', 
'research', 'active', 2847, '2025-01-15 09:00:00', '2025-01-20 14:30:00'),

(1, 'Consumer Behavior in Digital Markets', 'An analysis of how consumer behavior has evolved in the digital marketplace, focusing on e-commerce patterns and psychological factors.', 
'<h1>Abstract</h1><p>This study examines changing consumer behavior patterns in digital markets, with particular focus on the psychological factors that influence online purchasing decisions...</p><h2>Methodology</h2><p>We employed a mixed-methods approach combining quantitative surveys with qualitative interviews...</p>', 
'analysis', 'draft', 1205, '2025-01-10 10:15:00', '2025-01-18 16:45:00'),

(1, 'Quick Notes on Machine Learning', 'Personal notes and observations about machine learning algorithms and their applications.', 
'<h1>Random Forest Algorithm</h1><p>Today I learned about the Random Forest algorithm. Key points:</p><ul><li>Ensemble method combining multiple decision trees</li><li>Reduces overfitting compared to single trees</li><li>Good for both classification and regression</li></ul>', 
'other', 'completed', 342, '2025-01-05 08:00:00', '2025-01-12 11:20:00'),

-- User 2 writing projects
(2, 'Remote Work Productivity Study', 'A comprehensive study examining factors that impact productivity in remote work environments, including technology, workspace design, and management practices.', 
'<h1>Executive Summary</h1><p>Remote work has become increasingly prevalent, yet our understanding of productivity factors in distributed teams remains limited. This study aims to...</p><h2>Research Questions</h2><p>1. What environmental factors most significantly impact remote work productivity?</p><p>2. How do different management styles affect remote team performance?</p>', 
'research', 'active', 3421, '2025-01-08 09:30:00', '2025-01-22 13:15:00'),

(2, 'Blog Post: Future of Work', 'A blog post discussing the future of work in a post-pandemic world, exploring hybrid models and their implications.', 
'<h1>The Future of Work is Here</h1><p>The pandemic has fundamentally changed how we think about work. Companies that once insisted on in-person collaboration have discovered that remote work can be equally, if not more, productive...</p><p>But what does this mean for the future?</p>', 
'article', 'completed', 892, '2025-01-12 14:00:00', '2025-01-19 10:30:00'),

-- User 3 writing projects
(3, 'Climate Change and Agriculture', 'Research article on the impact of climate change on global agriculture systems and food security.', 
'<h1>Climate Change Impacts on Global Agriculture</h1><p>Climate change represents one of the most significant threats to global food security in the 21st century. Rising temperatures, changing precipitation patterns, and extreme weather events are already affecting crop yields worldwide...</p><h2>Current Evidence</h2><p>Recent data from the IPCC shows that...</p>', 
'research', 'draft', 1876, '2025-01-20 11:00:00', '2025-01-25 09:45:00'),

(3, 'FinTech Innovation Report', 'A comprehensive report on emerging financial technology trends and their market implications.', 
'<h1>Executive Summary</h1><p>The financial technology sector continues to evolve rapidly, with blockchain, artificial intelligence, and mobile payments leading the charge...</p><h2>Market Analysis</h2><p>Current market size estimates suggest the global FinTech market will reach $310 billion by 2025...</p>', 
'report', 'completed', 4532, '2025-01-01 08:00:00', '2025-01-15 17:20:00'),

-- User 4 writing projects
(4, 'Personal Development Journal', 'A collection of thoughts and reflections on personal growth and professional development.', 
'<h1>January Reflections</h1><p>This month has been about setting clear goals and establishing better habits. I have been focusing on:</p><ul><li>Morning meditation practice</li><li>Reading more technical books</li><li>Improving time management skills</li></ul>', 
'other', 'active', 567, '2025-01-01 07:00:00', '2025-01-26 08:30:00'),

(4, 'User Experience Design Principles', 'A comprehensive guide to UX design principles for web and mobile applications.', 
'<h1>Introduction to UX Design</h1><p>User Experience (UX) design is the process of creating products that provide meaningful and relevant experiences to users...</p><h2>Core Principles</h2><p>1. User-Centered Design</p><p>2. Consistency</p><p>3. Accessibility</p><p>4. Simplicity</p>', 
'other', 'active', 2134, '2025-01-18 10:00:00', '2025-01-27 15:00:00')
ON DUPLICATE KEY UPDATE title = VALUES(title);

-- Test data for writing project sections
INSERT INTO writing_project_sections (project_id, section_title, section_content, section_order, created_at) VALUES
-- Sections for "The Ethics of AI in Healthcare" (project_id = 1)
(1, 'Introduction', 'Overview of AI in healthcare and ethical considerations', 1, '2025-01-15 09:00:00'),
(1, 'Literature Review', 'Review of existing research on AI ethics in healthcare', 2, '2025-01-15 09:00:00'),
(1, 'Ethical Framework', 'Proposed ethical framework for AI implementation', 3, '2025-01-15 09:00:00'),
(1, 'Case Studies', 'Real-world examples of ethical dilemmas', 4, '2025-01-15 09:00:00'),
(1, 'Recommendations', 'Policy and implementation recommendations', 5, '2025-01-15 09:00:00'),
(1, 'Conclusion', 'Summary and future research directions', 6, '2025-01-15 09:00:00'),

-- Sections for "Remote Work Productivity Study" (project_id = 4)
(4, 'Abstract', 'Study summary and key findings', 1, '2025-01-08 09:30:00'),
(4, 'Background', 'Context and motivation for the study', 2, '2025-01-08 09:30:00'),
(4, 'Methodology', 'Research methods and data collection', 3, '2025-01-08 09:30:00'),
(4, 'Results', 'Statistical analysis and findings', 4, '2025-01-08 09:30:00'),
(4, 'Discussion', 'Interpretation of results and implications', 5, '2025-01-08 09:30:00'),
(4, 'Limitations', 'Study limitations and future work', 6, '2025-01-08 09:30:00'),

-- Sections for "Climate Change and Agriculture" (project_id = 6)
(6, 'Executive Summary', 'Key findings and recommendations', 1, '2025-01-20 11:00:00'),
(6, 'Current Evidence', 'Review of climate change impacts on agriculture', 2, '2025-01-20 11:00:00'),
(6, 'Regional Analysis', 'Climate impacts by geographic region', 3, '2025-01-20 11:00:00'),
(6, 'Adaptation Strategies', 'Proposed solutions and interventions', 4, '2025-01-20 11:00:00'),
(6, 'Policy Implications', 'Recommendations for policymakers', 5, '2025-01-20 11:00:00')
ON DUPLICATE KEY UPDATE section_title = VALUES(section_title);

-- Test data for writing project annotations
INSERT INTO writing_project_annotations (project_id, annotation_text, annotation_type, position_start, position_end, created_at) VALUES
-- Annotations for "The Ethics of AI in Healthcare" (project_id = 1)
(1, 'Need to expand on the potential benefits of AI diagnosis to provide a balanced perspective', 'comment', 156, 234, '2025-01-16 10:15:00'),
(1, 'This section needs more recent citations - look for 2024 studies', 'comment', 445, 567, '2025-01-17 14:30:00'),
(1, 'Important point about patient consent and data privacy', 'highlight', 789, 856, '2025-01-18 09:45:00'),

-- Annotations for "Remote Work Productivity Study" (project_id = 4)
(4, 'Consider adding a section on work-life balance metrics', 'comment', 234, 287, '2025-01-12 11:20:00'),
(4, 'Survey questions need to be reviewed for bias', 'comment', 567, 634, '2025-01-15 16:45:00'),
(4, 'Statistical significance needs to be clearly stated', 'highlight', 892, 945, '2025-01-20 08:30:00'),

-- Annotations for "Climate Change and Agriculture" (project_id = 6)
(6, 'Add more specific data on crop yield changes', 'comment', 123, 189, '2025-01-22 13:15:00'),
(6, 'Consider including economic impact analysis', 'comment', 456, 523, '2025-01-24 10:00:00'),
(6, 'Key finding that should be highlighted in the executive summary', 'highlight', 678, 745, '2025-01-25 09:45:00')
ON DUPLICATE KEY UPDATE annotation_text = VALUES(annotation_text);