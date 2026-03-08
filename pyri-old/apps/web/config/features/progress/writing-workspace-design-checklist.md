# Writing Workspace Design Validation Checklist

## Critical CSS Classes from Static Model

### Body & Main Layout
- `body.bg-light.working-page.writing` (line 25)
- `.external-sidebar-toggle.right` (line 26)
- `.min-vh-100.d-flex` (line 36)
- `.flex-fill.main-content-with-sidebar` (line 37)

### Left Pane Structure (lines 49-158)
- `.left-pane` (line 49)
- `.left-pane-nav.pt-1.ps-3` (line 50)
- `.pane-tabs.pt-2.mx-2` (line 55)
- `.pane-tab.active` (line 56)
- `.tab-content.active` (line 65)
- `.write-tab-header` (line 66)
- `.write-section-title` (line 67)
- `.write-outline-section` (line 71)
- `.outline-item.active` (line 72)
- `.outline-title` (line 73)
- `.outline-desc` (line 74)
- `.add-section-btn` (line 104)
- `.annotations-list` (line 117)
- `.annotation-card` (line 118)
- `.annotation-header` (line 119)
- `.annotation-source` (line 120)
- `.annotation-page` (line 121)
- `.annotation-text` (line 123)
- `.insert-btn` (line 127)

### Center Pane Structure (lines 160-225)
- `.center-pane` (line 161)
- `.write-toolbar` (line 165)
- `.toolbar-left` (line 167)
- `.close-btn` (line 168)
- `.doc-title-dropdown` (line 171)
- `.doc-title` (line 172)
- `.dropdown-btn` (line 173)
- `.toolbar-right` (line 180)
- `.toolbar-icon-btn` (line 181)
- `.toolbar-icon-btn.danger` (line 190)
- `.editor-wrapper.m-4.bg-white` (line 197)
- `.editor-content.rounded-2` (line 198)
- `.mw-680.m-auto` (line 199)

### Right Pane Structure (lines 227-299)
- `.right-pane.h-100.collapsed` (line 228)
- `.pane-tabs` (line 230)
- `.pane-tab.active` (line 231)
- `.tab-content.active` (line 238)
- `.pyri-chat-panel` (line 239)
- `.pyri-chat-messages` (line 241)
- `.pyri-message.user` (line 242)
- `.pyri-message.ai` (line 248)
- `.pyri-message-bubble` (line 243)
- `.ai-label` (line 250)
- `.pyri-chat-input` (line 289)
- `.pyri-input-container` (line 290)
- `.pyri-message-input` (line 291)
- `.pyri-input-btn` (line 292)

### Selection Toolbar (lines 304-334)
- `#pyri-selection-toolbar` (line 305)
- `.default-buttons` (line 307)
- `.selection-btn.primary` (line 308)
- `.selection-btn` (line 311)
- `.ask-pyri-input-container` (line 323)
- `.ask-pyri-input-wrapper` (line 324)
- `.ask-pyri-input` (line 325)
- `.ask-pyri-send-btn` (line 326)

## Bootstrap Icons Used

### Navigation & Controls
- `bi-layout-sidebar-inset` (line 32) - Right sidebar toggle
- `bi-chevron-left` (line 45) - Left sidebar toggle
- `bi-house-door` (line 52) - Home navigation

### Toolbar Icons
- `bi-x-lg` (line 169) - Close button
- `bi-chevron-down` (line 174) - Dropdown arrow
- `bi-clock-history` (line 182) - History button
- `bi-arrow-left` (line 185) - Undo button
- `bi-arrow-right` (line 188) - Redo button
- `bi-trash` (line 191) - Delete button

### Content & Chat Icons
- `bi-plus` (line 105) - Add section button
- `bi-mic` (line 293) - Voice input button
- `bi-send` (line 327) - Send message button

## CSS Dependencies
- Bootstrap 5.3.3 (CDN)
- Bootstrap Icons 1.11.3 (CDN)
- `../assets/css/working-interface.css` (custom styles)

## Key Styling Values
- Font size for sidebar toggle: `2rem` (line 32)
- Editor content max-width: `mw-680` class (line 199)
- Rounded corners: `rounded-2` class (line 198)
- Margins: `m-4` for editor wrapper, `m-auto` for content centering

## Interactive Elements
- External right sidebar toggle button
- Left sidebar toggle button  
- Tab switching (Outline/Annotations in left pane)
- Pane collapse/expand functionality
- Floating selection toolbar on text selection
- Chat input with voice button
- Insert buttons for annotations
- Add section button for outline

## Layout Behavior
- 3-pane responsive layout
- Left and right panes can collapse
- Center pane adjusts width based on pane states
- Min viewport height: `min-vh-100`
- Flex-based layout system

## Color Scheme
- Background: `bg-light` (Bootstrap light background)
- Text colors: `text-secondary` for buttons
- Button variants: `btn-outline-secondary`
- Danger styling: `.danger` class for delete button

## Typography
- Default Bootstrap 5 typography
- Section titles: `h6` elements with `.write-section-title`
- Content areas: Standard paragraph and heading elements