# Feature 071: Hide Writing Interface

Temporarily hide the writing interface throughout the website while preserving all code for easy restoration.

## Scope
- Comment out writing interface elements in all frontend pages
- Hide writing menu items in navigation
- Adjust UI layout from 3 cards to 2 cards (centered)
- Remove JavaScript references to writing functionality
- Maintain all code with clear restoration markers
- Create comprehensive restoration documentation

## Affected Areas
- Home pages (app user and new user)
- Sidebar navigation
- JavaScript carousel loaders and event handlers
- Static model pages (designer references)

## Layout Changes
- Card layout: `col-md-4` (3 columns) → `col-md-6 col-lg-5` (2 centered columns)
- Row centering: Added `justify-content-center` to card rows
- Responsive design maintained across all breakpoints

## Documentation
- Complete restoration guide with line numbers
- Search markers for all hidden sections
- File header comments pointing to restoration guide
- Inline comments for every change
