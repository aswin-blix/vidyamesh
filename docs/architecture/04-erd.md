# 04 – Entity Relationship Design

Phase 0 deliverable 4. Tables and relationships, grouped by module. **Detailed** (with key columns) for Phases 1a to 3a; **outline** (tables and relationships only) for later phases, which get their column-level design at the start of their own phase.

> Updated 06/12/2026: every table that exists in `database/migrations` is described here as built (decisions 37, 43, 44, 55, 57, 60, 63, 64, 65, 67, 71, 72, 81, 84, 85, 86, 87). Tables not yet built remain the design.

## 1. Conventions

Every table has these unless stated otherwise, so they are not repeated below:

| Column | Notes |
|---|---|
| `id` | `BIGINT` identity primary key, internal only |
| `ulid` | Public ID used in URLs and the API (on tables that are exposed; `tenantTable()` adds it to every tenant table) |
| `organization_id`, `school_id` | Per the tenancy kind (see below). `tenantTable()` adds them with the composite key `(organization_id, school_id) → schools (organization_id, id)` and `UNIQUE (school_id, id)` |
| `created_at`, `updated_at` | `timestamptz`, UTC |
| `created_by`, `updated_by` | User IDs, on business tables |
| `deleted_at` | Soft delete, on master data only |

Exceptions among the built tables: partitioned tables have the primary key `(id, partition column)` and no `updated_at` unless listed; `role_permissions` is a plain join table with no `id`; `credit_transactions` has only `created_at`.

**Tenancy kind** is shown after each table name:

| Mark | Meaning | Row-level security |
|---|---|---|
| **P** | Platform, no tenant (may carry an `organization_id` that is not a boundary, such as `domains`) | None; the application role reads and cannot write |
| **G** | Global identity | Special policy (document 03, 5.4) |
| **G (priv.)** | Private identity | None; closed to the application role, used only by the identity store (decision 37) |
| **O** | Organization-scoped | Organization policy |
| **OS** | Organization or school: `organization_id` and a nullable `school_id` (null means organization-wide) | A school sees its own rows and the organization-wide ones |
| **S** | School-scoped | School policy |
| **E** | Legal-entity-scoped. Built as an **O** table with `legal_entity_id`, or as an **OS** table with `legal_entity_id` when a row belongs to a campus, its `school_id` used as the cost centre (decision 110) | As O or OS |
| **own** | Spans scopes, with its own policies | See the note on the table and document 03 |

Other rules:
- Money is `NUMERIC(14,2)`. Dates that are calendar days are `DATE`.
- Status columns are backed by PHP Enums and a database `CHECK`.
- `jsonb` is used for settings, snapshots, and custom field values, never for data that is filtered or summed in reports (custom fields get a GIN index).
- **(part.)** marks a table partitioned by month (document 14).
- **(imm.)** marks a table whose rows cannot be updated or deleted by the application role.
- **(no del.)** marks a table whose rows cannot be deleted by the application role; some columns may change.
- "morph" means a `*_type` and `*_id` pair pointing to one of several tables.
- Framework tables are not listed below: `jobs`, `job_batches`, `failed_jobs` (Laravel's queue tables; payloads hold IDs, not records) and `migrations` (closed to the application and platform roles; decision 48).

---

## 2. Platform and tenancy (Phase 1a, 1b)

```mermaid
erDiagram
    organizations ||--o{ schools : has
    organizations ||--o{ legal_entities : has
    organizations ||--o{ subscriptions : has
    organizations ||--o{ feature_overrides : sets
    features ||--o{ feature_overrides : overrides
    organizations ||--o{ domains : has
    schools ||--o{ domains : has
    organizations ||--|| access_scopes : "scope"
    schools ||--|| access_scopes : "scope"
    plans ||--o{ plan_features : includes
    features ||--o{ plan_features : in
    plans ||--o{ subscriptions : sold_as
    subscriptions ||--o{ saas_invoices : billed
    saas_invoices ||--o{ saas_payments : paid_by
    organizations ||--o{ credit_wallets : owns
    schools ||--o{ credit_wallets : owns
    credit_wallets ||--o{ credit_transactions : records
    schools ||--o{ implementation_items : tracks
    legal_entities ||--o{ bank_accounts : holds
```

| Table | Kind | Key columns |
|---|---|---|
| `organizations` | O | name, slug (unique), status (pending, active, grace, suspended, leaving, deleted), type (trust, society, company, individual), billing_name, billing_gstin, billing_address, approved_at, approved_by. Its policy is `id = app_org()`. `state_id` is added with the `states` table. Created and changed only in the Super Admin console. |
| `schools` | S | organization_id, name, name_local, slug (unique across the platform: it becomes the address), institution_type, medium, board (cbse, icse, state, ib, cambridge, other; a checked text column, not a master table: decision 78), affiliation_no, udise_code, address, city (free text until `districts` exists), state_id, pin_code, phone, email, timezone (default Asia/Kolkata), status (setup, active, closed), branding (jsonb: accent colour and the file IDs of logo, letterhead, signature, stamp), go_live_on; unique (organization_id, id) as the target of every composite key. The application role may update only the profile columns and branding; status, slug, organization and dates change only in the console (decision 78). `district_id` is added with its master table. |
| `domains` | P | host (unique, lower case), organization_id, school_id (null for an organization host; composite key to the same organization's school), kind (subdomain, custom), is_primary, verified_at (null until verified), verification_token. A custom domain is verified by a CNAME to `domains.{base}` or a TXT record `_vidyamesh.{host}` holding the token (decision 72). |
| `access_scopes` | P | level (platform, organization, school), organization_id, school_id; exactly one row per target (partial unique indexes), and a check that the columns match the level. The platform row is created by the migration. |
| `legal_entities` | O | name (unique per organization, ignoring case), kind (trust, society, company, other), pan (encrypted; shown only masked), tan, gstin (unique per organization), registration_no, address, accounting_basis (null until chosen: accrual, cash), books_start_on, is_active. Never deleted: the application role has no DELETE (decision 79) |
| `bank_accounts` | O | legal_entity_id (composite key with the organization), bank_name, branch, account_no (encrypted), account_no_last4, account_no_hash (HMAC with the app key; unique per organization, so an account is added once), ifsc, account_type (current, savings), is_active. `ledger_account_id` is added with the chart of accounts (Phase 4a). Never deleted (decision 79) |
| `plans` | P | code (unique), name, description, billing_unit (per_student_year, per_year), price (NUMERIC(14,2)), trial_days, is_sample, is_active. Deleted only while no subscription has used it (decision 73) |
| `features` | P | key (unique), module, kind (flag, limit), removed_at. A copy of the `plan_features.php` files, kept by `access:sync`; labels in `plans.features.*` (decision 73) |
| `plan_features` | P | plan_id, feature_id, enabled (flags), limit_value (limits; null means no limit); unique (plan, feature). Every plan has a row for every feature |
| `subscriptions` | O (app read-only) | plan_id, status (trial, active, grace, expired, cancelled), billing_unit and price agreed, starts_on, ends_on (paid until; null in a trial), trial_ends_on, grace_ends_on, ended_on; one current (trial, active, grace) per organization by a partial unique index. Limits come from the plan and overrides, not from columns here (decision 73) |
| `school_feature_periods` | S (never deleted) | feature (a module's key, or a plan flag a school may switch), started_at, started_by, ended_at, ended_by, end_reason. One row per stretch of time the feature was on in the school; on while a row has no end; at most one open row per school and feature (decision 80) |
| `feature_overrides` | OS (app read-only) | feature_id, enabled, limit_value, reason, created_by; school_id null for the whole organization. One per feature for the organization and one per feature for each school; a limit is set only for the whole organization. Replaces `school_feature_overrides` (decision 73) |
| `signups` | P (private: the app role has no access) | status (email_pending, draft, submitted, changes_requested, approved, rejected), key_hash (the private link's key, hashed), organization name and type, school name, board, affiliation_no, udise_code, address, city, state, pin_code, slug asked for, contact name, designation, mobile, email, locale, plan_id asked for, email_verified_at, mobile_verified_at, submitted_at, decided_at, decided_by, review_note, organization_id once approved, ip. Unfinished ones are deleted (7 days unconfirmed, 60 days unsent); the rest are kept (decision 74) |
| `signup_documents` | P (private) | signup_id, kind (registration, recognition, authorisation), path, original_name, mime, size_bytes, checksum, scan_status, uploaded_at, scanned_at, replaced_at (a newer one of the same kind replaced it) |
| `saas_invoices` | O | invoice_no, fiscal_year, issued_on, due_on, taxable_amount, gst_amount, total, tds_deducted, status, irn, file_id |
| `saas_payments` | O | saas_invoice_id, amount, tds_amount, mode, reference, paid_on |
| `credit_wallets` | OS (no del.) | school_id (null for an organization-wide wallet), channel (sms, whatsapp, voice), balance (rupees, never below 0), low_balance_notified_on; unique (organization, school, channel). A paid message is charged to the school's wallet first, then the organization's (decision 65). |
| `credit_transactions` | OS (imm.) | credit_wallet_id, kind (topup, usage, refund, adjustment), units, amount (positive for a top-up or refund, negative for usage), balance_after (never below 0), message_id, message_batch_id, note, created_by, created_at. Top-ups come from the `messaging:topup` console command until the Super Admin console has a screen. |
| `implementation_items` | S (app read-only) | key (one per item of document 16, Section 2, declared in `app/Platform/Console/Implementation/checklist.php`), status (not_started, in_progress, waiting, done, not_needed), owner_user_id (Vidyamesh staff), due_on, done_on (set when, and only when, done), notes. One row per item per school; never deleted (decision 75) |
| `platform_usage_days` | P (private) | day (in India), channel, sent, failed, skipped, units, cost; unique (day, channel). Messages across the platform, summarised nightly from `messages` by `usage:summarise` for the console dashboard (decision 77) |
| `impersonations` | S (app read-only) | impersonator_id, user_id, membership_id, reason, started_at, expires_at (at most 60 minutes after start), ended_at, end_reason (exit, sign_out, expired, console; set together with ended_at), ip, user_device_id. Written only by `Identity/Store/Impersonations`; a school reads its own rows (decision 76) |
| `states` | P | gst_code (two digits, unique), name (unique). The 36 states and union territories, filled by the migration (decision 78) |
| `districts`, `languages`, `document_types` | P | Master lists (planned). Boards are an enum, not a table (decision 78) |
| `settings` | S | group, key, value (jsonb); unique per school |

---

## 3. Identity and access (Phase 1a)

```mermaid
erDiagram
    users ||--o{ memberships : holds
    memberships }o--|| access_scopes : at
    memberships ||--o{ role_assignments : holds
    roles ||--o{ role_assignments : given_as
    roles }o--|| access_scopes : belongs_to
    roles ||--o{ role_permissions : grants
    permissions ||--o{ role_permissions : in
    users ||--o{ user_devices : uses
    user_devices ||--o{ personal_access_tokens : signs_in
    users ||--o{ personal_access_tokens : owns
    users ||--o{ login_events : makes
    users ||--o{ invitations : receives
```

| Table | Kind | Key columns |
|---|---|---|
| `users` | G | name, mobile (E.164, unique, nullable), email (lower case, unique, nullable; at least one of mobile or email), password (nullable for OTP-only users), password_changed_at, mobile_verified_at, email_verified_at, two_factor_secret (encrypted), two_factor_recovery_codes (encrypted), two_factor_confirmed_at, locale, status (active, disabled), last_login_at, reverify_required. Written only by `app/Platform/Identity/Store` on the platform connection; the application role reads only the public columns (decision 37). |
| `memberships` | own | user_id, organization_id (null only for platform staff), school_id (null for organization-level and platform), access_scope_id, member_type (staff, guardian, student, organization, platform; a check ties it to which of organization and school are set), member_id (the staff, guardian, or student row, once those tables exist), status (invited, active, suspended, ended), last_used_at; unique (user, scope, member_type, member_id) with nulls not distinct. A person reads their own memberships everywhere; a tenant reads and writes its own (document 03, 5.4). |
| `permissions` | P | name (`module.resource.action`, unique), module, is_sensitive, levels (jsonb: the scope levels whose roles may include it). Synced from the `permissions.php` files by `access:sync`. |
| `roles` | own | access_scope_id, level, organization_id, school_id (the last three filled from the scope by a trigger; never set by application code), template_key (set for a copy of a default role; unique per scope), template_hash (the template's permissions when last copied, so an unedited copy follows template changes), name (unique per scope, ignoring case), description, requires_two_factor. Templates themselves are in code (`app/Platform/Access/role_templates.php`), not rows (decision 43). |
| `role_permissions` | own | role_id, permission_id (primary key on both). Rows are added and removed, never changed. |
| `role_assignments` | own | role_id, membership_id, access_scope_id, assigned_by; composite keys `(role_id, access_scope_id)` and `(membership_id, access_scope_id)` make the role and the membership share one scope (decision 44); unique (role, membership). |
| `user_devices` | G (priv.) | user_id, name, platform (web, android, ios), host (the address a web session belongs to; null for the app), push_token (encrypted), push_token_hash (SHA-256, unique, so a token moves to the device that sent it last; decision 67), app_version, last_seen_at, last_ip, revoked_at. A session or token is valid only while its device row is not revoked (decision 39). |
| `personal_access_tokens` | G (priv.) | Sanctum table, plus user_device_id, expires_at |
| `login_events` | G (priv., part., imm.) | user_id, organization_id, school_id, event (login, failed, locked, otp_requested, otp_refused, logout, switch, handoff, 2fa_changed, password_changed, password_reset_requested, device_revoked), login (what was typed), ip, user_agent, details (jsonb), occurred_at. The platform role cannot change or delete rows either. |
| `invitations` | — | Not built: a staff invitation is the single-use password link of the sign-in tickets (decision 103) |

OTPs, handoff tokens, pending 2FA logins, and lockout counters live in Redis with an expiry, not in the database.

---

## 4. Platform engines (Phase 1b)

```mermaid
erDiagram
    approval_workflows ||--o{ approval_steps : has
    approval_workflows ||--o{ approval_requests : governs
    approval_requests ||--o{ approval_actions : receives
    users ||--o{ approval_delegations : delegates
    custom_field_definitions }o--|| schools : defined_by
    document_templates |o--o{ generated_documents : produces
    generated_documents }o--o| files : stored_as
    message_batches ||--o{ messages : groups
    messages ||--o| notifications : shown_as
    message_batches ||--o{ credit_transactions : charged
    import_batches ||--o{ import_rows : contains
    import_batches }o--|| files : reads
    import_mappings }o--|| schools : remembers
    service_request_types ||--o{ service_requests : typed
    number_sequences }o--|| schools : for
```

| Table | Kind | Key columns |
|---|---|---|
| `audit_logs` | own (part., imm.) | ulid, organization_id (null for a platform entry), school_id (null for an organization or platform entry), user_id, impersonator_id, event, subject morph, subject_label, old_values, new_values (jsonb; changed fields only, sensitive values written as `[hidden]`), reason, ip, request_id, occurred_at. Each scope writes only its own entries; an organization reads its schools' too; platform entries are read only in platform scope. Append-only for the platform role as well. Sign-ins are not copied here (decision 57). |
| `files` | S | disk, path (unique; `org/{org}/school/{school}/{category}/{year}/{month}/…`), thumbnail_path (WebP, 320 px), original_name, mime, size_bytes, checksum (SHA-256; these three are null until the upload is confirmed), category, owner morph, visibility (private only), scan_status (pending, clean, infected), uploaded_by, uploaded_at (null until the uploader confirms), scanned_at. The model is `StoredFile` (decision 60). |
| `number_sequences` | S (no del.) | key (admission_no, receipt, tc, voucher, employee_code…), legal_entity_id (composite foreign key to `legal_entities`, decision 79), period_key (empty for the series row; a period or year for a counter row), prefix, suffix, padding, reset_rule (never, yearly, per_period; these four only on the series row), next_value; unique (school, key, entity, period) with nulls not distinct. The series row holds the format, and is also the counter when the series never resets (decision 55). Rows are locked `FOR UPDATE` when a number is taken; a trigger refuses a counter that moves backward. |
| `approval_workflows` | S | key (refund, concession, receipt_cancel, attendance_edit…; one per school), is_active, min_amount (below it, requests are approved at once and recorded), conditions (jsonb; reserved, unused). The label and handler are in the module's `WorkflowDefinition` in code (decision 63). |
| `approval_steps` | S | approval_workflow_id, step_no, approver_role_id or approver_user_id, min_amount, escalate_after_hours, escalate_to_role_id |
| `approval_requests` | S (no del.) | approval_workflow_id, workflow_key, subject morph, subject_fingerprint (the subject's key fields when asked), title, payload (jsonb snapshot of what will happen), amount, steps (jsonb copy of the workflow's steps when asked), status (pending, approved, rejected, cancelled, expired), current_step, current_role_id, current_user_id, escalated_to_role_id, step_started_at, requested_by, requested_at, decided_at. One pending request per school, workflow and subject. |
| `approval_actions` | S (imm.) | approval_request_id, step_no, actor_id, on_behalf_of (when a stand-in decides), decision (approved, rejected, cancelled, escalated, auto_approved, expired), comment, acted_at |
| `approval_delegations` | S | delegator_id, delegate_id (not the same person), starts_on, ends_on (calendar days, IST), reason |
| `custom_field_definitions` | S (no del.) | entity (student, staff, guardian, enquiry, application), key (unique per school and entity), label, label_local, type (text, long_text, number, date, choice, multi_choice, yes_no, file), options (choice types only), is_required, show_in_list, is_sensitive, sort_order, archived_at (removal; the data stays) (decision 64) |
| `document_templates` | S (imm. except `is_active`) | type_key (receipt, tc, id_card, bonafide, report_card…), language (en, ta, hi), name, html, css, paper (jsonb: size, orientation, margin), version (from 1; unique per school, type and language), is_active (one active version per school, type and language), created_by. Saving publishes a new version. With no row the school uses the shipped default, version 0, from `resources/documents/` (decision 71). |
| `generated_documents` | S (imm. except file and cancel columns) | type_key, document_template_id (null for the shipped default), template_version (0 for the default), language, subject morph, document_no, holder_name, verification_code (16 characters, unique), file_id (null if the type keeps no file and is drawn again on demand), data_snapshot (jsonb), status (issued, cancelled), cancel_reason, cancelled_by, cancelled_at, issued_by, issued_at |
| `message_templates` | S | template_key, channel (in_app, push, email, whatsapp, sms, voice), language (en, ta, hi), subject, body, dlt_template_id, whatsapp_template_name, provider_status (draft, submitted, approved, rejected), version; unique (school, key, channel, language). Only a school's own wording is a row; the category, variables and default wording are in code (`MessageTemplates::define`; decision 65). |
| `message_batches` | S | template_key, category (transactional, service, promotional), priority (normal, high, emergency), channel_order (jsonb), variables (jsonb, kept so a fallback channel can render its text), about morph, total, cost, requested_by |
| `messages` | S (part.) | message_batch_id, template_key, template_version, recipient morph (member now; guardian in Phase 2), recipient_name, user_id, about morph (the record the message is about), channel, to_address, language, subject, body, status (queued, held, skipped, sent, delivered, failed, read), skip_reason, provider, provider_message_id, error_code, units, cost, fallback_of_id, held_until, sent_at, delivered_at, created_at, updated_at. One row per attempt on one channel. |
| `notifications` | S (part.) | ulid, user_id, type, title, body, data (jsonb), message_id, read_at, created_at, updated_at — the in-app inbox |
| `notification_preferences` | O | user_id, category, channel, enabled, quiet_from, quiet_to. A row with no category and channel holds only the person's quiet hours. Unique (organization, user, category, channel). |
| `import_batches` | S (no del.) | importer_key, file_id (composite foreign key to `files`), status (reading, mapping, checking, checked, running, completed, failed, rolled_back), headers (jsonb, the file's headers in order), mapping (jsonb, header index => column key), total_rows, ok_rows, warning_rows, error_rows, imported_rows, failed_rows, totals (jsonb, control totals of money columns), failure, started_by, checked_at, completed_at, rolled_back_at, rolled_back_by. The error file is made on request, not stored; a batch is dry-run before its live run, so there is no mode (decision 84). |
| `import_rows` | S (no del.) | import_batch_id, row_no (the row in the file; unique per batch), raw (jsonb, as read, by header index), values (jsonb, normalised, by column key), errors (jsonb, by column key), warnings (jsonb), status (new, ok, warning, error, imported, failed, rolled_back), created morph (the record it made, for rollback) |
| `import_mappings` | S | importer_key (unique per school), mapping (jsonb, normalised header text => column key, as the school last saved it), saved_by |
| `batch_runs` | S | kind (pdf, import, export, messages, promotion…), total, done, failed, status, result_file_id, started_by |
| `service_request_types` | S | key, name, form_schema, fee_head_id, amount, approval_workflow_id, is_active |
| `service_requests` | S | service_request_type_id, guardian_id, student_id, data, status, fee_demand_id, approval_request_id, fulfilled_at |
| `consents` | S (imm.) | guardian_id, student_id, purpose (data_processing, photo, bus_tracking, biometric, ai_analysis…), version, given (bool), given_at, method (app, paper, otp), evidence_file_id |
| `data_requests` | S | requester, kind (access, correction, erasure), status, due_on, closed_at |

**Custom field values** are stored in a `custom_fields` `jsonb` column on the entity's own table, validated against the definitions. This avoids a join on every list and lets imports and filters treat them like normal columns.

---

## 5. School setup (Phase 2)

```mermaid
erDiagram
    schools ||--o{ academic_years : runs
    academic_years ||--o{ terms : divided_into
    schools ||--o{ school_classes : offers
    school_classes ||--o{ sections : split_into
    academic_years ||--o{ sections : in
    schools ||--o{ streams : offers
    schools ||--o{ shifts : runs
    schools ||--o{ houses : has
    schools ||--o{ rooms : has
    schools ||--o{ subjects : teaches
    school_classes ||--o{ class_subjects : includes
    subjects ||--o{ class_subjects : in
    sections ||--o{ teaching_allocations : taught_by
    academic_years ||--o{ batches : has
    batches ||--o{ batch_students : contains
    academic_years ||--o{ calendar_entries : marks
```

| Table | Kind | Key columns |
|---|---|---|
| `academic_years` | S | name (2027-28; unique in the school), starts_on, ends_on, status (planned, active, closed; forward only), is_current (one active year per school), weekly_offs (jsonb: ISO weekdays off and which Saturdays of a month, decision 89); no two years of a school overlap; never deleted, a closed year never changes (decision 81) |
| `terms` | S | academic_year_id, name (unique in the year), starts_on, ends_on; inside the year, not overlapping, listed by start date; removed only while the year is planned (decision 81) |
| `school_classes` | S (no del.) | name and code (each unique in the school, ignoring case, among classes not archived), stage (pre_primary, primary, middle, secondary, senior_secondary), level (−5 to 12; Pre-KG −2, LKG −1, UKG 0, then 1 to 12; orders the classes, so there is no sort_order), next_class_id (the class students are promoted to; never itself; null for the last class), archived_at (decision 85) |
| `streams` | S (no del.) | name (Science, Commerce, Humanities; unique among those not archived), code, archived_at (decision 85) |
| `shifts` | S (no del.) | name (unique among those not archived), starts_at, ends_at (after the start), attendance_cutoff_at (within the shift; IST wall-clock times), archived_at (decision 85) |
| `sections` | S (no del.) | academic_year_id and school_class_id (never change), stream_id (senior secondary classes only), name, shift_id, medium (en, ta, hi, te, kn, ml, mr, bn, gu, pa, or, ur), capacity (1 to 200, optional), room_id, archived_at; unique (year, class, stream, name) and (year, room, shift) among sections not archived; nothing in a closed year changes (decision 86). The class teacher is in `teaching_allocations` (decision 102) |
| `houses` | S (no del.) | name (unique among those not archived), colour (#rrggbb, lower case), archived_at (decision 85) |
| `rooms` | S (no del.) | name (unique among those not archived), kind (classroom, lab, hall), capacity (1 to 2,000, optional), archived_at (decision 85) |
| `subjects` | S (no del.) | name (unique among those not archived), name_local, code (unique when given), board_code, kind (scholastic, co_scholastic, language, activity), archived_at (decision 87) |
| `class_subjects` | S (no del.) | academic_year_id, school_class_id, stream_id (null: the whole class; a stream: that stream's own, in addition), subject_id (these four never change; one row per year, class, stream and subject), elective_group (subjects sharing one are a choice; there is no is_elective column, a row is elective when it has a group), periods_per_week, sort_order (the report card's order), archived_at (taken off the class); nothing in a closed year changes (decision 87) |
| `teaching_allocations` | S (no del.) | academic_year_id, kind (class_teacher, subject, batch), section_id, subject_id, batch_id (as the kind needs), staff_id, ended_at, ended_by. One current row per section (class teacher), per section and subject, and per batch; a change ends the row and starts another; an ended row never changes; nothing in a closed year changes. Owned by Staff; replaces document 04's sections.class_teacher_staff_id, batches.staff_id and section_subject_teachers (decision 102) |
| `batches` | S (no del.) | academic_year_id (never changes), name (unique in the year among those not archived), kind (language, elective, club, remedial, foundation), subject_id (needed for language and elective), archived_at; nothing in a closed year changes (decision 88). Its teacher is in `teaching_allocations` (decision 102). |
| `batch_students` | S | batch_id, student_enrollment_id (a batch and an enrollment of the same year; one row per pair); a language or elective batch takes only students who take its subject; current state, so a member is removed by deleting the row, and the enrollment's history keeps it; nothing in a closed year changes (decision 92) |
| `calendar_entries` | S (no del.) | academic_year_id (never changes), kind (holiday, working_day, event, closure), title, starts_on, ends_on (inside the year), applies_to (jsonb: null for the whole school, else school_classes IDs), cancelled_at (called off; then it never changes). Nothing in a closed year changes. The weekly offs are `academic_years.weekly_offs` (jsonb: days, saturdays). Decision 89. |

Classes, streams, shifts, houses and rooms are never deleted: they are archived (`archived_at`) and can be brought back, the way custom fields are (decision 85), instead of the soft delete of Section 1. Sections belong to one academic year. A new year gets new section rows (copied by the rollover wizard), so last year's class teacher and strength are never overwritten.

---

## 6. Students and guardians (Phase 2)

```mermaid
erDiagram
    families ||--o{ students : groups
    students ||--o{ student_enrollments : enrolled
    academic_years ||--o{ student_enrollments : in
    sections ||--o{ student_enrollments : placed_in
    student_enrollments ||--o{ enrollment_subjects : takes
    student_enrollments ||--o{ enrollment_events : history
    student_enrollments ||--o{ batch_students : member_of
    students ||--o{ guardian_student : linked
    guardians ||--o{ guardian_student : linked
    guardians }o--o| users : logs_in_as
    students }o--o| users : logs_in_as
    students ||--o| student_medical : has
    students ||--o{ student_documents : has
    students ||--o{ student_status_changes : history
    students ||--o{ pickup_persons : may_be_collected_by
    students ||--o{ transfer_certificates : issued
    student_enrollments |o--o| student_enrollments : promoted_to
    sections ||--o{ promotion_batches : promoted_from
    promotion_batches ||--o{ promotion_decisions : decided
    student_enrollments ||--o| promotion_decisions : decided_for
```

| Table | Kind | Key columns |
|---|---|---|
| `families` | O | name, primary_guardian_id: a fixed family, for a family payment or a sibling concession (Fees, Phase 4). Until then a family is read from shared guardians and not stored (decision 94) |
| `students` | S | family_id (with `families`, Phase 4), user_id (student portal, Phase 3b), admission_no (unique per school, ignoring case), admission_date, admitted_class_id, full_name (as the school writes it, with initials; no first and last name, decision 90), name_local, date_of_birth (before admission_date), gender (male, female, transgender), blood_group, category (general, obc, sc, st, ews), religion, community, mother_tongue, nationality, aadhaar_last4, aadhaar_no (encrypted) and aadhaar_no_hash (keyed hash, unique per school) where the school keeps the full number (decision 96; the last four digits always match it), apaar_id (12 digits, unique per school), pen (11 digits, unique per school), state_student_id (EMIS or equivalent), is_rte, cwsn_type (the 21 disabilities of the RPwD Act), is_minority, is_bpl, is_single_girl_child, photo_file_id, address (jsonb: line, city, state as GST code, pin_code), previous_school (jsonb: name, board, last_class, tc_no, left_on), status (active, withdrawn, struck_off, transferred, alumni, cancelled: an admission taken back, as when an import is rolled back, left out of everything, decision 104), custom_fields (jsonb). Never deleted; admission_no, apaar_id, pen and the full Aadhaar are unique among students not cancelled |
| `student_enrollments` | S | student_id, academic_year_id, school_class_id, section_id (of the same year, class and stream), stream_id (the section's), roll_no (1 to 999, unique among the section's enrolled students; emptied on a move), house_id (decision 92), status (enrolled, promoted, detained, completed for the school's last class, withdrawn, transferred_out, cancelled with its student, decision 104, or with its promotion, decision 108), joined_on, left_on, promoted_to_enrollment_id (the next year's enrollment a promotion made, decision 108); one per student and academic year among those not cancelled (a partial unique index, so a promotion taken back can be made again). Keeps its student and year; nothing in a closed year changes; never deleted. A section with enrolled students is not archived |
| `enrollment_subjects` | S | student_enrollment_id, group_key (the choice group's name in lower case), subject_id (one of that group on the class's list this year); unique (enrollment, group_key). Only choices are stored: subjects outside a group are taken by everyone and read from `class_subjects`. Current state; nothing in a closed year changes. Batch membership, of every kind of batch, is `batch_students`, not a column here (decision 92) |
| `enrollment_events` | S (imm.) | student_enrollment_id, kind (section_change, stream_change, roll_change, house_change, subject_change, batch_joined, batch_left), from_value and to_value (as they read then: "Class 6 A", "Tagore"), effective_on, reason, changed_by (decision 92) |
| `student_status_changes` | S (imm.) | student_id, from_status, to_status (each a student status), effective_on, reason, changed_by, approval_request_id (the TC's, part B). Append-only: one row for each leaving and re-admission; the enrollment of the year is closed (`left_on`) or opened again with it (decision 106) |
| `guardians` | O | full_name (with initials), name_local, mobile and alt_mobile (+91 and ten digits; not unique: parents share numbers), email, occupation, education, income_band (below_1l, 1l_3l, 3l_5l, 5l_10l, above_10l), language (en, ta, hi), address (jsonb: line, city, state as GST code, pin_code). One record per parent for the whole organization; never deleted; a change of mobile is audited with its reason (decision 94). Later: user_id and portal access (Phase 3a), family_id (Phase 4), pan (Fees), custom_fields (its own decision) |
| `guardian_student` | S | guardian_id, student_id, relation (father, mother, guardian, other), is_primary_contact (one per student among active links), is_fee_payer, lives_with, can_pickup, custody_restricted and restriction_note (a restricted guardian is never the primary contact nor allowed to collect), ended_at, ended_reason, ended_by; one active link per guardian and student. A school table, so each campus sees its own children's links. Ended, never deleted; an ended link never changes (decision 94). portal_access and link_status come with the parent app (Phase 3a) |
| `pickup_persons` | S | student_id, name, relation (as the school writes it), mobile, photo_file_id, valid_until (optional last date), removed_at, removed_by, removed_reason. Removed with a reason, never deleted (decision 95) |
| `student_medical` | S | student_id (one row per student), allergies, conditions, medications, vaccinations, doctor, emergency_contact (all encrypted). Never deleted; every showing is logged (decision 95) |
| `student_documents` | S | student_id, kind (birth_certificate, transfer_certificate, community_certificate, income_certificate, nativity_certificate, marks_statement, medical_certificate, disability_certificate, other), title (for other), number, file_id, verified_at, verified_by, removed_at, removed_by, removed_reason. Removed with a reason, never deleted; the file stays (decision 95) |
| `student_corrections` | S | student_id, changes (jsonb: each of full_name, date_of_birth, category asked, with its value before and after), reason, status (pending, approved, rejected, cancelled, expired), requested_by, decided_at; one pending per student; the subject of the approval request `students.correction`; never deleted (decision 98) |
| `transfer_certificates` | S | student_id, student_enrollment_id (the year left), language (en, ta, hi), status (pending, issued, refused, cancel_pending, cancelled), last_attended_on, applied_on, reason, going_to, conduct, promotion (yes, no, results_awaited), working_days and days_present (typed until attendance), remarks, details (jsonb: the records' values as printed, in the TC's language; the approval's fingerprint), tc_no (unique; set at issue), issued_on, generated_document_id, requested_by, decided_at, cancel_reason, cancel_requested_by, cancelled_at. One waiting per student. Never deleted. The TC register is its issued and cancelled rows (decision 107) |
| `promotion_batches` | S | section_id (the section promoted from), from_year_id, to_year_id, done_by, undone_at, undone_by, undo_reason. One per save on a section's promotion page; taken back as a whole, never deleted (decision 108) |
| `promotion_decisions` | S (imm.) | promotion_batch_id, from_enrollment_id, decision (promote, detain, complete), to_enrollment_id (the next year's enrollment; none for complete). Append-only (decision 108) |
| `record_corrections` | S | subject morph, field, old_value, new_value, evidence_file_id, approval_request_id, applied_at |

A student has one row per school for their whole time there, and one enrollment row per academic year. Class, section, and roll number are read from the enrollment, never from the student row. Admitting creates both in one step (decision 90, Phase 2 M2 part A); the rest of this section is built in parts B to E.

---

## 7. Staff (Phase 2; leave in 3a)

| Table | Kind | Key columns |
|---|---|---|
| `staff` | S (no del.) | employee_code (series `employee`, unique per school ignoring case), full_name, name_local, gender, date_of_birth, mobile (+91), email, staff_type (teaching, non_teaching), classification (ntt, prt, tgt, pgt, other; teachers only), department_id, designation_id, reports_to_staff_id (never itself or in a loop), joined_on, confirmed_on, relieved_on and relieving_reason (together, with status relieved), status (active, relieved, cancelled: taken back with an import, left out of everything, decision 105), photo_file_id, address (jsonb), custom_fields (jsonb). Relieved, never deleted; employee_code and PAN unique among records not cancelled; a relieved record does not change (decision 100). police_verified_on, aadhaar_last4, pan (encrypted) with pan_last4 and pan_hash (unique per school), bank_account_no (encrypted) with bank_account_last4, bank_ifsc, bank_name (part B, decision 101). The sign-in is the staff membership whose member_id is this record (decision 103) |
| `departments`, `designations` | S (no del.) | name (unique per school among those not archived, ignoring case), archived_at. Archived, never deleted; a member of staff keeps an archived one (decision 100) |
| `staff_qualifications` | S (no del.) | staff_id, kind (degree, teaching_eligibility, training), title, institution, year, hours (training only, required for it), file_id (optional), verified_at and verified_by, removed_at, removed_by, removed_reason (decision 101) |
| `staff_documents` | S (no del.) | staff_id, kind (appointment_letter, experience_certificate, relieving_letter, id_proof, address_proof, police_verification, medical_fitness, other with title), number, file_id, expires_on, verified_at and verified_by, removed_at, removed_by, removed_reason. A fixed kind, not document 04's document_type_id, as decision 95 does for students (decision 101) |
| `leave_types` | S | name, code, is_paid, yearly_quota (basic in 3a; policy rules in Phase 8) |
| `staff_leave_requests` | S | staff_id, leave_type_id, from_date, to_date, half_day, reason, status, approval_request_id |

There is one staff table for teaching and non-teaching staff. A teacher who is also a parent has one `users` row with two memberships.

---

## 8. Fees (Phase 4a)

```mermaid
erDiagram
    fee_groups ||--o{ fee_heads : shows
    fee_heads }o--|| legal_entities : collected_for
    fee_heads }o--|| bank_accounts : settles_to
    fee_heads }o--|| accounts : posted_to
    academic_years ||--o{ fee_structures : for
    fee_structures ||--o| fee_structures : replaces
    fee_structures ||--o{ fee_structure_items : contains
    fee_heads ||--o{ fee_structure_items : priced_in
    student_enrollments ||--o{ student_fee_plans : assigned
    fee_structures ||--o{ student_fee_plans : used_by
    student_enrollments ||--o{ student_fee_options : takes
    fee_heads ||--o{ student_fee_options : optional
    students ||--o{ fee_demands : owes
    fee_heads ||--o{ fee_demands : for
    fee_demands ||--o{ demand_adjustments : reduced_by
    fee_demands ||--o{ demand_waivers : waived_by
    student_enrollments ||--o{ fee_charges : charged
    fee_heads ||--o{ fee_charges : on
    student_enrollments ||--o{ student_concessions : granted
    concession_types ||--o{ student_concessions : of_kind
    academic_years ||--o{ late_fee_rules : has
    payments ||--o{ payment_allocations : split_into
    student_advance_entries ||--o{ payment_allocations : applied_as
    payments ||--o| student_advance_entries : leaves
    fee_demands ||--o{ payment_allocations : settled_by
    payments ||--o{ receipts : issues
    payments ||--o| cheques : by
    payments ||--o| gateway_orders : through
    gateway_accounts ||--o{ gateway_orders : uses
    gateway_settlements ||--o{ gateway_settlement_items : lists
    payments ||--o{ refunds : refunded_by
    cashier_sessions ||--o{ payments : collects
    legal_entities ||--o{ cash_deposits : banks
    students ||--o{ student_advance_entries : holds
```

| Table | Kind | Key columns |
|---|---|---|
| `fee_groups` | S | name (unique among those not archived), sort_order, archived_at (decision 111) |
| `fee_heads` | S | name, name_local, code (each unique among heads not archived), fee_group_id, kind (recurring, one_time, deposit, fine, charge), legal_entity_id, bank_account_id (the entity's), account_id (the entity's books: income, or liability for a deposit; decision 111), gst_rate (null, 0, 5, 12 or 18), is_optional, is_pro_rated (recurring only), allocation_priority (1 to 999), sort_order, archived_at |
| `fee_structures` | S | academic_year_id, name (unique in the year among those not archived), applies_to (jsonb: classes, streams, mediums, admission all/new/continuing, rte all/only/none; decision 112), status (draft, approved; approved is final in the database), replaces_id (the approved structure a revision replaces), approved_by, approved_at, archived_at |
| `fee_structure_items` | S | fee_structure_id, fee_head_id, label, period_start (accrual), period_end, due_on (no later than period_end), amount (> 0); changed only while the structure is a draft (decision 112) |
| `student_fee_plans` | S | student_enrollment_id, fee_structure_id (approved, of the enrollment's year), basis (joined: from the student's first day, part-year heads pro-rata; moved: installments accruing on or after starts_on), starts_on, ends_on (the last day whose accruals it charges; before starts_on it charges nothing). Written only by `FeePlans`; ended once, never changed or deleted (decision 113; `optional_heads` and `locked_at` replaced by `student_fee_options` and, with M3, demands) |
| `student_fee_options` | S | student_enrollment_id, fee_head_id (optional heads only), starts_on, ends_on; one per student, year and head, never deleted (decision 113) |
| `fee_demands` | S | student_id, student_enrollment_id, academic_year_id, fee_head_id, legal_entity_id, label, period_start, period_end, accrual_on, due_on, amount (> 0), adjusted_amount, paid_amount (together never above amount), source (structure, charge, late_fee, opening; `arrear` is unused, an earlier year's due stays in its year, decision 119), source morph (one live demand per enrollment and source), status (open, part_paid, paid, waived, cancelled), accrued_at and accrual_entry_id (set once, when its accrual date comes; no entry on cash basis or before the books start), cancelled_at and cancel_reason (only while nothing is paid; then final). Starts open with nothing on it; what it is for and its amount never change; never deleted. Written only by `Demands` (decision 116) |
| `demand_adjustments` | S (imm.) | fee_demand_id, kind (concession, waiver, write_off, reversal), amount (> 0), student_concession_id (exactly for a concession), reverses_id (exactly for a reversal: an adjustment of the same demand and amount, reversed once), reason, approval_request_id, created_by, created_at. Its journal entry is found by its source (decision 116) |
| `fee_charges` | S (imm.) | student_enrollment_id, fee_head_id (a charge or fine head), label, amount (> 0), due_on, reason, created_by, created_at. A charge by hand; the source of its due (`source = charge`). Never changed or deleted (decision 117) |
| `demand_waivers` | S | fee_demand_id, kind (waiver: a fine or charge; write_off: any due), amount (> 0), reason, status (waiting, approved, rejected, withdrawn; asked as waiting, decided once), requested_by, decided_at. One waiting per due; the approval request links to it as its subject, and only its approval adds the `demand_adjustments` row; never deleted (decision 117) |
| `concession_types` | S | name (unique among those not archived), kind (sibling, staff_ward, merit, rte, need, other), default_mode (percent, fixed) and default_value, both or neither, archived_at. The approval threshold is the `fees.concession` workflow's (decision 114) |
| `student_concessions` | S | student_enrollment_id, concession_type_id, fee_head_id (null = every recurring and one-time head; never a deposit, fine or charge), mode (percent up to 100, or fixed off each installment), value, valid_from, valid_to, reason, status (waiting, approved, rejected, withdrawn; asked as waiting, decided once), requested_by, decided_at, ended_on and end_reason (an approved one ended once). Everything else is final; never deleted; the approval request links to it as its subject (decision 114) |
| `late_fee_rules` | S | academic_year_id, name (unique in the year among those not archived), heads (jsonb list of fee head IDs; empty = all; one rule a head a year), mode (flat, per_day, slab), amount (flat and per_day), slabs (jsonb: days late exceeded, amount), grace_days, cap_amount, fee_head_id (a fine head), archived_at; never deleted (decision 114) |
| `payments` | S (imm.) | legal_entity_id, student_id (whom it was for; a family's first child, who keeps what is left over), payer_guardian_id (required for a family), amount (> 0), mode (cash, upi_qr, cheque, dd, neft, pos, challan; online with M5), bank_account_id (the entity's, exactly for upi_qr, neft, pos, challan), reference_no (all but cash), received_on, idempotency_key (unique per school), remarks, in_books (false before the entity's books start), collected_by, created_at. Its journal entries are found by source, one a student. cashier_session_id (the counter session that took it, which must be open; null for one taken another way, decision 120). Never changed or deleted; status and cheque come with the rest of M4. Written only by `Payments` (decision 118) |
| `payment_allocations` | S (imm.) | payment_id or advance_entry_id (exactly one: money from a payment, or the advance balance), fee_demand_id (a live due of that student and the payment's entity), student_id, amount (> 0), before_accrual (held as Fees Received in Advance until the due accrues), created_at. `fee_demands.paid_amount` is their sum (decision 118). A cancelled receipt's allocations are taken back by rows of the opposite amount naming them (`reverses_allocation_id`, unique; the database checks the mirror), so the sum stays the paid amount (decision 121) |
| `receipts` | S (imm. except status) | payment_id (unique: one receipt a payment, a family's too), student_id, legal_entity_id, financial_year ("2026-27", April to March), receipt_no (`R/26-27/00001`, unique per school and entity; series `fees.receipt`, reset each financial year), amount, generated_document_id (the document engine keeps the snapshot of everything printed, the template version and the verification code), status (issued, cancelled; only the status changes, once, and the database refuses anything else and any delete), issued_by, issued_at. Cancelled only through an approved `receipt_cancellations` row (decision 121) |
| `receipt_cancellations` | S | receipt_id, reason, status (waiting, approved, rejected, withdrawn; asked as waiting, decided once; one waiting and at most one approved a receipt), requested_by, decided_at. The approval request (`fees.receipt_cancellation`) links to it as its subject; never deleted (decision 121) |
| `payment_reversals` | S (imm.) | payment_id (unique), receipt_cancellation_id or cheque_id (exactly one: a cancelled receipt, decision 121, or a bounced cheque, decision 122), reversed_on, created_by, created_at. A payment taken back: its allocations and advance reversed by new rows and its journal entries reversed on this day |
| `student_advance_entries` | S (imm.) | student_id, legal_entity_id, kind (credit: left over from a payment, which it names; debit: applied to dues, which its allocations name; reversal: a credit taken back when its payment's receipt was cancelled, naming the payment, decision 121), amount (> 0), payment_id, balance_after (the one before ± amount, never below nothing; the database checks), in_books, created_by, created_at (decision 118) |
| `fee_opening_balances` | S (imm.) | student_enrollment_id (current year), fee_head_id, label, amount (> 0), due_on (before the books of the head's entity start), created_by, created_at. What a student owed before the school moved to Vidyamesh, imported (`fee_opening_balances` importer) and raised as a due with `source = opening` and this row as its source; taking the import back cancels the due (decision 119) |
| `fee_settings` | S | allocation_order (due_date: oldest due date first, then fee head priority; priority: the other way round), bounce_fee_head_id and bounce_charge (a fine or charge head and the amount charged when a cheque bounces; both or neither, decision 122), updated_by; one row a school, the defaults until saved (decision 118) |
| `refunds` | S | student_id, payment_id, legal_entity_id, amount, kind (fee, deposit, advance, excess), mode, reference_no, reason, status (requested, approved, paid, rejected), approval_request_id, paid_on, journal_entry_id |
| `cheques` | S | payment_id (unique; a payment by cheque or demand draft, whose `reference_no` is the cheque number, so no cheque_no here), bank_name (drawn on), cheque_date (up to 90 days after it was received, not more than three months before), status (received, deposited, cleared, bounced, returned), deposited_on, deposit_bank_account_id (the payment's entity's; changed from deposit_on and deposited_bank_account_id), deposited_by, cleared_on, bounced_on, bounce_reason, bounce_charge_demand_id, settled_by. Written with its payment (every cheque or draft payment has one by the end of its transaction); then only its status moves, a step at a time: received to deposited or returned, deposited to cleared or bounced; never deleted (decision 122) |
| `cashier_sessions` | S | cashier_user_id (one open session a person a school, a partial unique index), opened_at, opening_cash (≥ 0), status (open, closed; closed exactly when closed_at is set), closed_at, expected_cash (opening cash plus the session's cash payments whose receipts stand, at close), counted_cash, denominations (jsonb: pieces of each note and coin, such as `{"n500": 12, "c10": 3}`), closing_totals (jsonb: each mode's count and amount at close), difference_reason (required when counted differs from expected). A session is the person's, for every entity (no legal_entity_id, decision 120), closed by the person themselves (so no closed_by). The closing columns are set exactly when it is closed; a closed session never changes and is never reopened; never deleted (decision 123) |
| `cash_deposits` | S (imm.) | legal_entity_id, bank_account_id (one of the entity's, checked by the database), deposited_on (not after today), amount (> 0, not more than the entity's cash in hand), slip_no (the bank's), slip_file_id (optional photo, file category `fees.deposit_slip`), remarks, in_books, deposited_by. Counter cash taken to the bank, for the entity as a whole rather than one session; posts Bank against Cash in Hand when in the books. Never changed or deleted (decision 123) |
| `gateway_accounts` | S | legal_entity_id, provider (razorpay; fake, a stand-in that takes no money, refused in production), key_id, key_secret (encrypted with the application key), webhook_secret (encrypted), settlement_bank_account_id (one of the entity's, checked by the database), is_active (one active account an entity in a school, a partial unique index), connected_by, checked_at (the keys worked with the provider), ended_at, ended_by. The entity's own merchant account (decision 124: split settlement through Razorpay Route and who bears a convenience fee are left until a school asks, so there is no mode or fee_bearer column yet). Its clearing account in the books is mapped as `gateway_clearing:{id}`. Never deleted; replaced or stopped accounts are ended |
| `gateway_orders` | S | gateway_account_id, payment_id, provider_order_id, provider_payment_id, amount, convenience_fee, status, payload, expires_at |
| `gateway_events` | S (imm.) | provider, event_id (unique), event_type, payload, signature_ok, processed_at, result |
| `gateway_settlements` | S | gateway_account_id, provider_settlement_id, settled_on, gross, fees, tax, net, utr, journal_entry_id, status (pending, matched, mismatch) |
| `gateway_settlement_items` | S | gateway_settlement_id, gateway_order_id, amount, fee, tax |
| `payment_links` | S | token_hash, student_id, demand_ids (jsonb), amount, expires_at, used_at |
| `fee_reminder_rules` | S | offset_days (before or after due), channel_order, template_key (message templates are keyed in code; decision 65), is_active |

`fee_demands.adjusted_amount` and `paid_amount` are kept in step with their child rows inside the same database transaction, and a nightly check recomputes them from `demand_adjustments` and `payment_allocations`. This is the one deliberate cached total in the fee tables; it makes outstanding and defaulter lists fast.

---

## 9. Accounting (journal in Phase 4a; the rest in 4b)

```mermaid
erDiagram
    legal_entities ||--o{ fiscal_years : keeps
    fiscal_years ||--o{ fiscal_periods : divided_into
    legal_entities ||--o{ accounts : chart
    accounts ||--o{ accounts : parent_of
    bank_accounts ||--o| accounts : posted_as
    legal_entities ||--o{ account_mappings : maps
    accounts ||--o{ account_mappings : used_for
    journal_entries ||--|{ journal_lines : has
    accounts ||--o{ journal_lines : posted_to
    schools ||--o{ journal_entries : campus
    journal_entries ||--o| journal_entries : reverses
    vouchers ||--|| journal_entries : posts
    bank_accounts ||--o{ bank_statement_lines : statement
    bank_statement_lines ||--o{ reconciliation_matches : matched
    journal_lines ||--o{ reconciliation_matches : matched
```

Every table has `legal_entity_id`: the books are the entity's, shared by its campuses (decision 110).

| Table | Kind | Key columns |
|---|---|---|
| `fiscal_years` | O | name (2026-27), starts_on (1 April), ends_on (31 March), status (open, closing, closed), next_entry_no; years of an entity never overlap |
| `fiscal_periods` | O | fiscal_year_id, name (Apr 2026), starts_on, ends_on, status (open, locked), locked_by, locked_at; one per month, a locked month never opens again |
| `accounts` | O | code (unique in the entity), name, kind (asset, liability, fund, income, expense), is_contra, is_group, parent_id (a group of the same kind), bank_account_id (one account per bank account), is_active |
| `account_mappings` | O | system_key, account_id: which account each posting rule uses (`cash`, `fees_receivable`, `unearned_fees`, `bank:{id}`…); only keys ending in `_group` name a group |
| `journal_entries` | OS (imm.) | fiscal_year_id, fiscal_period_id, entry_no (from the year's counter), entry_date, voucher_type (receipt, payment, journal, contra, system), event_key (fee.demand_raised, fee.payment_received…), source morph, narration, reverses_entry_id (once), posted_by (empty for the nightly run that posts demands reaching their accrual date, decision 116), posted_at, posted_txid; unique (entity, source, event_key) so one event can never post twice; `school_id` is the campus (the cost centre) |
| `journal_lines` | OS (imm.) | journal_entry_id, account_id, debit, credit, party morph (student, staff, vendor), narration; `school_id` as its entry. `fee_head_id` comes with fee heads (Phase 4a M2) |
| `vouchers` | O | *(4b)* voucher_no, type, date, amount, payee, narration, attachments, approval_request_id, status, journal_entry_id |
| `bank_statement_lines` | O | *(4b)* bank_account_id, txn_date, description, reference, debit, credit, balance, import_batch_id |
| `reconciliation_matches` | O | *(4b)* bank_statement_line_id, journal_line_id, matched_by, matched_at |
| `budgets` | O | *(4b)* fiscal_year_id, account_id, school_id, amount |

Database rules on the books (decision 110), enforced for every role, the owner's included:
- `CHECK` on each line: debit ≥ 0, credit ≥ 0, and exactly one of them is non-zero.
- A deferred constraint trigger checks, at commit, that an entry has at least two lines and that its debits equal its credits.
- Lines are added only in the transaction that posted their entry (`posted_txid`), so a posted entry is never added to.
- Posted entries and lines are never updated or deleted (a trigger, and no grant to the application role). A correction is a reversing entry.
- An entry goes into an open month of an open year of its entity, dated inside that month, and only once the entity's accounting basis is chosen; its number is taken from the year's counter, which never goes back.
- A line's account is an active, non-group account of the entry's entity, and its campus is the entry's.
- Years, months and accounts are never deleted. An account keeps its kind, and its group flag once used. The accounting basis of an entity is fixed for a year with entries, and the day its books start once anything is posted.

Balances are always computed from `journal_lines`. A summary table of monthly balances per account may be added in 4b for report speed; it is rebuilt from the lines and never edited by hand. The lines are not partitioned: entries dated back into an earlier month would land in a default partition, and the volume (decision 110) does not need it.

---

## 10. Attendance (Phase 3a)

| Table | Kind | Key columns |
|---|---|---|
| `attendance_sessions` | S | academic_year_id, section_id or batch_id, date, period_no, subject_id, marked_by, marked_at, status (draft, submitted, locked), idempotency_key (unique), source (app, web, offline_sync, device), locked_at; unique (section, date, period) |
| `attendance_records` | S (part.) | attendance_session_id, student_id, student_enrollment_id, date, status (present, absent, late, half_day, leave, medical, not_marked), minutes_late, left_early_at, remark |
| `student_leave_requests` | S | student_id, guardian_id, from_date, to_date, reason, attachment_file_id, status, decided_by, decided_at |
| `attendance_alert_runs` | S | date, shift_id, ran_at, absentees, messages_queued, skipped_reason |

Edits after lock go through an approval request and are written to the audit log with the old and new status.

## 11. Communication (Phase 3a)

| Table | Kind | Key columns |
|---|---|---|
| `announcements` | S | kind (circular, notice, emergency), title, body, attachments (file IDs), audience (jsonb: school, classes, sections, batches, roles, individuals), requires_acknowledgement, channels, publish_at, expires_at, status, message_batch_id |
| `announcement_translations` | S | announcement_id, language, title, body |
| `announcement_recipients` | S (part.) | announcement_id, user_id, guardian_id, student_id, delivered_at, read_at, acknowledged_at |

Delivery itself is recorded in `messages` (Section 4).

---

## 12. Outline for later phases

Tables and main relationships only. Columns are designed at the start of each phase.

### Phase 3b – Academics and homework
```mermaid
erDiagram
    sections ||--o{ timetables : has
    timetables ||--o{ timetable_slots : contains
    timetable_slots }o--|| subjects : for
    timetable_slots }o--|| staff : taught_by
    timetable_slots ||--o{ substitutions : covered_by
    class_subjects ||--o{ syllabus_units : broken_into
    syllabus_units ||--o{ lesson_plans : planned
    sections ||--o{ class_logs : daily
    sections ||--o{ homework : set
    homework ||--o{ homework_submissions : receives
    homework_submissions }o--|| students : by
```
Also: `period_definitions`, `learning_resources`, `ptm_events`, `ptm_slots`, `conversations`, `conversation_messages`.

### Phase 5 – Examinations
```mermaid
erDiagram
    grade_scales ||--o{ grade_bands : has
    assessment_schemes ||--o{ assessment_components : has
    exams ||--o{ exam_schedules : scheduled
    exam_schedules ||--o{ marks : collects
    marks }o--|| students : of
    assessment_components ||--o{ marks : for
    exams ||--o{ hall_tickets : issues
    result_rules ||--o{ results : computes
    results ||--o{ report_cards : printed_as
    students ||--o{ co_scholastic_grades : graded
    students ||--o{ promotion_decisions : decided
```
Also: `exam_rooms`, `seating_plans`, `invigilation_duties`, `mark_entry_locks`, `remarks_bank`, `competencies`, `competency_ratings`, `re_exams`.

### Phase 6 – Admissions and website
`admission_enquiries` → `enquiry_followups`; `admission_applications` → `application_documents`, `entrance_tests`, `entrance_results`, `admission_offers`; `seat_matrix`; `website_pages`, `website_media`, `website_menus`. An accepted application creates a `students` row and its first enrollment.

### Phase 7 – Operations
- **Transport:** `vehicles`, `vehicle_documents`, `vehicle_logs`, `drivers`, `routes` → `route_stops`, `transport_allocations` (student, stop, academic year), `trip_attendance`
- **Hostel:** `hostels` → `hostel_blocks` → `hostel_rooms` → `hostel_beds`, `hostel_allocations`, `outpasses`, `hostel_roll_calls`, `mess_menus`
- **Library:** `books` → `book_copies`, `library_members`, `library_transactions`, `book_reservations`
- **Inventory:** `stores`, `inventory_items`, `stock_movements`, `vendors`, `purchase_requests` → `purchase_orders` → `goods_receipts`, `assets`, `asset_assignments`, `asset_maintenance`
- **Front office:** `visitors`, `gate_passes`, `postal_register`, `call_logs`, `complaints`, `infirmary_visits`, `health_checkups`, `incidents`
- **Pre-primary:** `daily_reports`, `milestones`, `milestone_observations`, `daycare_enrollments`, `daycare_checkins`
- **Compliance:** `compliance_items`, `committees`, `committee_members`, `committee_meetings`, `safety_concerns`

Library fines, transport and hostel fees, and uniform sales create `fee_demands` through the charge posting API. Purchases, depreciation, and stock adjustments create journal entries through the posting service.

### Phase 8 – HR and payroll
`staff_attendance`, `attendance_devices`, `leave_policies`, `leave_balances`, `salary_components`, `salary_structures` → `salary_structure_items`, `staff_salaries`, `payroll_runs` → `payslips` → `payslip_lines`, `staff_loans`, `statutory_settings`, `tax_declarations`, `appraisal_cycles`, `appraisals`, `job_openings`, `job_applicants`.

### Phase 9 – Advanced
`saved_reports`, `report_schedules`, `partners`, `partner_commissions`, `api_clients`, `webhook_endpoints`, `webhook_deliveries`, `canteen_items`, `canteen_sales`, `donations`, `ai_requests` (audit of every AI call).
