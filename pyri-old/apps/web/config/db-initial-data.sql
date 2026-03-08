-- Pyri Database Initial Production Data
-- Essential default data required for production deployment
-- This includes all lookup tables, bit flags, and default options needed for forms and system functionality

USE pyri;

-- User roles (required for user management)
INSERT INTO user_roles (name, description) VALUES
('Admin', 'Full system administrator access'),
('Editor', 'Can create and edit content'),
('Viewer', 'Can view content only'),
('Trial', 'Limited trial access')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- Book genres (required for book management)
INSERT INTO genres (name) VALUES
('Fiction'),
('Non-Fiction'),
('Science Fiction'),
('Fantasy'),
('Mystery'),
('Romance'),
('Thriller'),
('Biography'),
('History'),
('Science'),
('Technology'),
('Business'),
('Self-Help'),
('Education'),
('Classic Literature'),
('Poetry'),
('Drama'),
('Philosophy'),
('Religion'),
('Travel')
ON DUPLICATE KEY UPDATE name = VALUES(name);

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

-- Essential default data for personal goal setup functionality
INSERT INTO goal_types (type_key, type_name, category, description, sort_order) VALUES
('books_read', 'Books Read', 'reading', 'Track the number of books completed', 1),
('pages_read', 'Pages Read', 'reading', 'Track the number of pages read', 2),
('reading_time', 'Reading Time (minutes)', 'reading', 'Track time spent reading', 3),
('articles_read', 'Articles Read', 'reading', 'Track the number of articles read', 4),
('journal_entries', 'Journal Entries', 'writing', 'Track personal journal entries written', 1),
('blog_posts', 'Blog Posts', 'writing', 'Track blog posts or articles written', 2),
('notes_taken', 'Notes Taken', 'writing', 'Track reading notes and summaries', 3),
('creative_writing', 'Creative Writing Pieces', 'writing', 'Track creative writing projects', 4)
ON DUPLICATE KEY UPDATE type_name = VALUES(type_name), description = VALUES(description);

INSERT INTO goal_periods (period_key, period_name, description, sort_order) VALUES
('daily', 'Daily', 'Daily goal tracking', 1),
('weekly', 'Weekly', 'Weekly goal tracking', 2),
('monthly', 'Monthly', 'Monthly goal tracking', 3),
('yearly', 'Yearly', 'Yearly goal tracking', 4)
ON DUPLICATE KEY UPDATE period_name = VALUES(period_name), description = VALUES(description);

-- Insert default intellectual domains (gutenberg_topic_ids will be populated by data loading script)
INSERT INTO default_intellectual_domains (domain_name, domain_icon, description, sort_order) VALUES
('Philosophy', 'ti-brain', 'Philosophical thinking and reasoning', 1),
('Science', 'ti-flask', 'Scientific inquiry and discovery', 2),
('Technology', 'ti-cpu', 'Technology and digital innovation', 3),
('Literature', 'ti-book', 'Literary analysis and appreciation', 4),
('History', 'ti-clock', 'Historical analysis and understanding', 5),
('Art & Culture', 'ti-palette', 'Artistic expression and creativity', 6),
('Psychology', 'ti-mood-smile', 'Human behavior and mental processes', 7),
('Politics', 'ti-users', 'Political systems and governance', 8),
('Economics', 'ti-chart-line', 'Economic systems and analysis', 9),
('Health & Medicine', 'ti-heart', 'Health sciences and medicine', 10),
('Education', 'ti-school', 'Educational theory and practice', 11),
('Environment', 'ti-leaf', 'Environmental science and sustainability', 12),
('Mathematics', 'ti-calculator', 'Mathematical reasoning and problem-solving', 13),
('Business', 'ti-briefcase', 'Business and management', 14),
('Law', 'ti-gavel', 'Legal systems and jurisprudence', 15)
ON DUPLICATE KEY UPDATE domain_icon = VALUES(domain_icon), description = VALUES(description);

-- AI Companion Settings default data
INSERT INTO ai_interaction_styles (style_key, style_name, description, example_text, sort_order) VALUES
('friendly', 'Friendly and Conversational', 'Warm, approachable tone with casual language that makes learning feel comfortable and engaging', '"Hey! I noticed some really interesting themes in what you just read. The author makes some great points about creativity - want to dive deeper into that concept?"', 1),
('formal', 'Formal and Educational', 'Professional, structured approach with clear explanations and academic tone', '"The text presents three primary arguments regarding cognitive development. I recommend examining the methodological framework outlined in section 2.3 for enhanced comprehension."', 2),
('analytical', 'Analytical and Detailed', 'Data-driven, thorough analysis with focus on evidence and logical reasoning', '"I\'ve analyzed the key themes in this section. The author establishes three main arguments supported by empirical evidence. Would you like me to elaborate on the statistical significance of their findings?"', 3),
('coaching', 'Coaching and Motivational', 'Encouraging, goal-oriented approach that focuses on personal growth and achievement', '"Great progress on this chapter! I can see how this connects to your learning goals. Let\'s explore how you can apply these insights to your personal development journey."', 4)
ON DUPLICATE KEY UPDATE style_name = VALUES(style_name);

INSERT INTO ai_proactivity_levels (level_key, level_name, description, sort_order) VALUES
('low', 'Low - Minimal Interruption', 'AI will only respond when directly engaged and will provide concise answers to your questions without additional insights.', 1),
('medium', 'Medium - Balanced Engagement', 'AI will occasionally suggest insights or ask questions at natural pauses in your reading, while respecting your focus.', 2),
('high', 'High - Active Collaboration', 'AI will regularly offer insights, identify patterns across your readings, and suggest connections to deepen your understanding.', 3)
ON DUPLICATE KEY UPDATE level_name = VALUES(level_name);

INSERT INTO ai_knowledge_areas (area_key, area_name, description, bit_position, sort_order) VALUES
('philosophy', 'Philosophy', 'Ethics, metaphysics, epistemology', 0, 1),
('literature', 'Literature', 'Fiction, poetry, literary analysis', 1, 2),
('psychology', 'Psychology', 'Cognitive science, behavior, development', 2, 3),
('technology', 'Technology', 'Computer science, programming, AI', 3, 4),
('science', 'Science', 'Physics, biology, chemistry, mathematics', 4, 5),
('history', 'History', 'World history, cultural developments', 5, 6),
('business', 'Business & Economics', 'Management, finance, marketing', 6, 7),
('self_improvement', 'Self-improvement', 'Productivity, habits, personal growth', 7, 8),
('arts', 'Arts', 'Visual arts, music, film, design', 8, 9)
ON DUPLICATE KEY UPDATE area_name = VALUES(area_name);

INSERT INTO learning_styles (style_key, style_name, description, bit_value, sort_order) VALUES
('visual', 'Visual Learning', 'Learn best through images, diagrams, and visual representations', 1, 1),
('auditory', 'Auditory Learning', 'Learn best through listening and verbal explanations', 2, 2),
('kinesthetic', 'Kinesthetic Learning', 'Learn best through hands-on activities and movement', 4, 3),
('reading_writing', 'Reading/Writing Learning', 'Learn best through written text and note-taking', 8, 4),
('social', 'Social Learning', 'Learn best through group discussions and collaboration', 16, 5),
('solitary', 'Solitary Learning', 'Learn best through individual study and reflection', 32, 6),
('logical', 'Logical Learning', 'Learn best through structured, step-by-step approaches', 64, 7),
('intuitive', 'Intuitive Learning', 'Learn best through creative and flexible approaches', 128, 8)
ON DUPLICATE KEY UPDATE style_name = VALUES(style_name);

INSERT INTO engagement_preferences (preference_key, preference_name, description, bit_value, sort_order) VALUES
('interactive', 'Interactive Content', 'Prefer interactive elements like quizzes and activities', 1, 1),
('multimedia', 'Multimedia Content', 'Prefer content with videos, audio, and images', 2, 2),
('gamified', 'Gamified Learning', 'Prefer game-like elements and achievement systems', 4, 3),
('structured', 'Structured Learning', 'Prefer clear outlines and organized lesson plans', 8, 4),
('flexible', 'Flexible Pacing', 'Prefer self-paced learning with flexible scheduling', 16, 5),
('collaborative', 'Collaborative Learning', 'Prefer group activities and peer interaction', 32, 6),
('personalized', 'Personalized Content', 'Prefer content tailored to individual interests', 64, 7),
('challenge', 'Challenge-Based', 'Prefer challenging problems and advanced content', 128, 8)
ON DUPLICATE KEY UPDATE preference_name = VALUES(preference_name);

INSERT INTO ai_companion_personality_traits (trait_key, trait_name, description, bit_value, sort_order) VALUES
('friendly', 'Friendly', 'Warm, approachable, and welcoming in interactions', 1, 1),
('professional', 'Professional', 'Formal, structured, and business-like approach', 2, 2),
('casual', 'Casual', 'Relaxed, informal, and conversational style', 4, 3),
('formal', 'Formal', 'Traditional, proper, and academic tone', 8, 4),
('humorous', 'Humorous', 'Witty, playful, and light-hearted interactions', 16, 5),
('serious', 'Serious', 'Focused, earnest, and no-nonsense approach', 32, 6)
ON DUPLICATE KEY UPDATE trait_name = VALUES(trait_name);

INSERT INTO ai_companion_interaction_methods (method_key, method_name, description, bit_value, sort_order) VALUES
('text_chat', 'Text Chat', 'Written conversation and text-based communication', 1, 1),
('voice_chat', 'Voice Chat', 'Spoken conversation and audio interactions', 2, 2),
('visual_aids', 'Visual Aids', 'Diagrams, charts, and visual representations', 4, 3),
('summaries', 'Written Summaries', 'Structured summaries and written reports', 8, 4)
ON DUPLICATE KEY UPDATE method_name = VALUES(method_name);

INSERT INTO ai_companion_learning_support_types (type_key, type_name, description, bit_value, sort_order) VALUES
('explanations', 'Detailed Explanations', 'Comprehensive explanations of complex concepts', 1, 1),
('examples', 'Practical Examples', 'Real-world examples and case studies', 2, 2),
('questions', 'Guiding Questions', 'Thought-provoking questions to deepen understanding', 4, 3),
('resources', 'Additional Resources', 'Links to related materials and further reading', 8, 4)
ON DUPLICATE KEY UPDATE type_name = VALUES(type_name);

-- Location constants (essential for user profiles)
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

-- Research Creator Production Data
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

-- Writing categories for Research Creator 2.0
INSERT INTO writing_categories (category_name, category_description, sort_order) VALUES
('Academic Paper', 'Formal academic research papers and scholarly articles', 1),
('Essay', 'Analytical and argumentative essays', 2),
('Research Article', 'Research-based articles for publication', 3),
('Thesis', 'Master\'s or doctoral thesis work', 4),
('Book Chapter', 'Individual chapters for book projects', 5),
('Review Article', 'Literature reviews and systematic reviews', 6),
('Case Study', 'Detailed case study analysis', 7),
('Report', 'Technical and business reports', 8),
('Proposal', 'Research proposals and project proposals', 9),
('Blog Post', 'Professional blog posts and articles', 10),
('White Paper', 'Authoritative reports and guides', 11),
('Creative Writing', 'Fiction, poetry, and creative non-fiction', 12),
('Other', 'Other types of writing projects', 13)
ON DUPLICATE KEY UPDATE category_description = VALUES(category_description);

-- Gutenberg topics for enhanced onboarding system
INSERT INTO gutenberg_topics (topic_key, topic_name, description, category, sort_order) VALUES
-- Core academic subjects
('philosophy', 'Philosophy', 'Philosophy, ethics, logic, and metaphysics', 'philosophy', 1),
('science', 'Science', 'Natural sciences, physics, chemistry, biology', 'science', 2),
('history', 'History', 'Historical events, periods, and civilizations', 'history', 3),
('biography', 'Biography', 'Life stories and biographical works', 'biography', 4),
('fiction', 'Fiction', 'Novels, short stories, and fictional works', 'fiction', 5),
('poetry', 'Poetry', 'Poems, verse, and poetic works', 'poetry', 6),
('drama', 'Drama', 'Plays, theatrical works, and dramatic literature', 'drama', 7),

-- Specialized subjects  
('mathematics', 'Mathematics', 'Mathematical concepts, theories, and applications', 'science', 10),
('psychology', 'Psychology', 'Human behavior, mental processes, and psychological studies', 'science', 11),
('sociology', 'Sociology', 'Society, social behavior, and social institutions', 'non-fiction', 12),
('economics', 'Economics', 'Economic theory, finance, and business', 'non-fiction', 13),
('politics', 'Politics', 'Political science, government, and governance', 'non-fiction', 14),
('law', 'Law', 'Legal studies, jurisprudence, and legal systems', 'non-fiction', 15),
('religion', 'Religion', 'Religious texts, theology, and spiritual works', 'non-fiction', 16),
('linguistics', 'Linguistics', 'Language study, grammar, and linguistic analysis', 'non-fiction', 17),

-- Arts and literature
('art', 'Art', 'Visual arts, art history, and artistic theory', 'non-fiction', 20),
('music', 'Music', 'Musical theory, composition, and music history', 'non-fiction', 21),
('literature', 'Literature', 'Literary criticism, analysis, and literary history', 'non-fiction', 22),
('classics', 'Classics', 'Ancient Greek and Roman literature and culture', 'fiction', 23),

-- Geography and culture
('geography', 'Geography', 'Physical and human geography, maps, and regions', 'non-fiction', 30),
('travel', 'Travel', 'Travel literature, exploration, and cultural observations', 'non-fiction', 31),
('anthropology', 'Anthropology', 'Human cultures, societies, and cultural studies', 'non-fiction', 32),

-- Children and education
('children', 'Children\'s Literature', 'Books written for children and young readers', 'children', 40),
('education', 'Education', 'Educational theory, pedagogy, and learning', 'non-fiction', 41),

-- Reference and practical
('reference', 'Reference', 'Dictionaries, encyclopedias, and reference works', 'reference', 50),
('technology', 'Technology', 'Technology, engineering, and technical subjects', 'science', 51),
('medicine', 'Medicine', 'Medical texts, health, and medical science', 'science', 52),
('agriculture', 'Agriculture', 'Farming, agriculture, and rural studies', 'science', 53),

-- Popular genres
('adventure', 'Adventure', 'Adventure stories and tales of exploration', 'fiction', 60),
('mystery', 'Mystery', 'Mystery stories, detective fiction, and thrillers', 'fiction', 61),
('romance', 'Romance', 'Romantic literature and love stories', 'fiction', 62),
('horror', 'Horror', 'Horror stories and supernatural fiction', 'fiction', 63),
('fantasy', 'Fantasy', 'Fantasy literature and magical stories', 'fiction', 64),
('science-fiction', 'Science Fiction', 'Science fiction and speculative fiction', 'fiction', 65),

-- Other subjects
('war', 'War', 'Military history, warfare, and conflict studies', 'history', 70),
('nature', 'Nature', 'Natural history, ecology, and environmental studies', 'science', 71),
('sports', 'Sports', 'Sports, games, and recreational activities', 'non-fiction', 72),
('cooking', 'Cooking', 'Cookbooks, recipes, and culinary arts', 'non-fiction', 73),
('humor', 'Humor', 'Comedy, satire, and humorous works', 'fiction', 74)
ON DUPLICATE KEY UPDATE 
    topic_name = VALUES(topic_name), 
    description = VALUES(description), 
    category = VALUES(category),
    sort_order = VALUES(sort_order);