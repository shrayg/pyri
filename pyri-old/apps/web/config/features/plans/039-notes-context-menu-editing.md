# Feature 039: Notes Context Menu with Inline Editing

## Overview
Add a three-dot context menu to notes in the reading interface that allows users to edit and delete notes inline without opening a modal. This provides a more streamlined note management experience similar to modern note-taking applications.

## Objectives
1. Add a three-dot menu to each note's metadata section (right-aligned)
2. Implement context menu with "Edit Note" and "Delete Note" options
3. Enable inline editing of note content with save/cancel functionality
4. Integrate with existing NotesManager.js methods
5. Maintain consistent UX with the existing note-taking interface

## User Stories

### As a reader, I want to...
1. **Quickly access note actions** - See a three-dot menu on each note for quick actions
2. **Edit notes inline** - Modify note content directly without opening a modal
3. **Delete notes easily** - Remove unwanted notes with a single click and confirmation
4. **Save changes seamlessly** - Have notes auto-save on blur or manual save
5. **Cancel edits** - Discard changes if I change my mind

## Technical Specifications

### 0. Existing Methods Reuse Strategy

Before implementing new methods, leverage the existing reading-interface-modules infrastructure:

#### Existing NotesManager.js Methods to Reuse:
- `saveInlineNoteEdit(floatingNoteElement, noteData, newText)` - For saving note updates
- `enableInlineNoteEditing(floatingNoteElement, noteData, autoFocus, isNewNote)` - For edit mode activation
- `cancelInlineNoteEdit(floatingNoteElement, originalText, originalCursor, originalTitle)` - For cancel functionality
- `deleteNote(noteId)` - Already exists for note deletion
- `readingApi.readingInterfacePost('update_note', requestData)` - API calls are already implemented

#### Integration Approach:
1. **Reuse existing edit infrastructure** - Adapt the floating note editing system for inline notes
2. **Leverage existing API endpoints** - `update_note` and `save_note` actions already exist
3. **Follow existing patterns** - Use the same event handling and state management patterns
4. **Minimal new code** - Only add UI components and adaptation layers, not core functionality

### 1. UI Components

#### Three-Dot Menu Button
- **Location**: Right-aligned within `.note-meta-minimal` div
- **Styling**: Small, subtle three-dot icon (⋯ or ••• using Bootstrap icons)
- **Behavior**: Click to open dropdown context menu
- **Position**: `position: absolute; right: 8px; top: 50%; transform: translateY(-50%);`

#### Context Menu Dropdown
- **Framework**: Bootstrap dropdown component
- **Options**:
  - "Edit Note" with edit icon
  - "Delete Note" with delete icon (red color)
- **Positioning**: Smart positioning to avoid viewport overflow

#### Inline Editing Interface
- **Edit Mode**: Transform `.note-content-minimal` into editable state
- **Controls**: 
  - Cancel button (gray)
  - Save button (primary blue)
- **Auto-save**: Save on blur event
- **Textarea**: For note text editing with proper sizing

### 2. CSS Modifications

#### Note Meta Styling
```css
.note-meta-minimal {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.note-actions-menu {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    opacity: 0;
    transition: opacity 0.2s ease;
}

.note-item-minimal:hover .note-actions-menu {
    opacity: 1;
}

.note-actions-btn {
    border: none;
    background: none;
    color: #6b7280;
    font-size: 1rem;
    padding: 2px 6px;
    border-radius: 4px;
    transition: all 0.2s ease;
}

.note-actions-btn:hover {
    background-color: #f3f4f6;
    color: #374151;
}
```

#### Inline Editing Styles
```css
.note-edit-mode {
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 12px;
    background: #f9fafb;
}

.note-edit-textarea {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 4px;
    padding: 8px;
    font-size: 0.875rem;
    line-height: 1.4;
    min-height: 80px;
    resize: vertical;
}

.note-edit-controls {
    display: flex;
    gap: 8px;
    margin-top: 8px;
    justify-content: flex-end;
}

.note-edit-btn {
    padding: 4px 12px;
    font-size: 0.75rem;
    border-radius: 4px;
    border: 1px solid;
    transition: all 0.2s ease;
}

.note-edit-btn.cancel {
    background: #fff;
    border-color: #d1d5db;
    color: #6b7280;
}

.note-edit-btn.save {
    background: #3b82f6;
    border-color: #3b82f6;
    color: white;
}
```

### 3. JavaScript Implementation

#### HTML Template Updates
```javascript
// In NotesManager.js createNoteElement method
const noteHTML = `
    <div class="note-item-minimal" 
         data-note-id="${note.id}"
         data-chapter-number="${note.chapter_number || this.readingInterface.currentChapter}"
         data-character-start="${note.character_start || 0}"
         data-character-end="${note.character_end || 0}"
         data-selected-text="${encodeURIComponent(note.selected_text || '')}"
         onclick="window.readingInterface.navigateToNote(this)">
        <div class="note-meta-minimal">
            <span class="note-meta-text">
                ${chapterTitle ? `${chapterTitle} • ` : ''}${note.created_at ? new Date(note.created_at).toLocaleDateString() : 'Just now'}
            </span>
            <div class="note-actions-menu">
                <button class="note-actions-btn dropdown-toggle" 
                        type="button" 
                        data-bs-toggle="dropdown" 
                        aria-expanded="false"
                        onclick="event.stopPropagation()">
                    <i class="bi bi-three-dots"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" onclick="event.stopPropagation(); window.readingInterface.notesManager.startEditNote('${note.id}')">
                        <i class="bi bi-pencil me-2"></i>Edit Note
                    </a></li>
                    <li><a class="dropdown-item text-danger" href="#" onclick="event.stopPropagation(); window.readingInterface.notesManager.confirmDeleteNote('${note.id}')">
                        <i class="bi bi-trash me-2"></i>Delete Note
                    </a></li>
                </ul>
            </div>
        </div>
        <div class="note-content-minimal" data-note-id="${note.id}">
            ${note.selected_text ? `
                <div class="note-quote highlight-${note.highlight_color} mb-2">
                    "${note.selected_text}"
                </div>
            ` : ''}
            ${note.note_text ? `
                <div class="note-text-minimal">${note.note_text}</div>
            ` : ``}
        </div>
    </div>
`;
```

#### Adaptation Methods in NotesManager.js (Reusing Existing Infrastructure)
```javascript
/**
 * Start inline editing of a note in the right panel
 * Adapts existing floating note editing for right panel notes
 */
startInlineNotePanelEdit(noteId) {
    const noteElement = document.querySelector(`[data-note-id="${noteId}"]`);
    const contentElement = noteElement.querySelector('.note-content-minimal');
    const noteTextElement = contentElement.querySelector('.note-text-minimal');
    
    // Find the note data from existing notes array
    const noteData = this.notes.find(note => note.id == noteId);
    if (!noteData) {
        console.error('Note not found:', noteId);
        return;
    }
    
    const currentText = noteTextElement ? noteTextElement.textContent : '';
    
    // Create edit interface similar to floating notes
    const editHTML = `
        <div class="note-edit-mode">
            <textarea class="note-edit-textarea" placeholder="Add your note...">${currentText}</textarea>
            <div class="note-edit-controls">
                <button class="note-edit-btn cancel" onclick="window.readingInterface.notesManager.cancelInlineNotePanelEdit('${noteId}')">
                    Cancel
                </button>
                <button class="note-edit-btn save" onclick="window.readingInterface.notesManager.saveInlineNotePanelEdit('${noteId}')">
                    Save
                </button>
            </div>
        </div>
    `;
    
    // Store original content and note data
    contentElement.dataset.originalContent = contentElement.innerHTML;
    contentElement.dataset.noteData = JSON.stringify(noteData);
    contentElement.innerHTML = editHTML;
    
    // Focus textarea and setup auto-save on blur (reusing existing pattern)
    const textarea = contentElement.querySelector('.note-edit-textarea');
    textarea.focus();
    
    // Reuse existing blur save pattern from floating notes
    textarea.addEventListener('blur', async () => {
        setTimeout(async () => {
            if (document.activeElement && !document.activeElement.classList.contains('note-edit-btn')) {
                await this.saveInlineNotePanelEdit(noteId);
            }
        }, 100);
    });
    
    // Add editing class for styling
    contentElement.classList.add('active-editing');
}

/**
 * Cancel note editing and restore original content
 * Reuses existing cancel pattern
 */
cancelInlineNotePanelEdit(noteId) {
    const noteElement = document.querySelector(`[data-note-id="${noteId}"]`);
    const contentElement = noteElement.querySelector('.note-content-minimal');
    
    // Restore original content
    contentElement.innerHTML = contentElement.dataset.originalContent;
    delete contentElement.dataset.originalContent;
    delete contentElement.dataset.noteData;
    contentElement.classList.remove('active-editing');
}

/**
 * Save edited note content using existing saveInlineNoteEdit method
 */
async saveInlineNotePanelEdit(noteId) {
    const noteElement = document.querySelector(`[data-note-id="${noteId}"]`);
    const contentElement = noteElement.querySelector('.note-content-minimal');
    const textarea = contentElement.querySelector('.note-edit-textarea');
    
    if (!textarea) return; // Already saved or cancelled
    
    const newText = textarea.value.trim();
    const noteData = JSON.parse(contentElement.dataset.noteData);
    
    try {
        // **REUSE EXISTING METHOD** - Use the existing saveInlineNoteEdit infrastructure
        // We create a mock floating note element to work with existing method
        const mockFloatingElement = {
            dataset: { noteId: noteId },
            classList: { remove: () => {}, add: () => {} },
            remove: () => {}
        };
        
        // Call existing save method
        await this.saveInlineNoteEdit(mockFloatingElement, noteData, newText);
        
        // Update the right panel note display
        this.updateNotePanelDisplay(noteId, newText, contentElement);
        
        // Clean up
        delete contentElement.dataset.originalContent;
        delete contentElement.dataset.noteData;
        contentElement.classList.remove('active-editing');
        
    } catch (error) {
        console.error('Error saving note panel edit:', error);
        this.cancelInlineNotePanelEdit(noteId);
    }
}

/**
 * Update the note display in the right panel after save
 */
updateNotePanelDisplay(noteId, newText, contentElement) {
    const originalContent = contentElement.dataset.originalContent;
    let updatedContent = originalContent;
    
    // Update or add note text
    if (newText) {
        if (updatedContent.includes('note-text-minimal')) {
            updatedContent = updatedContent.replace(
                /<div class="note-text-minimal">.*?<\/div>/s,
                `<div class="note-text-minimal">${newText}</div>`
            );
        } else {
            updatedContent += `<div class="note-text-minimal">${newText}</div>`;
        }
    } else {
        // Remove note text if empty
        updatedContent = updatedContent.replace(
            /<div class="note-text-minimal">.*?<\/div>/s,
            ''
        );
    }
    
    contentElement.innerHTML = updatedContent;
}

/**
 * Confirm and delete note using existing deleteNote method
 */
confirmDeleteNote(noteId) {
    const noteElement = document.querySelector(`[data-note-id="${noteId}"]`);
    const noteText = noteElement.querySelector('.note-text-minimal')?.textContent || 'this note';
    
    if (confirm(`Are you sure you want to delete this note?`)) {
        // **REUSE EXISTING METHOD** - Use the existing deleteNote method
        this.deleteNote(noteId);
    }
}
```

### 4. API Integration

#### No New API Endpoints Required
Since we're reusing the existing `saveInlineNoteEdit` method and `deleteNote` method, all necessary API endpoints are already implemented:

- **`update_note`** - Already exists in reading-interface---.php for updating note content
- **`save_note`** - Already exists for saving new notes
- **Delete functionality** - Already implemented through existing deleteNote method

The existing API infrastructure handles:
- Authentication and authorization
- Database updates with proper error handling
- Response formatting and logging
- Transaction safety for note operations

### 5. UX Considerations

#### Visual Feedback
- Three-dot menu appears on hover over note
- Smooth transitions for edit mode
- Loading states during save operations
- Toast notifications for success/error states

#### Accessibility
- Proper ARIA labels for menu buttons
- Keyboard navigation support
- Screen reader friendly
- Focus management during edit mode

#### Mobile Responsiveness
- Touch-friendly three-dot button size (minimum 44px)
- Proper dropdown positioning on small screens
- Prevent accidental note navigation during menu interaction

## Implementation Steps

### Phase 1: UI Structure
1. Update note HTML template with three-dot menu
2. Add CSS styles for menu button and dropdown
3. Implement basic dropdown functionality

### Phase 2: Edit Mode
1. Create inline edit interface
2. Add save/cancel button handlers  
3. Implement textarea auto-resize and focus management

### Phase 3: Integration & Reuse
1. Integrate with existing saveInlineNoteEdit method
2. Adapt existing error handling and feedback systems
3. Ensure compatibility with existing note management flow

### Phase 4: Polish & Testing
1. Add smooth transitions and animations
2. Mobile responsiveness testing
3. Accessibility improvements
4. Cross-browser compatibility testing

## Success Criteria

### Functional Requirements
- [ ] Three-dot menu appears on note hover
- [ ] Context menu opens with Edit/Delete options
- [ ] Edit mode activates with proper textarea sizing
- [ ] Save functionality updates note content
- [ ] Cancel functionality restores original content
- [ ] Auto-save on blur works correctly
- [ ] Delete functionality removes note after confirmation
- [ ] API calls handle errors gracefully

### Technical Requirements
- [ ] No JavaScript console errors
- [ ] Responsive design works on mobile devices
- [ ] Accessibility standards met (WCAG 2.1 AA)
- [ ] Performance impact is minimal
- [ ] Integration with existing NotesManager methods

### UX Requirements
- [ ] Intuitive and discoverable interface
- [ ] Smooth animations and transitions
- [ ] Clear visual feedback for all actions
- [ ] Consistent with existing note-taking UX
- [ ] Works seamlessly with note navigation

## Dependencies
- Bootstrap 5 dropdown component
- **Existing NotesManager.js infrastructure:**
  - `saveInlineNoteEdit()` method for saving
  - `enableInlineNoteEditing()` patterns for edit mode  
  - `cancelInlineNoteEdit()` for cancel functionality
  - `deleteNote()` method for deletion
  - `readingApi.readingInterfacePost()` for API calls
- Reading interface CSS framework
- **No new API endpoints required** - reuses existing `update_note` and `save_note` actions

## Risks & Mitigations

### Risk: Edit mode conflicts with note navigation
**Mitigation**: Use event.stopPropagation() on menu interactions

### Risk: Auto-save triggers during button clicks
**Mitigation**: Add delay and check focus target before auto-saving

### Risk: Mobile usability issues
**Mitigation**: Increase touch target sizes and test on actual devices

### Risk: Performance with many notes
**Mitigation**: Use event delegation and lazy initialization

## Future Enhancements
1. Drag and drop note reordering
2. Note categories/tags inline editing
3. Keyboard shortcuts for note actions
4. Bulk note operations
5. Note sharing/collaboration features