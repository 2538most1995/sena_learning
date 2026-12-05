# SENA Learning Project Context

## Purpose

SENA Learning is a learning web application for local MAMP hosting. The home page lists all published courses. Each course can be public or limited to signed-in members. Public learners enter their full name before starting and receive a certificate after passing.

Administrators manage courses, course covers, lessons, questions, learners, scores, and certificate layouts.

## Technology

| Layer | Implementation |
| --- | --- |
| Runtime | PHP with strict types |
| Database | MySQL through PDO |
| UI | Server-rendered HTML, locally compiled Tailwind CSS, TypeScript, custom CSS |
| Local environment | MAMP under `/Applications/MAMP/htdocs/sena_learning` |
| Spreadsheet import | Custom XLSX reader and template generator |
| Certificate export | `html2canvas` and `jsPDF` in the admin designer |

Configuration is defined in `config/config.php`. Database access is centralized in `config/database.php`.

Student login uses the SDL School server-to-server authentication API with a dedicated, district-scoped token. Configure `SENA_LEARNING_SDL_AUTH_URL` and `SENA_LEARNING_SDL_AUTH_TOKEN`, or set `sdl_auth_url` and `sdl_auth_token` in `config/student_api.php`. The API requires HTTPS outside localhost and the `sena-learning:authenticate` ability. The old student API settings remain for other legacy lookups.

Trusted external websites can read learner course progress through:

```text
GET /sena_learning/api/student_courses.php?student_id=XXXXXXXXXX
X-API-Key: value from SENA_LEARNING_EXPORT_API_KEY or config/learning_api.php
```

Optional query flags:

- `passed_only=1`: return only courses with an issued certificate.
- `include_all=1`: include published courses that the student has not started yet.

The response includes course progress, post-test score, pass status, and a
public certificate URL for passed courses.

## Main Routes

### Learner Routes

| Route | Responsibility |
| --- | --- |
| `index.php` | Published homepage template, course filters, recent learning, progress, and certificates |
| `start.php` | Open a shared course directly, resume/create a member attempt, or collect a public learner's full name and create a session-bound guest attempt |
| `quiz.php` | Render and score pre-tests or post-tests |
| `lesson.php` | Render lessons and enforce tracked-video completion |
| `mark_lesson.php` | Record lesson completion through JSON POST |
| `result.php` | Show post-test result and certificate eligibility |
| `certificate.php` | Render certificate output and export PNG/PDF |
| `certificate_view.php` | Public read-only certificate view by certificate code |
| `shared_quiz.php` | Permanent public quiz link, guest name collection, scoring, result, and certificate handoff |
| `api/student_courses.php` | Authenticated JSON export for student course progress and certificates |

### Admin Routes

| Route | Responsibility |
| --- | --- |
| `auth/login.php` | Shared login for learners and administrators |
| `admin/login.php` | Redirect alias for existing bookmarks |
| `admin/index.php` | Admin dashboard, per-course direct share links, and downloadable QR Codes |
| `admin/homepage.php` | Template selection, section order, design tokens, draft, publish, and rollback |
| `admin/homepage_preview.php` | Admin-only preview using the learner homepage renderer |
| `admin/course_form.php` | Create and edit courses, URL covers, uploaded covers |
| `admin/lessons.php` | Create, edit, and delete lessons |
| `admin/questions.php` | Manage questions, imports, and choice-shuffle settings |
| `admin/attempts.php` | Review learners and scores |
| `admin/attempt_review.php` | Admin-only per-question learner answers and correctness for one course attempt |
| `admin/users.php` | Manage admin accounts, learner names, learner password resets, and learning totals |
| `admin/tambon_courses.php` | Scoped course draft workspace for tambon administrators |
| `admin/certificate_settings.php` | Design certificates and reuse layouts |

## Database Model

### `courses`

Stores course metadata:

- `title`, `description`, `cover_url`
- `pass_percent`
- `shuffle_pre_choices`, `shuffle_post_choices`
- `certificate_title`
- `allow_retake`
- `access_mode`: `public` or `login_required`
- `is_published`

`cover_url` accepts either an external URL or a local relative upload path.

### `lessons`

Stores ordered course content:

- `content_type`: `html`, `video`, `embed`, `google_drive`, or `link`
- `content`
- `allow_seek`: allow learners to seek freely; when disabled, learners may rewind but cannot skip unwatched segments
- `video_duration_seconds`: detected or manually entered video duration used for course learning-time summaries
- `sort_order`

### `questions`

Stores pre-test and post-test questions:

- `quiz_type`: `pre` or `post`
- `question_type`: `single_choice`, `multiple_choice`, `true_false`, or `short_answer`
- `choices` JSON
- `correct_answers` JSON
- `explanation`
- `sort_order`

### `attempts`

Stores learner sessions. Member attempts link to `users.id`; public attempts use a null `user_id` and are bound to the learner's browser session plus access token:

- user id, learner name, and access token
- pre-test and post-test scores
- state machine status
- certificate code after passing

Status progression:

```text
registered -> pretest_done -> learning -> posttest_done
                                      \-> passed
```

### `users` and legacy `admin_users`

`users.role` controls access to the admin area. Legacy administrator usernames and password hashes are migrated into `users`, and `admin_users.migrated_at` records the migration. The CLI at `scripts/admin-role.php` grants the role to an existing account or resets a migrated legacy credential.

Website administrators can create named areas in `tambon_areas` and grant `tambon_admin` to an existing general user in `admin/users.php`. The assignment uses `users.tambon_id` and `courses.tambon_id`. Courses without an assignment are managed centrally. Tambon administrators use the shared login and can prepare titles, descriptions, categories, and cover uploads for drafts in their area. Website administrators assign or publish courses and manage curriculum, learners, scores, certificates, and site settings.

### `homepage_state` and `homepage_revisions`

`homepage_state` points to the current draft and published revision. Revisions are immutable JSON settings snapshots with template, ordered section visibility, theme tokens, and card style. Publishing and rolling back create revisions transactionally. The public page renders the published revision using current course data. The editor's preview renders its chosen settings through the same components.

### `lesson_progress`

Records lesson completion per attempt. `completion_source` distinguishes legacy, automatic, manual, and tracked-video completion.

### `curriculum_items`

Stores the ordered learning path for a course:

- `section_id`: the curriculum section containing the item
- `item_type`: `lesson` or `quiz_set`
- `lesson_id` or `quiz_set_id`
- `sort_order`
- `requires_previous`: lock the item until all preceding items are complete

`ensure_curriculum_tables()` initializes courses that have no curriculum section and migrates legacy questions into their learning path. After initialization, placing a quiz set in the learning path is an explicit admin action.

### `curriculum_sections`

Stores editable curriculum sections. Admins can create, rename, reorder, and remove empty sections.

### `quiz_sets` and `quiz_set_questions`

Store reusable central quiz sets and their ordered questions. Quiz placement is independent from legacy pre/post labels.

### `public_quiz_shares`, `public_quiz_attempts`, and `public_quiz_answers`

Store permanent public share tokens for reusable quiz sets, theme/pass/certificate mode settings, guest quiz attempts, scores, and submitted answers. Share links have no automatic expiry and may be manually deactivated without changing their token. Each issued attempt records whether it used the course certificate template or the quiz-specific template so later configuration changes do not switch an issued certificate's template source.

### `public_quiz_certificate_settings`

Stores the versioned certificate assets, text, signer information, and normalized layout positions for a public quiz share. Quiz-specific templates use the same `1024 × 724` renderer as course certificates but do not modify `certificate_settings` for the owner course.

### `question_progress`

Records each learner answer, correctness, and completion timestamp for questions answered inside a curriculum quiz set.

### `certificate_settings`

Stores certificate assets, text, and JSON layout positions for each course.

## Business Rules

### Authentication

- Published courses are browsable as a guest. Courses marked public allow session-bound guest attempts, while member courses require sign-in.
- Learner routes require `attempt`, `token`, and the matching signed-in user or guest session.
- Admin routes use the shared user session and check `users.role` via `require_admin()`.
- Public learners may change their own password. Students sign in with their 13-digit citizen ID, verified by the SDL School district-scoped student authentication API.
- Courses may allow retakes. A retake never issues a second certificate after the learner has received one for that course.
- Admin routes require `require_admin()`.

### Ordered Curriculum and Video Gate

- Lessons, media, and reusable quiz sets share one ordered curriculum divided into editable sections.
- Admins can drag curriculum items across sections and toggle whether preceding items are required.
- Non-video lessons are completed when the learner clicks the completion button.
- Google Drive lessons store a Google file share URL and render a read-only Google preview inline. Google handles file visibility and sharing permissions.
- Quiz sets are completed inline in the learning path after the learner answers every question in the set.
- Native video lessons are marked complete on the browser `ended` event.
- YouTube embeds use the iframe API and are marked complete on `YT.PlayerState.ENDED`.
- After tracked video completion, the player saves progress and opens the next incomplete curriculum item automatically.
- Admins can allow free seeking or prevent learners from skipping unwatched video segments.
- Admins can detect video durations from native video URLs and YouTube media, with manual seconds as a fallback.
- Learner course cards show the total learning time from saved lesson video durations.
- Server-side completion endpoints reject attempts to bypass locked items.

### Quiz Behavior

- Admins create central quiz sets and place those sets anywhere in the curriculum.
- Legacy pre/post fields remain only for database and import compatibility.
- Scoring is server-side in `score_curriculum_question()`.
- Incomplete quiz submissions show links to unanswered questions and preserve entered answers. Curriculum and public quiz forms keep randomized question/choice order stable within the browser session; incomplete submissions never complete a quiz or unlock the next item.
- Multiple-choice answers are sorted before comparison.
- Short answers are trimmed, lowercased, and whitespace-normalized.
- Each completed curriculum quiz opens its own per-question review in the learning path. The result page links to the individual before- and after-study reviews. Retrying uses a separate form. Unfinished quiz placements do not reveal answers.
- Admins can open saved answers from every learner tab in `admin/attempts.php`. The review groups answers by curriculum placement (including legacy records), uses stored correctness, and does not require or expose learner access tokens. Attempts with only aggregate scores show an empty state.
- Submitted public quizzes show the same review, protected by the existing share and attempt tokens. Reviews use the quiz's stored question order, which may differ from the randomized order during the test.
- Admins can publish a permanent no-login link for a quiz set and download its QR Code.
- Public quiz attempts use their own access token and never bypass a normal course attempt or curriculum gate.
- Public quizzes support five visual themes and may issue a certificate from the owner course template when the configured pass threshold is met.
- Public quiz certificate mode is `none`, `course`, or `custom`. Custom mode has an independent certificate designer and can copy a course template as a visual starting point without replacing quiz-specific title or body text.

### Course Cover Images

- Admins can paste an external image URL or upload PNG, JPG, or WEBP.
- Uploaded files are stored under `storage/uploads/course-covers/`.
- Uploaded files take precedence when a URL and file are submitted together.
- The landing page uses `.course-thumb img` with `object-fit: cover`.
- Without a cover, the generated gradient placeholder remains visible.

### Certificates

- Certificate assets are stored under `storage/uploads/certificates/`.
- The designer stores positions in JSON.
- Designer preview, learner output, PNG export, and PDF export use the same fixed `1024 × 724` design surface.
- Admins can copy an existing layout from another course.
- Learner output and PDF export must match designer preview.
- Legacy signature dimensions are normalized from the source image aspect ratio.

## Key Helpers

| Helper Group | Important Functions |
| --- | --- |
| HTTP and auth | `e()`, `post()`, `get_int()`, `flash()`, `require_admin()`, `require_attempt()` |
| Attempts | `get_or_create_attempt()`, `attempt_url()`, `finalize_curriculum_attempt()` |
| Curriculum | `ensure_curriculum_tables()`, `curriculum_items()`, `curriculum_summary()` |
| Quiz | `save_curriculum_question_answer()`, `score_curriculum_question()` |
| Lessons | `mark_lesson_completed()`, `lesson_requires_video_completion()` |
| Covers and assets | `public_upload_url()`, `save_course_cover_upload()`, `save_certificate_upload()` |
| Certificates | `get_certificate_settings()`, `clean_certificate_positions()`, `copy_certificate_layout_positions()` |
| Compatibility migrations | `ensure_curriculum_tables()`, `ensure_course_quiz_shuffle_columns()`, `ensure_lesson_progress_completion_source()`, `ensure_lesson_video_settings_columns()`, `ensure_learning_access_columns()` |

## Storage

```text
storage/
├── templates/
├── uploads/
│   ├── certificates/
│   └── course-covers/
└── certificates/
```

Treat uploaded files as user data. Test uploads must be removed after verification.

## Known Constraints

- Tailwind and TypeScript build into local static assets with `npm run build`.
- Certificate designer export libraries load from CDN.
- New installations provision their first administrator from an existing account via the CLI.
- Some migrations are applied lazily by `ensure_*()` helpers for compatibility with an existing local database.
- Versioned migrations in `sena_schema_migrations` record completed schema updates. A named database lock serializes first runs with the same migration key. Curriculum maintenance checks only courses with missing sections or unlinked lessons after setup.
- Browser automation may block local URLs. Use route-level HTTP checks when in-app visual QA is unavailable and report the limitation.

## SDL School student authentication

Student login uses POST `/SDL_school/api/v1/integrations/student-data/learning-student-authenticate` with a dedicated Bearer token and the citizen ID in the JSON body. Configure `SENA_LEARNING_SDL_AUTH_URL` and `SENA_LEARNING_SDL_AUTH_TOKEN`, or `sdl_auth_url` and `sdl_auth_token` in `config/student_api.php`. The token needs both `student-data:read` and `sena-learning:authenticate` and is scoped to one district. Missing configuration or source errors fail closed. The source verifies the ID and sends only identity details, not the ID itself. Existing accounts continue to match by student ID.

Student login admission now has caller/session/normalized-ID counters and three shared outbound slots to avoid starving same-domain PHP workers. Busy HTML clients retry with jitter up to90seconds, while server requests never wait holding a worker solely for a slot. Requires the dedicated SDL login budget and targeted lookup deployment. All counters contain HMACs, not citizen IDs; the integration token remains permanent and revocable.
