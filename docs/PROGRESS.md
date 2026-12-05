# Progress

_Last updated: 04/12/2026_

## Current phase
**Phase 0 – Architecture.** All 19 documents are written. Waiting for the product owner's review and approval. No feature code has been written.

## Done
- Master specification v3 (`docs/SPEC.md`)
- Delivery plan (`docs/PLAN.md`)
- Git repository initialised; Phase 0 work is on branch `phase-0/architecture`
- **Batch 0A:** requirement analysis (01), system architecture (02), multi-tenant strategy (03), folder structure (06), authentication flows (07), hosting plan (13)
- **Batch 0B:** ERD (04), module dependencies (05), permission matrix (08), fee ledger and accounting (10), platform engines (11), capacity model (14)
- **Batch 0C:** key workflows (09), integration plan (12), compliance register (15), onboarding checklist (16), threat model (17), detailed roadmap (18), open decisions (19)

## In progress
- Nothing.

## Next
1. Product owner reviews Phase 0; the defaults in `architecture/19-open-decisions.md` Section 1 are confirmed or changed
2. Merge `phase-0/architecture` to `main` and tag `phase-0-approved`
3. Phase 1a, milestone M1: repository scaffolding, Docker, CI, first deploy

## Waiting on the product owner
- Approval of Phase 0
- To start now because of lead times: hosting account, `vidyamesh.in` DNS on Cloudflare, GitHub repository, D-U-N-S number application
- To arrange before the phases that need them: data protection lawyer (before Phase 2), chartered accountant (before Phase 4a), sample files from schools, a native Tamil reviewer
- Deferred (not blocking): accounting basis, messaging provider, pricing and plan limits

## Known gaps
- No application code exists yet (by design).
- Mermaid diagrams have not been rendered and checked visually.
- The compliance register is an engineering checklist written from general knowledge; every row is marked "To verify" and needs a lawyer or accountant.
- The posting rules and chart of accounts have not been reviewed by an accountant.
- Hosting prices, capacity figures, onboarding lead times, and phase sizes are estimates. Phase sizes will be recalibrated after Phase 1a.
