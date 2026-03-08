# 031 - Admin Ticket Support - Progress Checklist

Feature ID: 031-Admin-ticketSupport  
Plan Document: [031-Admin-ticketSupport-plan.md](../plans/031-Admin-ticketSupport-plan.md)  
Started: 2025-08-13  
Status: Planning complete; implementation not started

## ✅ Completed
- [x] Planning phase – implementation plan created and reviewed

## 🔄 In Progress
- [ ] Confirm database enums and indexes match plan and existing `users` role model

## ⏳ Pending

### Backend
- [ ] Create Phinx migrations
  - [ ] create_support_tickets
  - [ ] create_support_ticket_messages
  - [ ] create_support_ticket_attachments (optional v1)
- [ ] Implement component `components/SupportTicket.php`
  - [ ] create(), getByPublicId(), list(), assign(), update()
  - [ ] addMessage(), listMessages(), listAgents()
- [ ] Build API endpoint `api/admin-ticket-support---.php`
  - [ ] CORS + session auth; admin role checks
  - [ ] GET list (filters: page, limit, q, status, priority, category, assigned_to, sort, dir)
  - [ ] GET detail (?ticket={public_id}) with messages
  - [ ] POST create (subject, description, category, priority, extra JSON, optional user_id)
  - [ ] POST assign (action=assign)
  - [ ] POST update (action=update)
  - [ ] POST reply/note (action=reply|note)
  - [ ] GET agents (?agents=1)
- [ ] OpenAPI annotations (paths, params, schemas)
  - [ ] Ticket, TicketMessage, TicketListResponse, TicketDetailResponse
  - [ ] Verify in `/api/openapi-spec`
- [ ] JS client codegen
  - [ ] Run `node scripts/generate-js-client.js`
  - [ ] Verify `s3/assets/js/open-api/pyri-api-client.js`
- [ ] Dev seeder `console/seed_support_tickets_dev.php`
- [ ] Optional: migrate/deprecate `api/library---book-request.php`

### Frontend (Admin)
- [ ] Create page `s3/admin-support-ticket-management.html` from static model
- [ ] Load partials `s3/partials/admin-navigation.html`, `s3/partials/profile-menu.html`
- [ ] Implement filters, search, pagination wired to API
- [ ] Render tickets table dynamically
- [ ] Detail panel
  - [ ] Initial info card when no ticket selected
  - [ ] Load detail + messages on View
  - [ ] Reply and Add Internal Note actions
  - [ ] Status/Priority Save Changes
- [ ] Assign modal (load agents and assign via POST)

### Frontend (Library integration)
- [ ] Replace “Send Email” section with “Request a Book” modal in `s3/library.html`
- [ ] Submit to `/api/admin-ticket-support---` (category=book_request; subject from title/author; extra JSON payload)
- [ ] Success UX (toast/notice) and optional recent requests list

### Tests & QA
- [ ] Puppeteer E2E: create ticket from Library modal; verify in Admin list and detail
- [ ] API happy-path tests for create/assign/update/reply/note
- [ ] Role/permission checks (customer vs admin)

### Rollout
- [ ] Run migrations
- [ ] Seed dev data
- [ ] Regenerate JS client

---
Last Updated: 2025-08-13
