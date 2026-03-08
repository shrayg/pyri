export class NotesTab {
    constructor(readingInterface, options = {}) {
        this.readingInterface = readingInterface;
        this.storageKey = options.storageKey || `journey2-notes-${readingInterface?.bookId || 'default'}`;

        this.notesContainer = document.getElementById('notes-list');
        this.notesTab = document.getElementById('notes-tab');

        if (!this.notesContainer || !this.notesTab) return;

        this.notes = this.loadNotes();
        this.render();
    }

    loadNotes() {
        try {
            const stored = localStorage.getItem(this.storageKey);
            return stored ? JSON.parse(stored) : [];
        } catch {
            return [];
        }
    }

    saveNotes() {
        localStorage.setItem(this.storageKey, JSON.stringify(this.notes));
    }

    render() {
        this.notesContainer.innerHTML = '';

        const composer = document.createElement('div');
        composer.className = 'journey2-notes-composer mb-3';
        composer.innerHTML = `
            <label class="form-label fw-semibold">New Note</label>
            <textarea class="form-control mb-2" rows="3" placeholder="Capture a thought..."></textarea>
            <div class="d-flex justify-content-end">
                <button class="btn btn-sm btn-primary">Add Note</button>
            </div>
        `;

        const textarea = composer.querySelector('textarea');
        const addButton = composer.querySelector('button');

        addButton.addEventListener('click', () => {
            const value = textarea.value.trim();
            if (!value) return;
            this.addNote(value);
            textarea.value = '';
        });

        this.notesContainer.appendChild(composer);

        if (this.notes.length === 0) {
            const emptyState = document.createElement('div');
            emptyState.className = 'text-center py-4 text-muted';
            emptyState.innerHTML = `
                <i class="bi bi-sticky fs-2 d-block mb-2"></i>
                <p class="mb-1">No notes yet</p>
                <small>Add a note to capture an insight.</small>
            `;
            this.notesContainer.appendChild(emptyState);
            return;
        }

        const list = document.createElement('div');
        list.className = 'journey2-notes-list d-flex flex-column gap-2';

        this.notes.forEach((note) => {
            const item = document.createElement('div');
            item.className = 'journey2-note card p-2';
            item.innerHTML = `
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="flex-grow-1">
                        <textarea class="form-control form-control-sm" rows="2">${this.escape(note.text)}</textarea>
                        <div class="text-muted small mt-1">${new Date(note.updatedAt).toLocaleString()}</div>
                    </div>
                    <div class="d-flex flex-column gap-2">
                        <button class="btn btn-sm btn-outline-secondary" data-action="save">Save</button>
                        <button class="btn btn-sm btn-outline-danger" data-action="delete">Delete</button>
                    </div>
                </div>
            `;

            const textareaEl = item.querySelector('textarea');
            const saveBtn = item.querySelector('[data-action="save"]');
            const deleteBtn = item.querySelector('[data-action="delete"]');

            saveBtn.addEventListener('click', () => {
                const updated = textareaEl.value.trim();
                if (!updated) return;
                this.updateNote(note.id, updated);
            });

            deleteBtn.addEventListener('click', () => {
                this.deleteNote(note.id);
            });

            list.appendChild(item);
        });

        this.notesContainer.appendChild(list);
    }

    addNote(text) {
        const note = {
            id: `note-${Date.now()}`,
            text,
            createdAt: new Date().toISOString(),
            updatedAt: new Date().toISOString(),
        };
        this.notes.unshift(note);
        this.saveNotes();
        this.render();
    }

    updateNote(id, text) {
        const note = this.notes.find(n => n.id === id);
        if (!note) return;
        note.text = text;
        note.updatedAt = new Date().toISOString();
        this.saveNotes();
        this.render();
    }

    deleteNote(id) {
        this.notes = this.notes.filter(note => note.id !== id);
        this.saveNotes();
        this.render();
    }

    escape(value) {
        return value.replace(/[&<>"']/g, (char) => {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            };
            return map[char] || char;
        });
    }
}
