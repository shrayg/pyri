/**
 * Pyri Book Detail Page
 * Handles loading and displaying detailed book information with user progress
 */

class BookDetailDynamic {
  constructor(){
    this.bookId = this.getBookId();
    this.data = null;
    this.rings = null;
    if(!this.bookId){ log.error('Missing book_id'); return; }
    this.load();
    this.bindActions();
  }

  /**
   * Load cover image with authenticated fetch and return blob URL
   */
  async loadCoverImage(bookId) {
    try {
      const token = localStorage.getItem('pyri_auth_token');
      if (!token) {
        log.info('No auth token, using default cover');
        return '/assets/images/default-book-cover.png';
      }
      
      const response = await fetch(`/api/_book-info?action=cover&id=${bookId}`, {
        headers: {
          'Authorization': `Bearer ${token}`
        }
      });
      
      if (response.ok) {
        const blob = await response.blob();
        return URL.createObjectURL(blob);
      } else {
        log.info('Cover image not found for book', bookId);
        return '/assets/images/default-book-cover.png';
      }
    } catch (error) {
      log.error('Error loading cover image for book', bookId, error);
      return '/assets/images/default-book-cover.png';
    }
  }
  getBookId(){ const p=new URLSearchParams(location.search); return p.get('book_id'); }
  async load(){
    try {
      // Show a simple loading state
      const titleEl = document.getElementById('book-title');
      if(titleEl) titleEl.textContent = 'Loading...';
      
      // Use OpenAPI generated client (now updated with permanent_notes)
      if(!this.readingApi){
        try { 
          this.readingApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
        } catch(e){ 
          log.error('PyriAPIClient not available', e); 
        }
      }
      if(!this.readingApi){ 
        // Fallback to direct fetch if client unavailable
        const response = await fetch(`/api/pyri-book-detail---?book_id=${this.bookId}`);
        const resp = await response.json();
        if(!resp || resp.success === false){ throw new Error((resp && (resp.error||resp.message)) || 'Load failed'); }
        this.data = resp.data || resp;
      } else {
        const resp = await this.readingApi.pyriBookDetailGet(this.bookId);
        if(!resp || resp.success === false){ throw new Error((resp && (resp.error||resp.message)) || 'Load failed'); }
        this.data = resp.data || resp;
      }
      
      if(!this.data.book){ log.warn('Unexpected payload shape', this.data); }
      await this.render();
      // Note: Discussions feature removed - conversation history moved to Chat microservice
    } catch(e){
      log.error('Error loading book data:', e);
      const errEl = document.getElementById('progress-status-text');
      if(errEl) errEl.textContent = 'Error loading book';
    }
  }
  async render(){ const {book, progress, recent_notes, note_stats, summary, insights} = this.data;
    // Initialize rings once
    if(!this.rings){
      try { this.rings = new AppleRingsComponent(document.getElementById('apple-rings-wrapper'), { size:72, animated:true }); } catch(e){ log.warn('Rings init failed', e);} }

    // Initially show stored scores, then fetch real-time scores
    if(progress && this.rings){
      // Show stored scores immediately for fast initial render
      this.rings.updateProgress(progress.progress_percentage||0, progress.comprehension_score||0, progress.engagement_score||0);

      // Fetch real-time scores in background using reusable ScoreCalculator
      if(typeof ScoreCalculator !== 'undefined'){
        ScoreCalculator.fetchAndUpdateRings(this.bookId, this.rings, progress.progress_percentage||0)
          .then(scores => { if(scores) log.debug('Real-time scores loaded:', scores); })
          .catch(e => log.warn('Could not fetch real-time scores:', e));
      }
    }
    // Header
    document.getElementById('book-title').textContent = book.title;
    document.getElementById('book-author').textContent = `by ${book.author}`;
    const initials = (book.title.match(/\b\w/g)||[]).slice(0,2).join('').toUpperCase();
    const coverEl = document.getElementById('book-cover-initials');
    
    // Use authenticated cover image loading
    if(book.cover_image){ 
      // Load cover image with authentication
      const coverImageUrl = await this.loadCoverImage(book.id);
      
      if (coverImageUrl && !coverImageUrl.includes('default-book-cover.png')) {
        coverEl.style.backgroundImage = `url('${coverImageUrl}')`;
        coverEl.textContent = '';
      } else {
        // Fallback to initials if image fails to load or is default
        coverEl.textContent = initials || 'BK';
        coverEl.style.backgroundImage = '';
      }
    } else {
      coverEl.textContent = initials || 'BK';
      coverEl.style.backgroundImage = '';
    }
    // Meta (pages, genre, start/finish)
    document.getElementById('meta-pages-duration').textContent = `${book.total_pages||'--'} pages • ${book.file_size}`;
    document.getElementById('meta-genres').textContent = book.genre || '—';
    const metaStartFinish = document.getElementById('meta-start-finish');
    metaStartFinish.textContent = this.formatStartFinish(progress, book);
    // Progress
    const progressFill = document.getElementById('progress-fill');
    const progressText = document.getElementById('progress-status-text');
    let pct = progress? Math.round(progress.progress_percentage||0):0;
    progressFill.style.width = pct + '%';
    if(progress && pct>=100){
      progressFill.style.background = 'linear-gradient(90deg,#10B981,#059669)';
      document.getElementById('completion-status-tag').style.display='inline-block';
      progressText.innerHTML = `Completed • ${progress.total_reading_time_formatted || summary.total_reading_time_formatted}`;
    } else if(progress){
      const speed = progress.reading_speed_wpm? `${progress.reading_speed_wpm} wpm` : '';
      const sessions = progress.reading_session_count? ` • ${progress.reading_session_count} sessions` : '';
      progressText.textContent = `${pct}% Complete${speed? ' • '+speed:''}${sessions}`;
    } else {
      progressText.textContent = 'Not started';
    }
    // Update Read button text based on progress
    const readButtonText = document.getElementById('read-button-text');
    if (progress && pct > 0) {
      readButtonText.textContent = 'Continue Reading';
    } else {
      readButtonText.textContent = 'Start Reading';
    }
    // Summary cards
    document.getElementById('summary-literature-notes').textContent = (summary?.literature_notes_count)||0;
    document.getElementById('summary-permanent-notes').textContent = (this.data.permanent_notes_pagination?.total)||0;
    document.getElementById('summary-discussions').textContent = (summary?.discussions_count)||0;
    document.getElementById('summary-total-reading-time').textContent = (summary?.total_reading_time_formatted)||'0m';
    // Notes list
    const notesList = document.getElementById('literature-notes-list');
    if(!recent_notes.length){ document.getElementById('literature-notes-empty').style.display='block'; }
    else {
      this.renderLiteratureNotes(recent_notes);
    }
    // Permanent Notes
    this.renderPermanentNotes();
    // Discussions section - hidden (conversation history moved to Chat microservice)
    document.getElementById('discussion-history-section').style.display='none';
    // Related books placeholder (hide if none)
    if(!insights.related_books || !insights.related_books.length){ document.getElementById('related-books-section').style.display='none'; }
  }
  renderLiteratureNotes(notes) {
    const notesList = document.getElementById('literature-notes-list');
    const viewAllLink = document.getElementById('view-all-notes-link');
    
    this.allNotes = notes; // Store all notes for later use
    this.showingAllNotes = false;
    
    // Get total count from note_stats
    const totalCount = (this.data.note_stats?.highlight || 0) + (this.data.note_stats?.quote || 0);
    
    if (notes.length <= 3) {
      // If 3 or fewer notes, show all but still show count in "View All"
      notesList.innerHTML = notes.map(n => this.noteHTML(n)).join('');
      if (totalCount > 0) {
        viewAllLink.style.display = 'block';
        viewAllLink.textContent = `View All ${totalCount}`;
      } else {
        viewAllLink.style.display = 'none';
      }
    } else {
      // Show only first 3 notes initially
      notesList.innerHTML = notes.slice(0, 3).map(n => this.noteHTML(n)).join('');
      viewAllLink.style.display = 'block';
      viewAllLink.textContent = `View All ${totalCount}`;
    }
  }
  
  toggleNotesView() {
    const notesList = document.getElementById('literature-notes-list');
    const viewAllLink = document.getElementById('view-all-notes-link');
    
    if (!this.allNotes || this.allNotes.length <= 3) return;
    
    // Get total count from note_stats
    const totalCount = (this.data.note_stats?.highlight || 0) + (this.data.note_stats?.quote || 0);
    
    if (this.showingAllNotes) {
      // Show only first 3
      notesList.innerHTML = this.allNotes.slice(0, 3).map(n => this.noteHTML(n)).join('');
      viewAllLink.textContent = `View All ${totalCount}`;
      this.showingAllNotes = false;
    } else {
      // Show all notes
      notesList.innerHTML = this.allNotes.map(n => this.noteHTML(n)).join('');
      viewAllLink.textContent = 'Show Less';
      this.showingAllNotes = true;
    }
  }
  
  formatStartFinish(progress, book){
    if(!progress) return 'Not started';
    const start = this.formatDate(progress.created_at || book.upload_date);
    if(progress.progress_percentage >= 100){
      const finish = this.formatDate(progress.updated_at || progress.last_read_at);
      return `Started ${start} • Finished ${finish}`;
    }
    const last = progress.last_read_relative || null;
    return `Started ${start}${ last? ' • Last read '+last:''}`;
  }
  formatDate(dt){ if(!dt) return '—'; try { const d=new Date(dt); if(!isNaN(d)) return d.toLocaleDateString(undefined,{month:'short', day:'numeric', year:'numeric'}); } catch(_){} return dt; }
  relativeTime(dt){ if(!dt) return '—'; const d=new Date(dt); const diff=(Date.now()-d.getTime())/1000; if(diff<60) return 'just now'; if(diff<3600) return Math.floor(diff/60)+'m ago'; if(diff<86400) return Math.floor(diff/3600)+'h ago'; const days=Math.floor(diff/86400); if(days<7) return days+'d ago'; return this.formatDate(dt); }
  noteHTML(n){
    const highlightLink = n.highlight_id ? `/reading-interface?book_id=${this.bookId}&highlight=${n.highlight_id}` : '#';
    return `<a href="${highlightLink}" class="highlight-item-link" style="text-decoration: none; color: inherit; display: block;"><div class="highlight-item"><div class="highlight-text">${this.escape(n.selected_text)||'(No selected text)'}</div><div class="highlight-meta"><span>${this.locationLabel(n)}</span>${n.note_type? `<span class="tag tag-blue">${n.note_type}</span>`:''}</div>${n.note_text? `<div class="highlight-note">${this.escape(n.note_text)}</div>`:''}</div></a>`;
  }
  locationLabel(n){
    const parts=[]; if(n.chapter_number) parts.push(`Chapter ${n.chapter_number}`); if(n.page_number) parts.push(`Page ${n.page_number}`); return parts.join(' • ')||'—';
  }
  renderPermanentNotes() {
    const permanentNotesList = document.getElementById('permanent-notes-list');
    const permanentNotesEmpty = document.getElementById('permanent-notes-empty');
    const exploreLink = document.getElementById('explore-themes-link');
    const { permanent_notes, permanent_notes_pagination } = this.data;

    if (!permanent_notes || !permanent_notes.length) {
      permanentNotesEmpty.style.display = 'block';
      permanentNotesList.innerHTML = '';
      exploreLink.style.display = 'none';
      return;
    }

    permanentNotesEmpty.style.display = 'none';

    // Frontend pagination - show 5 notes by default
    const notesLimit = 5;
    const showAll = this.showAllPermanentNotes || false;
    const notesToShow = showAll ? permanent_notes : permanent_notes.slice(0, notesLimit);

    permanentNotesList.innerHTML = notesToShow.map(note => this.permanentNoteHTML(note)).join('');

    // Update "Explore" link based on total count
    const totalNotes = permanent_notes_pagination?.total || permanent_notes.length;
    if (totalNotes > notesLimit) {
      if (showAll) {
        exploreLink.textContent = 'Show Less →';
        exploreLink.style.display = 'inline';
        exploreLink.onclick = (e) => {
          e.preventDefault();
          this.showAllPermanentNotes = false;
          this.renderPermanentNotes();
        };
      } else {
        exploreLink.textContent = `View All ${totalNotes} →`;
        exploreLink.style.display = 'inline';
        exploreLink.onclick = (e) => {
          e.preventDefault();
          this.showAllPermanentNotes = true;
          this.renderPermanentNotes();
        };
      }
    } else {
      exploreLink.style.display = 'none';
    }
  }
  
  permanentNoteHTML(note) {
    const confidenceClass = note.confidence_percent >= 80 ? 'high' :
                           note.confidence_percent >= 60 ? 'medium' : 'low';

    const relatedInsights = note.related_insights_count || 1;
    const insightText = relatedInsights === 1 ? 'related insight' : 'related insights';

    // Base64 encode the node ID to safely handle colons and special characters in HTML attributes
    const encodedId = btoa(note.id);

    return `<div class="connection-item permanent-note-link" data-note-id="${encodedId}" data-note-title="${this.escape(note.title)}" title="Confidence: ${note.confidence_percent}% • Bloom Level: ${note.bloom_label}" style="cursor: pointer;">
      <div class="connection-icon">${note.icon}</div>
      <div class="connection-info">
        <div class="connection-title">${this.escape(note.title)}</div>
        <div class="connection-count">${relatedInsights} ${insightText}</div>
        <div class="connection-meta">
          <span class="confidence-badge confidence-${confidenceClass}">${note.confidence_percent}%</span>
          <span class="bloom-badge bloom-level-${note.bloom_level}">${note.bloom_label}</span>
        </div>
      </div>
      <span class="connection-arrow">→</span>
    </div>`;
  }
  
  themeLinkHTML(t){
    return `<div class="connection-item"><div class="connection-icon">${t.title.charAt(0)}</div><div class="connection-info"><div class="connection-title">${this.escape(t.title)}</div><div class="connection-count">${t.occurrences} mentions • L${t.mastery_level} ${t.mastery_label}</div></div><span class="connection-arrow">→</span></div>`;
  }
  levelGradient(l){
    switch(l){case 4:return '#EEF2FF,#F9FAFB';case 3:return '#D1FAE5,#F9FAFB';case 2:return '#FEF3C7,#F9FAFB';default:return '#F3F4F6,#FFFFFF';}
  }

  escape(s){ if(s==null) return ''; return s.replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;"}[c])); }
  bindActions(){
    document.getElementById('read-book-btn').addEventListener('click',()=>this.openReader());
    document.getElementById('create-synthesis-btn').addEventListener('click',()=>this.createSynthesis());
    document.getElementById('discuss-with-pyri-btn').addEventListener('click',()=>this.discussWithPyri());
    document.getElementById('export-notes-btn').addEventListener('click',()=>this.exportNotes());
    document.getElementById('import-annotations-btn').addEventListener('click',()=>this.openImportModal());

    // Bind View All notes link
    document.getElementById('view-all-notes-link').addEventListener('click', (e) => {
      e.preventDefault();
      this.toggleNotesView();
    });

    // Bind permanent note clicks to open knowledge graph
    this.bindPermanentNoteLinks();

    ['fab-write-review','fab-link-book','fab-generate-summary','fab-export-notes','fab-share-completion'].forEach(id=>{
      const el=document.getElementById(id); if(el) el.addEventListener('click',e=>{e.preventDefault(); alert('Coming soon');});
    });
    document.addEventListener('click',e=>{ const fm=document.getElementById('fabMenu'); if(fm && fm.classList.contains('show')){ if(!fm.contains(e.target) && !e.target.closest('.fab')) fm.classList.remove('show'); }});
  }

  bindPermanentNoteLinks() {
    // Use event delegation for dynamically rendered permanent notes
    document.addEventListener('click', (e) => {
      const noteItem = e.target.closest('.permanent-note-link');
      if (noteItem) {
        const encodedNodeId = noteItem.dataset.noteId;
        const nodeTitle = noteItem.dataset.noteTitle;

        if (encodedNodeId && encodedNodeId !== 'NaN') {
          // Decode the Base64-encoded node ID
          const nodeId = atob(encodedNodeId);
          // Open knowledge graph filtered by this node
          this.openKnowledgeGraphNode(nodeId, nodeTitle);
        }
      }
    });
  }

  openKnowledgeGraphNode(nodeId, nodeTitle) {
    // Navigate to knowledge graph with node filter
    // Using URL parameters to filter by specific node
    const url = `/knowledge-graph?node_id=${encodeURIComponent(nodeId)}&node_name=${encodeURIComponent(nodeTitle)}`;
    window.location.href = url;
  }
  createSynthesis(){
    alert('Create Synthesis functionality coming soon');
  }
  discussWithPyri(){
    // Navigate to chat with book context
    const bookId = this.bookId;
    const bookTitle = this.data?.book?.title || 'this book';
    // For now, just show alert. Later can integrate with chat system
    alert(`Discuss "${bookTitle}" with Pyri coming soon`);
  }
  exportNotes(){
    alert('Export Notes functionality coming soon');
  }
  
  openImportModal() {
    // Initialize import modal if not already done
    if (!this.importModal) {
      this.importModal = new ImportAnnotationsModal({
        modalId: 'bookDetailImportModal',
        onImportComplete: () => {
          // Reload the page data to show new annotations
          setTimeout(() => {
            this.load();
          }, 1000);
        }
      });
    }
    
    // Get current notes count for replacement logic
    const notesCount = (this.data?.summary?.literature_notes_count || 0);
    
    // Open modal with current book and notes count
    this.importModal.open(this.bookId, null, notesCount);
  }
  
  openReader(restart=false){ let url=`/reading-interface?book_id=${this.bookId}`; if(restart) url+='&restart=1'; location.href=url; }
}

document.addEventListener('DOMContentLoaded',()=> {
  new BookDetailDynamic();
  // Initialize profile menu
  initializeProfileMenu('profile-menu-container');
});