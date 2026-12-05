# 04 – Entity Relationship Design

Phase 0 deliverable 4. Tables and relationships, grouped by module. **Detailed** (with key columns) for Phases 1a to 3a; **outline** (tables and relationships only) for later phases, which get their column-level design at the start of their own phase.

## 1. Conventions

Every table has these unless stated otherwise, so they are not repeated below:

| Column | Notes |
|---|---|
| `id` | `BIGINT` identity primary key, internal only |
| `ulid` | Public ID used in URLs and the API (on tables that are exposed) |
| `organization_id`, `school_id` | Per the tenancy kind (see below) |
| `created_at`, `updated_at` | UTC |
| `created_by`, `updated_by` | User IDs, on business tables |
| `deleted_at` | Soft delete, on master data only |

**Tenancy kind** is shown after each table name:

| Mark | Meaning | Row-level security |
|---|---|---|
| **P** | Platform, no tenant | None |
| **G** | Global identity | Special policy (document 03, 5.4) |
| **O** | Organization-scoped | Organization policy |
| **S** | School-scoped | School policy |
| **E** | Legal-entity-scoped: `organization_id`, `legal_entity_id`, and an optional `school_id` used as the cost centre | Organization policy; in school scope, rows are limited to that school or to rows with no school |

Other rules:
- Money is `NUMERIC(14,2)`. Dates that are calendar days are `DATE`.
- Status columns are backed by PHP Enums and a database `CHECK`.
- `jsonb` is used for settings, snapshots, and custom field values, never for data that is filtered or summed in reports (custom fields get a GIN index).
- **(part.)** marks a table partitioned by month (document 14).
- **(imm.)** marks a table whose rows cannot be updated or deleted by the application role.
- "morph" means a `*_type` and `*_id` pair pointing to one of several tables.

---

## 2. Platform and tenancy (Phase 1a, 1b)

```mermaid
erDiagram
    organizations ||--o{ schools : has
    organizations ||--o{ legal_entities : has
    organizations ||--o{ subscriptions : has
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
    credit_wallets ||--o{ credit_transactions : records
    schools ||--o{ implementation_items : tracks
    legal_entities ||--o{ bank_accounts : holds
```

| Table | Kind | Key columns |
|---|---|---|
| `organizations` | O | name, slug, status (pending, active, grace, suspended, leaving, deleted), type (trust, society, company, individual), state_id, billing_name, billing_gstin, billing_address, approved_at, approved_by |
| `schools` | S | name, name_local, slug, institution_type, board_id, medium, affiliation_no, udise_code, state_id, district_id, address, pin_code, phone, email, timezone, status, branding (jsonb: logo, accent, letterhead, signature, stamp file IDs), go_live_on |
| `domains` | P | host (unique), organization_id, school_id (null for an organization host), kind (subdomain, custom), is_primary, verified_at, verification_token |
| `access_scopes` | P | level (platform, organization, school), organization_id, school_id; unique per target |
| `legal_entities` | O | name, kind (trust, society, company, other), pan (encrypted), tan, gstin, registration_no, address, accounting_basis (null until chosen: accrual, cash), books_start_on |
| `bank_accounts` | O | legal_entity_id, bank_name, branch, account_no (encrypted), account_no_last4, ifsc, account_type, ledger_account_id, is_active |
| `plans` | P | name, code, billing_unit (per_student_year, flat), price, is_sample, is_active |
| `features` | P | key, name, module, kind (flag, limit) |
| `plan_features` | P | plan_id, feature_id, enabled, limit_value |
| `subscriptions` | O | plan_id, status (trial, active, grace, expired, cancelled), starts_on, ends_on, trial_ends_on, student_limit, school_limit, storage_limit_gb |
| `school_feature_overrides` | S | feature_id, enabled, limit_value, reason |
| `saas_invoices` | O | invoice_no, fiscal_year, issued_on, due_on, taxable_amount, gst_amount, total, tds_deducted, status, irn, file_id |
| `saas_payments` | O | saas_invoice_id, amount, tds_amount, mode, reference, paid_on |
| `credit_wallets` | O | school_id (null for an organization-wide wallet), channel (sms, whatsapp, voice), balance |
| `credit_transactions` | O (imm.) | credit_wallet_id, kind (topup, usage, refund, adjustment), units, amount, message_batch_id, balance_after |
| `implementation_items` | S | key (data_imported, dlt_registered, whatsapp_templates, gateway_kyc, staff_trained…), status, owner_user_id, due_on, done_on, notes |
| `impersonations` | P (imm.) | impersonator_id, user_id, school_id, reason, started_at, expires_at, ended_at, ip |
| `boards`, `states`, `districts`, `languages`, `document_types` | P | Master lists |
| `settings` | S | group, key, value (jsonb); unique per school |

---

## 3. Identity and access (Phase 1a)

```mermaid
erDiagram
    users ||--o{ memberships : holds
    memberships }o--|| access_scopes : at
    users ||--o{ model_has_roles : assigned
    roles ||--o{ model_has_roles : given_as
    roles }o--o| access_scopes : belongs_to
    roles ||--o{ role_has_permissions : grants
    permissions ||--o{ role_has_permissions : in
    users ||--o{ user_devices : uses
    users ||--o{ personal_access_tokens : owns
    users ||--o{ login_events : makes
    users ||--o{ invitations : receives
```

| Table | Kind | Key columns |
|---|---|---|
| `users` | G | name, mobile (unique, nullable), email (unique, nullable), password (nullable for OTP-only users), mobile_verified_at, email_verified_at, two_factor_secret (encrypted), two_factor_recovery_codes (encrypted), two_factor_confirmed_at, locale, status (active, locked, disabled), last_login_at, reverify_required |
| `memberships` | O | user_id, school_id (null for organization-level), access_scope_id, member_type (staff, guardian, student, organization, platform), member_id (the staff, guardian, or student row), status (invited, active, suspended, ended), last_used_at; unique (user, scope, member_type, member_id) |
| `roles` | P/S | access_scope_id (null for a template), level (platform, organization, school), name, template_key, is_system, description |
| `permissions` | P | name (`module.resource.action`), module, is_sensitive |
| `role_has_permissions` | P | role_id, permission_id |
| `model_has_roles` | O | role_id, model_type, model_id (user), access_scope_id |
| `user_devices` | G | user_id, name, platform (web, android, ios), push_token, app_version, last_seen_at, last_ip |
| `personal_access_tokens` | G | Sanctum table, plus user_device_id, expires_at |
| `login_events` | G (part., imm.) | user_id, school_id, event (login, failed, otp_requested, logout, switch, 2fa_changed, password_changed, reverify), ip, user_agent, occurred_at |
| `invitations` | S | user_id, membership_id, token_hash, expires_at, accepted_at |

OTPs, handoff tokens, pending 2FA logins, and lockout counters live in Redis with an expiry, not in the database.

---

## 4. Platform engines (Phase 1b)

```mermaid
erDiagram
    approval_workflows ||--o{ approval_steps : has
    approval_workflows ||--o{ approval_requests : governs
    approval_requests ||--o{ approval_actions : receives
    custom_field_definitions }o--|| schools : defined_by
    document_templates ||--o{ generated_documents : produces
    generated_documents }o--|| files : stored_as
    message_templates ||--o{ messages : used_by
    message_batches ||--o{ messages : groups
    import_batches ||--o{ import_rows : contains
    service_request_types ||--o{ service_requests : typed
    number_sequences }o--|| schools : for
```

| Table | Kind | Key columns |
|---|---|---|
| `audit_logs` | S (part., imm.) | user_id, impersonator_id, event, subject morph, old_values, new_values (jsonb; sensitive fields masked), reason, ip, request_id, occurred_at |
| `files` | S | disk, path, original_name, mime, size_bytes, checksum, category, owner morph, visibility (private), scan_status (pending, clean, infected), uploaded_by |
| `number_sequences` | S | key (admission_no, receipt, tc, voucher, employee_code…), legal_entity_id, period_key (fiscal or academic year, or empty), prefix, suffix, padding, next_value, reset_rule; unique (school, key, entity, period). Rows are locked `FOR UPDATE` when a number is taken. |
| `approval_workflows` | S | key (refund, concession, receipt_cancel, attendance_edit…), name, is_active, conditions (jsonb: amount thresholds) |
| `approval_steps` | S | approval_workflow_id, step_no, approver_role_id or approver_user_id, min_amount, escalate_after_hours, escalate_to_role_id |
| `approval_requests` | S | approval_workflow_id, subject morph, action_key, payload (jsonb snapshot of what will happen), amount, status (pending, approved, rejected, cancelled, expired), current_step, requested_by, requested_at, decided_at |
| `approval_actions` | S (imm.) | approval_request_id, step_no, actor_id, decision (approved, rejected, delegated), comment, acted_at |
| `custom_field_definitions` | S | entity (student, staff, guardian, enquiry, application), key, label, label_local, type (text, number, date, choice, multi_choice, file), options, is_required, show_in_list, is_sensitive, sort_order |
| `document_templates` | S | key (receipt, tc, id_card, bonafide, report_card…), name, language, html, css, paper (size, orientation, margins), version, is_active, is_system_default |
| `generated_documents` | S | document_template_id, template_version, subject morph, document_no, verification_code (unique), file_id (null if rendered on demand), data_snapshot (jsonb), status (issued, cancelled), cancel_reason, issued_by, issued_at |
| `message_templates` | S | key, channel, language, subject, body, variables, dlt_template_id, whatsapp_template_name, provider_status (draft, submitted, approved, rejected), category (transactional, service, promotional) |
| `message_batches` | S | purpose, channel_order, audience (jsonb), total, sent, failed, cost, status, requested_by |
| `messages` | S (part.) | message_batch_id, message_template_id, recipient morph (guardian, staff, user), student_id, channel, to_address, language, body_rendered, status (queued, sent, delivered, failed, read), provider, provider_message_id, error_code, units, cost, fallback_of_id, sent_at, delivered_at |
| `notifications` | S (part.) | user_id, type, title, body, data (jsonb), read_at — the in-app inbox |
| `notification_preferences` | O | guardian_id or user_id, category, channel, enabled, quiet_from, quiet_to |
| `import_batches` | S | importer_key, file_id, mode (dry_run, live), status, total_rows, ok_rows, error_rows, error_file_id, started_by, rolled_back_at |
| `import_rows` | S | import_batch_id, row_no, data (jsonb), errors (jsonb), created morph (the record it produced, for rollback) |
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
    sections ||--o{ section_subject_teachers : taught_by
    academic_years ||--o{ batches : has
    batches ||--o{ batch_students : contains
    schools ||--o{ calendar_days : marks
```

| Table | Kind | Key columns |
|---|---|---|
| `academic_years` | S | name (2027-28), starts_on, ends_on, status (planned, active, closed), is_current |
| `terms` | S | academic_year_id, name, starts_on, ends_on, sort_order |
| `school_classes` | S | name, code, stage (pre_primary, primary, middle, secondary, senior_secondary), numeric_level, sort_order, next_class_id (for promotion) |
| `streams` | S | name (Science, Commerce, Humanities), code |
| `shifts` | S | name, starts_at, ends_at, attendance_cutoff_at |
| `sections` | S | academic_year_id, school_class_id, stream_id, name, shift_id, medium, capacity, room_id, class_teacher_staff_id; unique (year, class, stream, name) |
| `houses` | S | name, colour |
| `rooms` | S | name, kind (classroom, lab, hall), capacity |
| `subjects` | S | name, name_local, code, board_code, kind (scholastic, co_scholastic, language, activity) |
| `class_subjects` | S | academic_year_id, school_class_id, stream_id, subject_id, is_elective, elective_group, periods_per_week, sort_order |
| `section_subject_teachers` | S | section_id, subject_id, staff_id, batch_id (for elective groups) |
| `batches` | S | academic_year_id, name, kind (language, elective, club, remedial, foundation), subject_id, staff_id |
| `batch_students` | S | batch_id, student_enrollment_id |
| `calendar_days` | S | academic_year_id, date, kind (holiday, working_override, event, sudden_closure), title, applies_to (jsonb: classes or all) |

Sections belong to one academic year. A new year gets new section rows (copied by the rollover wizard), so last year's class teacher and strength are never overwritten.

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
    students ||--o{ guardian_student : linked
    guardians ||--o{ guardian_student : linked
    guardians }o--o| users : logs_in_as
    students }o--o| users : logs_in_as
    students ||--o| student_medical : has
    students ||--o{ student_documents : has
    students ||--o{ student_status_changes : history
    students ||--o{ pickup_persons : may_be_collected_by
    students ||--o{ tc_register : issued
```

| Table | Kind | Key columns |
|---|---|---|
| `families` | O | name, primary_guardian_id — groups siblings, including across campuses |
| `students` | S | family_id, user_id, admission_no (unique per school), admission_date, admitted_class_id, full_name, name_local, first_name, last_name (both optional), date_of_birth, gender, blood_group, category, religion, community, mother_tongue, nationality, aadhaar_last4, aadhaar_enc, aadhaar_bidx, apaar_id, pen, state_student_id (EMIS or equivalent), is_rte, cwsn_type, is_minority, is_bpl, is_single_girl_child, photo_file_id, address (jsonb), previous_school (jsonb), status (active, withdrawn, struck_off, transferred, alumni), custom_fields (jsonb) |
| `student_enrollments` | S | student_id, academic_year_id, school_class_id, section_id, stream_id, roll_no, house_id, status (enrolled, promoted, detained, withdrawn, transferred_out), joined_on, left_on, promoted_to_enrollment_id; unique (student, academic year) |
| `enrollment_subjects` | S | student_enrollment_id, subject_id, batch_id |
| `enrollment_events` | S (imm.) | student_enrollment_id, kind (section_change, roll_change, house_change, stream_change), from_value, to_value, effective_on, reason |
| `student_status_changes` | S (imm.) | student_id, from_status, to_status, effective_on, reason, approval_request_id |
| `guardians` | O | user_id, family_id, full_name, name_local, mobile, alt_mobile, email, occupation, annual_income_band, education, language, address (jsonb), pan (encrypted), custom_fields |
| `guardian_student` | O | guardian_id, student_id, school_id, relation (father, mother, guardian, other), is_primary_contact, is_fee_payer, lives_with, can_pickup, custody_restricted, restriction_note, portal_access, link_status (active, suspended) |
| `pickup_persons` | S | student_id, name, relation, mobile, photo_file_id, valid_until |
| `student_medical` | S | student_id, allergies, conditions, medications, doctor, emergency_contact, vaccinations (all encrypted) |
| `student_documents` | S | student_id, document_type_id, file_id, number, verified_at, verified_by |
| `tc_register` | S | student_id, generated_document_id, tc_no, issued_on, last_class_id, last_attended_on, reason, conduct, status (issued, cancelled) |
| `record_corrections` | S | subject morph, field, old_value, new_value, evidence_file_id, approval_request_id, applied_at |

A student has one row per school for their whole time there, and one enrollment row per academic year. Class, section, and roll number are read from the enrollment, never from the student row.

---

## 7. Staff (Phase 2; leave in 3a)

| Table | Kind | Key columns |
|---|---|---|
| `staff` | S | user_id, employee_code (unique per school), full_name, name_local, gender, date_of_birth, mobile, email, staff_type (teaching, non_teaching), classification (PRT, TGT, PGT, other), department_id, designation_id, reports_to_staff_id, joined_on, confirmed_on, relieved_on, status, photo_file_id, pan, aadhaar, bank details (encrypted), address, police_verified_on, custom_fields |
| `departments`, `designations` | S | name, sort_order |
| `staff_qualifications` | S | staff_id, kind (degree, teaching_eligibility, training), title, institution, year, file_id |
| `staff_documents` | S | staff_id, document_type_id, file_id, expires_on |
| `leave_types` | S | name, code, is_paid, yearly_quota (basic in 3a; policy rules in Phase 8) |
| `staff_leave_requests` | S | staff_id, leave_type_id, from_date, to_date, half_day, reason, status, approval_request_id |

There is one staff table for teaching and non-teaching staff. A teacher who is also a parent has one `users` row with two memberships.

---

## 8. Fees (Phase 4a)

```mermaid
erDiagram
    fee_heads }o--|| legal_entities : collected_for
    fee_heads }o--|| bank_accounts : settles_to
    fee_structures ||--o{ fee_structure_items : contains
    fee_heads ||--o{ fee_structure_items : priced_in
    student_enrollments ||--o{ student_fee_plans : assigned
    fee_structures ||--o{ student_fee_plans : used_by
    students ||--o{ fee_demands : owes
    fee_heads ||--o{ fee_demands : for
    fee_demands ||--o{ demand_adjustments : reduced_by
    students ||--o{ student_concessions : granted
    payments ||--o{ payment_allocations : split_into
    fee_demands ||--o{ payment_allocations : settled_by
    payments ||--o{ receipts : issues
    payments ||--o| cheques : by
    payments ||--o| gateway_orders : through
    gateway_accounts ||--o{ gateway_orders : uses
    gateway_settlements ||--o{ gateway_settlement_items : lists
    payments ||--o{ refunds : refunded_by
    cashier_sessions ||--o{ payments : collects
    students ||--o{ student_advance_entries : holds
```

| Table | Kind | Key columns |
|---|---|---|
| `fee_heads` | S | name, name_local, code, kind (recurring, one_time, deposit, fine, charge), legal_entity_id, bank_account_id, income_account_id, gst_rate, is_optional, is_refundable_deposit, allocation_priority, is_pro_rated, is_active |
| `fee_structures` | S | academic_year_id, name, applies_to (jsonb: classes, streams, mediums, student category, new or continuing), is_active |
| `fee_structure_items` | S | fee_structure_id, fee_head_id, installment_label, period_start, period_end, due_on, amount |
| `student_fee_plans` | S | student_enrollment_id, fee_structure_id, starts_on (for pro-rata), optional_heads (jsonb), locked_at |
| `fee_demands` | S | student_id, student_enrollment_id, academic_year_id, fee_head_id, legal_entity_id, label, period_start, period_end, accrual_on, due_on, amount, adjusted_amount, paid_amount, source (structure, charge, late_fee, arrear, opening), source morph, status (open, part_paid, paid, waived, cancelled), journal_entry_id |
| `demand_adjustments` | S (imm.) | fee_demand_id, kind (concession, waiver, write_off, reversal), amount, student_concession_id, reason, approval_request_id, journal_entry_id |
| `concession_types` | S | name, kind (sibling, staff_ward, merit, rte, need, other), default_mode (percent, fixed), default_value, needs_approval_above |
| `student_concessions` | S | student_id, academic_year_id, concession_type_id, fee_head_id (null = all eligible heads), mode, value, valid_from, valid_to, approval_request_id, status |
| `late_fee_rules` | S | academic_year_id, applies_to (jsonb), mode (flat, per_day, slab), amount, slabs (jsonb), grace_days, cap_amount, fee_head_id (the fine head) |
| `payments` | S | payer_guardian_id, family_id, legal_entity_id, amount, mode (cash, upi_qr, cheque, dd, neft, pos, online, challan, advance), reference_no, instrument (jsonb), status (pending, success, failed, bounced, cancelled), received_on, collected_by, cashier_session_id, idempotency_key (unique per school), remarks, journal_entry_id |
| `payment_allocations` | S (imm.) | payment_id, fee_demand_id, student_id, amount |
| `receipts` | S (imm. except status) | payment_id, student_id, legal_entity_id, fiscal_year_id, series_key, receipt_no (unique per school, entity, series, fiscal year), amount, issued_at, issued_by, snapshot (jsonb: everything printed), verification_code, status (issued, cancelled), cancel_reason, cancelled_by, cancelled_at, approval_request_id |
| `student_advance_entries` | S (imm.) | student_id, legal_entity_id, kind (credit, debit), amount, payment_id, fee_demand_id, balance_after |
| `refunds` | S | student_id, payment_id, legal_entity_id, amount, kind (fee, deposit, advance, excess), mode, reference_no, reason, status (requested, approved, paid, rejected), approval_request_id, paid_on, journal_entry_id |
| `cheques` | S | payment_id, cheque_no, bank_name, cheque_date, deposit_on, deposited_bank_account_id, status (received, deposited, cleared, bounced, returned), bounce_reason, bounce_charge_demand_id |
| `cashier_sessions` | S | cashier_user_id, legal_entity_id, opened_at, closed_at, opening_cash, expected_cash, counted_cash, variance, denominations (jsonb), deposit_slip_file_id, status, closed_by |
| `gateway_accounts` | S | legal_entity_id, provider, mode (own_merchant, route), credentials (encrypted), webhook_secret (encrypted), fee_bearer (jsonb per mode), is_active |
| `gateway_orders` | S | gateway_account_id, payment_id, provider_order_id, provider_payment_id, amount, convenience_fee, status, payload, expires_at |
| `gateway_events` | S (imm.) | provider, event_id (unique), event_type, payload, signature_ok, processed_at, result |
| `gateway_settlements` | S | gateway_account_id, provider_settlement_id, settled_on, gross, fees, tax, net, utr, journal_entry_id, status (pending, matched, mismatch) |
| `gateway_settlement_items` | S | gateway_settlement_id, gateway_order_id, amount, fee, tax |
| `payment_links` | S | token_hash, student_id, demand_ids (jsonb), amount, expires_at, used_at |
| `fee_reminder_rules` | S | offset_days (before or after due), channel_order, message_template_id, is_active |

`fee_demands.adjusted_amount` and `paid_amount` are kept in step with their child rows inside the same database transaction, and a nightly check recomputes them from `demand_adjustments` and `payment_allocations`. This is the one deliberate cached total in the fee tables; it makes outstanding and defaulter lists fast.

---

## 9. Accounting (journal in Phase 4a; the rest in 4b)

```mermaid
erDiagram
    legal_entities ||--o{ fiscal_years : keeps
    fiscal_years ||--o{ fiscal_periods : divided_into
    legal_entities ||--o{ accounts : chart
    accounts ||--o{ accounts : parent_of
    legal_entities ||--o{ cost_centres : has
    legal_entities ||--o{ account_mappings : maps
    journal_entries ||--|{ journal_lines : has
    accounts ||--o{ journal_lines : posted_to
    cost_centres ||--o{ journal_lines : tagged
    journal_entries ||--o| journal_entries : reverses
    vouchers ||--|| journal_entries : posts
    bank_accounts ||--o{ bank_statement_lines : statement
    bank_statement_lines ||--o{ reconciliation_matches : matched
    journal_lines ||--o{ reconciliation_matches : matched
```

| Table | Kind | Key columns |
|---|---|---|
| `fiscal_years` | E | name (2027-28), starts_on, ends_on, status (open, closing, closed) |
| `fiscal_periods` | E | fiscal_year_id, month, starts_on, ends_on, status (open, locked) |
| `accounts` | E | code, name, kind (asset, liability, fund, income, expense), parent_id, is_group, system_key (cash, fees_receivable, advance_from_students, gateway_clearing, cheques_in_hand, caution_deposits…), bank_account_id, is_active |
| `cost_centres` | E | school_id, name, code |
| `account_mappings` | E | system_key, account_id — which account each posting rule uses |
| `journal_entries` | E (imm.) | fiscal_year_id, fiscal_period_id, entry_no, entry_date, voucher_type (receipt, payment, journal, contra, system), event_key (fee.demand_raised, fee.payment_received…), source morph, narration, reverses_entry_id, posted_by, posted_at; unique (entity, source, event_key) so one event can never post twice |
| `journal_lines` | E (part. by entry_date, imm.) | journal_entry_id, account_id, cost_centre_id, entry_date, debit, credit, party morph (student, staff, vendor), fee_head_id, narration |
| `vouchers` | E | *(4b)* voucher_no, type, date, amount, payee, narration, attachments, approval_request_id, status, journal_entry_id |
| `bank_statement_lines` | E | *(4b)* bank_account_id, txn_date, description, reference, debit, credit, balance, import_batch_id |
| `reconciliation_matches` | E | *(4b)* bank_statement_line_id, journal_line_id, matched_by, matched_at |
| `budgets` | E | *(4b)* fiscal_year_id, account_id, cost_centre_id, amount |

Database rules on the journal:
- `CHECK` on each line: debit ≥ 0, credit ≥ 0, and exactly one of them is non-zero.
- A deferred constraint trigger checks, at commit, that the debits of an entry equal its credits.
- The application role has no `UPDATE` or `DELETE` on `journal_entries` and `journal_lines`.
- A trigger refuses an insert dated in a locked fiscal period.

Balances are always computed from `journal_lines`. A summary table of monthly balances per account may be added in 4b for report speed; it is rebuilt from the lines and never edited by hand.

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
