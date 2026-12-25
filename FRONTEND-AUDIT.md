# COMPREHENSIVE FRONTEND AUDIT — SENA Learning

**Audit Date:** 2026-12-25  
**Target Application:** SENA Learning (`/Applications/MAMP/htdocs/sena_learning`)  
**Audit Scope:** Full-repository static analysis (all PHP routes, partials, CSS stylesheets, TypeScript/JavaScript modules) + live runtime inspection in Headless Google Chrome (`159.0.8154.113`) across 14 viewports, 5 emulation modes, and publicly accessible routes  
**Audit Mode:** Strictly read-only (zero modifications to application source code or production data)

---

## 1. Executive Summary

SENA Learning is a server-rendered PHP/MySQL learning management system with a locally compiled Tailwind CSS + TypeScript frontend. Recent feature iterations (the 15-template Homepage Builder, redesigned Sign-In page, Help Center CMS, and self-hosted `Anuphan` variable font + vendor scripts) show clear craftsmanship and zero runtime JavaScript console errors or PHP syntax errors on the tested public flows.

However, the application is **NOT ready for a major production release without immediate P0/P1 remediation**. The audit uncovered **3 Critical (P0)**, **12 High (P1)**, **12 Medium (P2)**, and **5 Low (P3)** findings across security, accessibility, responsiveness, functional reliability, performance, and design system architecture:

- **Critical Security & Data Integrity Blockers (P0):** `install.php` is publicly accessible with no authentication, lockout, or CSRF check (exposing `DB_NAME` and executing `sql/schema.sql` on POST); `admin/lessons.php` omits CSRF protection on **8 of 9** state-mutating/destructive POST actions (as do learner POST forms in `start.php`, `lesson.php`, `result.php`); `lesson.php` echoes raw unsanitized HTML (`embed`/`html`) and unvalidated `link` URLs (`javascript:` XSS risk) while omitting `noreferrer` on pages whose URLs carry secret attempt tokens.
- **Severe Responsive & Zoom Regression (P1):** On the published homepage (`index.php`), widths between **701px and ~960px** — including **iPad Portrait (`768×1024`)**, **Landscape mobile (`844×390`)**, and **Desktop at 200% browser zoom (`1440×900` → `720px` CSS width)** — suffer catastrophic header collapse where the brand name is clipped (`SENA Learnin`) and all 4 Thai nav links split vertically letter-by-letter.
- **Systemic Accessibility & Contrast Failures (P1):** A global `!important` rule (`assets/css/app.css:6006-6016`) forces nearly invisible `rgba(15,118,110,0.20)` borders (1.33:1 light / 1.18:1 dark) onto every input across the app, wiping out focus and validation error borders; `.skip-link:focus` strips outlines (`outline: 0`); drag-and-drop in `admin/lessons.php` and canvas editing in `admin/certificate_settings.php` have zero keyboard or touch support; and multiple public/admin UI controls fail WCAG 2.2 AA contrast (`#159750` navbar CTA = 3.77:1, placeholders = 2.54:1).
- **Functional & Performance Risks (P1):** `result.php` displays `100%` when no post-test has been taken; `certificate_renderer.php` has a strict-types `TypeError` risk and renders today's date for `{{date}}`; `lesson.php` video sync lacks timeouts and offline retry; a single unoptimized **1.37 MB** course cover pushes Slow 3G LCP to **3,272 ms**; and every Help article eagerly downloads **563 KB** of PDF libraries (`951 KB` total transfer) alongside a **193.4 KB** `app.css` containing ~30% dead/legacy CSS.
- **Visual & Design System Fragmentation (P2):** Ten distinct token/color/radius systems coexist across the application, causing jarring transitions when users move from `index.php` → `help.php` (legacy navy-to-lime header) or `auth/login.php` → `auth/register.php` (completely different auth design era).

**Evaluated-Scope Quality Score:** **56.5 / 100** *(provisional — reflects 100% static source coverage and live Chromium runtime verification of public/unauthenticated routes; authenticated learner and admin runtime screens were not visually executed due to lack of test credentials — see Sections 7, 8, and 24).*

---

## 2. Project Overview

### Technology Stack & Architecture
- **Backend / Rendering:** Server-rendered PHP (`8.5.9` local CLI; `declare(strict_types=1)`) with MySQL via PDO (`config/database.php`).
- **Styling:** Two locally compiled Tailwind CSS v3.4.19 bundles (`assets/css/site-utilities.css` 30.9 KB; `assets/css/homepage-utilities.css` 518 B) + 9 custom stylesheets led by `assets/css/app.css` (198.1 KB / 8,970 lines), `assets/css/homepage.css` (35.7 KB), `assets/css/help-center.css` (28.7 KB), `assets/css/homepage-builder.css` (18.5 KB), `assets/css/admin-workspace.css` (16.2 KB), `assets/css/help-center-admin.css` (10.2 KB), `assets/css/course-form.css` (7.3 KB), `assets/css/sign-in.css` (6.3 KB), and `assets/css/type.css` (1.5 KB).
- **Client-Side Scripting:** TypeScript 5.9.3 (`strict: true`, `module: none`, ES2020) compiling 6 modules in `assets/ts/*.ts` → `assets/js/*.js`, plus 1 untyped standalone file (`assets/js/quiz-form.js`) and large inline `<script>` blocks inside PHP templates (`lesson.php`, `admin/certificate_settings.php`, `admin/lessons.php`, `admin/index.php`, `admin/questions.php`, `includes/layout.php`, `auth/login.php`, `auth/register.php`).
- **Fonts & Vendor Libraries:** Self-hosted `Anuphan` variable WOFF2 subsets (`100–700`, Thai/Latin/Vietnamese/Latin-Ext); external Google Fonts (`Noto Sans Thai` on `layout.php`/`register.php`/`homepage_view.php`, plus 5 Thai display fonts on certificate pages); self-hosted vendor scripts (`assets/vendor/html2canvas-1.4.1.min.js` 199 KB, `jspdf-2.5.1.umd.min.js` 364 KB, `qrcode-1.0.0.min.js` 20 KB).
- **Target Audience & Objectives (Documented in `CONTEXT.md` & `README.md`):** District-level public and student learning portal for สกร.ระดับอำเภอเสนา (SENA Learning). Supports SDL School 13-digit citizen-ID / G-code student auth, public email/Google/LINE accounts, optional no-login public courses/shared quizzes, sequential video-gated curriculum, server-side quiz scoring, and `1024×724` printable/PNG/PDF certificates.
- **Documented Constraints (`CONTEXT.md`, `SKILL.md`, `AGENTS.md`, `CERTIFICATE_GUIDE.md`):** Local MAMP hosting; live local database must be preserved; certificate preview/output/PNG/PDF must share the `1024×724` renderer; tracked videos unlock only on ended events; certificates available only on `status = 'passed'`.
- **Assumptions Separated from Requirements:** Dark mode (`prefers-color-scheme: dark`) is not documented as a requirement (therefore not penalized in scoring). Public SEO discoverability is evaluated only on intentionally public pages (`index.php`, `help.php`), excluding private learner attempts and admin routes.

### Application Inventory Summary
- **Public & Learner Routes (16):** `index.php`, `start.php`, `lesson.php`, `quiz.php`, `result.php`, `certificate.php`, `certificate_view.php`, `shared_quiz.php`, `help.php`, `help_asset.php`, `install.php`, `auth/login.php`, `auth/register.php`, `auth/profile.php`, `auth/do_login.php` / `skr_login.php` / `google_*` / `line_*` / `logout.php`.
- **Admin Routes (15):** `admin/index.php`, `admin/homepage.php`, `admin/homepage_preview.php`, `admin/course_form.php`, `admin/tambon_courses.php`, `admin/lessons.php`, `admin/questions.php`, `admin/question_template.php`, `admin/attempts.php`, `admin/attempt_review.php`, `admin/users.php`, `admin/certificate_settings.php`, `admin/help_center.php`, `admin/login.php`, `admin/logout.php`.
- **API Endpoints (2):** `api/student_courses.php`, `api/overview.php`.
- **Modals / Overlays / Interactive Widgets:** Native `<dialog>` modals (`#help-learning-tour`, `[data-certificate-dialog]`, `#course-share-dialog`), `<aside role="dialog">` drawers (`admin/lessons.php`, `admin/questions.php`), `<details>` popovers (`#admin-shell-account`, `[data-homepage-account]`, `[data-hc-popover]`, FAQ accordions, delete confirmations), custom locked HTML5/YouTube video player (`lesson.php`), drag-and-drop editors (`admin/lessons.php`, `admin/homepage.php`, `admin/certificate_settings.php`), `contenteditable` rich-text CMS (`admin/help_center.php`).
- **External Integrations:** Google Fonts (`fonts.googleapis.com`, `fonts.gstatic.com`), YouTube IFrame API (`youtube.com/iframe_api`), Google Drive/Docs preview iframes, Google/LINE OAuth, SDL School server-to-server student auth API.

---

## 3. Audit Scope

Included in this audit:
1. **Runtime Inspection (Live Local Server + Headless Chrome CDP):** Rendered layout, computed styles, viewport matrix (10 standard + 4 intermediate/landscape viewports), special media/network/zoom modes, network waterfall, Web Vitals (FCP, LCP, CLS, TTFB), console/exception monitoring, WCAG 2.2 AA DOM & contrast checks, real `Tab`/`Escape` keyboard traversal, interactive widget verification, and HTTP response/security header checks.
2. **Full Static Frontend & Boundary Audit:** All 33+ PHP route/partial files, all 13 CSS files, all 6 TypeScript sources + 7 compiled/standalone JS files, build configs (`package.json`, `tsconfig.json`, `tailwind.*.cjs`), and `php -l` / `tsc --noEmit` verification.
3. **Visual Design Director Review:** Direct visual inspection of captured desktop, tablet, mobile, landscape, zoomed, modal, and error-state PNG screenshots.

Excluded / Deferred (see Section 24 for full limitations):
- Live visual screenshots of authenticated learner and admin routes (no test credentials provided; access controls not bypassed).
- Real Firefox, Safari/WebKit, and physical iOS/Android hardware testing.
- Real-user field telemetry (CrUX) and Lighthouse CLI scoring (Lighthouse binary not installed locally).

---

## 4. Testing Environment

- **OS & Hardware:** macOS (Apple Silicon arm64)
- **Local Runtime:** PHP `8.5.9` built-in server (`http://127.0.0.1:8018`) connected to local MAMP MySQL (`127.0.0.1:8889`, database `sena_learning` with 6 courses [3 published, 1 with uploaded cover], 8 lessons, 29 questions, 12 quiz sets, 35 attempts, 6 homepage revisions, seeded Help Center). Temporary PHP server stopped immediately after capture.
- **Browser Engine:** Google Chrome `159.0.8154.113` (`--headless=new`) driven via Chrome DevTools Protocol (CDP) using Node.js `v26.8.1` native `WebSocket` and `fetch`.
- **Static Quality Tools Run:** `php -l` across all project PHP files (**0 syntax errors**), `npx tsc --noEmit` (**0 TypeScript errors**), custom Python/Node static CSS/DOM/contrast analyzers.
- **Saved Audit Artifacts:**
  - `frontend-audit/reports/runtime-audit.json` (514 KB full telemetry)
  - `frontend-audit/reports/runtime-summary.txt` (77 KB readable summary)
  - `frontend-audit/reports/static-asset-metrics.json` (CSS/JS byte, line, `!important`, and token metrics)
  - `frontend-audit/screenshots/` (35 PNG viewport & full-page captures)

---

## 5. Tested Pages and Routes

### A. Live Runtime-Inspected Routes (Headless Chrome 159)
| Route | States Tested | HTTP Status | Console / JS Errors | Failed Asset Requests |
|---|---|---|---|---|
| `/index.php` | Default published dashboard (`template: dashboard`), 14 viewports, 5 special modes, auto-tour modal | `200` | `0` | `0` |
| `/index.php?q=zzzznotfound` | Empty search/filter state | `200` | `0` | `0` |
| `/auth/login.php` | General (email/username + Google OAuth) tab, desktop/375/320, password toggle | `200` | `0` | `0` |
| `/auth/login.php?tab=student` | Student 13-digit ID / G-code tab, desktop/375, sanitizer test | `200` | `0` | `0` |
| `/auth/register.php` | Registration form, desktop/375/320, password strength edge cases | `200` | `0` | `0` |
| `/help.php` | Overview, FAQ expand/collapse all, desktop/768/375/320 | `200` | `0` | `0` |
| `/help.php?article=student-sign-in` | Article reader (desktop/375) + `&print=1` print route | `200` | `0` | `0` |
| `/help.php?article=nonexistent-audit-slug` | Help Center 404 recovery page | `404` | `1` *(expected 404 doc log)* | `0` subresources |
| `/certificate_view.php?code=INVALID-AUDIT-CODE` | Invalid certificate 404 state (desktop/375) | `404` | `1` *(expected 404 doc log)* | `0` subresources |
| `/shared_quiz.php?share=INVALID-AUDIT-TOKEN` | Invalid shared quiz 404 state | `404` | `1` *(expected 404 doc log)* | `0` subresources |
| `/install.php` | Live exposed DB installer (GET read-only only) | `200` | `0` | `0` |

### B. Unauthenticated Access-Control & Infrastructure Probes
- All 9 tested `/admin/*.php` routes (`index`, `homepage`, `course_form`, `lessons`, `questions`, `attempts`, `users`, `certificate_settings`, `help_center`): returned **`302 → /auth/login.php`**.
- Protected learner routes (`/lesson.php`, `/quiz.php`, `/result.php`, `/certificate.php`): returned **`302 → index.php`**; `/auth/profile.php`: **`302 → login.php`**; `/start.php?course_id=2` (member-only): **`302 → auth/login.php`**.
- `/api/student_courses.php?student_id=0000000000` without API key: returned **`401` JSON**.
- `/robots.txt` and `/sitemap.xml`: files do **not exist** in the repository root (PHP's built-in dev server fell back to serving `index.php` HTML `200`).

### C. Source-Code-Only Audited Routes (Not Runtime-Rendered)
`start.php` (public guest form), `lesson.php`, `quiz.php`, `result.php`, `certificate.php`, `certificate_view.php` (valid certificate), `shared_quiz.php` (active share), `auth/profile.php`, and all 13 authenticated `admin/*.php` workspaces.

---

## 6. Tested Viewports

Tested on `/index.php` (plus desktop `1440×900`, tablet `768×1024`, mobile `375×812`, and small mobile `320×568` across other accessible routes):

| Viewport / Mode | Orientation / Type | `overflowX` | Visual / Layout Result |
|---|---|---|---|
| `320 × 568` | Small Mobile Portrait (Touch) | `0 px` | Pass overflow, but 5-line brand wrap, cramped 3-col stats, 2-line bottom nav (`ความคืบ / หน้า`), hidden hero CTA |
| `375 × 812` | Mobile Portrait (Touch) | `0 px` | Hidden hero/resume CTA; lazy cover blank when offscreen; Help article stacks sidebar above content |
| `390 × 844` | Mobile Portrait (Touch) | `0 px` | Clean cards; hidden hero CTA; `40px` top utility buttons (<44px) |
| `430 × 932` | Large Mobile Portrait (Touch) | `0 px` | Hero CTA reappears (>420px); bottom nav active |
| `600 × 800` | Intermediate Width | `0 px` | 2-column course grid activates cleanly |
| `768 × 1024` | Tablet Portrait (Touch) | `0 px` | **FAIL (P1):** Brand clipped (`SENA Learnin`); all 4 top nav items shatter vertically letter-by-letter |
| `844 × 390` | Mobile Landscape (Touch) | `0 px` | **FAIL (P1):** Top nav labels wrap 2–3 lines vertically (`หน้า / เรีย / น`), inflating header height |
| `900 × 800` | Intermediate Width | `0 px` | 12-col desktop grid starts; header remains tight |
| `1024 × 768` | Tablet Landscape | `0 px` | Single-line header recovers; balanced 2-col course cards |
| `1120 × 800` | Intermediate Width | `0 px` | 3-column course grid activates cleanly |
| `1280 × 800` | Laptop | `0 px` | Balanced above-the-fold composition |
| `1440 × 900` | Standard Desktop | `0 px` | Clean dashboard composition; 4 empty/zero guest widgets around catalog |
| `1920 × 1080` | Full HD | `0 px` | Centered `1360px` container, good negative space |
| `2560 × 1440` | Ultra-Wide QHD | `0 px` | Centered `1360px` container, stable proportions |
| **200% Zoom (`720×450 @ 2x`)** | WCAG 1.4.10 Reflow Test | `0 px` | **FAIL (P1):** Identical header shattering to `768px` — brand clipped & vertical 1-char nav columns |
| `prefers-reduced-motion: reduce` | Media Emulation | `0 px` | `help-center.css` hover transforms on `index.php` remain animated (`app.css` not loaded) |
| `prefers-color-scheme: dark` | Media Emulation | `0 px` | No dark theme (remains `#f5f9f7`; documented as out of scope) |
| `prefers-contrast: more` | Media Emulation | `0 px` | No high-contrast token adaptation |
| Slow 3G (`400 kbps`, `400 ms` RTT) | Mobile `390×844` Network | `0 px` | **Poor LCP: `3,272 ms`** dominated by 1.37 MB course cover WebP |

---

## 7. Audit Coverage

| Audit Dimension | Static Source Coverage | Live Runtime Coverage | Notes |
|---|---|---|---|
| Public Homepage (`index.php`, `homepage_view.php`) | 100% | **100%** (14 viewports + 5 modes + tour/filter) | Published `dashboard` template tested live; other 14 templates audited in CSS |
| Auth (`login.php`, `register.php`) | 100% | **100%** (desktop/mobile/320 + interactive) | Non-destructive client checks only; OAuth/SDL API roundtrips not invoked |
| Public Help Center (`help.php`) | 100% | **95%** (index, article, print, 404, FAQ) | PDF download click execution not triggered to avoid file downloads |
| Error / System Routes (`certificate_view`, `shared_quiz`, `install`) | 100% | **100%** (404 states + GET `install.php`) | Valid certificate & active shared quiz evaluated via source only |
| Authenticated Learner Flow (`start`, `lesson`, `result`, `certificate`, `profile`) | **100%** | **0%** (redirect-verified only) | All published local courses are `login_required`; no test account provided |
| Admin Workspace (`admin/*.php`, 13 UI routes) | **100%** | **0%** (redirect-verified only) | Auth controls not bypassed; full HTML/CSS/JS/security audited statically |
| Cross-Browser Engines | 100% (compatibility scan) | **Chromium 159 only** | Firefox & WebKit/Safari not natively executed |

---

## 8. Overall Quality Score

> **Evaluated-Scope Weighted Score: `56.5 / 100`**  
> **Important Coverage Disclosure:** Because authenticated learner/admin runtime rendering and non-Chromium browser QA were not executed, this score represents the **evaluated scope (public runtime + full-repository source audit)** rather than a complete end-to-end production sign-off. Authenticated runtime QA may surface additional visual or interactive issues.

| Band | Score Range | Status |
|---|---|---|
| Release-Ready | 85 – 100 | |
| Needs Targeted Polish | 70 – 84 | |
| **Significant Remediation Required** | **50 – 69** | **← Current (`56.5 / 100`)** |
| Major Rework Required | 0 – 49 | |

---

## 9. Category Score Breakdown

| Category | Weight | Score | Coverage Basis | Key Evidence-Backed Deductions |
|---|---:|---:|---|---|
| Visual Design | 15 | **10.5** | Public Runtime + Full Source | -2.0 fragmented shells (`index` vs `help`/`layout`, `login` vs `register`, dark `certificate_settings`); -1.0 floating mid-screen footer; -0.5 triple credit bars; -0.5 guest empty-state bloat & test copy; -0.5 blocking auto-open tour |
| Typography & Spacing | 10 | **6.5** | Public Runtime + Full Source | -1.0 `Anuphan` 100–700 weight ceiling vs 180+ `750–900` rules; -1.0 tight Thai `line-height` (`1.0–1.25`) + `line-clamp` + `letter-spacing`; -0.75 redundant external Google Fonts + 4 stacks; -0.75 320px brand wrap & truncated mobile placeholder |
| UX & Navigation | 10 | **6.0** | Public Runtime + Full Source | -1.0 dead-end 404s + wrong `lesson.php:532` summary link; -1.0 mobile Help sidebar-first & hidden mobile hero/resume CTAs; -1.0 guest empty widgets + blocking tour + static `:first-child` nav highlight; -1.0 admin unsaved-loss / filter-wipe / no-Undo friction |
| Responsive Design | 10 | **5.0** | Public Runtime + Full Source | -2.0 701–960px & 200% zoom header collapse (FE-004); -1.0 global `overflow-x: hidden` breaking `sticky`; -1.0 admin 4-col/5-item mobile nav, desktop table overflow (`1280px > 1216px`), fixed `1024px` cert canvas; -1.0 320px cramping & `100vh` drawers |
| Accessibility (WCAG 2.2 AA) | 10 | **4.5** | Public Runtime + Full Source | -1.5 severe contrast failures (inputs `1.33:1`, focus `1.30:1`, CTA `3.77:1`, placeholders `2.54:1`); -1.5 zero keyboard/touch DnD + missing focus traps + `.skip-link` `outline: 0`; -1.0 missing landmarks/labels & `<details>` inside `<label>`; -0.75 `aria-live`/control-state bugs; -0.75 sub-24px/44px targets |
| Functional Correctness | 10 | **6.0** | Public Runtime + Full Source | -1.0 `result.php` shows `100%` without post-test; -1.0 `certificate_renderer.php` `TypeError` + wrong `{{date}}`; -1.0 `lesson.php` video sync timeouts/offline dead-end + `help-center.ts` infinite-loop risk; -1.0 `register.php` strength meter + `quiz-form.js` null crash + silent upload failures |
| Performance | 10 | **5.5** | Public Runtime + Full Source | -1.5 1.37 MB oversized/mis-prioritized LCP cover (`3,272 ms` Slow 3G); -1.5 193 KB `app.css` (~30% dead) + eager 563 KB Help PDF libs; -1.0 1,269-line inline JS (`lesson.php`), mid-body CSS/JS, redundant Google Fonts; -0.5 250ms permanent YT polling & unversioned assets |
| Code Quality & Architecture | 10 | **5.5** | Full Source | -1.5 `app.css` 8,970-line / 175-`!important` / 121-dead-class rot; -1.0 huge inline PHP JS/CSS blocks & untyped `quiz-form.js`; -1.0 duplicate listeners/pipelines & 12 global `const`s in `homepage-builder.ts`; -1.0 `tailwind.config.cjs` globs, deprecated `execCommand()`, stray webroot test files |
| Design System Consistency | 5 | **2.0** | Public Runtime + Full Source | -2.0 10 parallel token systems, 8+ teal hexes, `--hc-*` collision, split auth/public shells; -1.0 16+ ad-hoc breakpoints & `!important` Tailwind `.rounded-*` hijacking |
| Motion & Interaction | 5 | **3.5** | Public Runtime + Full Source | -0.5 `help-center.css` misses `prefers-reduced-motion` on `index.php`; -0.5 blocking `prompt()`/`confirm()` & missing double-submit guards; -0.5 missing backdrop dismiss on cert `<dialog>` & unguarded `setPointerCapture` |
| SEO & Reliability | 5 | **1.5** | Public Runtime + Full Source | -1.5 P0/P1 frontend security defects (`install.php`, CSRF gaps, raw HTML/XSS, CSS injection, Excel MIME); -1.0 zero public meta/OG/canonical/`robots.txt`/`sitemap.xml` & no `noindex` on cert PII; -1.0 missing CSP/XFO/nosniff/Referrer headers & URL tokens |
| **TOTAL (Evaluated Scope)** | **100** | **56.5** | **100% Source / ~38% Route Runtime** | *Authenticated runtime UI & non-Chromium engines marked Not Runtime-Evaluated* |

---

## 10. Critical Findings (P0)

### [P0] FE-001 — Unauthenticated, CSRF-less `install.php` Exposed in Webroot and Leaks Database Name

Category: Frontend Security & Reliability  
Location: `/install.php` (installer form and POST handler)  
Viewport: All viewports  
File: `install.php:10-42`  
Evidence: Live GET `http://127.0.0.1:8018/install.php` returned HTTP `200` on an already-installed database (`frontend-audit/screenshots/install-1440x900.png`), rendering `"ระบบจะสร้างฐานข้อมูล sena_learning และตารางที่จำเป็นตามค่าที่ตั้งใน config/config.php"` and an active `"สร้างฐานข้อมูล"` POST button.  
Observed behavior: Any unauthenticated visitor or cross-site POST request can execute `db(false)->exec(file_get_contents(__DIR__ . '/sql/schema.sql'))` (`install.php:12`) and `ensure_help_center_tables()` (`install.php:13`). Line 26 publicly exposes `DB_NAME` and line 38 echoes raw `Throwable::getMessage()` database exceptions.  
Expected behavior: Once the database is initialized, `install.php` should return `403`/`404` or require explicit CLI/environment opt-in; before installation, POST execution must require a valid CSRF token and must not expose raw DB exceptions or credentials/schema names.  
Steps to reproduce:  
1. Open `/install.php` in an incognito browser on an installed instance.  
2. Observe HTTP `200`, visible `DB_NAME` (`sena_learning`), and an unguarded POST form with no `csrf_token`.  
User impact: Allows unauthenticated cross-site triggering of schema migrations/DDL against the production database and reveals internal database/config details to attackers.  
Root cause: `install.php` lacks both a `database_ready()` lockout gate and `require_valid_csrf_token()`.  
Recommended fix: Block `install.php` when `database_ready()` is true (unless an explicit install lock/token is configured), add `csrf_token` + `require_valid_csrf_token()`, replace raw `$e->getMessage()` with a generic error message, and align `sql/schema.sql` with `DB_NAME`.  
Estimated effort: S (1–2 hours)  
Acceptance criteria: GET/POST to `/install.php` returns `403`/`404` when already installed; fresh-install POST rejects missing/invalid CSRF tokens; `DB_NAME` and raw SQL errors are never rendered publicly.  
Confidence: High (Verified at runtime and in source)

---

### [P0] FE-002 — Missing CSRF Protection on 8 of 9 Admin Curriculum Actions and Learner Mutation Forms

Category: Frontend Security & Reliability  
Location: `admin/lessons.php` (curriculum manager), `start.php`, `lesson.php`, `result.php`, `mark_lesson.php`  
Viewport: All viewports  
File: `admin/lessons.php:30-194, 282, 319, 329, 335, 372, 486-489, 615-618`; `start.php:50-75, 86-88`; `lesson.php:16-49, 338-341, 526-530, 736-750`; `result.php:23-30, 89-92`  
Evidence: In `admin/lessons.php`, only `save_lesson` (`L129`, `L539`) validates/emits `csrf_token`. The other 8 POST actions (`reorder`, `save_section`, `delete_section`, `move_section`, `toggle_requirement`, `set_quiz_role`, `delete_item`, `place_quiz_set`) — including destructive `delete_section` (`L81-94`) and `delete_item` (`L115-127`, which deletes from `lessons` and `curriculum_items`) — have zero CSRF tokens or checks. Likewise, `start.php`, `lesson.php` (`answer_quiz_set`, `complete_lesson`), and destructive `result.php` (`action=retake`, which wipes post-test answers) omit `csrf_token`.  
Observed behavior: State-mutating and permanently destructive admin/learner actions accept forged cross-site POST requests using the victim's session cookie (`SameSite=Lax` helps only on top-level cross-site POST in newer browsers, not same-site subdomains or older WebViews, and is not a substitute for CSRF tokens).  
Expected behavior: Every state-mutating POST form and AJAX endpoint across admin and learner routes must include `csrf_token` and enforce `require_valid_csrf_token()`.  
Steps to reproduce:  
1. Inspect POST `<form>` elements in `admin/lessons.php` (e.g., lines 335, 486), `start.php:86`, `lesson.php:338,526`, and `result.php:89`.  
2. Confirm absence of `<input type="hidden" name="csrf_token">` and absence of `require_valid_csrf_token()` in their PHP handlers.  
User impact: A logged-in administrator visiting a malicious same-site/legacy-browser page could silently lose course lessons or sections; learners could have quiz progress/retakes triggered involuntarily.  
Root cause: CSRF validation was added selectively to `save_lesson` and newer admin pages (`questions.php`, `users.php`, `homepage.php`, `help_center.php`) but omitted from older handlers in `admin/lessons.php` and learner routes.  
Recommended fix: Add `<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">` (and `X-CSRF-Token` header for JS `fetch` in `admin/lessons.php:615` and `mark_lesson.php`) and enforce `require_valid_csrf_token()` at the top of every POST handler.  
Estimated effort: M (3–5 hours)  
Acceptance criteria: Every POST request without a valid CSRF token returns `403` or redirects with an error flash without mutating DB state; existing admin/learner forms continue working seamlessly.  
Confidence: High (Verified in source)

---

### [P0] FE-003 — Unsanitized Raw HTML Output, Unvalidated `link` Scheme (`javascript:` XSS), and Attempt-Token `Referer` Leak in `lesson.php`

Category: Frontend Security & Reliability  
Location: Learner lesson renderer (`lesson.php`)  
Viewport: All viewports  
File: `lesson.php:445, 464, 467`; `admin/lessons.php:131-140, 161-165`  
Evidence: `lesson.php:445` (`embed`) and `lesson.php:467` (`html`) echo `<?= $selected['content'] ?>` unescaped with zero server-side sanitization (unlike `help_sanitize_html()` in `includes/help_center.php`). `lesson.php:464` renders `<a target="_blank" rel="noopener" href="<?= e($selected['content']) ?>">` where `admin/lessons.php:131-140` never validates `http://`/`https://` schemes, and `rel="noopener"` omits `noreferrer` while `lesson.php` sends no `Referrer-Policy` header and keeps `token=<access_token>` in the page URL.  
Observed behavior: Stored lesson HTML/embed markup executes arbitrary `<script>` or event handlers in the learner's origin; a `link` lesson accepts `javascript:...` URIs; clicking an external `link` lesson can leak the learner's URL attempt token in the HTTP `Referer` header.  
Expected behavior: Lesson HTML should pass through an allowlist HTML sanitizer (matching `help_sanitize_html()`); `embed` should allowlist approved iframe providers/attributes; `link` lessons must strictly require `https://` or `http://` schemes and render `rel="noopener noreferrer"` alongside `Referrer-Policy: same-origin`.  
Steps to reproduce:  
1. Inspect `admin/lessons.php:131-140, 161-165` — confirm `content` is saved raw without scheme validation for `link` or sanitization for `html`/`embed`.  
2. Inspect `lesson.php:445, 464, 467` — confirm raw output and missing `noreferrer`.  
User impact: High-severity stored XSS vector against all learners and admins previewing courses (enabling session/token theft), plus credentialed attempt-token leakage to third-party link destinations.  
Root cause: Legacy assumption that admin lesson inputs are fully trusted and omission of `noreferrer` / `Referrer-Policy` headers in `includes/layout.php`.  
Recommended fix: Reuse/extend DOMDocument allowlist sanitization for `html` lessons, restrict `embed` to safe iframe tags/hosts, reject non-`http(s)` URLs on `link` save and render, change `rel="noopener"` to `rel="noopener noreferrer"`, and send `Referrer-Policy: same-origin` globally.  
Estimated effort: M (4–6 hours)  
Acceptance criteria: `<script>`/`onerror` payloads in `html` lessons are stripped; `javascript:` URLs are rejected on save and neutralized on render; outbound `link` clicks never transmit `Referer` containing `token=`.  
Confidence: High (Verified in source)

---

## 11. High-Priority Findings (P1)

### [P1] FE-004 — Homepage Header & Top Navigation Shatter Vertically at 701px–960px and 200% Browser Zoom

Category: Responsive Design & Accessibility (WCAG 1.4.10 Reflow)  
Location: Homepage Header (`.nh-header-inner`, `.nh-brand`, `.nh-nav-top`)  
Viewport: `768×1024`, `844×390` (landscape), `720×450 @ 2x` (200% zoom on `1440×900`)  
File: `assets/css/homepage.css:21, 47-51, 101-104, 451-464`  
Evidence: Captured in `frontend-audit/screenshots/index-768x1024-viewport.png`, `index-844x390-landscape.png`, and `index-zoom200-1440x900.png`.  
Observed behavior: Between `701px` and `~960px` CSS width, desktop `.nh-nav-top` remains visible inside `.nh-header-inner` alongside the brand block and `.hc-home-actions` (`วิธีใช้งาน` + `เข้าสู่ระบบ`). Because `.nh-page` sets `overflow-wrap: anywhere` (`L21`) and `.nh-nav a` (`L102`) lacks `white-space: nowrap`, all four Thai navigation items collapse vertically into 1-character columns (`ห/น้/า/เ/รี/ย/น`, `ห/ลั/ก/สู/ต/ร`, `คว/าม/คืบ/หน้/า`, `เกี/ย/ร/ติ/บั/ต/ร`), the header expands to ~140px height, and `SENA Learning` is clipped/overlapped (`SENA Learni`).  
Expected behavior: Navigation labels must never split character-by-character, the brand title must remain unclipped, and the header should switch to mobile/bottom or two-row/compact navigation before items collide (around `<= 960px`–`1020px`).  
Steps to reproduce:  
1. Open `/index.php` in Chrome.  
2. Resize viewport to `768×1024` (iPad Portrait), `844×390` (Landscape phone), or set browser zoom to `200%` on a `1440×900` window.  
User impact: Completely breaks primary navigation readability and brand integrity for all portrait tablet users, landscape mobile users, and low-vision desktop users at 200% zoom (WCAG 1.4.10).  
Root cause: `.nh-header .nh-nav` only hides at `@media (max-width: 700px)` (`homepage.css:451, 463`), leaving a ~260px dead zone (`701px–960px`) where horizontal flex content exceeds available width while `overflow-wrap: anywhere` breaks every Thai grapheme onto its own line.  
Recommended fix: Add `white-space: nowrap` to `.nh-nav a`, raise the header-nav-to-bottom-nav (or compact-menu) breakpoint from `700px` to `960px` (or `1023px`), and hide `.nh-brand strong + span` tagline before allowing brand text clipping.  
Estimated effort: S (1–2 hours)  
Acceptance criteria: Zero clipped brand text and zero multi-line vertical nav wrapping across every width from `320px` to `2560px`, including `768×1024`, `844×390`, and `200%` zoom at `1440×900`.  
Confidence: High (Reproduced and visually verified in 3 screenshots)

---

### [P1] FE-005 — Global `!important` Input Border Override Breaks WCAG 1.4.11 Contrast, Focus States, and Validation Error Borders

Category: Accessibility & CSS Architecture  
Location: All forms loading `assets/css/app.css` (learner, auth/register, help center, and all admin pages)  
Viewport: All viewports  
File: `assets/css/app.css:6006-6037`  
Evidence: `app.css:6006-6016` declares `.public-area input, .admin-area input, .auth-page input, ... { border-color: rgba(15, 118, 110, 0.20) !important; }`. Computed contrast of `rgba(15,118,110,0.20)` over `#ffffff` is **1.33:1**, and over dark `bg-slate-800` (`admin/certificate_settings.php`) is **1.18:1** (both fail WCAG 2.2 SC 1.4.11 Non-text Contrast `>= 3.0:1`). It also overrides `:focus` border colors (`app.css:1308, 1704, 7347, 7898`, `help-center.css:165`, `certificate_settings.php:414,465,604`) and validation error borders (`textarea[aria-invalid="true"] { border-color: #e11d48; }` at `app.css:7903`). Additionally, `app.css:6018-6037` sets `:focus` outline to `rgba(20,184,166,0.28)` (**1.30:1** on white).  
Observed behavior: Input boundaries are nearly invisible on light surfaces and invisible on the dark certificate designer; invalid/focused fields fail to change border color.  
Expected behavior: Form input borders must have `>= 3.0:1` contrast (e.g., `#718d8b` as used in `homepage.css:227`, 3.57:1) without `!important`, allowing `:focus` and `[aria-invalid="true"]` states to render clearly.  
Steps to reproduce:  
1. Inspect any `<input>` on `/auth/register.php`, `/help.php`, or `/admin/*` in DevTools.  
2. Observe `border-color: rgba(15, 118, 110, 0.2) !important` winning over component focus and error rules.  
User impact: Low-vision users cannot discern form field boundaries, focused inputs, or invalid fields across almost the entire application.  
Root cause: An append-only `"Modern UI refresh"` CSS layer (`app.css:5922-6694`) applied blanket `!important` overrides to global element selectors.  
Recommended fix: Remove the `!important` border-color block (`app.css:6006-6016`), replace default input border tokens across stylesheets (`admin-workspace.css`, `course-form.css`, `help-center.css`, `help-center-admin.css`, `homepage-builder.css`, `sign-in.css`) with a `>= 3.0:1` border color, and upgrade focus outlines to a solid high-contrast `2px–3px` ring (`>= 3.0:1`).  
Estimated effort: M (2–4 hours)  
Acceptance criteria: All text/select inputs achieve `>= 3.0:1` boundary contrast on both light and dark surfaces; `:focus-visible` and `[aria-invalid="true"]` borders visibly update without `!important` conflicts.  
Confidence: High (Verified in source and computed contrast)

---

### [P1] FE-006 — Zero Keyboard or Touch Support for Curriculum Drag-and-Drop and Certificate Canvas Editing

Category: Accessibility (WCAG 2.1.1 Keyboard & 2.5.7 Dragging Movements)  
Location: `admin/lessons.php` (curriculum ordering) and `admin/certificate_settings.php` (certificate designer)  
Viewport: All viewports (especially keyboard-only & touch tablets/phones)  
File: `admin/lessons.php:306-307, 621-632`; `admin/certificate_settings.php:1228-1306`; `includes/certificate_renderer.php:42-52, 72-76`  
Evidence: In `admin/lessons.php`, `<article class="curriculum-row" draggable="true">` relies exclusively on HTML5 mouse `dragstart`/`dragover`/`dragend` events with `<span class="curriculum-drag">⋮⋮</span>` — no `tabindex`, no up/down move buttons, and no section-move select. In `admin/certificate_settings.php` and `certificate_renderer.php`, `.interactive-element`, `.resize-handle`, `.rotate-handle`, and JS-created `<div class="delete-badge">` (`certificate_settings.php:1247, 1297`) are non-focusable `<div>`s with pointer/mouse handlers only.  
Observed behavior: Keyboard-only administrators cannot reorder lessons/quizzes or select/move/resize/delete elements on the certificate canvas; touch-device users cannot reorder curriculum items because mobile browsers do not support HTML5 drag-and-drop.  
Expected behavior: Every dragging operation must offer a single-pointer and keyboard alternative (matching the accessible `↑`/`↓` button pattern already implemented in `admin/homepage.php:145-148`).  
Steps to reproduce:  
1. Open `admin/lessons.php` or `admin/certificate_settings.php` and attempt to reorder curriculum items or select/nudge a certificate element using only `Tab` and arrow keys (or touch drag on iOS/Android).  
User impact: Completely blocks core administrative authoring workflows for keyboard users, assistive technology users, and tablet/mobile admins.  
Root cause: Drag-and-drop and canvas interactions were built with mouse-only HTML5 DnD / pointer events without keyboard/button fallbacks.  
Recommended fix: Add accessible `↑`/`↓` and `"ย้ายไปส่วน..."` controls (with live-region announcements) per curriculum row in `admin/lessons.php`, and add `tabindex="0"`, `role="button"`, arrow-key nudging, `<button>` delete badges, and numeric X/Y/W/H inspector inputs in `admin/certificate_settings.php`.  
Estimated effort: L (1–2 days)  
Acceptance criteria: Full curriculum reordering and certificate element selection/repositioning/resizing/deletion can be completed with keyboard alone and via single-tap touch controls without dragging.  
Confidence: High (Verified in source)

---

### [P1] FE-007 — Multiple WCAG 2.2 AA Color Contrast Failures on Public & Admin Controls

Category: Accessibility (WCAG 1.4.3 Contrast Minimum)  
Location: Public navbar (`includes/layout.php`), `auth/register.php`, `admin/users.php`, `admin/attempts.php`, `admin/certificate_settings.php`, `includes/certificate_renderer.php`, Tailwind Preflight placeholders  
Viewport: All viewports  
File: `includes/layout.php:216`; `auth/register.php:99, 155, 173`; `admin/users.php:544, 567`; `admin/certificate_settings.php:449, 458, 484`; `includes/certificate_renderer.php:229`; `assets/css/app.css:1471`; `assets/css/site-utilities.css`  
Evidence: Runtime Chrome telemetry (`runtime-summary.txt:61, 49, 97, 113`) + exact WCAG luminance verification:  
- `includes/layout.php:216`: Public navbar `"เข้าสู่ระบบ"` button (`#ffffff` on `bg-[#159750]`, `13.44px` bold) = **3.77:1** (requires `>= 4.5:1`).  
- `auth/register.php:99, 173`: Required asterisks & `"อ่อน"` text `text-red-500` (`#ef4444` on `#ffffff`) = **3.76:1**; `"ปานกลาง"` `text-amber-500` (`#f59e0b` on `#ffffff`) = **2.15:1**; `"แข็งแรง"` `text-emerald-600` (`#059669` on `#ffffff`) = **3.77:1**; footer `text-white/60` over `#0f766e` = **3.01:1**.  
- Tailwind default `input::placeholder` (`#9ca3af` on `#ffffff`) = **2.54:1** across `users.php`, `attempts.php`, `questions.php`, `lessons.php`, `register.php`.  
- `admin/users.php:544, 567`, `app.css:1471`, `certificate_renderer.php:229`: `text-slate-400` / `#94a3b8` on `#ffffff` = **2.56:1**.  
- `admin/certificate_settings.php:449, 458, 484`: `text-slate-500` (`#64748b`) on dark `bg-slate-900/50` over `bg-slate-800` = **3.43:1–3.50:1** at `11–12px`.  
Observed behavior: Primary login CTAs, form hints/placeholders, password strength messages, and admin helper text fall well below WCAG AA `4.5:1` contrast.  
Expected behavior: All normal text (`< 18.66px` bold or `< 24px`) must meet `>= 4.5:1` contrast against its effective background.  
Steps to reproduce:  
1. Open `/help.php` or `/auth/register.php` in Chrome DevTools and inspect contrast ratios on `"เข้าสู่ระบบ"`, required `*`, placeholders, and password strength text.  
User impact: Reduced legibility for users with low vision, color-vision deficiency, or mobile viewing in outdoor daylight.  
Root cause: Raw bright Tailwind hues (`#159750`, `red-500`, `amber-500`, `slate-400`, `white/60`) selected without contrast verification.  
Recommended fix: Darken navbar CTA to `#0d6c64` (`6.08:1`) or `#0f7a3f` (`5.39:1`); shift `register.php` status text to `text-red-700`, `text-amber-800`, `text-emerald-800`, and footer links to `#ffffff`; set `::placeholder` to `#526470` (`>= 5.8:1`); upgrade `slate-400`/`slate-500` on light/dark admin surfaces to `slate-600` (light) / `slate-300` (dark).  
Estimated effort: S (2–3 hours)  
Acceptance criteria: Zero text elements below `4.5:1` (normal) or `3.0:1` (large) across automated and manual contrast audits on public and admin pages.  
Confidence: High (Verified via runtime DOM audit & exact luminance math)

---

### [P1] FE-008 — Missing Focus Rings on Skip Links/Selects and Missing Dialog Semantics/Focus Traps on Admin Drawers

Category: Accessibility (WCAG 2.4.7 Focus Visible, 2.4.3 Focus Order, 4.1.2 Name/Role/Value)  
Location: Global `.skip-link`, `admin/lessons.php` modals, `admin/questions.php` drawer, `admin/certificate_settings.php` selects  
Viewport: All viewports  
File: `assets/css/app.css:5974-5977`; `admin/lessons.php:362, 466`; `admin/questions.php:489-492`; `admin/certificate_settings.php:414, 434, 465, 508, 520, 604-617`  
Evidence: Real keyboard `Tab` audit (`runtime-summary.txt:285`) on `/help.php` confirmed Tab #1 (`a.skip-link`) computes `outlineStyle: "none", outlineWidth: "0px", boxShadow: "none"` (caused by `app.css:5974: .skip-link:focus { outline: 0; }`). In `admin/certificate_settings.php:508, 520`, `#elem-font` and `#elem-weight` use `focus:outline-none` with zero replacement, while lines `414, 434, 465, 604-617` rely on `focus:border-teal-400` which is blocked by `app.css:6006 !important`. `admin/lessons.php:362, 466` render `<aside role="dialog" aria-modal="true">` without trapping focus or marking background `inert`; `admin/questions.php:489` omits `role="dialog"`, `aria-modal`, `aria-labelledby`, Escape handler, and focus trap entirely.  
Observed behavior: Keyboard users see no focus ring on the very first Tab stop (`skip-link`) across all `layout.php` routes, lose focus indication inside certificate settings selects, and Tab directly behind open admin drawers into obscured controls.  
Expected behavior: Every focusable element (including `.skip-link`) must display a `>= 2px` high-contrast `:focus-visible` outline; modal drawers should use native `<dialog>` with `showModal()` (as already done in `admin/index.php:207`).  
Steps to reproduce:  
1. Open `/help.php` and press `Tab` once — observe `.skip-link` has no focus outline.  
2. Open the new-set drawer in `admin/questions.php` or editor modal in `admin/lessons.php` and press `Tab` repeatedly or `Escape`.  
User impact: Keyboard and screen-reader users lose orientation and interact accidentally with hidden background controls.  
Root cause: `outline: 0` / `focus:outline-none` without replacements, and custom `<aside>` overlays instead of native `<dialog>`.  
Recommended fix: Restore a visible `3px solid` focus ring on `.skip-link:focus-visible`, remove `focus:outline-none` without `focus-visible:ring` in `certificate_settings.php`, and migrate `admin/lessons.php` and `admin/questions.php` overlays to `<dialog>` with `showModal()`.  
Estimated effort: M (4–6 hours)  
Acceptance criteria: First Tab on all pages shows a crisp focus ring on skip link; all modal drawers trap focus, close on `Escape`, and restore focus to their trigger.  
Confidence: High (Skip-link verified via live Chrome CDP Tab test; admin drawers verified in source)

---

### [P1] FE-009 — Unvalidated CSS/`data:` URI Injection, Strict-Types `TypeError`, and Wrong Issue Date in Certificate Renderer

Category: Functional Correctness & Frontend Security  
Location: Shared `1024×724` certificate renderer (`includes/certificate_renderer.php`, `includes/helpers.php`)  
Viewport: All viewports  
File: `includes/certificate_renderer.php:2, 18-37, 94-95, 108-257`; `includes/helpers.php:1124-1128, 1344, 3474-3476`; `admin/certificate_settings.php:640, 1291`  
Evidence:  
1. **CSS & URI Injection:** `clean_certificate_positions()` (`helpers.php:1124-1128`) accepts arbitrary strings for `color`, `fontFamily`, `fontWeight`, `textAlign`, and `src`; `certificate_renderer_text_style()` (`L31-36`) and `cert_item_style()` (`helpers.php:3474-3476`) concatenate them directly into `style="..."`. `certificate_renderer_asset_url()` (`L18`) permits any `data:` URI (including `data:image/svg+xml`), and `admin/certificate_settings.php:640` allows `accept="image/*"` and writes `src` unescaped into `elem.innerHTML` (`L1291`).  
2. **Strict-Types Crash (`TypeError`):** `certificate_renderer.php:94` runs `date('d/m/Y', strtotime((string) ($attempt['issued_at'] ?? 'now')))` under `declare(strict_types=1)`. If `issued_at` is `''` or unparseable, `strtotime()` returns `false` and throws a fatal PHP `TypeError`.  
3. **Incorrect Historical Date:** `certificate_text()` (`helpers.php:1344`) replaces `{{date}}` with `date('d/m/Y')` (today) instead of `$attempt['issued_at']`, contradicting the issue date printed in `.cert-code` (`L231`).  
Observed behavior: Historical certificates display mismatched dates (today in body text vs original issue date in footer code), malformed `issued_at` crashes rendering, and untrusted JSON layout values can inject arbitrary CSS rules or SVG data URIs.  
Expected behavior: Strict allowlists for hex colors, approved font families, weights, alignments, and raster MIME/paths; safe timestamp fallback; `{{date}}` bound to `$attempt['issued_at']`.  
Steps to reproduce:  
1. Inspect `includes/certificate_renderer.php:18-37, 94-95` and `includes/helpers.php:1124-1128, 1344`.  
2. Open a certificate issued on a prior day whose `body_text` contains `{{date}}`.  
User impact: Official academic certificates show falsified issue dates when re-downloaded on later days, risk fatal crashes on blank timestamps, and expose a CSS/SVG injection surface in admin layout payloads.  
Root cause: Missing allowlist sanitization in `clean_certificate_positions()`, unguarded `strtotime()`, and stateless `date()` inside `certificate_text()`.  
Recommended fix: Validate hex color regex (`/^#[0-9a-f]{6}$/i`), font/weight/align allowlists, and raster-only URLs (`storage/uploads/certificates/...`, `https://`, or `data:image/(png|jpeg|webp);base64,`); pass `$issueDate` into `certificate_text()`; guard `strtotime()` with `$ts = strtotime(...); $issueDate = date('d/m/Y', $ts !== false ? $ts : time());`; build DOM nodes with `document.createElement` instead of `innerHTML` in `certificate_settings.php:1291`.  
Estimated effort: M (3–4 hours)  
Acceptance criteria: Re-opening an older certificate shows identical `issued_at` date in both body and footer; empty `issued_at` renders cleanly; malformed CSS/SVG strings are rejected in `clean_certificate_positions()`.  
Confidence: High (Verified in source)

---

### [P1] FE-010 — `result.php` Displays Misleading `100%` Score When Post-Test Has Not Been Taken

Category: Functional Correctness  
Location: Learner result page (`result.php`)  
Viewport: All viewports  
File: `result.php:37-41, 54, 71`  
Evidence:  
```php
$postPercent = ($postTotal !== null && $postTotal > 0 && $postScore !== null)
    ? round(($postScore / $postTotal) * 100, 2)
    : 100;
```
Observed behavior: If a learner navigates to `result.php` before completing the post-test (`post_score = null`, `post_total = null`), the page renders `"ยังไม่ผ่านเกณฑ์ ลองทบทวนอีกครั้ง"` alongside `"คะแนนแบบทดสอบหลังเรียนของ ... คือ - หรือ 100%"` and displays `100%` in the score summary card (`L71`).  
Expected behavior: When no post-test score exists yet, `result.php` should either redirect unfinished learners back to `lesson.php` or render `"ยังไม่ทำแบบทดสอบ"` / `"0%"` (or `"-"`), never `100%`.  
Steps to reproduce:  
1. Start a course attempt (`status = 'learning'`, `post_score = null`).  
2. Open `result.php?attempt=<id>&token=<token>`.  
User impact: Confuses learners by claiming they scored `100%` while simultaneously stating they failed and denying their certificate.  
Root cause: Fallback literal `: 100` intended for courses without a post-test was applied indiscriminately even when `$attempt['status']` is not `passed`/`posttest_done` or when questions exist.  
Recommended fix: Guard `result.php` for unfinished attempts (redirect to `lesson.php` unless `posttest_done`/`passed`), and only default `$postPercent` to `100` when the course explicitly has zero graded quiz questions; otherwise display `'-'` / `0%`.  
Estimated effort: S (1 hour)  
Acceptance criteria: Opening `result.php` with `post_score = null` never displays `100%` on a failed/unfinished attempt.  
Confidence: High (Verified in source)

---

### [P1] FE-011 — Video Sync Lacks Timeouts & Offline Recovery (`lesson.php`) + Infinite Loop Risk in Help PDF Export (`help-center.ts`)

Category: Functional Correctness & Reliability  
Location: Tracked video player (`lesson.php`) and Help Center PDF export (`assets/ts/help-center.ts`)  
Viewport: All viewports  
File: `lesson.php:738-780, 919-960, 1460-1479, 1605-1608, 1667-1673`; `assets/ts/help-center.ts:198-203, 227-230`  
Evidence:  
1. `lesson.php:746, 936`: `fetch()` calls for `markComplete()` and `syncNow()` have zero timeout/`AbortController`. A stalled mobile connection leaves `completingLessons` or `inFlight` locked `true` indefinitely.  
2. `lesson.php:1460, 1667`: Both HTML5 `ended` and YouTube `triggerComplete` invoke `syncer.stop()` BEFORE `markComplete()` resolves. If completion POST fails offline (`L774`), there is **no retry button** and no way to restart `syncer` — learners must rewatch the entire video.  
3. `lesson.php:1467-1479`: Dynamic `https://www.youtube.com/iframe_api` injection has no `onerror` or timeout handler, leaving Play silently unresponsive on blocked networks.  
4. `assets/ts/help-center.ts:198-203, 227-230`: If `printable.offsetWidth === 0` (e.g., CSS unavailable or detached layout), `pageHeight` evaluates to `0` and `for (let start = 0; start < total;)` loops forever, freezing the browser tab.  
Observed behavior: Unstable mobile/school networks can permanently stall video completion with no retry path; edge-case PDF capture can hang the browser tab.  
Expected behavior: All network requests use bounded timeouts (`AbortSignal.timeout` / `AbortController`), video completion failure surfaces an explicit `"ส่งผลอีกครั้ง"` retry button and only stops syncing on HTTP `200`, and `pageCuts()` guards `width <= 0 || pageHeight <= 0`.  
Steps to reproduce:  
1. Inspect `lesson.php:738-780, 1460, 1667` (or simulate offline mode at video end).  
2. Inspect `assets/ts/help-center.ts:198-203, 227-230`.  
User impact: Learners on flaky school Wi-Fi or 3G/4G lose credit after finishing long mandatory videos and are forced to rewatch them.  
Root cause: Missing fetch timeouts, premature teardown of syncer state, and missing zero-height loop guard.  
Recommended fix: Add `15s` `AbortController` timeouts to `markComplete()` and `syncNow()`, move `syncer.stop()` inside the `response.ok` branch, render a retry CTA on completion failure, add YouTube script `onerror`/timeout fallback notice, and add `if (width <= 0 || pageHeight <= 0) throw new Error(...)` in `help-center.ts`.  
Estimated effort: M (4–6 hours)  
Acceptance criteria: Simulated network failure at video end displays a working `"ลองบันทึกอีกครั้ง"` button; hung fetches abort cleanly after 15s; `pageCuts(el, 0)` never loops infinitely.  
Confidence: High (Verified in source)

---

### [P1] FE-012 — Heavy Asset & CSS Bloat: 1.37 MB Oversized LCP Cover (`3,272 ms` Slow 3G), 193 KB `app.css`, and Eager 563 KB PDF Scripts

Category: Performance  
Location: `index.php` course covers, `includes/layout.php`, `help.php`  
Viewport: All viewports (most severe on Mobile & Slow 3G)  
File: `includes/homepage_view.php:333-345, 558-560`; `assets/css/app.css` (198,072 B / 8,970 lines); `help.php:304-307`; `includes/helpers.php` (`save_course_cover_upload`)  
Evidence: Runtime network waterfall (`runtime-summary.txt:24, 121, 127, 75` & `static-asset-metrics.json`):  
- `/storage/uploads/course-covers/course-2-cover-1796304070-b818ded59718.webp` transfers **1,366,406 bytes (1.37 MB)** at `1672×941` px to render at `397×223` (desktop) and `313×176` (mobile) — **17.7×–28.5× excess pixels**.  
- `homepage_view.php:559` applies `fetchpriority="high"` blindly to `$index === 0` (which has no cover image) while course #2 (the actual desktop LCP `<img>`) gets `loading="lazy"`, causing delayed/blank paint on mobile (`index-375x812-full.png`). On Slow 3G (`390×844`), `index.php` LCP spiked to **3,272 ms** (Poor `> 2,500 ms`).  
- `assets/css/app.css` is **198.1 KB** (unminified, **121 dead classes**, ~30% legacy dead rules) loaded on every non-homepage route alongside `site-utilities.css` (30.9 KB) and `help-center.css` (28.7 KB) = **257.7 KB CSS** before first paint.  
- `help.php:305-306` eagerly downloads `html2canvas-1.4.1.min.js` (198.7 KB) + `jspdf-2.5.1.umd.min.js` (364.5 KB) = **563.2 KB JS** on every article view (**951.4 KB** total page transfer) even when the user never clicks `"ดาวน์โหลด PDF"`.  
Observed behavior: Excessive mobile bandwidth usage and >3s LCP on slow networks despite very lean HTML (~35 KB) and fast PHP TTFB (<10 ms local).  
Expected behavior: Resize/re-compress uploaded covers on upload (e.g., `800×450` WebP `< 80 KB`) with `width`/`height` attributes; set `fetchpriority="high"` on the first course that actually has a cover image; lazy-load `html2canvas`/`jsPDF` on click in `help-center.ts` (matching `certificate-export.ts`); prune dead CSS and minify `app.css`.  
Steps to reproduce:  
1. Load `/index.php` under Slow 3G throttling in DevTools Network panel — inspect cover image size (`1.37 MB`) and LCP (`3.27s`).  
2. Load `/help.php?article=student-sign-in` — inspect 563 KB of unused vendor scripts downloaded upfront.  
User impact: Slow initial rendering and wasted mobile data for rural/district students on cellular connections.  
Root cause: No server-side image resizing/compression on upload, naive `$index === 0` LCP heuristic, eager `<script>` tags in `help.php`, and years of append-only CSS accumulation in `app.css`.  
Recommended fix: Compress/resize covers on upload (GD/Imagick max `960px` wide WebP/JPEG), prioritize the first real cover image (`$hasPriorityImage` flag), lazy-load `html2canvas`/`jsPDF` inside `help-center.ts` click handler, and strip dead legacy sections from `app.css` + minify during `npm run build`.  
Estimated effort: M–L (1–2 days)  
Acceptance criteria: Course cover payloads `< 100 KB`; Help article initial JS payload drops by `~563 KB`; `app.css` drops below `100 KB` minified; Slow 3G LCP `< 2,500 ms`.  
Confidence: High (Measured directly in Chrome CDP Network & PerformanceObserver)

---

### [P1] FE-013 — Missing Landmarks, Unassociated Labels, Invalid `<details>` Inside `<label>`, and Missing `aria-live` Announcements

Category: Accessibility (WCAG 1.3.1 Info & Relationships, 4.1.2, 4.1.3 Status Messages)  
Location: `auth/register.php`, `auth/login.php`, `includes/layout.php`, `lesson.php`, `admin/certificate_settings.php`, `admin/course_form.php`, `admin/lessons.php`, `assets/js/quiz-form.js`  
Viewport: All viewports  
File: `auth/register.php:71-156`; `auth/login.php:35-36`; `includes/layout.php:140, 160`; `lesson.php:114, 139, 167-173, 208, 486-524, 1136-1150`; `admin/certificate_settings.php:395, 430, 464-542`; `admin/course_form.php:212, 227`; `admin/lessons.php:331-335`; `assets/js/quiz-form.js:7, 26-29, 60-62`  
Evidence: Runtime DOM audit (`runtime-summary.txt:48, 60, 76, 112`) + source audit:  
- `auth/register.php` has **0 `<main>`, 0 `<header>`, 0 `<footer>`, and no skip link**. `auth/login.php` has no skip link.  
- `includes/layout.php:140`: `<nav class="site-header-nav">` lacks `aria-label`; line 160 chevron `<svg>` lacks `aria-hidden="true"`.  
- `admin/certificate_settings.php:464-542`: **All 8 Inspector `<label>` elements lack `for="..."`** (`#elem-text`, `#elem-size`, `#elem-background-height`, `#elem-rotate`, `#elem-color`, `#elem-color-hex`, `#elem-font`, `#elem-weight`), and headings jump `<h1>` (`L395`) → `<h3>` (`L430`).  
- `admin/course_form.php:212, 227`: Interactive `<details class="hc-tooltip">` is nested directly inside `<label for="...">` (invalid HTML5; clicking tooltip triggers/focuses the input).  
- `lesson.php`: Page's sole `<h1>` sits inside an unlabeled `<aside>` (`L167-173`); locked stepper `<div>` uses invalid `aria-disabled="true"`/`aria-label` (`L208`); dynamic video status & Drive countdown lack `aria-live` (`L486-524`); Play/Fullscreen buttons keep static `aria-label` contradicting dynamic visible labels (`L114, 139, 1136-1150`).  
- `admin/lessons.php:331-335`: Icon-only edit/quiz/delete controls rely solely on `title` with no `aria-label`.  
- `assets/js/quiz-form.js:60-62`: Rebuilds `[role="alert"]` content on every keystroke while another question is unanswered, spamming screen readers, and clobbers existing `aria-describedby` (`L26, 29`).  
Observed behavior: Assistive technology users face missing page landmarks, unlabeled admin inputs, contradictory media button names, silent video-gate errors, and chatty quiz alerts.  
Expected behavior: Valid landmark hierarchy (`<main>`, labeled `<nav>`, skip link) on every page; programmatic `<label for>` on every input; interactive tooltips placed outside `<label>`/`<h*>`; accurate dynamic button names and polite `aria-live` regions.  
Steps to reproduce:  
1. Run DOM landmark inspection on `/auth/register.php` and `/help.php` (verified in `runtime-audit.json`).  
2. Inspect `admin/certificate_settings.php:464-542`, `admin/course_form.php:212`, and `lesson.php:114-208, 486-524`.  
User impact: Screen-reader users cannot efficiently navigate auth/admin forms or understand video-gate errors and playback controls.  
Root cause: Incremental feature additions without a shared accessible form/modal primitive or automated HTML/a11y linting.  
Recommended fix: Wrap `register.php` in `<main>` + add skip links; add `aria-label="เมนูหลัก"` to `layout.php` `<nav>`; add explicit `for`/`id` bindings and `<h2>` headings in `certificate_settings.php`; move `render_help_tooltip()` beside (not inside) `<label>` and headings; add `role="status"`/`aria-live="polite"` and accurate button labels in `lesson.php`; add `aria-label` to icon buttons in `admin/lessons.php`; debounce/suppress `role="alert"` rebuilds during typing in `quiz-form.js`.  
Estimated effort: M (6–8 hours)  
Acceptance criteria: Automated a11y audit reports 0 unlabeled inputs, 0 invalid nested interactive controls, 0 heading skips, and 1 `<main>` landmark across all routes.  
Confidence: High (Public pages verified in Chrome CDP; learner/admin verified in source)

---

### [P1] FE-014 — Admin Responsive Breakages: 5-Item Mobile Nav Grid Mismatch, Desktop Table Overflow, and Fixed `1024×724` Canvas

Category: Responsive Design  
Location: Admin shell navbar (`admin-workspace.css`), `admin/attempts.php`, `admin/users.php`, `admin/certificate_settings.php`  
Viewport: Mobile `<= 660px`, Tablet `< 1072px`, and Desktop `1280px–1920px`  
File: `includes/layout.php:48-52`; `assets/css/admin-workspace.css:331-334`; `assets/css/app.css:1419, 1638`; `admin/attempts.php:337, 557`; `admin/users.php:295, 516`; `admin/certificate_settings.php:138-139, 392, 657`  
Evidence:  
1. `includes/layout.php:48-52` outputs **5** admin navigation links, while `admin-workspace.css:333` hardcodes `grid-template-columns: repeat(4, minmax(0, 1fr))` at `<= 660px`, forcing `"ศูนย์ช่วยเหลือ"` onto a 2nd orphan row and expanding header height past `--aw-head-offset: 124px`.  
2. `admin/attempts.php` and `admin/users.php` render inside `max-w-7xl` (`1280px` minus `64px` `lg:px-8` = **`1216px`** inner width), while `app.css:1419` (`.attempt-table-all { min-width: 1240px; }`) and `app.css:1638` (`.admin-user-list-table { min-width: 1280px; }`) exceed `1216px` — causing permanent horizontal scrollbars even on `1920×1080` monitors, and `.overflow-x-auto` containers lack `tabindex="0"` for keyboard scrolling.  
3. `admin/certificate_settings.php:138-139` pins `.a4-canvas` to `width: 1024px !important; height: 724px !important` with no CSS/JS zoom-to-fit control (unlike `certificate-export.ts` or `homepage-builder.ts`).  
Observed behavior: Misaligned mobile admin header covering anchored targets, unnecessary horizontal scroll on wide desktop tables, and cropped certificate designer canvas on laptops/tablets `< 1072px`.  
Expected behavior: Mobile admin nav adapts cleanly to 5 items (horizontal scroll strip or 5-col/menu drawer with accurate `--aw-head-offset`); desktop admin tables fit within `1216px` (or widen container) and make scroll regions keyboard-accessible; certificate designer scales visually to fit viewport while preserving `1024×724` export coordinates.  
Steps to reproduce:  
1. Inspect `admin-workspace.css:333` vs `includes/layout.php:48-52`.  
2. Compare `max-w-7xl px-8` (`1216px`) against `app.css:1419` (`1240px`) and `1638` (`1280px`).  
User impact: Degraded usability for administrators managing courses, users, and certificates on laptops, tablets, and phones.  
Root cause: Nav item #5 (Help Center) was added without updating the 4-column mobile grid; table `min-width` values exceed their container `max-width`; designer canvas lacks viewport scaling.  
Recommended fix: Update `.admin-shell-nav` at `<= 660px` to `repeat(5, minmax(0, 1fr))` or horizontal swipeable pills; reduce table `min-width` to `<= 1120px` (or stack secondary columns) and add `tabindex="0" role="region" aria-label="..."` to scroll wrappers; add a responsive scale wrapper (CSS `transform: scale()` + coordinate divisor) to `admin/certificate_settings.php`.  
Estimated effort: M (4–6 hours)  
Acceptance criteria: Zero orphan nav row on 375px admin header; zero horizontal scroll on `admin/users.php` and `admin/attempts.php` at `1440px`; certificate designer fully visible at `1024px`.  
Confidence: High (Verified mathematically in source; runtime visual verification pending admin credentials)

---

### [P1] FE-015 — Excel Question Import Validates Filename Extension Only Without MIME or Size Check

Category: Frontend Security & Reliability (Upload Boundary)  
Location: `admin/questions.php` (Excel upload handler)  
Viewport: All viewports  
File: `admin/questions.php:102-110`  
Evidence: `admin/questions.php:106` validates only `strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) !== 'xlsx'` with no `mime_content_type()` check and no file size limit (unlike `uploaded_quiz_json()` right below at `L150-174`, which enforces both a 2 MB limit and `mime_content_type()`). Violates `SKILL.md` rule: *"Validate uploaded files by MIME type, not only by extension."*  
Observed behavior: Arbitrary renamed/oversized files with `.xlsx` extension are passed directly into `import_questions_from_excel()` / `ZipArchive`.  
Expected behavior: Validate real MIME type (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` / `application/zip`) via `finfo`/`mime_content_type()` and enforce a strict max file size (e.g., 5 MB) before opening.  
Steps to reproduce:  
1. Inspect `admin/questions.php:102-110` vs `150-174`.  
User impact: Risk of parser crashes, memory exhaustion from oversized uploads, or spoofed file processing.  
Root cause: Omitted MIME/size guard in the Excel branch when JSON upload hardening was added.  
Recommended fix: Enforce upload error check, `<= 5 MB` size cap, and `mime_content_type()` allowlist (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `application/zip`, `application/octet-stream` verified as valid ZIP/XLSX).  
Estimated effort: S (1 hour)  
Acceptance criteria: Non-XLSX files renamed to `.xlsx` and oversized files are rejected cleanly with a user-friendly flash message.  
Confidence: High (Verified in source)

---

## 12. Medium-Priority Findings (P2)

### [P2] FE-016 — Severe Design System Fragmentation Across 10 Parallel Token Systems and Incompatible Page Shells

Category: Visual Design & Design System Consistency  
Location: Global shell (`includes/homepage_view.php` vs `includes/layout.php`), Auth (`auth/login.php` vs `auth/register.php`), Admin (`admin/certificate_settings.php`, `admin/homepage.php`, `admin/help_center.php`)  
Viewport: All viewports  
File: `assets/css/homepage.css:2-22`; `assets/css/app.css:5923-5941, 6456-6500`; `assets/css/sign-in.css:1-13`; `assets/css/admin-workspace.css:1-13`; `assets/css/homepage-builder.css:1-12`; `assets/css/help-center.css:9-26`; `assets/css/help-center-admin.css:1-13`; `assets/css/course-form.css:1-13`; `auth/register.php:63-83`; `admin/certificate_settings.php:120-388`  
Evidence: Visually confirmed in `index-1440x900-full.png` vs `help-index-1440x900-full.png` and `login-general-1440x900.png` vs `register-1440x900.png`. Ten distinct token sets define **8+ different primary teal hex values** (`#0F766E`, `#086354`, `#0b6b60`, `#0b675e`, `#096759`, `#0b645a`, `#006b63`, `#0e665e`, `#0a6159`). `help-center-admin.css` and `help-center.css` reuse identical `--hc-*` variable names with different hex values. `app.css:5992-6004` mutates Tailwind `.rounded-lg` (`8px→12px !important`) and `.rounded-xl` (`12px→18px !important`).  
Observed behavior: Clicking `"วิธีใช้งาน"` from the clean white/teal homepage drops the user into a legacy navy-to-cyan-to-lime gradient header/footer; clicking `"สมัครสมาชิก"` from the modern split-card sign-in page drops the user into a full-bleed blue-lime gradient card with grid lines and borderless grey inputs; opening `admin/certificate_settings.php` renders a dark slate IDE under a light-mode header.  
Expected behavior: One shared primitive/semantic token file (`tokens.css`) imported across all surfaces, unified public header/footer, and consistent `sign-in.css` styling shared by both `auth/login.php` and `auth/register.php`.  
Steps to reproduce:  
1. Navigate `/index.php` → `/help.php` and compare top/bottom chrome.  
2. Navigate `/auth/login.php` → `/auth/register.php` and compare card, inputs, and background.  
User impact: Erodes brand polish and perceived trustworthiness, making core journeys feel stitched together from separate sites.  
Root cause: Each newer feature introduced a standalone stylesheet without retiring legacy `app.css` shells or sharing a central token file.  
Recommended fix: Create a lightweight `assets/css/tokens.css` (brand palette, neutral ink/surface/border, radius, spacing, focus ring), migrate `auth/register.php` onto `sign-in.css`, unify `includes/layout.php` public chrome with `homepage.css` visual language, and consolidate breakpoints to 4 standard tiers (`480`, `768`, `1024`, `1280`).  
Estimated effort: L (2–4 days)  
Acceptance criteria: Consistent header/footer, brand teal, input styling, and radius scale across `index.php`, `help.php`, `auth/login.php`, `auth/register.php`, and learner pages.  
Confidence: High (Verified visually and in source)

---

### [P2] FE-017 — Floating Mid-Screen Footer on Short Pages and Dead-End 404 Screens

Category: Visual Design & UX/Navigation  
Location: `includes/layout.php`, `certificate_view.php`, `shared_quiz.php`, `install.php`  
Viewport: Desktop (`1280×800`, `1440×900`, `1920×1080`, `2560×1440`)  
File: `includes/layout.php:126, 226, 255`; `certificate_view.php:16-30`; `shared_quiz.php:18-32`  
Evidence: Visually confirmed in `frontend-audit/screenshots/certificate-404-1440x900.png`, `shared-quiz-404-1440x900.png`, and `install-1440x900.png`.  
Observed behavior: `body` (`layout.php:126`) has `min-h-screen` without `flex flex-col`, and `<main>` lacks `flex-1`. On short pages, the dark gradient `<footer>` floats horizontally across the middle of the viewport with ~400px of blank background beneath it. Furthermore, `certificate_view.php` 404 (`"ไม่พบเกียรติบัตรนี้"`) and `shared_quiz.php` 404 (`"ไม่พบแบบทดสอบนี้"`) provide **zero CTA/button** to navigate back to `index.php` or `help.php`.  
Expected behavior: Footer stays anchored to the bottom of the viewport on short pages; every 404/error state includes a clear primary recovery link (`กลับหน้าหลัก` / `ศูนย์ช่วยเหลือ`).  
Steps to reproduce:  
1. Open `/certificate_view.php?code=INVALID` or `/shared_quiz.php?share=INVALID` at `1440×900`.  
User impact: Error pages look unfinished and trap users arriving from mistyped QR codes or links without a clear next step.  
Root cause: Missing sticky-footer flex wrapper on `body` in `layout.php` and omitted recovery buttons in 404 templates.  
Recommended fix: Add `flex flex-col` to `<body>` (`layout.php:126`) and `flex-1` to `<main>` (`layout.php:226`); add a primary `"กลับหน้าเรียน"` button to `certificate_view.php:25` and `shared_quiz.php:27` (matching `help.php:87`).  
Estimated effort: S (30–60 minutes)  
Acceptance criteria: Footer sits flush at viewport bottom on all short pages; all 404 states offer an immediate recovery link.  
Confidence: High (Verified visually in 3 screenshots)

---

### [P2] FE-018 — Thai Typography Issues: `Anuphan` Weight Ceiling (`100–700`), Tight `line-height` Clipping Risks, Negative `letter-spacing`, and Redundant Google Fonts

Category: Typography & Performance  
Location: Global typography (`type.css`, `layout.php`, `homepage.css`, `help-center.css`, `admin-workspace.css`, `sign-in.css`, `app.css`)  
Viewport: All viewports  
File: `assets/css/type.css:6, 16, 26, 36`; `includes/layout.php:116-118`; `auth/register.php:64-66`; `assets/css/homepage.css:50, 90, 182-190, 247`; `assets/css/help-center.css:108-109, 124-125, 663`; `assets/css/admin-workspace.css:151, 200, 248, 334`; `assets/css/app.css` (147× `750–900` weights, 39× `line-height < 1.3`, 16× non-zero `letter-spacing`)  
Evidence: `type.css` declares `font-weight: 100 700`, yet stylesheets and Tailwind (`font-extrabold`/`font-black`) request weights `750`, `800`, and `900` over 180 times, forcing faux-bold synthesis or clamping. `help-center.css:663` forces `line-height: 1 !important` on Thai nav links; `homepage.css:182-190` pairs `line-height: 1.23` with `-webkit-line-clamp: 2; overflow: hidden` on Thai hero headings; `help-center.css:109, 125` and `app.css` apply negative/positive `letter-spacing` to Thai text (degrading combining vowel/tone alignment). Meanwhile, `layout.php:118` and `register.php:66` load external Google Fonts `Noto Sans Thai` unconditionally even though self-hosted `Anuphan` is first in the stack and already covers Thai + Latin.  
Observed behavior: Subtle faux-bold softening on Thai headings, high risk of upper tone mark (`่ ้ ๊ ๋`) or lower vowel (`ุ ู`) clipping in clamped headings/nav pills, and unnecessary external Google Fonts network requests on every `layout.php` page.  
Expected behavior: Cap weights cleanly at `700` (matching Anuphan's actual weight axis), enforce `line-height >= 1.35` on headings and `>= 1.55` on Thai body/clamped lines, set `letter-spacing: 0` on Thai text, and drop redundant external `Noto Sans Thai` requests where `Anuphan` is active.  
Steps to reproduce:  
1. Inspect `assets/css/type.css` weight range vs computed `fontWeight: 800` on `h1`/`h2` in `runtime-summary.txt`.  
2. Check DevTools Network on `/help.php` for external `fonts.googleapis.com` request while `Anuphan` renders all text.  
User impact: Reduced Thai typographic crispness, diacritic clipping risk on tall Thai words, and avoidable third-party font dependency.  
Root cause: Uncoordinated font-weight tokens (`font-extrabold` from Tailwind default) and Latin-centric `line-height`/`letter-spacing` values applied to Thai script.  
Recommended fix: Standardize bold headings to `font-weight: 700` (or add a native `800` font if needed), raise `line-height` to `>= 1.35` on clamped/heading Thai rules (remove `line-height: 1 !important`), reset `letter-spacing: 0` on Thai headings/labels, and remove unused Google Fonts links from `layout.php`/`register.php`.  
Estimated effort: M (3–4 hours)  
Acceptance criteria: Zero `line-height < 1.3` on Thai UI elements; zero non-zero `letter-spacing` on Thai copy; zero redundant Google Fonts requests when `Anuphan` is selected.  
Confidence: High (Verified in runtime telemetry and source)

---

### [P2] FE-019 — Mobile UX Regressions: Sidebar-First Help Articles, Hidden Mobile Hero CTAs, and 320px Cramping

Category: Responsive Design & UX  
Location: `help.php` article mobile layout (`help-center.css`), `index.php` mobile layout (`homepage.css`)  
Viewport: `320×568`, `375×812`, `390×844`  
File: `assets/css/help-center.css:845-851`; `assets/css/homepage.css:204, 466, 475, 480, 483`  
Evidence: Visually confirmed in `help-article-375x812-viewport.png`, `index-375x812-full.png`, and `index-320x568-viewport.png`.  
Observed behavior:  
1. On mobile (`<= 680px`), `help-center.css:849` sets `.hc-reader-side { grid-row: 1; }`, pushing the `"ดาวน์โหลด PDF / เปิดฉบับสำหรับพิมพ์"` card **above** the article title and body (and inverting DOM vs visual focus order).  
2. On mobile (`<= 420px` / `<= 700px`), `homepage.css:483` hides `.nh-welcome-action` (`สำรวจหลักสูตร`) and `L475` hides `.nh-section-resume .nh-empty-inline .nh-button` (`ดูหลักสูตร`), leaving the mobile hero with no CTA.  
3. At `320×568`, `.nh-brand strong` wraps onto 5 stacked header lines (`L480`), `.nh-stats-list` stays 3 columns (`L204`) squeezing Thai labels onto 3 lines, and bottom-nav `"ความคืบหน้า"` wraps onto 2 lines (`ความคืบ / หน้า`).  
Expected behavior: Mobile Help articles display title and content first with download actions compactly below (or as a slim action strip under the title); mobile hero retains a clear CTA; `320px` header hides tagline or uses compact sizing, stacks stats cleanly, and keeps bottom-nav labels single-line.  
Steps to reproduce:  
1. Open `/help.php?article=student-sign-in` at `375×812`.  
2. Open `/index.php` at `320×568` and `375×812`.  
User impact: Mobile users must scroll past download chrome before reading Help articles, lose the main homepage CTA above the fold, and encounter cramped typography on 320px phones.  
Root cause: Intentional `grid-row: 1` and `display: none` mobile overrides plus fixed 3-column stat grid.  
Recommended fix: Remove `grid-row: 1` from `.hc-reader-side` (place download bar below the article or inside article header); keep `.nh-welcome-action` visible on mobile; at `<= 360px`, hide `.nh-brand strong + span` tagline, set `.nh-nav-bottom a` `font-size: .75rem; white-space: nowrap`, and collapse `.nh-stats-list` to 1 column or compact horizontal chips.  
Estimated effort: S (2–3 hours)  
Acceptance criteria: Mobile Help article renders `<h1>` above the fold; mobile hero displays CTA; `320px` header stays `<= 2` lines and bottom nav stays 1 line.  
Confidence: High (Verified visually in 3 screenshots)

---

### [P2] FE-020 — Global `html, body { overflow-x: hidden }` Masks Overflow Bugs and Breaks `position: sticky`

Category: Responsive Design & CSS Architecture  
Location: Global stylesheet `assets/css/app.css`  
Viewport: All viewports  
File: `assets/css/app.css:6-10`; `assets/css/admin-workspace.css:12`; `assets/css/help-center.css:486-487`  
Evidence: `app.css:6-10` declares `html, body { max-width: 100%; overflow-x: hidden; }`. While `admin-workspace.css:12` attempted a partial workaround (`body.admin-area { overflow-x: clip; }`), `html` remains `overflow-x: hidden` everywhere, and `body.public-area` remains `overflow-x: hidden`, breaking `position: sticky` on descendants such as `.hc-reader-side` (`help-center.css:486-487`) and masking actual child overflow rather than fixing it.  
Observed behavior: Sticky sidebars on public `app.css` pages fail to stick when scrolling, and genuine horizontal overflow regressions can go unnoticed.  
Expected behavior: Use `overflow-x: clip` (only where truly needed on specific decorative wrappers) instead of `overflow-x: hidden` on `html, body`, and fix overflow causes at the component level.  
Steps to reproduce:  
1. Open a long Help Center article at `1440×900` and scroll — inspect `.hc-reader-side` sticky behavior vs `html, body` computed `overflow-x: hidden`.  
User impact: Sticky navigation/download sidebars stop following the reader on long articles/lessons.  
Root cause: Blanket `overflow-x: hidden` safety net added at the top of `app.css`.  
Recommended fix: Change `html, body` overflow rule in `app.css:6-10` to `overflow-x: clip` (or remove it and clip only full-bleed decorative pseudo-elements).  
Estimated effort: S (1 hour)  
Acceptance criteria: `.hc-reader-side` and sticky headers stick reliably during vertical scroll across Chrome, Firefox, and Safari with `0px` horizontal overflow.  
Confidence: High (Verified in source)

---

### [P2] FE-021 — Massive Inline Script Monoliths, Untyped `quiz-form.js` Null Crashes, Global Leaks, and Duplicate Event Listeners

Category: Code Quality & Component Architecture  
Location: `lesson.php`, `admin/certificate_settings.php`, `admin/lessons.php`, `assets/js/quiz-form.js`, `assets/ts/homepage-builder.ts`, `includes/layout.php` + `assets/ts/help-center.ts`  
Viewport: All viewports  
File: `lesson.php:539-1807` (1,269 lines inline JS); `admin/certificate_settings.php:120-388, 667-1552` (268 lines inline CSS + 886 lines inline JS); `admin/lessons.php:609-982` (374 lines inline JS); `assets/js/quiz-form.js:3-7, 44, 63`; `assets/ts/homepage-builder.ts:1-12`; `includes/layout.php:303-315` vs `assets/ts/help-center.ts:119-138`  
Evidence:  
- Over **2,600 lines** of complex UI logic live inline inside PHP templates, uncached per request, unminified, and outside `tsc --strict`.  
- `assets/js/quiz-form.js` has no `.ts` source, no `"use strict"`, and lacks null checks on `notice`/`list` (throwing `TypeError` if `[data-quiz-notice]` or `[data-quiz-missing]` is omitted).  
- `assets/ts/homepage-builder.ts:1-12` leaks 12 top-level `const` bindings into the global script scope (`"module": "none"`).  
- `includes/layout.php:303-315` and `assets/ts/help-center.ts:119-138` BOTH attach identical global `click` and `Escape` listeners for `details[data-hc-popover]`, firing twice on `help.php`.  
- `<details>` dismiss, QR share dialogs (`admin/index.php` vs `admin/questions.php`), and `html2canvas`/`jsPDF` export pipelines are duplicated 2–3× across the codebase.  
Observed behavior: Higher maintenance burden, uncached per-page HTML bloat (~51 KB inline JS on `lesson.php` even for non-video lessons), duplicate listeners executing at runtime, and fragile untyped quiz validation.  
Expected behavior: Extract inline scripts into versioned, strict TypeScript modules under `assets/ts/` wrapped in IIFEs, deduplicate shared utilities (popover dismiss, QR modal, PDF export), and convert `quiz-form.js` to strict TS with null guards.  
Steps to reproduce:  
1. Inspect `lesson.php:539-1807`, `admin/certificate_settings.php:667-1552`, `assets/js/quiz-form.js`, and `assets/ts/homepage-builder.ts:1-12`.  
User impact: Slower repeat page loads (no browser JS caching), higher bug regression rate, and risk of runtime collisions/crashes.  
Root cause: Legacy PHP-first implementation evolved alongside newer TypeScript modules without migrating older pages.  
Recommended fix: Wrap `homepage-builder.ts` in an IIFE; remove duplicate popover listeners from `help-center.ts` or `layout.php`; migrate `quiz-form.js` to `assets/ts/quiz-form.ts`; incrementally extract `lesson.php` player and `certificate_settings.php` designer scripts into `assets/ts/`.  
Estimated effort: L (2–4 days)  
Acceptance criteria: `tsc --noEmit` covers quiz validation and extracted player/designer modules; zero duplicate global popover listeners; `lesson.php` only loads video JS on video/Drive items.  
Confidence: High (Verified in source)

---

### [P2] FE-022 — Misleading Password Strength Meter (`register.php`), Wrong Summary Link (`lesson.php:532`), and Missing Double-Submit Protection

Category: Functional Correctness & UI States  
Location: `auth/register.php`, `lesson.php`, `result.php`, `auth/profile.php`, `assets/js/quiz-form.js`, `assets/ts/help-center-editor.ts`, `assets/ts/course-cover-preview.ts`  
Viewport: All viewports  
File: `auth/register.php:121-130, 159-174`; `lesson.php:531-532, 794-811`; `result.php:89-92`; `auth/profile.php:110, 149`; `assets/ts/help-center-editor.ts:130-143`; `assets/ts/course-cover-preview.ts:52, 67-82`  
Evidence: Live Chrome interactive test (`runtime-summary.txt:188-225`) confirmed: typing `"1234"` (4 chars, violates `minlength="6"`) into `#reg-password` displays `"อ่อน"` (score 1) instead of minimum-length guidance, while weak `"abcdef1234"` jumps straight to `"แข็งแรง"` (3/3). In source: `lesson.php:532` renders `"ดูสรุปผลการเรียน"` pointing to `lesson.php` instead of `result.php`; `lesson.php:794, 811` re-enables the Drive complete button right before auto-submitting; quiz, retake, profile, and admin forms lack double-submit button disabling; `help-center-editor.ts:130-143` silently hides preview for invalid/oversized images with no error while setting `alt.required = true`.  
Observed behavior: Misleading validation cues, dead/wrong next-step link after completing a non-video final lesson, silent file rejection in Help CMS, and duplicate POST submissions on double-click.  
Expected behavior: Strength meter only scores passwords meeting `>= 6` chars and explicitly reports too-short passwords; final lesson summary link targets `result.php`; submit buttons disable with loading text on submission; invalid uploads display clear inline errors.  
Steps to reproduce:  
1. Open `/auth/register.php` and type `"1234"` then `"abcdef1234"` into `#reg-password`.  
2. Inspect `lesson.php:531-532` and `assets/ts/help-center-editor.ts:130-143`.  
User impact: Confusing registration feedback, extra clicks/loops at course completion, and accidental duplicate form submissions.  
Root cause: Additive score bug (`/\d/` scored even when `len < 6`), copy-paste route typo in `lesson.php:532`, and omitted form submission locks.  
Recommended fix: Gate `checkStrength()` on `len < 6` (`"ต้องมีอย่างน้อย 6 ตัวอักษร"`), require 3 character classes for `"แข็งแรง"`, fix `lesson.php:532` to `attempt_url('result.php', $attempt)`, add submit-button disable guards on POST forms, and surface explicit error messages on invalid image upload in `help-center-editor.ts` & `course-cover-preview.ts`.  
Estimated effort: M (3–4 hours)  
Acceptance criteria: `1234` shows minimum-length error; final lesson summary button opens `result.php`; double-clicking any submit button sends only one request.  
Confidence: High (Register strength meter verified live; others verified in source)

---

### [P2] FE-023 — Touch Targets Below WCAG 2.2 AA (`24×24 px`) and Mobile Ergonomics (`44×44 px`)

Category: Accessibility (WCAG 2.5.8 Target Size Minimum) & Mobile UX  
Location: Public header/footer links, `auth/login.php`, `auth/register.php`, `help.php`, `lesson.php` locked video bar, `admin/homepage.php` reorder controls  
Viewport: Mobile (`320px–430px`) & Desktop  
File: `assets/css/help-center.css:420, 658-659, 696, 755, 855`; `assets/css/app.css:8371, 8399-8423, 8746, 8764`; `assets/css/homepage-builder.css:264-270, 358`; `includes/layout.php:259`; `auth/login.php:123`; `auth/register.php:145, 153`; `includes/quiz_form.php:64`  
Evidence: Live Chrome measurements (`runtime-summary.txt:32, 50, 62, 78, 125, 136`):  
- **Below `24×24 px` (WCAG 2.2 AA 2.5.8 risk when not inline-sentence):** `login.php` `"สมัครสมาชิก"` (`75×18 px`), `register.php` `"← กลับหน้าหลัก"` (`90×18 px`, standalone block link!), `help.php` breadcrumbs (`53×23 px`, `79×23 px`), `help.php` FAQ `"เปิดคำตอบและดาวน์โหลด PDF"` (`198×20 px`), `layout.php` footer link (`147×20 px`).  
- **Below `44×44 px` mobile ergonomics:** Homepage mobile header `"วิธีใช้งาน"` (`40×40 px`) and `"เข้าสู่ระบบ"` (`102×40 px`); footer pills (`36 px` height); `layout.php` navbar links forced to `38 px` height by `help-center.css:658`; locked video buttons `36–38 px` and scrubber `28 px` (`app.css:8371, 8423`); `homepage-builder.css` drag handle `~26 px` wide.  
Observed behavior: Standalone navigation links and mobile action controls have cramped tap areas (`18–40 px` height).  
Expected behavior: All standalone interactive controls must meet at least `24×24 px` (WCAG 2.2 AA) and ideally `>= 44×44 px` on touch viewports.  
Steps to reproduce:  
1. Measure bounding rects on `/auth/register.php`, `/help.php`, and `/index.php` at `375×812`.  
User impact: Increased mis-taps on smartphones, especially for older adult learners (a core SENA lifelong-learning demographic).  
Root cause: Bare inline `<a>` elements without vertical padding and compact `36–40px` heights overriding the `44px` standard.  
Recommended fix: Give standalone links (`sign-in-home`, footer links, breadcrumbs, FAQ PDF links) `display: inline-flex; align-items: center; min-height: 44px` (or `>= 28–36px` with padding/gap); restore `min-height: 44px` on mobile header buttons, video controls, and drag handles.  
Estimated effort: S (2–3 hours)  
Acceptance criteria: Zero standalone interactive controls `< 24×24 px`; primary mobile buttons and video controls `>= 44×44 px`.  
Confidence: High (Measured live in Chrome CDP + source CSS)

---

### [P2] FE-024 — Missing Public SEO Metadata (`description`, OG, Canonical, `robots.txt`, `sitemap.xml`) and Missing `noindex` on Public Certificate PII

Category: Technical SEO & Privacy  
Location: All public HTML `<head>` templates (`includes/homepage_view.php`, `includes/layout.php`, `auth/login.php`, `auth/register.php`, `certificate_view.php`) and project root  
Viewport: All viewports  
File: `includes/homepage_view.php:648-665`; `includes/layout.php:108-125`; `certificate_view.php:51`; project root (missing `robots.txt`, `sitemap.xml`)  
Evidence: Live Chrome DOM audit (`runtime-summary.txt:119, 313-314`): `metaDescription: null`, `canonical: null`, `ogTags: []`, `twitterTags: []`, `jsonLd: 0` on `/index.php`, `/help.php`, `/auth/login.php`, `/auth/register.php`. No `robots.txt` or `sitemap.xml` exist in the repository. Conversely, `certificate_view.php:51` puts the learner's full name in `<title>เกียรติบัตร {learner_name} | SENA Learning</title>` with **no `<meta name="robots" content="noindex, nofollow">`**.  
Observed behavior: Sharing `/index.php` or `/help.php` on LINE/Facebook produces blank/unformatted link previews without description or image; search engines lack crawl directives and could index individual learners' public certificate URLs (exposing full names).  
Expected behavior: Public landing/help pages emit `<meta name="description">`, `<link rel="canonical">`, Open Graph (`og:title`, `og:description`, `og:image`, `og:type`), plus `robots.txt` disallowing `/admin/`, `/auth/`, `/storage/`, `/install.php`, `/certificate_view.php`, and `certificate_view.php` / `auth/*` / `admin/*` emit `<meta name="robots" content="noindex">`.  
Steps to reproduce:  
1. Inspect `<head>` of `/index.php`, `/help.php`, and `certificate_view.php`.  
2. Check repository root for `robots.txt` and `sitemap.xml`.  
User impact: Poor LINE/social link sharing previews (critical in Thai education communities) and avoidable search-engine indexing of learner names on certificate verification pages.  
Root cause: Head templates only emit `<title>`, `viewport`, and favicon links.  
Recommended fix: Add optional `$meta` array (`description`, `canonical`, `ogImage`, `noindex`) to `render_header()` and `render_learning_homepage()`; add `noindex` on `certificate_view.php`, `shared_quiz.php`, `auth/*`, and `admin/*`; add a clean `robots.txt` and `sitemap.xml` (covering `index.php` and `help.php`).  
Estimated effort: S (2–3 hours)  
Acceptance criteria: `/index.php` and `/help.php` pass Open Graph & meta-description inspection; `certificate_view.php` emits `noindex`; `robots.txt` returns `200 text/plain`.  
Confidence: High (Verified live in Chrome CDP)

---

### [P2] FE-025 — Missing HTTP Security Headers Across Most Routes and Attempt Bearer Tokens in Query Strings

Category: Frontend Security & Reliability  
Location: Global PHP entry points (`includes/layout.php`, `includes/homepage_view.php`, `auth/*`, `admin/*`, `api/*`) and `attempt_url()` (`includes/helpers.php:415-423`)  
Viewport: All viewports  
File: `includes/helpers.php:415-423`; `includes/layout.php:93-125`; `lesson.php:736`; `help.php:9-11`; `admin/homepage_preview.php`  
Evidence: Live HTTP header probe (`runtime-summary.txt:296-314`): `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, and `Referrer-Policy` are all `null` on `/index.php`, `/auth/*`, `/admin/*`, `/lesson.php`, `/certificate_view.php`, and `/api/student_courses.php` (only `help.php` sends `X-Content-Type-Options` & `Referrer-Policy`, and only `homepage_preview.php` sends `X-Frame-Options`/`CSP`). Additionally, `attempt_url()` puts `token=<access_token>` in URL query strings and embeds it via `json_encode(..., JSON_UNESCAPED_SLASHES)` (without `JSON_HEX_TAG`) at `lesson.php:736`.  
Observed behavior: Application lacks clickjacking (`X-Frame-Options` / `frame-ancestors`), MIME-sniffing (`X-Content-Type-Options: nosniff`), and referrer protection across core routes; learner attempt tokens accumulate in browser history, proxies, and server access logs.  
Expected behavior: Centralized security headers emitted from bootstrap (`X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, `X-Frame-Options: SAMEORIGIN`, and phased `Content-Security-Policy`); session-bound attempts should rely on server session/POST body rather than URL query tokens where feasible.  
Steps to reproduce:  
1. Run `curl -I http://127.0.0.1:8018/index.php` and `/auth/login.php`.  
2. Observe missing security headers.  
User impact: Increased exposure to clickjacking, MIME confusion, and accidental credential leakage via shared URLs or referrers.  
Root cause: Security headers were added ad-hoc to individual newer routes (`help.php`, `homepage_preview.php`) instead of a shared helper in `includes/helpers.php`.  
Recommended fix: Send baseline security headers centrally in `includes/helpers.php` (before output); add `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` to all inline PHP `json_encode` script injections; plan long-term migration of attempt tokens out of GET query strings for signed-in sessions.  
Estimated effort: M (3–5 hours for headers + JSON flags; L for token migration)  
Acceptance criteria: Every HTML/API response includes `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, and `X-Frame-Options: SAMEORIGIN` (except intentionally embeddable endpoints if any).  
Confidence: High (Verified via live HTTP header inspection)

---

### [P2] FE-026 — Admin Workflow Friction: Unsaved-Change Loss, No Undo, Filter Reset on Edit, and Deprecated `execCommand()`

Category: UX, Browser Compatibility & Admin Experience  
Location: `admin/certificate_settings.php`, `admin/users.php`, `admin/homepage.php`, `assets/ts/help-center-editor.ts`  
Viewport: All viewports  
File: `admin/certificate_settings.php:414, 1317-1342`; `admin/users.php:53, 335, 524, 559`; `admin/homepage.php:249`; `assets/ts/homepage-builder.ts:18-28`; `assets/ts/help-center-editor.ts:15, 41-53`  
Evidence:  
- `admin/certificate_settings.php:414`: `<select id="course_id" onchange="window.location.href='?course_id=' + this.value">` immediately navigates away and destroys unsaved layout edits with zero dirty check; deleting a custom element (`L1317-1342`) has no confirmation and no Undo.  
- `admin/users.php:53`: Inline display-name/password-reset actions redirect to bare `users.php`, wiping active `?q=...&type=...&page=...` filters.  
- `admin/homepage.php:249` publishes live homepage immediately on one click with no confirmation, and `homepage-builder.ts` lacks a `beforeunload` warning despite tracking dirty state (`"มีการเปลี่ยนแปลงที่ยังไม่บันทึก"`).  
- `assets/ts/help-center-editor.ts` uses deprecated `document.execCommand()` (`L49, 52, 83`), unguarded `queryCommandState()`, and blocking `window.prompt()` (`L42`) which silently fails when no text is selected.  
Observed behavior: Admins risk losing painstaking certificate/homepage edits, lose search context while moderating user lists, and face browser-inconsistent rich-text link insertion.  
Expected behavior: Dirty-state guards on course/page navigation, Undo or confirmation on element delete/publish, preserved query params after inline row updates, and non-blocking link popover in Help CMS.  
Steps to reproduce:  
1. Inspect `admin/certificate_settings.php:414`, `admin/users.php:53`, and `assets/ts/help-center-editor.ts:41-53`.  
User impact: Frustrating rework and accidental live-site publishes for staff administrators.  
Root cause: Native inline `onchange` redirects, hardcoded redirects without query preservation, and legacy `contenteditable` editor APIs.  
Recommended fix: Track `isDirty` in `certificate_settings.php` and `homepage-builder.ts` (`beforeunload` + confirm on course switch); preserve current filter query string via hidden inputs on `admin/users.php` redirects; add confirmation `<details>` on live homepage publish; replace `window.prompt()` with an inline link input and guard empty selection in `help-center-editor.ts`.  
Estimated effort: M (5–8 hours)  
Acceptance criteria: Switching courses with unsaved changes prompts first; editing a filtered user preserves search/page state; inserting a link with empty selection inserts link text or displays clear guidance.  
Confidence: High (Verified in source)

---

### [P2] FE-027 — `prefers-reduced-motion` Gap on Homepage, Mid-Body Stylesheets/Scripts, and Tailwind Content Glob Gaps

Category: Motion, Performance & Build Quality  
Location: `assets/css/help-center.css`, `tailwind.config.cjs`, `includes/certificate_page.php`, `admin/course_form.php`, `admin/homepage.php`, `admin/help_center.php`, `admin/certificate_settings.php`  
Viewport: All viewports  
File: `assets/css/help-center.css:162-825`; `tailwind.config.cjs:2-6`; `includes/certificate_page.php:35`; `admin/course_form.php:175`; `admin/homepage.php:73-74`; `admin/help_center.php:145`; `admin/certificate_settings.php:116-118`  
Evidence:  
1. `help-center.css` defines 18 CSS transitions (including `translateY(-2px)`/`translateX(2px)`) with only one narrow `prefers-reduced-motion: no-preference` block (`L476`). On `index.php` (which does NOT load `app.css`), `prefers-reduced-motion: reduce` does not suppress `.hc-home-help`, `.hc-footer-pill`, or `.hc-tour` transitions.  
2. `tailwind.config.cjs:3, 5` omits `help.php` from the root glob and uses `./assets/{js,ts}/*.js` (never matching `.ts` files); `admin/homepage.php:73` loads `homepage-utilities.css` redundantly on top of `site-utilities.css`.  
3. Five routes emit `<link rel="stylesheet">` (and synchronous `<script>` in `certificate_settings.php:117-118`) inside `<body>` after `render_header()`, causing FOUC/layout shifts and invalid mid-body stylesheet placement.  
Observed behavior: Motion-sensitive users still see movement on homepage help pills/tour; mid-body CSS causes late styling flashes; Tailwind utilities added to `help.php` or `.ts` files silently fail to build.  
Expected behavior: Full `@media (prefers-reduced-motion: reduce)` block in `help-center.css`; `render_header()` accepts an optional `$extraHead` / `$stylesheets` parameter so all CSS/Google Fonts load in `<head>`; `tailwind.config.cjs` includes `help.php` and `assets/ts/*.ts`.  
Steps to reproduce:  
1. Inspect `assets/css/help-center.css` under `prefers-reduced-motion: reduce` on `/index.php`.  
2. Inspect `tailwind.config.cjs:2-6` and `includes/certificate_page.php:35`.  
User impact: Motion discomfort for reduced-motion users, FOUC on admin/certificate screens, and subtle build-time traps for developers.  
Root cause: `render_header()` lacks a head-injection hook, forcing feature routes to echo `<link>` tags in `<body>`.  
Recommended fix: Add `@media (prefers-reduced-motion: reduce)` to `help-center.css`; add optional `$headHtml` parameter to `render_header()`; fix `tailwind.config.cjs` globs; drop duplicate `homepage-utilities.css` from `admin/homepage.php:73`.  
Estimated effort: S (2–3 hours)  
Acceptance criteria: Zero transforms/transitions fire under `prefers-reduced-motion: reduce` on `index.php`; zero `<link rel="stylesheet">` inside `<body>`; `npm run build` scans `help.php` and `assets/ts/*.ts`.  
Confidence: High (Verified in source and runtime)

---

## 13. Low-Priority Findings (P3)

### [P3] FE-028 — First-Visit Guest Homepage Cognitive Overload: Blocking Auto-Tour Modal, 4 Empty Dashboard Widgets, and Placeholder Copy

Category: Visual Hierarchy, UX & Content  
Location: Homepage (`/index.php`)  
Viewport: All viewports  
File: `includes/homepage_view.php:445-619, 719-720`; `assets/ts/help-center.ts:86-92`  
Evidence: Visually verified in `index-tour-dialog-1440x900.png` and `index-1440x900-full.png`.  
Observed behavior: On first visit, `<dialog id="help-learning-tour" data-help-tour-auto>` immediately covers the homepage with a blurred backdrop before the visitor sees a single course. Once dismissed, 4 of the 7 homepage sections for a guest visitor are empty/zero personal dashboard panels (`เรียนต่อจากครั้งล่าสุด` empty, `สถิติการเรียน` `0`/`0`, `ความคืบหน้าการเรียน` `0%`, `เกียรติบัตรของฉัน` `0 ใบ`). Course #2 also displays apparent test copy (`"ทำให้ครบองค์ประกอบ"`) and Course #3 shows `0 ข้อสอบ` with spacing typo (`"เรียนรู้ด้วย ครับ"`).  
Expected behavior: Guests immediately see value proposition + course catalog above the fold, with the onboarding tour triggered on-demand (or via a subtle non-blocking prompt) and personal zero-state panels collapsed/hidden or replaced by guest-relevant guidance until a learner starts a course.  
Steps to reproduce:  
1. Open `/index.php` in a fresh incognito window (`localStorage` empty).  
User impact: Higher bounce/friction for first-time learners who just want to browse courses immediately.  
Root cause: All 7 dashboard sections render unconditionally regardless of whether the visitor has started any learning, and `render_help_tour(true)` auto-opens on first load.  
Recommended fix: Disable auto-modal popup on initial guest load (keep `"ดูขั้นตอนแนะนำ"` pill prominent) and conditionally compact/collapse personal empty-state sections (`resume`, `progress`, `certificates`) for guests with 0 attempts; clean up published course copy in CMS. *(Note: Layout prioritization is partly a UX recommendation; cleaning test course copy is a content hygiene fix.)*  
Estimated effort: S (2–3 hours)  
Acceptance criteria: First-time visitors view courses immediately without modal interruption; published courses contain complete production descriptions.  
Confidence: High (Verified visually)

---

### [P3] FE-029 — Triple Stacked Developer Credit Bars on Help Articles and Hardcoded `© 2026` Year

Category: Visual Polish & Content Consistency  
Location: `help.php` and `includes/layout.php`  
Viewport: All viewports  
File: `help.php:111, 297-300`; `includes/layout.php:257`  
Evidence: Visually verified in `frontend-audit/screenshots/help-article-1440x900-full.png` — three separate credit bars appear stacked directly above one another at the bottom of every Help article (`.hc-article-credit`, `.hc-credit-card`, and `.site-footer`). `includes/layout.php:257` hardcodes `© 2026`.  
Observed behavior: Repetitive visual clutter at the bottom of Help articles and stale copyright year once the calendar rolls over.  
Expected behavior: Show developer attribution once on screen (keep `.hc-article-credit` print/PDF-only via `.hc-print-only`, remove duplicate `.hc-credit-card` when `.site-footer` is present) and render `date('Y')` dynamically.  
Steps to reproduce:  
1. Open `/help.php?article=student-sign-in` and scroll to the bottom.  
User impact: Minor visual clutter / unprofessional repetition.  
Root cause: Separate credit elements added for PDF export, Help Center shell, and global site footer without suppressing duplicates on screen.  
Recommended fix: Hide `.hc-article-credit` on screen (show only in `@media print` and `.hc-pdf-capture`), remove `.hc-credit-card` where `render_footer()` already displays credit, and use `<?= date('Y') ?>`.  
Estimated effort: XS (30 minutes)  
Acceptance criteria: Developer credit appears once on screen in the site footer and once inside exported/printed PDFs.  
Confidence: High (Verified visually)

---

### [P3] FE-030 — Static `:first-child` Nav Active State, `object-fit: contain` Cover Letterboxing, and Truncated Mobile Student-ID Placeholder

Category: Visual Polish & Micro-UX  
Location: `assets/css/homepage.css`, `auth/login.php`  
Viewport: All viewports (placeholder truncation on `375×812` and `320×568`)  
File: `assets/css/homepage.css:104, 245`; `auth/login.php:135`  
Evidence: Visually verified in `index-1440x900-full.png` and `login-student-375x812.png`. `homepage.css:104` hardcodes `.nh-nav a:first-child` as highlighted so clicking `หลักสูตร`/`ความคืบหน้า`/`เกียรติบัตร` never updates the active pill. `homepage.css:245` uses `object-fit: contain` on `.nh-cover img` (contradicting `CONTEXT.md`'s `object-fit: cover` specification), which will letterbox non-16:9 covers over gradient backgrounds; additionally, portrait covers (Course #2) lack `object-position: center 20%`, placing the subject's head near the top edge. On `login-student-375x812.png`, placeholder `"เช่น 1234567890123 หรือ G123456789012"` clips the final `"2"` (`...G12345678901`).  
Observed behavior: Misleading permanent active nav indicator on homepage, truncated example ID on mobile student login, and potential letterboxing on uploaded non-16:9 covers.  
Expected behavior: Scroll-spy or neutral anchor styling for in-page nav links; `object-fit: cover` (with `object-position: center 25%`) on `.nh-cover img`; shorter mobile-safe placeholder (`"1234567890123 หรือ G123456789012"`).  
Steps to reproduce:  
1. Open `/auth/login.php?tab=student` at `375×812` and inspect `#citizen_id` placeholder.  
2. Click `"หลักสูตร"` in `/index.php` header and observe `"หน้าเรียน"` remains highlighted.  
User impact: Minor confusion for students checking the G-code example length on phones and minor nav/image polish gaps.  
Root cause: Static `:first-child` CSS rule, `object-fit: contain` choice, and overly long placeholder string.  
Recommended fix: Shorten `#citizen_id` placeholder (full explanation is already in `#citizen-id-help` right below), switch `.nh-cover img` to `object-fit: cover; object-position: center 25%`, and either remove static `:first-child` active pill or update `aria-current` via `IntersectionObserver`.  
Estimated effort: S (1–2 hours)  
Acceptance criteria: Full 13-character G-code example visible at `375px`; non-16:9 covers fill cards cleanly; active nav indicator accurately reflects section position.  
Confidence: High (Verified visually and in source)

---

### [P3] FE-031 — Missing Image Dimensions, Unversioned Static Assets, 250ms Permanent YouTube Polling, and Oversized Logo PNG

Category: Performance Hygiene  
Location: `includes/homepage_view.php`, `includes/layout.php`, `includes/certificate_renderer.php`, `includes/certificate_page.php`, `lesson.php`, `shared_quiz.php`, `assets/images/sena-learning-logo.png`  
Viewport: All viewports  
File: `includes/homepage_view.php:339, 655, 659`; `includes/layout.php:119`; `lesson.php:1713-1747, 1808`; `shared_quiz.php:214`; `includes/certificate_renderer.php:108, 125, 194, 257`; `includes/certificate_page.php:101`  
Evidence: Runtime network waterfall (`runtime-summary.txt:121, 127`): course cover `<img>` omits `width`/`height`; `sena-learning-logo.png` is **51.9 KB** (`256×256` PNG rendered at `36–44 px`); `type.css`, `homepage-utilities.css`, and `quiz-form.js` omit `?v=filemtime(...)` cache busting; `lesson.php:1713-1747` runs a permanent `setInterval(..., 250)` inside YouTube `onReady` that is never cleared on pause/end.  
Observed behavior: Stale browser caches after asset updates, avoidable CPU wakeups while YouTube is paused, and ~40 KB excess logo transfer on every page.  
Expected behavior: Explicit `width`/`height` on all `<img>` tags, `?v=filemtime(...)` on all local CSS/JS assets, optimized `96×96` WebP/PNG logo (`< 8 KB`), and YouTube polling interval active only during `PLAYING` state.  
Steps to reproduce:  
1. Inspect `requests` array in `frontend-audit/reports/runtime-summary.txt:127` and `lesson.php:1713-1747`.  
User impact: Minor battery/CPU overhead on mobile during paused lessons and cache-invalidation friction on deployments.  
Root cause: Minor omissions across incremental templates.  
Recommended fix: Add `?v=filemtime(...)` to `type.css`, `homepage-utilities.css`, and `quiz-form.js`; compress logo asset; add `width`/`height` attributes; start/clear YouTube polling interval inside `onStateChange`.  
Estimated effort: S (1–2 hours)  
Acceptance criteria: All local assets versioned; YouTube interval stops on `PAUSED`/`ENDED`; logo `< 10 KB`.  
Confidence: High (Verified in runtime waterfall and source)

---

### [P3] FE-032 — Conflicting Global `@media print`, Missing Certificate `<dialog>` Backdrop Dismiss, Safari < 16 `requestSubmit`, and Stray Webroot Test Files

Category: Browser Compatibility & Repository Hygiene  
Location: `assets/css/app.css`, `includes/certificate_page.php`, `assets/ts/certificate-export.ts`, `assets/ts/homepage-builder.ts`, webroot  
Viewport: All viewports  
File: `assets/css/app.css:5871-5920`; `includes/certificate_page.php:94`; `assets/ts/certificate-export.ts:291, 383`; `assets/ts/homepage-builder.ts:21`; untracked webroot files (`test_cert.php`, `test_cert2.php`, `test_gen.php`, `test_mock.php`, `test_output.html`, `output.html`, `output_dump.html`)  
Evidence:  
- `app.css:5871-5920` imposes global `@page { size: A4 landscape; margin: 0; }` on every page loading `app.css`, fighting portrait print styles in `help-center.css:876` and breaking admin table printing.  
- `<dialog data-certificate-dialog>` (`certificate_page.php:94`) lacks `closedby="any"` and backdrop click-outside close fallback (unlike `help-center.ts:60-72`).  
- `homepage-builder.ts:21` calls `editor.requestSubmit(previewSubmit)` without feature-detection (throws in Safari < 16).  
- Seven untracked local test files (`test_*.php`, `output*.html`) sit directly in `/Applications/MAMP/htdocs/sena_learning/` (gitignored, so safe from Git commits, but directly executable on local/copied MAMP webroots).  
Observed behavior: Inconsistent print orientation outside certificates, non-dismissable backdrop on certificate modal, potential old-Safari admin preview crash, and executable test scripts in local webroot.  
Expected behavior: Scope landscape `@page` rules to certificate print pages only (named `@page certificate` or certificate-only stylesheet); add backdrop-dismiss fallback to certificate dialog; guard `requestSubmit`; keep temporary test scripts outside webroot.  
Steps to reproduce:  
1. Inspect `app.css:5871-5920`, `certificate_page.php:94`, `homepage-builder.ts:21`, and root directory listing.  
User impact: Minor cross-browser and print edge-case friction.  
Root cause: Certificate-specific print rules placed in global `app.css` and inconsistent modal helpers.  
Recommended fix: Scope certificate print CSS via `certificate-view-page` / named `@page`, add backdrop dismiss to `certificate-export.ts`, feature-detect `requestSubmit`, and remove temporary `test_*.php` / `output*.html` files from local htdocs after use.  
Estimated effort: S (1–2 hours)  
Acceptance criteria: Printing `help.php` or `admin/attempts.php` defaults to clean portrait layout; clicking certificate dialog backdrop closes it cleanly.  
Confidence: High (Verified in source)

---

## 14. Visual Design Review (Phase 8 — Design Director Critique)

### What Works Well (Preserve This Identity)
- **Calm, Institutional Thai Education Aesthetic (`index-1440x900-full.png`, `login-general-1440x900.png`):** The newer SENA Learning visual direction — crisp white surfaces, whisper-soft mint-tinted canvas (`#f5f9f7`), deep authoritative teal (`#0d6c64` / `#092a33`), clean 1.75px rounded line icons, and `Anuphan` typography — feels genuinely tailored for a Thai district public learning center. It avoids generic AI SaaS clichés (no purple neon, no heavy glassmorphism, no random floating blobs).
- **Strong Help Center Structure (`help-index-1440x900-full.png`):** Clean visual hierarchy between hero search, audience split cards (Student vs General Public), 4-step visual guide, category pills, article grid, and collapsible FAQs.
- **Thoughtful Empty-Cover Fallbacks (Conceptually):** Category-coded pastel cards (mint leaf for Lifelong Learning, warm gold graduation cap for Qualification Level) communicate course taxonomy at a glance without broken image icons.

### Visual Defects & Disconnected Elements Observed in Screenshots
1. **Split-Personality Brand Experience (Objective Defect):** Moving from `index.php` (flat airy white navbar) → `help.php` (glossy navy-cyan-lime gradient navbar + matching dark gradient footer) or `auth/login.php` (modern crisp split-panel card) → `auth/register.php` (2024-style full-bleed blue-to-lime gradient with faint grid lines and glowing icon aura) breaks brand coherence completely.
2. **Broken Tablet & Zoom Header (`index-768x1024-viewport.png`, `index-844x390-landscape.png`, `index-zoom200-1440x900.png`):** The single most severe visual failure in the app — looks visibly broken and unfinished whenever width falls between `701px` and `960px`.
3. **Unanchored Mid-Screen Footer (`certificate-404-1440x900.png`, `shared-quiz-404-1440x900.png`, `install-1440x900.png`):** The heavy dark gradient footer cutting across the middle of an otherwise empty light viewport looks immediately unfinished.
4. **Triple Attribution Stack (`help-article-1440x900-full.png`):** Three credit bars stacked within ~200px undermine editorial polish.
5. **Subjective Creative Director Observations *(clearly labeled as optional creative enhancements, NOT defects)*:**
   - *Hero & Course Cover Ratio:* On `index-1440x900-full.png`, courses without uploaded photos occupy a tall `16:9` (~223px high) mostly empty pastel rectangle containing a single `50px` icon. Adding subtle typography (category watermark or course motif) or slightly tighter `16:9` / `2:1` framing for icon-only covers would raise perceived visual craft.
   - *Primary vs Secondary CTA Weight on Course Cards:* When all 3 published courses require sign-in, every card renders a quiet outline button (`เข้าสู่ระบบเพื่อเริ่มเรียน`) while the small search submit button (`ค้นหา`) carries the strongest filled teal weight in the catalog. Elevating card CTAs (or showing a clear `"เข้าสู่ระบบเพื่อเรียนฟรี"` banner once above the grid for guests) would sharpen conversion focus.

---

## 15. UX Review

- **Information Architecture:** Overall logical separation into Learner Homepage, Help Center, Auth, Curriculum Workspace, Results, Certificates, and Admin CMS. However, the **guest homepage** forces 4 zero-value personal sections (`เรียนต่อจากครั้งล่าสุด`, `สถิติการเรียน`, `ความคืบหน้าการเรียน`, `เกียรติบัตรของฉัน`) onto visitors who have not logged in yet, while the **auto-opening tour dialog** blocks exploration on arrival.
- **Navigation & Dead Ends:**
  - `certificate_view.php` 404 and `shared_quiz.php` 404 are dead ends with no recovery button.
  - `lesson.php:532` misroutes `"ดูสรุปผลการเรียน"` back to `lesson.php` instead of `result.php`.
  - Mobile Help articles prioritize `"ดาวน์โหลด PDF"` above the article itself (`help-center.css:849`), and mobile homepage hides hero/resume CTAs (`homepage.css:475, 483`).
- **Forms & Feedback:**
  - `auth/login.php` student tab excels: live 13-digit/G-code sanitization, clear `aria-describedby` help text, resilient 90-second jittered retry loop for SDL School traffic bursts (`login.php:160-202`), and accessible password eye toggle on the general tab.
  - `auth/register.php` lags behind: no password toggle, misleading strength indicator on `< 6` chars, and no Google/LINE sign-up shortcuts (forcing users back to `login.php` to use Google/LINE).
  - Admin forms in `users.php` wipe search/pagination filters on save; `certificate_settings.php` drops unsaved edits on course switch.
- **Conversion Hypotheses *(separated from observed defects; require measurement)*:**
  - *Hypothesis:* Hiding empty personal widgets and suppressing the auto-open tour modal for unauthenticated first-time guests on `index.php` should increase course-card click-through and registration start rates.
  - *Hypothesis:* Adding Google/LINE sign-up buttons on `auth/register.php` (matching `auth/login.php`) may reduce registration form drop-off for general-public learners.

---

## 16. Accessibility Review (WCAG 2.2 Level AA Target)

> **Important Note:** Automated checks in Chrome CDP were complemented with real keyboard `Tab`/`Escape` testing and full source inspection, but screen-reader voice testing (VoiceOver/NVDA) and authenticated admin/learner live DOM runs were not performed. Full WCAG 2.2 AA conformance **cannot** be claimed.

### Summary of Verified WCAG 2.2 AA Violations
| WCAG Criterion | Level | Status | Primary Evidence |
|---|---|---|---|
| **1.3.1 Info & Relationships** | A | **FAIL** | `register.php` has 0 `<main>`/`<header>`/`<footer>`; `certificate_settings.php` has 8 unassociated `<label>`s & `h1→h3` skip; `course_form.php` nests `<details>` inside `<label>`; `layout.php` `<nav>` unlabeled; `lesson.php` puts `<h1>` in `<aside>` |
| **1.4.3 Contrast (Minimum)** | AA | **FAIL** | Navbar CTA `#159750` (3.77:1); `register.php` `*` & strength labels (2.15:1–3.77:1) & `white/60` (3.01:1); placeholders `#9ca3af` (2.54:1); admin `slate-400`/`slate-500` (2.56:1–3.50:1) |
| **1.4.10 Reflow (320px / 200% Zoom)** | AA | **FAIL** | `index.php` at 200% zoom (`720px` CSS width) shatters header nav into 1-char columns and clips brand name (`index-zoom200-1440x900.png`) |
| **1.4.11 Non-Text Contrast** | AA | **FAIL** | `app.css:6006-6037` `!important` input borders (`1.33:1` light / `1.18:1` dark) & focus ring (`1.30:1`); light input borders across 6 other stylesheets (`1.30:1–1.93:1`) |
| **2.1.1 Keyboard / 2.5.7 Dragging** | A / AA | **FAIL** | `admin/lessons.php` HTML5 drag-and-drop & `admin/certificate_settings.php` canvas elements have zero keyboard/single-pointer alternatives; `.overflow-x-auto` admin tables not keyboard scrollable |
| **2.4.1 Bypass Blocks** | A | **PARTIAL** | Present on `index.php` and `layout.php`, missing on `auth/login.php` and `auth/register.php` |
| **2.4.3 Focus Order / Modal Trap** | A | **FAIL** | `admin/lessons.php` and `admin/questions.php` `<aside>` modals allow Tab behind backdrop; `help-center.css:849` visually moves sidebar above article (`grid-row: 1`) |
| **2.4.7 Focus Visible** | AA | **FAIL** | `.skip-link:focus { outline: 0; }` (`app.css:5974`, confirmed via Chrome Tab #1 on `/help.php`); `certificate_settings.php` selects strip outline with no replacement |
| **2.5.8 Target Size (Minimum)** | AA | **FAIL** | Standalone links `< 24px` tall (`register.php` `"← กลับหน้าหลัก"` `18px`, `help.php` breadcrumbs `23px`, FAQ PDF links `20px`, footer link `20px`) |
| **3.2.2 On Input** | A | **FAIL** | `certificate_settings.php:414` `#course_id` `onchange` navigates immediately (discarding unsaved work) |
| **4.1.2 Name, Role, Value** | A | **FAIL** | `lesson.php:208` `aria-disabled` on `<div>`; static Play/Fullscreen `aria-label` contradicting visible text; `admin/lessons.php:331-335` icon buttons missing `aria-label`; `questions.php:489` drawer missing `role="dialog"` |
| **4.1.3 Status Messages** | AA | **FAIL** | `lesson.php` video status & Drive countdown lack `aria-live`; `install.php` banners lack `role="status"`/`role="alert"`; `quiz-form.js` re-fires `role="alert"` on every keystroke |

### Positive Accessibility Practices Observed
- `html lang="th"` set consistently across all templates; `<meta name="viewport">` never disables zoom (`user-scalable=no` not used).
- `index.php` and `auth/login.php` have clean keyboard `Tab` focus rings (`3px solid #168778` and `2px solid #087669`), properly labeled search/filter inputs (`nh-sr-only`), `aria-current="page"` on login tabs, and accessible native `<dialog>` tour & share modals (`help-center.ts`, `admin/index.php`).
- `admin/homepage.php` implements accessible `↑`/`↓` reorder buttons with live-region announcements (`#section-announcement`).

---

## 17. Performance Measurements

> **Measurement Distinction:** All timings below are **laboratory measurements** collected locally in Headless Google Chrome (`159.0.8154.113`) against `http://127.0.0.1:8018` (zero network latency except Slow 3G test). Real-user field data (CrUX) is **Not Available**.

### Lab Metrics by Route (Desktop `1440×900` unless noted)
| Route / Condition | Reqs | Total Transfer | DOM Nodes | FCP | LCP (Element) | CLS | Primary Bottleneck |
|---|---:|---:|---:|---:|---:|---:|---|
| `/index.php` (`1440×900`) | 10 | **1,585.7 KB** | 377 | 76 ms | 92 ms (`img`) | `0.0001` | **1,366.4 KB** single cover WebP (`1672×941`) |
| `/index.php` (`320×568`) | 11 | **1,601.0 KB** | 377 | 192 ms | 240 ms (`p`) | `0.0000` | Same 1.37 MB cover + 51.9 KB PNG logo |
| `/index.php` (**Slow 3G, `390×844`**) | 10 | **1,585.7 KB** | 377 | — | **3,272 ms** | `0.0000` | **Poor LCP (> 2.5s)** caused by 1.37 MB cover & render-blocking CSS (`67 KB`) |
| `/index.php?q=zzzznotfound` | 9 | 211.0 KB | 292 | — | 36 ms | `0.0000` | Lean without cover image |
| `/auth/login.php` | 9 | 382.7 KB | 67 | — | 56 ms | `0.0002` | Loads full **198.1 KB `app.css`** + `30.9 KB` `site-utilities.css` + `28.7 KB` `help-center.css` unnecessarily! |
| `/auth/register.php` | 9 | 374.4 KB | 61 | — | 256 ms | `0.0001` | 198.1 KB `app.css` + external Google Fonts `Noto Sans Thai` |
| `/help.php` (Index) | 10 | 422.2 KB | 355 | — | 128 ms | `0.0105` | 257.7 KB combined CSS + external Google Fonts |
| `/help.php?article=student-sign-in` | 12 | **951.4 KB** | 82 | — | 60 ms | `0.0003` | **563.2 KB** eagerly loaded `html2canvas` + `jsPDF` + 257.7 KB CSS |
| `/help.php?article=...&print=1` | 10 | 387.5 KB | 77 | — | 32 ms | `0.0003` | 257.7 KB CSS |
| `/certificate_view.php` (404) | 9 | 375.1 KB | 60 | — | 40 ms | `0.0001` | 257.7 KB CSS on a 60-node error page |

### Key Asset Footprint (`frontend-audit/reports/static-asset-metrics.json`)
- **CSS Total Across Repo:** `354.0 KB` across 13 files; **`assets/css/app.css` alone is `198.1 KB` (8,970 lines, 175 `!important`, 121 dead classes)**. Even `auth/login.php` (which has its own `6.3 KB` `sign-in.css`) downloads `264 KB` of CSS (`site-utilities` + `app.css` + `help-center.css` + `sign-in.css` + `type.css`).
- **Scripts:** Compiled `assets/js/*.js` total only `51.1 KB` (very clean!), while `assets/vendor/` totals `583.1 KB` (`html2canvas` 198.7 KB, `jsPDF` 364.5 KB, `qrcode` 19.9 KB), and inline PHP `<script>` blocks add ~100+ KB uncached across `lesson.php` (1,269 lines), `admin/certificate_settings.php` (886 lines), and `admin/lessons.php` (374 lines).
- **Fonts:** Self-hosted `Anuphan` WOFF2 is lean (`19.1 KB` Thai + `35.2 KB` Latin = `54.3 KB` loaded on `index.php` with `font-display: swap`).

---

## 18. Engineering Review

- **Build & Type Safety:** `php -l` passed across all project PHP files (0 errors); `npx tsc --noEmit` passed with `"strict": true` (0 errors); all 6 `assets/ts/*.ts` files are cleanly synchronized with `assets/js/*.js`.
- **Architectural Strengths:** Strict PHP typing (`declare(strict_types=1)`), PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), centralized `e()` escaping, resilient SDL student-login rate-limit & client retry logic, shared `1024×724` certificate renderer concept, and self-hosted vendor JS / fonts.
- **Architectural Risks:**
  1. **Append-only CSS decay in `app.css`:** Three historical UI layers stacked inside one 8,970-line file with `175 !important` declarations creating invisible cascade hazards (e.g., `L6006` breaking form borders globally).
  2. **Hybrid Inline-PHP-JS vs TypeScript Split:** Newer features use strict TypeScript (`assets/ts/`), while core high-complexity views (`lesson.php`, `admin/certificate_settings.php`, `admin/lessons.php`, `quiz-form.js`) remain untyped inline/standalone JS with uncleaned timers/listeners and duplicate utilities.
  3. **Inconsistent Security Hygiene:** Newer routes (`help.php`, `shared_quiz.php`, `admin/homepage.php`) apply CSRF, sanitization, and headers rigorously, while older routes (`install.php`, `admin/lessons.php`, `lesson.php`, `result.php`, `start.php`, `admin/questions.php` Excel branch) retain dangerous gaps.
  4. **Build Config Drift:** `tailwind.config.cjs` misses `help.php` and `assets/ts/*.ts`; `admin/homepage.php` double-loads Tailwind utilities; zero automated unit, integration, or E2E test suite exists in `package.json` or PHP.

---

## 19. Edge Case Results

| Edge Case | Method | Result |
|---|---|---|
| **Extremely long Thai + English unbreakable text** (`375×812` mobile course card injection) | Live Chrome CDP (in-memory) | **PASS:** `overflowX = 0`, `h3` and `p` stayed `289px / 289px` thanks to `overflow-wrap: anywhere` and `min-width: 0`. |
| **Empty search results** (`/index.php?q=zzzznotfound`) | Live Chrome CDP | **PASS:** Clean empty state `"ไม่พบหลักสูตรที่ตรงกับตัวกรองนี้"`, count `"0 จาก 3 หลักสูตร"`, and working `"ล้างตัวกรอง"` reset link (`index-empty-filter-1440x900.png`). |
| **200% Browser Zoom** (`720×450 @ 2x`) | Live Chrome CDP | **FAIL (FE-004):** Header clips `"SENA Learnin"` and splits Thai nav labels into vertical single-character columns (`index-zoom200-1440x900.png`). |
| **Slow 3G Network** (`400 kbps`, `400 ms` RTT) | Live Chrome CDP | **FAIL (FE-012):** LCP degrades to `3,272 ms` due to 1.37 MB course cover. |
| **Invalid 4-char password in strength meter** (`"1234"`) | Live Chrome CDP (`register.php`) | **FAIL (FE-022):** Reports `"อ่อน"` (score 1) instead of `< 6` chars requirement; `"abcdef1234"` jumps to `"แข็งแรง"`. |
| **Student ID messy paste** (`1-2345-67890-12-345`, `g12-34abc567890123`) | Live Chrome CDP (`login.php?tab=student`) | **PASS:** Cleanly strips punctuation/letters to `1234567890123` and `G123456789012`. |
| **Onboarding tour navigation & Escape close** | Live Chrome CDP (`index.php`) | **PASS (interaction):** Opens at `ขั้นตอน 1 / 4`, advances to `4 / 4` (`เริ่มใช้งาน`), closes on `Escape`, and persists `'sena-learning-tour-v1'` in `localStorage`. *(UX note: auto-opening on first visit blocks homepage — FE-028).* |
| **Help Center FAQ expand/collapse all** | Live Chrome CDP (`help.php`) | **PASS:** Toggle opens all 8 `<details>` items (`aria-expanded="true"`) and collapses all 8 cleanly. |
| **Invalid URL slugs / tokens (404)** | Live Chrome CDP | **PARTIAL:** `help.php` 404 returns HTTP `404` with recovery link; `certificate_view.php` & `shared_quiz.php` return HTTP `404` but are dead ends with floating mid-screen footers (FE-017). |
| **Reduced motion / Dark mode / High contrast** | Live Chrome CDP | `help-center.css` still animates on `index.php` under `reduce` (FE-027); dark mode & high-contrast not implemented (dark mode out of scope). |
| **Offline video completion / empty `issued_at` / `offsetWidth === 0` PDF** | Source code analysis | **FAIL (FE-009, FE-011):** Unhandled hang/dead-end, strict-types `TypeError`, and infinite-loop hazard respectively. |

---

## 20. Screenshot Evidence

All 35 PNG captures are stored under `frontend-audit/screenshots/`:

- **Homepage Responsive & Special Modes:**
  - `frontend-audit/screenshots/index-1440x900-full.png` & `index-1440x900-viewport.png` (desktop composition, guest empty widgets, cover crop)
  - `frontend-audit/screenshots/index-1280x800-viewport.png`, `index-1920x1080-viewport.png`, `index-2560x1440-viewport.png` (laptop/HD/QHD scaling)
  - `frontend-audit/screenshots/index-1024x768-viewport.png` (tablet landscape — single-line header)
  - `frontend-audit/screenshots/index-768x1024-viewport.png` & `index-768x1024-full.png` (**P1 FE-004:** clipped brand + vertical character-by-character nav)
  - `frontend-audit/screenshots/index-844x390-landscape.png` (**P1 FE-004:** landscape wrapped nav)
  - `frontend-audit/screenshots/index-zoom200-1440x900.png` (**P1 FE-004:** 200% zoom header collapse)
  - `frontend-audit/screenshots/index-375x812-full.png`, `index-375x812-viewport.png`, `index-390x844-viewport.png`, `index-430x932-viewport.png` (**P2 FE-019:** hidden mobile hero CTA, lazy blank cover)
  - `frontend-audit/screenshots/index-320x568-viewport.png` & `index-320x568-full.png` (**P2 FE-019:** 5-line brand wrap, 3-col cramped stats, 2-line bottom nav)
  - `frontend-audit/screenshots/index-tour-dialog-1440x900.png` (**P3 FE-028:** first-visit blocking onboarding modal)
  - `frontend-audit/screenshots/index-empty-filter-1440x900.png` (empty search filter state)
  - `frontend-audit/screenshots/index-darkmode-1440x900.png` (`prefers-color-scheme: dark` verification)
- **Authentication:**
  - `frontend-audit/screenshots/login-general-1440x900.png` & `login-general-375x812.png` (modern `sign-in.css` layout)
  - `frontend-audit/screenshots/login-student-1440x900.png` & `login-student-375x812.png` (**P3 FE-030:** truncated mobile placeholder)
  - `frontend-audit/screenshots/register-1440x900.png` & `register-375x812.png` (**P2 FE-016:** mismatched legacy gradient/card design)
- **Help Center:**
  - `frontend-audit/screenshots/help-index-1440x900-full.png`, `help-index-1440x900-viewport.png`, `help-index-375x812-full.png`, `help-index-375x812-viewport.png` (legacy navbar contrast `#159750` & shell mismatch)
  - `frontend-audit/screenshots/help-article-1440x900-full.png` (**P3 FE-029:** triple stacked credit bars)
  - `frontend-audit/screenshots/help-article-375x812-viewport.png` (**P2 FE-019:** PDF sidebar forced above article)
  - `frontend-audit/screenshots/help-404-1440x900.png`
- **404 & System States:**
  - `frontend-audit/screenshots/certificate-404-1440x900.png` & `shared-quiz-404-1440x900.png` (**P2 FE-017:** floating mid-screen footer & dead-end 404)
  - `frontend-audit/screenshots/install-1440x900.png` (**P0 FE-001:** publicly exposed DB installer + floating footer)

---

## 21. Recommended Improvements

1. **Lock Down Security Boundaries First:** Gate `install.php`, enforce CSRF tokens on all remaining POST handlers (`admin/lessons.php`, `start.php`, `lesson.php`, `result.php`, `mark_lesson.php`), sanitize lesson HTML/embed/links + add `noreferrer`, validate certificate CSS/URI inputs, enforce MIME/size checks on Excel import, and emit baseline HTTP security headers centrally.
2. **Fix High-Visibility Responsive & Contrast Breakages:** Fix the `701–960px` homepage header collapse (`FE-004`), delete the `!important` input-border rule in `app.css:6006` (`FE-005`), restore `.skip-link:focus` outline (`FE-008`), fix `#159750` navbar CTA and form contrast (`FE-007`), and anchor the `layout.php` footer (`FE-017`).
3. **Eliminate Critical Functional & Reliability Bugs:** Fix `result.php` `100%` bug, `certificate_renderer.php` `TypeError` + `{{date}}`, `lesson.php` video sync timeouts + offline retry, `help-center.ts` `pageCuts()` zero-height guard, and `lesson.php:532` summary link.
4. **Cut Frontend Weight Dramatically:** Resize/compress course covers on upload, lazy-load `html2canvas`/`jsPDF` on click in `help-center.ts`, remove unused Google Fonts links, prune dead legacy blocks from `app.css`, and stop loading `app.css` on standalone pages like `auth/login.php`.
5. **Unify the Design System & Accessibility Primitives:** Consolidate tokens into one `tokens.css`, migrate `auth/register.php` to `sign-in.css`, harmonize `layout.php` public chrome with `homepage.css`, add keyboard/touch alternatives for drag-and-drop & canvas editing, and add automated Playwright/a11y smoke checks.

---

## 22. Quick Wins (< 2 Hours Each, High Impact)

1. **Lock `install.php` when `database_ready()` is true** (`FE-001`, ~1 hr) — removes a critical unauthenticated production risk immediately.
2. **Fix `701–960px` & 200% zoom homepage header collapse** (`FE-004`, ~1 hr) — add `white-space: nowrap` to `.nh-nav a` and raise bottom-nav breakpoint from `700px` to `960px`.
3. **Remove `app.css:6006-6016` `!important` input border override & restore `.skip-link:focus` outline** (`FE-005`, `FE-008`, ~1 hr) — immediately fixes non-text contrast and focus/error states site-wide.
4. **Fix `layout.php` floating footer (`flex flex-col` + `flex-1`), `#159750` CTA contrast, and 404 recovery buttons** (`FE-007`, `FE-017`, ~1 hr).
5. **Fix `result.php` `100%` bug, `lesson.php:532` summary link, `certificate_renderer.php` `{{date}}` + `strtotime()` guard, and `help-center.ts` `pageHeight <= 0` guard** (`FE-009`, `FE-010`, `FE-011`, `FE-022`, ~2 hrs).
6. **Lazy-load `html2canvas`/`jsPDF` on click in `help.php`/`help-center.ts` and remove `grid-row: 1` on mobile `.hc-reader-side`** (`FE-012`, `FE-019`, ~1.5 hrs) — cuts Help article load by **563 KB** and fixes mobile reading order.
7. **Fix `admin/questions.php` Excel MIME/size check** (`FE-015`, ~1 hr) and **remove `help.php` triple credit bars + `© 2026`** (`FE-029`, ~30 min).

---

## 23. Prioritized Remediation Roadmap

### Phase A — Immediate Fixes (Pre-Release Blockers: Days 1–3)
- **FE-001:** Lock down `install.php` (auth/lockout + CSRF + hide `DB_NAME`/SQL errors).
- **FE-002:** Add CSRF tokens & `require_valid_csrf_token()` to all 8 remaining POST actions in `admin/lessons.php`, plus `start.php`, `lesson.php`, `result.php`, and `mark_lesson.php`.
- **FE-003:** Sanitize `lesson.php` HTML/embed output, validate `http(s)://` on `link` lessons, add `rel="noopener noreferrer"` + `Referrer-Policy: same-origin`.
- **FE-004:** Fix `701–960px` & 200% zoom homepage header collapse in `homepage.css`.
- **FE-005 / FE-007 / FE-008:** Remove `app.css:6006` `!important` border override, fix WCAG contrast failures (`#159750`, inputs, placeholders, `register.php`, admin muted text), and restore `.skip-link:focus` outline.
- **FE-009 / FE-010 / FE-015:** Harden `certificate_renderer.php` allowlists + `{{date}}` + `strtotime()` guard; fix `result.php` `100%` display; add MIME/size checks to `admin/questions.php` Excel upload.
- **FE-011:** Add fetch timeouts + offline retry button to `lesson.php` video sync and guard `pageCuts()` zero-height loop in `help-center.ts`.

### Phase B — Short-Term Improvements (Sprint 1–2: Weeks 1–2)
- **FE-012 / FE-031:** Add upload-time cover resizing/WebP compression, fix LCP `fetchpriority` selection, lazy-load Help Center PDF scripts, remove redundant Google Fonts requests, optimize logo PNG, add missing `?v=` and `width`/`height` attributes, and stop paused YouTube polling.
- **FE-013 / FE-008 / FE-023:** Fix missing `<main>`/skip links (`register.php`, `login.php`), `<nav aria-label>`, `certificate_settings.php` label `for` bindings & `<h2>`, move `<details>` tooltips out of `<label>`/headings, fix `lesson.php` `aria-live`/button labels, migrate admin drawers to `<dialog>`, and bring touch targets to `>= 24px`/`44px`.
- **FE-014 / FE-017 / FE-019 / FE-020:** Fix 5-item mobile admin nav grid, desktop admin table widths, floating footer + 404 CTAs, mobile Help article order, mobile hero CTA, 320px cramping, and `html, body { overflow-x: clip }`.
- **FE-022 / FE-024 / FE-025 / FE-027:** Fix `register.php` strength meter, `lesson.php:532` link, double-submit protection, central HTTP security headers, SEO/OG metadata + `robots.txt` + `certificate_view.php` `noindex`, `help-center.css` reduced-motion, `render_header()` head injection, and `tailwind.config.cjs` globs.

### Phase C — Long-Term Improvements (Weeks 3–6)
- **FE-006 / FE-014 (Canvas):** Implement full keyboard + touch reorder controls in `admin/lessons.php` and responsive scaling + keyboard nudging/editing + Undo in `admin/certificate_settings.php`.
- **FE-016 / FE-018 / FE-021:** Introduce shared `assets/css/tokens.css`; unify `auth/register.php` onto `sign-in.css` and `layout.php` public chrome with `homepage.css`; prune ~2,500 dead legacy lines from `app.css` and minify; standardize Thai typography scale (`weight <= 700`, `line-height >= 1.35`, `letter-spacing: 0`); extract inline JS from `lesson.php`, `admin/certificate_settings.php`, and `admin/lessons.php` into strict TypeScript modules; deduplicate popover/QR/PDF helpers.
- **FE-026 / FE-025 (Tokens):** Replace deprecated `document.execCommand()` / `window.prompt()` in Help CMS; add dirty-state navigation guards and filter-preserving redirects; migrate member attempt authorization from URL query tokens to session/POST; add an automated Playwright visual + axe-core CI regression check covering desktop, tablet (`768px`), mobile (`375px`), and 200% zoom.

### Phase D — Optional Creative Enhancements *(Subjective Design Improvements — Separate from Defects)*
- **Guest Homepage Simplification (`FE-028`):** Replace the blocking first-visit tour modal with a subtle dismissible banner, and hide/condense zero-state personal dashboard widgets for guests so published courses become the unmistakable focal point above the fold.
- **Course Cover Art Direction (`FE-030`):** Add subtle typographic motifs to icon-only placeholder covers and refine portrait cover framing (`object-fit: cover; object-position: center 25%`) so courses without custom photography look as intentional as photographed courses.
- **Auth Parity:** Surface Google/LINE sign-up buttons on `auth/register.php` once unified onto `sign-in.css`.

---

## 24. Untested Areas and Limitations

The following checks could **not** be executed during this read-only audit and remain **Not Verified at Runtime**:

1. **Authenticated Learner Runtime UI (`start.php` guest form, `lesson.php`, `result.php`, `certificate.php`, `certificate_view.php` valid cert, `shared_quiz.php` active quiz, `auth/profile.php`):** All 3 published courses in the local database are `login_required`, `public_quiz_shares` has 0 active rows, no test credentials were supplied, and authentication/live DB state were strictly not bypassed or mutated. Evaluated via **100% source-code inspection** only.
2. **Authenticated Admin Runtime UI (all 13 `admin/*.php` workspaces + 14 non-published homepage templates):** Evaluated via **100% source-code inspection** (HTML, CSS, TS/JS) and unauthenticated `302` redirect checks only; no live admin screenshots or runtime DOM audits captured.
3. **Cross-Browser Engines (Firefox, Safari / WebKit, iOS Safari, Android Chrome, LINE/Facebook In-App WebViews):** Runtime testing ran on **Headless Google Chrome 159 (Chromium)** with device emulation. Safari/Firefox compatibility notes (e.g., `closedby="any"`, `requestSubmit`, `execCommand`, iOS video fullscreen) are source-based assessments.
4. **Real Screen-Reader Assistive Technology Testing:** VoiceOver (macOS/iOS) and NVDA/JAWS manual walkthroughs were not executed.
5. **External OAuth, SDL School Auth API, YouTube Playback, Google Drive Embeds, and Actual PDF/PNG Binary Generation:** Not invoked live to avoid external side effects, credential use, or network dependencies.
6. **Lighthouse CLI & Real-User Field Data (CrUX):** `lighthouse` CLI is not installed locally, and production field telemetry is unavailable in a local MAMP environment.

---

## 25. Production Readiness Verdict

### Verdict: **NO-GO (Hold Release Until P0 & Critical P1 Fixes Land)**

**Rationale:**  
While SENA Learning has a solid PHP/PDO foundation, clean TypeScript discipline in newer modules, and an appealing modern Thai visual direction on `index.php` and `auth/login.php`, releasing as-is carries unacceptable security, accessibility, and responsive risks:
- **Release Blockers (Must Fix Before Launch):** `FE-001` (exposed `install.php`), `FE-002` (missing CSRF on `admin/lessons.php` + learner routes), `FE-003` (stored XSS / `javascript:` URL / token Referer leak in `lesson.php`), `FE-004` (`701–960px` & 200% zoom header collapse), `FE-005` (`app.css` `!important` invisible input borders), `FE-007` (public CTA & form contrast failures), `FE-008` (missing `.skip-link` focus ring & modal traps), `FE-009` (certificate CSS injection / `TypeError` / wrong `{{date}}`), `FE-010` (`result.php` `100%` bug), `FE-011` (video sync hang & Help PDF infinite-loop guard), and `FE-015` (Excel upload MIME/size check).
- **Recommended Re-Audit Gate:** After completing Phase A fixes (~2–3 days of focused engineering), run a targeted verification pass including authenticated learner & admin runtime screenshots in Chromium + WebKit before production deployment.
