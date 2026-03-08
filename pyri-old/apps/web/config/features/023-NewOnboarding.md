# Feature 023: New Onboarding System

## Overview
Create a comprehensive onboarding page that helps users discover books based on their intellectual interests and integrates seamlessly with the Project Gutenberg library system. The enhanced version features a two-tier selection system with common domains as clickable tags and other domains in a Select2 dropdown with custom domain support.

## Static Model
static model: /s3/static-model/onboarding.html

## Core Requirements

### Enhanced Onboarding Page Implementation
- **Two-tier selection system**: Common domains as clickable tags, others in Select2 dropdown
- **Common domains as tags**: Philosophy, Psychology, Literature, Technology, Science, History, Education, Self-Improvement, Parenting displayed as clickable pills
- **Select2 dropdown for other domains**: Art & Culture, Politics, Economics, Health & Medicine, Environment, Mathematics, Business, Law
- **Custom domain support**: Users can add custom domains directly in Select2 with tagging functionality
- **Enhanced data structure**: Uses `is_common` flag in default_intellectual_domains table
- **Improved user experience**: Visual separation between most common and specialized domains
- "Start with your first book" button processes all selections and navigates to library
- "Skip for now" button takes users to home-app-user page

### Database Enhancements

#### Gutenberg Topics Integration
- **Create gutenberg_topics table** with comprehensive topic list from Project Gutenberg
- Include topic_key, topic_name, description, category, is_active, sort_order
- Categories: fiction, non-fiction, poetry, drama, reference, children, biography, history, science, philosophy, other

#### Enhanced Domain Mapping with Common/Other Classification
- **Added is_common column** to default_intellectual_domains table to categorize domains
- **Map default intellectual domains** to specific Gutenberg topics with IDs via gutenberg_topic_ids JSON column
- **Support multiple domain search** - users can select multiple intellectual domains from both tiers
- **Intelligent custom domain mapping** - search gutenberg_topics table to find best matches for custom domains
- **Database-driven common domain identification** - frontend dynamically loads and separates domains

#### Multi-Domain Search Optimization
- **Single API call optimization** - use Gutenberg's native multi-topic search (?topic=philosophy&topic=science&topic=fiction)
- **Smart domain analysis** - analyze book subjects/bookshelves to determine which domains each book belongs to
- **Relevance-based sorting** - books found in multiple domains appear first

### Frontend Enhancements

#### Select2 Integration for Other Domains
- **Select2 library integration** for other (non-common) domains dropdown
- **Tags support** - users can add custom domains directly in Select2
- **Multi-select functionality** - select multiple other domains plus custom ones
- **Custom domain creation** - type and press Enter to add custom domains
- **Visual indicators** - custom domains marked with "(custom)" label
- **Session storage** - selected domains stored for library page integration

#### Improved Search Results
- **Integrate multi-domain results** into general search results list
- **Remove separate domain search results** - unified search experience
- **Domain badges** - show which intellectual domains each book matches
- **Multi-domain highlighting** - highlight books that span multiple user interests
- **Closeable alerts** - add close button to search result alerts

### API Enhancements

#### Multi-Domain Support
- **Enhanced onboarding API** - return all selected domains and their Gutenberg mappings
- **Optimized Gutenberg search API** - support multiple topic parameters in single call
- **Backward compatibility** - maintain support for single domain searches
- **Smart custom domain mapping** - AI-powered mapping of custom domains to Gutenberg topics

#### Search Result Enrichment
- **Include full metadata** - subjects, bookshelves, authors arrays for domain analysis
- **Domain classification** - analyze and tag books with matching intellectual domains
- **Relevance scoring** - prioritize interdisciplinary books

### User Experience Flow

1. **Onboarding Selection**
   - User selects multiple intellectual domains (e.g., "Philosophy", "Science", "Creative Writing")
   - Custom domains are intelligently mapped to Gutenberg topics

2. **Library Integration**
   - Click "Start with your first book" → Navigate to library with parameters
   - Select2 dropdown preloaded with user's domain mappings
   - Automatic search across all selected domains

3. **Enhanced Results**
   - Single API call searches all domains simultaneously
   - Results show domain badges and multi-domain indicators
   - Books spanning multiple interests are prioritized
   - Unified, clean search results interface

### Technical Implementation

#### Database Tables
```sql
-- Enhanced default_intellectual_domains table
ALTER TABLE default_intellectual_domains 
ADD COLUMN is_common BOOLEAN DEFAULT FALSE,
ADD INDEX (is_common);

-- Update common domains
UPDATE default_intellectual_domains 
SET is_common = 1 
WHERE domain_name IN ('Philosophy', 'Psychology', 'Literature', 'Technology', 'Science', 'History', 'Education');

-- Add new common domains
INSERT INTO default_intellectual_domains 
(domain_name, domain_icon, description, is_active, sort_order, is_common, gutenberg_topic_ids)
VALUES 
('Self-Improvement', 'ti-plant-2', 'Personal development and growth', 1, 16, 1, '[56]'),
('Parenting', 'ti-user-heart', 'Parenting and child development', 1, 17, 1, '[56]');
```

#### Frontend Libraries
- Select2 for enhanced multi-select functionality
- Integrated with existing Bootstrap styling
- Custom CSS for domain badges and multi-domain highlighting

#### API Endpoints
- **Enhanced `/api/onboarding---`** with support for both common tags and Select2 selections
- **New data format**: `intellectual_domains` array with id, name, and gutenberg_topic_ids
- **Custom domain handling**: Automatic intelligent mapping for custom domains
- **Backward compatibility**: Still supports old `domains` array format
- **Database integration**: Uses is_common flag to separate domain types

### Database Migration & Testing
- **Create PHP migration script** to execute all database changes safely
- **Test all database changes** on fresh database before deployment
- **Populate gutenberg_topics table** with comprehensive topic list
- **Migrate existing user_intellectual_domains** to include gutenberg_topic_id mappings
- **Validate foreign key constraints** and data integrity
- **Test DDL and initial data scripts** execution
- **End-to-end system testing** after all changes

### Success Criteria
- ✅ **Two-tier domain selection system** - Common domains as tags, others in Select2 dropdown
- ✅ **Enhanced user experience** - Visual separation between common and specialized domains
- ✅ **Custom domain support** - Users can add custom domains directly in Select2
- ✅ **Database-driven classification** - Dynamic loading with is_common flag
- ✅ **Seamless onboarding to book discovery flow** - All selections processed and saved
- ✅ **Intelligent multi-domain book recommendations** - AI-powered domain mapping system
- ✅ **Fast, single-API-call search performance** - Multi-topic Gutenberg API optimization
- ✅ **Smart custom domain mapping** - Database + semantic keyword analysis
- ✅ **Migration system** - Safe database changes with rollback capability
- ✅ **Backward compatibility** - All existing functionality preserved
- ✅ **Complete system integration tested** - End-to-end onboarding flow functional