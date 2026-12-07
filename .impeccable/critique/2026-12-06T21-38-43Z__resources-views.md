---
target: critique the design, check what are the missing
total_score: 25
max_score: 40
na_heuristics: 
p0_count: 0
p1_count: 3
target_identity: "file:C:\\Users\\charl\\university-of-antique-facility-management-system\\resources\\views"
timestamp: 2026-12-06T21-38-43Z
slug: resources-views
---
# Critique: whole UI (resources/views), 2026-12-07
Method: dual-agent. Score 25/40 (Acceptable).
H1 3 status; H2 3 real-world (jargon FM-YYYY-ID, ISO dates); H3 2 control (no draft, track leaves page); H4 2 consistency ("Four steps" vs 6/5 wizard steps, 4 date formats, BKG- vs FM- placeholder, blue Reserved chip); H5 3; H6 3 (guest wizard lacks running summary); H7 2 (no bulk/sort/export); H8 3 (portal heroes eat the fold); H9 2 (native validation bubbles only); H10 2 (no contact/hours/refund policy).
Priority issues:
- [P1] Admin dashboard has counts but no "needs action" queue (admin/dashboard.blade.php)
- [P1] Guest wizard: native one-at-a-time validation, unlabeled email_local (public/request-facility.blade.php:77-79), email gate first, no running summary/fee total
- [P1] Repair-records chart legend still shows only "Received" on fresh load (regression of earlier fix)
- [P2] Dark mode greys erase status colour in charts and chips
- [P2] Inconsistency: step counts, date formats, codes, off-palette chips
- [P2] Mobile portals: hero+tabs+filters fill first screen; ledger/repair tables clip ("REPLA")
Detector: 3 CLI findings (2 false-positive broken-image, Inter overused-font); overlay: 10.5px sidebar labels, #94a3b8 text 2.5:1 contrast on admin/college/guest, h1->h3 skip on admin dashboard, 4px top border on rounded login card.
Missing: action queue, guest contact/hours/policy, Track + Login links in guest nav, wizard draft + review screen with fee, calendar legend, empty-state CTAs, Forgot password, tab counts, sortable headers, bulk actions, export.
