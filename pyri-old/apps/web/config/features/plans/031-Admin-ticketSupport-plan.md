# Plan: 031 - Admin Ticket Support

## Goal
Build an end-to-end support ticket management feature for admins, backed by proper database models, an API with OpenAPI annotations, a generated JS client, and an admin UI based on the static model `s3/static-model/admin-support-ticket-management.html`. Replace the Library page “Send Email” section with a modal that creates a support ticket.

## References
- Feature brief: `config/features/031-Admin-ticketSupport.md`
- Static model: `s3/static-model/admin-support-ticket-management.html`
- Partials: `s3/partials/admin-navigation.html`, `s3/partials/profile-menu.html`
- OpenAPI: `api/openapi-spec.php` / `openapi/openapi.yaml`
- Codegen: `scripts/generate-js-client.js` (outputs under `s3/assets/js/open-api/`)

## Scope
- Backend
  - Data model + migrations (Phinx)
  - Component class for tickets in `components/`
  - API endpoint: list, detail, assign, update, reply, internal note, create
  - OpenAPI annotations and regenerate JS client
  - Dev seeder for demo/test data
- Frontend
  - New page: `s3/admin-support-ticket-management.html` built from static model and partials
  - JS to drive filtering, pagination, viewing details, assigning, updating status/priority, replying, and adding notes
  - Library page integration: replace “Send Email” with “Request a Book” modal posting to ticket API
- Tests
  - E2E flow to create a ticket from Library modal and verify its presence in the admin page

## Data Model (MySQL, via Phinx)
- Table: `support_tickets`
  - id INT PK AI
  - public_id VARCHAR(16) UNIQUE NOT NULL  -- e.g., TKT-000012
  - user_id INT NOT NULL  -- requester; FK users(id)
  - subject VARCHAR(255) NOT NULL  -- issue summary
  - description TEXT NULL
  - category ENUM('technical_issue','billing','feature_request','account','book_request','other') DEFAULT 'technical_issue'
  - priority ENUM('low','medium','high','urgent') DEFAULT 'medium'
  - status ENUM('pending','open','resolved','closed') DEFAULT 'pending'
  - assigned_to INT NULL  -- FK users(id) for admin/agent
  - extra JSON NULL  -- optional structured metadata (e.g., book request fields)
  - last_activity_at DATETIME NOT NULL
  - created_at DATETIME NOT NULL
  - updated_at DATETIME NOT NULL
  - INDEX(status), INDEX(priority), INDEX(assigned_to), INDEX(created_at), FULLTEXT(subject, description)

- Table: `support_ticket_messages`
  - id INT PK AI
  - ticket_id INT NOT NULL  -- FK support_tickets(id)
  - author_user_id INT NULL  -- FK users(id); NULL for system
  - author_type ENUM('customer','agent','system') NOT NULL
  - type ENUM('message','internal_note') NOT NULL
  - body MEDIUMTEXT NOT NULL
  - created_at DATETIME NOT NULL
  - INDEX(ticket_id), INDEX(created_at)

- Table: `support_ticket_attachments` (optional, v1 keep minimal; wire up later)
  - id INT PK AI
  - message_id INT NOT NULL  -- FK support_ticket_messages(id)
  - file_path VARCHAR(255) NOT NULL
  - file_name VARCHAR(255) NULL
  - mime_type VARCHAR(128) NULL
  - size_bytes INT NULL
  - created_at DATETIME NOT NULL

Notes
- Store `extra` JSON for contextual payloads (e.g., book requests: title, author, genre, isbn, reason)
- Consider ON DELETE CASCADE for messages/attachments when ticket is removed (admin-only maintenance)

## Components
- File: `components/SupportTicket.php`
  - Methods (static or instance):
    - create(array $data): int  -- returns ticket id; generates `public_id`
    - getByPublicId(string $publicId): array
    - list(array $filters, int $limit, int $offset, array $sort): array [rows, total]
    - assign(string $publicId, int|null $userId): bool
    - update(string $publicId, array $fields): bool  -- status, priority, category, subject, description
    - addMessage(string $publicId, array $message): int  -- {author_user_id, author_type, type, body}
    - listMessages(string $publicId): array
    - listAgents(): array  -- users with admin/support role

## API Design
Single endpoint file: `api/admin-ticket-support---.php` supporting multiple actions based on method + query/action param. CORS and session auth as in other APIs.

- GET /api/admin-ticket-support---
  - Purpose: list tickets
  - Query params: `page` (default 1), `limit` (default 10, max 50), `q` (search), `status`, `priority`, `category`, `assigned_to`, `sort` (created_at|last_activity_at), `dir` (asc|desc)
  - Response: { success, data: { tickets: [...], pagination: {current_page, per_page, total, total_pages} } }

- GET /api/admin-ticket-support---?ticket={public_id}
  - Purpose: ticket detail + messages
  - Response: { success, data: { ticket: {...}, messages: [...] } }

- POST /api/admin-ticket-support--- (Create ticket, admin-only)
  - Body: subject, description, category, priority, optional extra (JSON), optional user_id (admin only)
  - Response: { success, data: { public_id } }

- POST /api/admin-ticket-support--- (Assign)
  - Body: action=assign, ticket, assigned_to (user id or null to unassign)
  - Response: { success }

- POST /api/admin-ticket-support--- (Update fields)
  - Body: action=update, ticket, status?, priority?, category?, subject?, description?
  - Response: { success }

- POST /api/admin-ticket-support--- (Reply / Note)
  - Body: action=reply|note, ticket, body
  - Behavior: reply => type=message, author_type=agent; note => type=internal_note, author_type=agent
  - Response: { success }

- GET /api/admin-ticket-support---?agents=1
  - Purpose: list assignable agents (admins)
  - Response: { success, data: { agents: [{id, name, email}] } }

AuthZ
- Admin-only for list/detail/assign/update/reply/note/create on `admin-ticket-support---` endpoint.
- End-user creation flows use the Library endpoint (`/api/library---book-request.php`), which internally calls `SupportTicket::create` with category `book_request`.

OpenAPI
- Add annotations for each operation, schemas for Ticket, TicketMessage, TicketListResponse, TicketDetailResponse
- Tag: Admin Support
- Optionally annotate the library book request endpoint for documentation under a separate tag (Library)

## Frontend
- Page: `s3/admin-support-ticket-management.html`
  - Start from static model; replace static table rows with dynamic render
  - Load partials into containers (sidebar/profile)
  - Controls:
    - Search box, Status/Category/Priority filters, Pagination
    - Actions: View, Assign (opens modal populated from `agents` API), Save Changes (status/priority)
  - Detail panel:
    - Initial info card: “Select a ticket to view details”
    - After selection: show subject, requester info, status, priority, category, assigned_to; list messages
    - Reply and Add Internal Note textareas posting to API
  - JS Client: Prefer `pyriAPI` generated client, fallback to fetch

- Library integration
  - Files: `s3/library.html` and `s3/static-model/library.html`
  - Replace the “Tell the admin which book you need - Send Email” section with a modal titled “Request a Book”
  - Modal fields: title (required), author (required), genre, isbn, reason, notes
  - On submit: POST to `/api/library---book-request.php` (not the admin endpoint); the endpoint will create a `support_tickets` row via `SupportTicket` with category=book_request, subject derived from title/author, `extra` JSON payload with all fields, and description from notes
  - Post-success UX: toast + lightweight history list of requests for the user (optional)
  - Note: keep and refactor `api/library---book-request.php` to use `SupportTicket` internally (do not deprecate)

## Database Migrations (Phinx)
- Create migrations:
  - `YYYYMMDDHHMMSS_create_support_tickets.php`
  - `YYYYMMDDHHMMSS_create_support_ticket_messages.php`
  - `YYYYMMDDHHMMSS_create_support_ticket_attachments.php` (optional initial)
- Add necessary indexes and FKs; default timestamps; set sensible enum defaults

## Dev Seeder & Fixtures
- `console/seed_support_tickets_dev.php`
  - Creates sample users (if needed), a handful of tickets across statuses, priorities, categories, with messages
- Optional: `console/generate_support_ticket_ids.php` to backfill public_id for legacy rows (if any)

## API Response Shapes (examples)
- List
```json
{
  "success": true,
  "data": {
    "tickets": [
      {"public_id":"TKT-000123","user":{"id":4,"name":"Jane Doe","email":"jane@example.com"},"subject":"Unable to generate citations","status":"pending","priority":"high","category":"technical_issue","assigned_to":12,"created_at":"2025-05-12 09:45","last_activity_at":"2025-05-12 10:15"}
    ],
    "pagination": {"current_page":1,"per_page":10,"total":42,"total_pages":5}
  }
}
```
- Detail
```json
{
  "success": true,
  "data": {
    "ticket": {"public_id":"TKT-000123","subject":"Unable to generate citations", "description":"...", "status":"pending", "priority":"high", "category":"technical_issue", "assigned_to":12, "extra": {"source":"library"}},
    "messages": [
      {"author_type":"customer","type":"message","body":"Hello support...","created_at":"2025-05-12 09:45"},
      {"author_type":"agent","type":"internal_note","body":"Checked logs...","created_at":"2025-05-12 10:15"}
    ]
  }
}
```

## OpenAPI & Client Codegen
- Annotate `api/admin-ticket-support---.php` with paths:
  - GET `/admin-ticket-support---` (list)
  - GET `/admin-ticket-support---/{ticket}` (detail)
  - POST `/admin-ticket-support---` (create, assign, update, reply, note via oneOf body schemas) — admin-only
  - GET `/admin-ticket-support---/agents` (list agents)
- Optionally annotate `api/library---book-request.php` (POST) for end-user ticket creation under Library
- Run: `node scripts/generate-js-client.js` and ensure `s3/assets/js/open-api/pyri-api-client.js` exists with the new operations

## Acceptance Criteria
- Admin page renders with partials; table lists tickets with filters, search, and pagination from API
- Clicking View loads detail panel via GET and shows messages
- Assign opens modal listing admin agents; POST assign updates assignee
- Status and priority updates persist via POST
- Replies and internal notes create messages via POST
- Library modal creates a ticket via the Library endpoint; new ticket is visible in the admin list
- OpenAPI spec exposes the admin endpoints; Library endpoint optionally documented
- Dev seed data displays meaningfully in UI

## Rollout
- Run migrations
- Refactor `api/library---book-request.php` to use `SupportTicket`
- Seed dev data for local/testing
- Regenerate JS client
- Optional: backfill any existing book requests to tickets

## Out of Scope (v1)
- SLA automation, canned responses library, and advanced notification routing
- Rich attachments management and inline uploads (stub table added; wire later)
- Multi-tenant queues and analytics dashboards
