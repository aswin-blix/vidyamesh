# 14 – Capacity and Data-Volume Model

Phase 0 deliverable 14. How much data and load to expect at each stage, and how the large tables are kept manageable.

> The figures are estimates built from stated assumptions. They are for sizing decisions, not promises. Row sizes include indexes and are rounded.

## 1. Stages

| Stage | Schools | Students | Hosting profile |
|---|---|---|---|
| Pilot | 3 | 3,000 | Lite |
| Early | 10 | 10,000 | Lite |
| Growing | 100 | 120,000 | Standard |
| Target (SPEC Section 12) | 1,000 | 1,500,000 | Scale |

Assumptions: 1,200 to 1,500 students per school on average; 35 students per section; 220 working days; 1.6 guardians per student; one staff member per 15 students.

## 2. Rows per year for the large tables

| Table | Basis | Pilot | Early | Growing | Target |
|---|---|---|---|---|---|
| `attendance_records` (daily) | students × 220 | 0.7 M | 2.2 M | 26 M | 330 M |
| `attendance_records` (period-wise, 30% of schools, 7 periods) | adds | 1 M | 3.4 M | 41 M | 510 M |
| `messages` | about 300 per student | 0.9 M | 3 M | 36 M | 450 M |
| `notifications` (in-app) | about 400 per user | 2 M | 6 M | 77 M | 960 M |
| `announcement_recipients` | 150 circulars × recipients | 0.7 M | 2.4 M | 29 M | 360 M |
| `audit_logs` | about 150 per student | 0.5 M | 1.5 M | 18 M | 225 M |
| `login_events` | about 120 per user | 0.6 M | 2 M | 23 M | 290 M |
| `fee_demands` | about 30 per student | 0.09 M | 0.3 M | 3.6 M | 45 M |
| `payment_allocations` | about 30 per student | 0.09 M | 0.3 M | 3.6 M | 45 M |
| `journal_lines` | about 100 per student | 0.3 M | 1 M | 12 M | 150 M |
| `marks` | 8 subjects × 6 assessments × 3 components | 0.4 M | 1.4 M | 17 M | 216 M |

## 3. Database size

| Stage | New data per year | After 3 years |
|---|---|---|
| Pilot | about 2 GB | 6 GB |
| Early | about 6 GB | 18 GB |
| Growing | about 70 GB | 210 GB |
| Target | about 850 GB | 1.5 TB with the archiving in Section 5 |

The Lite server's 160 GB disk is comfortable through the Early stage. The move to a managed database (document 13) comes well before disk becomes the limit.

## 4. Partitioning

These tables are partitioned by month on their date column from the first migration. Adding partitioning later to a large table is slow and risky; doing it from the start costs nothing.

| Table | Partition key | Why |
|---|---|---|
| `attendance_records` | `date` | Largest business table; queries are almost always for a month or a term |
| `messages` | `created_at` | Large; old months are archived whole |
| `notifications` | `created_at` | Large; old months are dropped |
| `announcement_recipients` | `created_at` | Large; rarely read after a term |
| `audit_logs` | `occurred_at` | Append-only; archived by month |
| `login_events` | `occurred_at` | Append-only; dropped by month |
| `journal_lines` | `entry_date` | Financial reports are by period |

Rules:
- The partition key is part of every unique index on the table (a PostgreSQL requirement), so these tables use `(id, date)` as primary key.
- A scheduled job creates the next three months' partitions in advance and alerts if it fails. A default partition catches anything unexpected so no insert can fail.
- Queries on these tables must filter by the date column; a test checks the common queries use partition pruning.
- All other tables stay unpartitioned. At the Target stage, `marks` and `fee_demands` are reviewed for partitioning by academic year.

## 5. Retention and archiving

| Data | Kept in the live database | Then |
|---|---|---|
| Students, enrollments, marks, report cards, TC register | Permanently while the school is a customer | School records are long-lived by regulation; exported at exit |
| Fees, receipts, journal | Permanently (minimum 8 financial years by default) | *(legal review of the statutory period)* |
| Attendance records | Current and previous 2 academic years | Older months moved to compressed archive storage; yearly summaries per student kept live |
| Messages | 12 months | Body removed; delivery record and cost kept in monthly summary |
| In-app notifications | 6 months | Dropped |
| Announcement recipients | 12 months | Reduced to counts per announcement |
| Audit logs | 24 months | Archived to storage and kept at least 8 years for financial actions |
| Login events | 12 months | Dropped (security logs kept 180 days at least, per CERT-In) |
| Import rows and error files | 90 days | Dropped |
| Export files, generated previews | 24 hours to 7 days | Deleted |
| OTPs, handoff tokens | Minutes | Expire in Redis |

Archiving a month means detaching its partition, exporting it as a compressed file to the tenant's storage, and dropping it. Archived data can be restored for an audit or a legal request.

Retention periods are platform defaults. A school can lengthen but not shorten the financial and academic ones.

## 6. File storage

| Item | Size | Per 1,000 students per year |
|---|---|---|
| Student and staff photos (resized) | 100 KB | 0.1 GB once |
| Student documents | 5 files × 400 KB | 2 GB once |
| Homework attachments and submissions | varies | 5–15 GB |
| Report cards (stored) | 200 KB × 3 | 0.6 GB |
| Receipts (stored) | 60 KB × 6 | 0.4 GB |
| Circular attachments, gallery | varies | 2–10 GB |
| **Typical total** | | **10–30 GB** |

At the Early stage this is 100 to 300 GB, which fits the object storage in the Lite cost estimate with a small overage. Homework and gallery uploads are the items to watch: images are resized on upload, video is accepted only as a link, and each plan has a storage limit.

## 7. Peak load

### Morning attendance
- Target stage: 1.5 M students in about 43,000 sections, most marked between 8:45 and 9:30 am.
- That is 43,000 submissions of about 35 rows in 45 minutes: 16 a second on average, about 80 a second at the peak.
- Each submission is one bulk insert in one transaction.
- At the absence cut-off, about 5% of students are absent: 75,000 alerts queued within a few minutes. The limit here is the messaging provider's rate, so alerts are spread over 10 to 15 minutes per school and sent on the `messaging` queue.

| Stage | Peak attendance submissions | Absence alerts at cut-off |
|---|---|---|
| Early | under 1 a second | about 500 |
| Growing | about 6 a second | about 6,000 |
| Target | about 80 a second | about 75,000 |

### Fee due date
- On a due date about 15% of families pay online: at Target, 225,000 payments in a day, concentrated in the evening, at a peak of about 30 a second.
- Each payment is a short transaction (lock demands, allocate, post journal, issue receipt). Row locks are per student, so payments for different students do not wait on each other. Receipt numbering locks one row per series for a few milliseconds; this is the one shared lock and is measured in the load test.

### Result day
- Parents of a whole school open the app within minutes of results being published. Published report cards are pre-generated files served by signed URL, so this is storage traffic, not database work.

### What the Lite server can carry
With 12 API workers and typical response times under 100 ms, the Lite server handles about 100 requests a second. The Early stage peak is a small fraction of that. The limits that arrive first on Lite are memory during bulk PDF work and queue time for bulk messages, both covered by the "move up" signals in document 13.

## 8. Bulk PDF throughput

| Task | Size | On Lite (2 at a time, about 1.5 s each) |
|---|---|---|
| Report cards for one class | 40 | under 1 minute |
| Report cards for one school | 1,500 | about 20 minutes |
| ID cards for one school | 1,500 | about 10 minutes |
| Month's fee receipts reprint | 500 | about 6 minutes |

Bulk jobs are scheduled per school on the queue, so two schools generating report cards on the same evening share the capacity fairly rather than one blocking the other.

## 9. Design choices that follow

1. **Full attendance rows, not exceptions only.** Storing only absentees would cut the largest table by 95%, but every report would then need to reconstruct who was enrolled on each day. With monthly partitions the full rows are affordable, and reports stay simple and correct.
2. **Summaries for dashboards.** Daily attendance counts per section and monthly collection totals per fee head are kept in small summary tables, updated when the source rows change and rebuilt nightly as a check. Dashboards read these, not the large tables.
3. **Read replica for reports** from the Standard profile, used by the `reports` queue and the report builder.
4. **Keyset pagination** on the large tables (by date and ID), not page numbers, so page 500 is as fast as page 1.
5. **No cross-tenant queries in the application.** Platform-wide statistics are computed by a nightly job into platform summary tables.
6. **Connection limits.** PostgreSQL connections are capped per process type so workers cannot starve the API.

## 10. Load tests

Before each go-live phase (PLAN exit criteria), a scripted test runs against a staging server of the same size as production, seeded to the next stage's volume:

| Scenario | Pass mark |
|---|---|
| Morning attendance at twice the expected peak | p95 under 300 ms, no errors |
| Absence alerts for all schools at one cut-off | Queue cleared within 15 minutes |
| Fee due-date evening with webhooks arriving out of order and duplicated | p95 under 500 ms, books balance, no duplicate receipts |
| 1,500 report cards while normal traffic continues | API p95 unaffected |
| Parent app cold start on a throttled 3G profile | First screen under 5 s, under 200 KB of JavaScript |

Results are recorded in `docs/runbooks/` with the date, the server size, and the data volume.
