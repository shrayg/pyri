<div class="col-sm-6 col-lg-4 col-xl-3">
            <div class="card writing-card h-100 shadow-sm ">
              <div class="card-header p-3 ">
                <h6>Untitled Document</h6>
                <span class="badge badge-light bg-secondary">Uncategorized</span>
                <span class="text-muted font-12 ms-2">Oct 1</span>
              </div>
              <div class="card-body d-flex flex-column">
                <p class="card-text small">Click to start writing...</p>
              </div>
              <div class="d-flex align-items-center justify-content-between font-12 text-muted px-3">
                <div class="word-count">
                  <i class="ti ti-file-text"></i>
                  0 words
                </div>
                <div class="last-edited">
                  Edited 23h ago
                </div>
              </div>
              <div class="mt-2 p-3">
                <a href="writing-workspace?project_id=34" class="btn btn-sm btn-outline-primary">Continue Writing</a>
              </div>
            </div>
          </div>

Add a Trash icon on the right side of the card-header on hover of the writing-card. The trash icon opens a modal, which when confirmed, calls the api endpoint to delete the writing. If successful, the writing projects list gets refreshed.
Change  <p class="card-text small">Click to start writing...</p> to "No description yet" if there's no text yet

When a project is deleted, we need to send an event to the embedding-queue-worker to delete the project in the chat microservice. Find the correct endpoint to call from the queue worker.