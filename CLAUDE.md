# StudyMate backend: context for AI coding agents

StudyMate is an AI-powered adaptive learning platform. **This repo is the backend, the REST API and the
website.** A separate **Kotlin + Jetpack Compose Android app** (another repo, built later) talks to this
project only through the REST API under `/api/v1`, never to the database.
`docs/API_CONTRACT.md` is that contract. Update it in every milestone that touches the API.
`docs/DESIGN.md` is the design system (tokens + components), shared with the Android app.

Read `README.md` for setup, `docs/API_CONTRACT.md` for the API and `docs/DESIGN.md` for UI before you
change anything.

---

## 1. Product (target scope across all milestones)

- Students upload **PDF or text** study materials.
- **Gemini AI** (server-side only, through one service class) generates: summary, key points, flashcards
  and MCQ quizzes.
- The system tracks **topic-wise accuracy** and recommends revision with a **rule-based, explainable
  adaptive engine** plus **spaced repetition** (SM-2-style fields already on `flashcards`).
- Student dashboard: streak, progress, weak topics, revisions due.
- Admin panel: users (suspend/activate) and AI usage/cost (`ai_usage_logs`).

---

## 2. Stack (verified 2026-12-20)

| | |
|---|---|
| Framework | Laravel **13** (13.48), `laravel/sanctum` ^4, `laravel/tinker`, `smalot/pdfparser` ^2.15 |
| PHP | **8.3** (Laragon: `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64`; `fileinfo` enabled; upload/post limits 2G) |
| Database | **MySQL 8.4.3** (Laragon), database `studymate`, user `root`, no password |
| Auth | Website: the standard `web` **session** guard. API: **Sanctum personal access tokens** (Bearer). One shared `users` table. Sanctum SPA/stateful mode is **off** (`config/sanctum.php` `'guard' => []`), so session cookies never authenticate `/api/*`. |
| Frontend | Blade components + **Tailwind CSS 4.3** + **Alpine.js 3** (+ `@alpinejs/focus`) via Vite 8. Fonts Inter + Newsreader self-hosted at build time (laravel-vite-plugin Bunny fonts, `@fonts` directive). Icons: Lucide, inlined by `<x-icon>`. |
| Tests | PHPUnit 12, **in-memory SQLite** (`phpunit.xml`), so tests never touch MySQL. File tests use `Storage::fake('local')`. |
| Queue | `QUEUE_CONNECTION=sync` by default (jobs run inline); jobs are real `ShouldQueue` classes, so `database` + `queue:work` also works. Cache / session: `database` driver. |
| Dev tooling | `laravel/pint` (format), `laravel/pail` (logs), `laravel/pao` (prints test results as compact JSON when an agent runs them) |

> Laravel 13 rather than 11 is deliberate: 11 lost security support in March 2026 and Composer refuses it
> because of advisories (see README).

---

## 3. Location and how to run

- **Project path:** `C:\laragon\www\Vyom\studymate-backend`.
- Use the **Laragon terminal** (Laragon → Terminal) so the Laragon PHP/Composer/Node/MySQL are on `PATH`,
  then `cd C:\laragon\www\Vyom\studymate-backend`. Laragon must have MySQL started (Start All); without it
  every web page is a 500 (sessions live in MySQL) and the API returns 500 too.

| Task | Command |
|---|---|
| Run the site + API | `php artisan serve`, then open http://127.0.0.1:8000 (API: http://127.0.0.1:8000/api/v1) |
| Serve to the Android emulator | `php artisan serve --host=0.0.0.0 --port=8000`. The app uses `http://10.0.2.2:8000/api/v1` |
| Run all tests | `php artisan test` (or `composer test`, which clears config cache first) |
| Format | `vendor/bin/pint` |
| Reset DB + demo accounts | `php artisan migrate:fresh --seed` |
| Routes | `php artisan route:list --except-vendor` |
| Assets | `npm run build` (or `npm run dev` during UI work). Re-run the build after changing Blade classes, `app.css` or `app.js`. |
| Background jobs (only if `QUEUE_CONNECTION` ≠ `sync`) | `php artisan queue:work` |
| Scheduler (prunes expired tokens daily) | `php artisan schedule:work` |

Demo accounts (seeded, refused in production): `admin@studymate.test` / `password`,
`student@studymate.test` / `password`.

### Environment notes (as of 2026-12-20)

- `APP_URL=http://127.0.0.1:8000` in `.env` and `.env.example` (changed in M2; the old
  `studymate-backend.test` vhost does not exist since the folder moved under `Vyom\`). Laragon auto-vhosts
  only folders directly in `C:\laragon\www`; a `.test` URL needs a manual vhost on `...\studymate-backend\public`.
- **Git:** this folder is its own repository (branch `main`, remote `origin` =
  https://github.com/vyom2708/MiniProject-StudyMate, public). The parent `C:\laragon\www` is a separate,
  unrelated repository. Don't commit or push without asking the user.
- No `bootstrap/cache/config.php` is cached. If you ever run `php artisan config:cache`, re-run it after
  moving the folder, because it stores absolute paths.
- Python is not installed; use PHP/Node/PowerShell for scripts.

---

## 4. Non-negotiable rules

- **Work milestone by milestone.** Don't build features from later milestones (no adaptive
  engine, levels, recommendations or revision planner before M5).
- **Never trust `user_id` (or role/status) from the client.** Scope every query to `$request->user()`.
  `user_id`, `role` and `status` are deliberately absent from every `#[Fillable]`. Create owned rows
  through relationships (`$user->materials()->create([...])`) and set role/status with `forceFill`.
  Owned-resource routes use a **Policy** via `->can('view', 'material')`, and the policy returns
  `Response::denyAsNotFound()`, so another user's resource is **404** (web and API), identical to a missing one.
- **Thin controllers:** Form Request (validation) → Service in `app/Services` (logic) → API Resource
  (API output) or Blade view (web). Web and API controllers share the same Form Requests and Services.
- **One JSON envelope** for every `/api/*` response, errors included:
  `{"success": bool, "data": {}, "message": "", "errors": {}}`. Build it with `App\Support\ApiResponse`
  (`success`, `error`, `failure` (error that still carries `data`), `paginated`). `data` and `errors` are always JSON objects (`{}`), never `[]` or `null`.
  Exceptions under `/api/*` are rendered by `App\Exceptions\ApiExceptionRenderer`. `ForceJsonResponse`
  makes every API request JSON. Lists: `data: { items: [...], meta: { current_page, per_page, total, last_page } }`.
- **Consistent HTTP codes:** 200, 201 created, 401 bad or missing token, 403 suspended or forbidden,
  404 (also "not yours"), 405, 409 not ready yet, 413 upload too large, 422 validation (**including wrong
  login credentials**), 429, 500; AI endpoints add 202 queued, 502 unusable/blocked AI answer, 503 AI
  unavailable/timeout/not configured. See contract §3.
- **Update `docs/API_CONTRACT.md`** (endpoint docs, index, and changelog) in the same change as any API
  change. If the code and contract disagree, that is a bug.
- **Gemini only server-side**, through the `AiProvider` interface (`GeminiProvider`) and `AiClient::run()`,
  using `config('services.gemini.api_key'/'model')`. **No hard-coded model name** (`GEMINI_MODEL` has no
  default). The key never reaches the website or the app and is never logged. `AiClient` logs **every**
  call (success or failure, tokens, latency, error code) in `ai_usage_logs`; never log document text.
- **AI prompts** live in `app/Services/Ai/Prompts` (one class per task, with its JSON schema and a
  `validate()` that checks fields, counts and lengths). Every prompt uses `PromptRules::system()` and wraps
  material text with `PromptRules::material()` (random BEGIN/END markers, treated as untrusted data).
  Never build a prompt in a controller or job.
- **AI results are saved** and reused: a request never calls Gemini when a result exists, unless the user
  asked to regenerate. Content is replaced only after a successful generation. Generation runs in jobs
  (`GenerateSummary`, `GenerateFlashcards`) and status lives in `ai_generations`. **Quizzes differ:** every
  generation is a new quiz (never overwritten), run by `GenerateQuiz`, with the status on the `quizzes` row.
- **Tests never call the real Gemini.** Use `Tests\Concerns\FakesGemini` (`configureAi()` turns on
  `Http::preventStrayRequests()` and `Sleep::fake()`).
- **No fake AI data.** No placeholder or invented content in production code. Faker appears only in factories
  and tests. Dashboard numbers come from real queries (`StudentDashboardService`); features not built yet
  show 0 with a hint.
- **`Question::correct_index` and `explanation` are never exposed before the attempt is submitted.** Always
  serialise questions through an API Resource, never the raw model: `QuizForAttemptResource` (safe fields, also
  used by the website's quiz page) before, `QuizResultResource` after submission.
- **Scoring is server-side only** (`AttemptService::submit`), idempotent per user + `client_uuid`. Never read a
  score from the client. Skipped = incorrect in the score, shown as skipped.
- **Files:** private `local` disk only (`storage/app/private`, `'serve' => false`), random server-generated
  names under `materials/{user_id}/`, streamed through authorised controller actions
  (`MaterialService::download`, `Cache-Control: private, no-store`, `nosniff`). Never the `public` disk,
  never a storage URL.
- **Security basics:** Eloquent and the query builder only (prepared statements; user `LIKE` input is
  escaped with `ESCAPE '!'`), rate limiting on every route group, Blade `{{ }}` escaping. The **only**
  `{!! !!}` allowed is in `<x-icon>` (`app/View/Components/Icon.php`), which prints static SVG from
  `resources/icons/lucide.php`, never user input.

### Design-system rules (docs/DESIGN.md)

- **Always build pages from the Blade components** (`x-layout.app|guest|error|base`, `x-button`, `x-card`,
  `x-stat-card`, `x-badge`, `x-input`, `x-textarea`, `x-select`, `x-modal`, `x-empty-state`, `x-skeleton`,
  `x-callout`, `x-page-header`, `x-nav-item`, `x-icon`, `x-logo`, `x-logo-mark`, `x-tooltip`, `x-theme-toggle`,
  `x-toasts`). Need something new → add or extend a component, and document it in DESIGN.md.
- **Only token colours** (`bg-page`, `bg-surface`, `text-ink`, `text-ink-muted`, `border-line`,
  `bg-accent-strong`, `text-accent-text`, `bg-success-soft text-success`, ...). **Never** raw hex,
  Tailwind's default palette (`bg-blue-500`), inline `style=""` for anything a token covers, or `dark:`
  variants (tokens switch theme by themselves).
- Filled buttons use `accent-strong` (white text 4.9:1); `accent` (#C96442) is for focus ring and
  decoration only; `ink-subtle` is never used for meaningful text (3.4:1). `accent-text` (light #A24B33)
  passes on `accent-soft` (4.9:1), so accent badges/avatars use that pair.
- **Names:** print `$user->displayName()` (proper case), `firstName()` in greetings ("Hi, Vyom"),
  `initials()` (first + last) in avatars. Never `$user->name` raw in a view, never CSS `uppercase` on names.
- **`hidden` does not beat `inline-flex`** in the built CSS: to hide `x-button`/`x-logo`/`x-badge`/`x-tooltip`
  responsively, put the display classes on a wrapper `<div>`.
- Stat cards always get a one-line `hint` (required prop); the value uses the serif font.
- No emojis, gradients, neon, stock illustrations or copied brand assets. Shadows only on popovers,
  modals and toasts. Radius 10 px controls / 14 px cards. Motion 150–200 ms, reduced motion respected.
- Responsive: sidebar → drawer below `lg`, tables → stacked cards below `md`, touch targets ≥ 44 px
  (`pointer-coarse:` sizes). Accessible: labels, AA contrast, visible focus, keyboard + Esc everywhere.
- Server feedback: flash `->with('toast', ['type' => 'success'|'error'|'info', 'message' => '...'])`.
  Modals: `$dispatch('open-modal', 'name')` / `'close-modal'`.

---

## 5. Architecture map (what exists now)

```
app/
  Enums/          QuizDifficulty (easy|medium|hard|mixed; questions use Difficulty), AnswerStatus, UserRole, UserStatus, MaterialStatus (uploaded→processing→ready|failed; label/tone/isPending),
                  MaterialSource (pdf|txt|paste), Difficulty, MasteryLevel, RevisionTaskStatus,
                  AiFeature (+ health_check), AiRequestStatus, AiArtifactType (summary|flashcards|topics),
                  AiGenerationStatus (pending|generating|ready|failed), AiReportArtifact (summary|flashcard|topic|question)
  Console/Commands/ AiCheckCommand (`studymate:ai-check`: one tiny real Gemini call, friendly result)
  Exceptions/     ApiExceptionRenderer, AccountSuspendedException, TextExtractionException (student-facing
                  messages: scannedPdf, encryptedPdf, unreadablePdf, emptyText, missingFile)
  Exceptions/Ai/  AiException (errorCode, httpStatus, detail, consumedQuota) → AiTimeoutException,
                  AiQuotaExhaustedException, AiSafetyBlockedException, AiMalformedOutputException,
                  AiUnavailableException (notConfigured/authFailed/modelNotFound/badRequest);
                  AiRequestRejected (409/429/503 before any AI call, with error_code + headers)
  Http/Controllers/Api/V1/  AuthController (+ logoutAll), MeController (show, update, password),
                            MaterialController, SubjectController, StudyAiController (summary/flashcards/
                            topics), AiController (report, usage), QuizController, AttemptController,
                            Concerns/AnswersAiRequests
  Http/Controllers/Web/     Auth/LoginController, Auth/RegisterController, DashboardController,
                            MaterialController (index, create, store, show, text, update, destroy,
                            download, statuses), ProfileController (edit, update, password, logoutAll),
                            StudyAiController (summary, flashcards, statuses, report), StudyLabController,
                            QuizController (index, store, retry, show, submit, result, destroy, statuses),
                            Admin/DashboardController
  Http/Middleware/ ForceJsonResponse (api group), EnsureUserIsActive (alias `active`),
                   EnsureUserHasRole (alias `role`, e.g. `role:admin`)
  Http/Requests/Auth/       LoginRequest, RegisterRequest (shared by web + API; name normalised)
  Http/Requests/Account/    UpdateProfileRequest (name), UpdatePasswordRequest (current_password,
                            confirmed, different, Password::defaults)
  Http/Requests/Materials/  StoreMaterialRequest (file XOR text, per-user limit), UpdateMaterialRequest,
                            ListMaterialsRequest (API: strict 422; web: drops invalid filters)
  Http/Requests/Ai/         GenerateSummaryRequest (regenerate()), GenerateFlashcardsRequest (count 5–30,
                            cardCount(), regenerate()), StoreAiReportRequest
  Http/Requests/Quizzes/    GenerateQuizRequest, SubmitAttemptRequest, ListQuizzesRequest, ListAttemptsRequest
  Http/Resources/  UserResource, AuthTokenResource, MaterialResource (never file_path / text; preview
                   only via ->withPreview()), AiGenerationResource (status "none" before the first run),
                   SummaryResource, FlashcardResource, TopicResource, AiReportResource, QuizResource,
                   QuizForAttemptResource, QuizAttemptResource, QuizResultResource (the only one with answers)
  Jobs/            ProcessMaterial (tries 1, timeout 120, WithoutOverlapping; never throws, always ends
                   ready or failed); GenerateAiArtifact → GenerateSummary, GenerateFlashcards (same rules;
                   always end ready or failed; set_time_limit because sync runs them in the request);
                   GenerateQuiz (same rules, status on the quiz)
  Models/          User, Material, Topic, Summary, Flashcard, Quiz, Question, QuizAttempt, AttemptAnswer,
                   TopicPerformance (table `topic_performance`), RevisionTask, AiUsageLog, AiGeneration
                   (isStale, currentStatus, currentErrorCode → "interrupted" when stale), AiReport
                   Concerns/HasGenerationStatus: shared by AiGeneration and Quiz
  Policies/        MaterialPolicy, QuizPolicy, QuizAttemptPolicy (owner only, denyAsNotFound)
  Services/Quizzes/ QuizService (create, retry, list, delete), AttemptService (submit under a user row lock,
                   history, result), AttemptResult (read model), TopicPerformanceService (counters + recent
                   accuracy; `level` stays null until M5)
  Rules/           MaterialFile (allowed extension + content-sniffed MIME + not empty)
  Services/        Auth/AuthService, Account/ProfileService (updateProfile; changePassword keeps the
                   current token/session and revokes the rest; logoutEverywhere; token/session counts.
                   Website sessions are only deleted when SESSION_DRIVER=database),
                   Dashboard/StudentDashboardService, Admin/AdminOverviewService,
                   Materials/MaterialService (list/search, create from upload or text, update, delete,
                   preview, download, statuses), Materials/MaterialTextExtractor (smalot, page by page,
                   scanned-PDF detection, truncation), Materials/TextNormalizer, Materials/ExtractionResult
  Services/Ai/     Contracts/AiProvider, GeminiProvider (generateContent, x-goog-api-key header,
                   responseMimeType + responseJsonSchema, retry 429/5xx with backoff, error mapping),
                   AiClient (run a Prompt: log + one retry on malformed output), AiRequest/AiResponse/AiResult,
                   TextChunker, MaterialInput (chunks, isPartial, distribute), AiRequestGate (ready/configured/
                   quota checks shared by all generations), AiQuota (daily per user, optional global,
                   cooldown), AiGenerationService (request*/start: ready → in progress → reuse → configured →
                   quota → dispatch; contentFor), AiArtifactStore (saveSummary, saveTopics, replaceFlashcards,
                   markReady/markFailed), AiReportService, StudyLabService,
                   Generators/ (SummaryGenerator map-reduce, TopicExtractor, FlashcardGenerator, QuizGenerator (merge + shuffle), GenerationMeta),
                   Prompts/ (Prompt, PromptRules, Output, SummaryPrompt, SummaryCombinePrompt, TopicsPrompt,
                   FlashcardsPrompt, QuizPrompt (own maxOutputTokens), HealthCheckPrompt)
  Support/         ApiResponse (envelope + paginated), HomeRoute (admin → admin.dashboard, else dashboard),
                   PersonName (normalize: ALL CAPS / all lower → Title Case, mixed case kept; display, first,
                   initials). User::displayName(), firstName(), initials() wrap it.
  View/Components/ Icon (<x-icon name="..."> from resources/icons/lucide.php)
  Providers/AppServiceProvider  strict models, password rule, rate limiters, pagination view, AiProvider binding
config/studymate.php   api_token_expiration_days; materials.* (max_upload_mb, allowed_types, max_per_user,
                       max_extracted_chars, min_text_chars, min_readable_letters, uploads_per_minute,
                       preview_chars), all from MATERIALS_* env vars; ai.* (timeout, retries, max_input_chars,
                       chunk_chars, daily limits, cooldown, requests_per_minute, flashcards/topics ranges) from AI_*; quiz.* (min/max/default, timer_seconds_per_question,
                       recent_answers, submits_per_minute) from QUIZ_*
config/services.php    gemini.api_key / gemini.model (no default: GEMINI_MODEL is required) / gemini.base_url (v1beta)
resources/css/app.css  design tokens (--sm-* per theme → @theme inline), base styles, reduced motion
resources/js/app.js    Alpine stores (theme `sm-theme`, sidebar `sm-sidebar`, toasts), materialUpload
                       (drag & drop, XHR progress, 422/413/419/429 handling), statusPoller, aiStatusPoller,
                       quizPlayer (intro → question → review → submit), flashcardDeck (flip, ←/→, shuffle, live announcements)
resources/views/       components/ (design system, layout/*), landing, auth/*, dashboard, admin/*,
                       materials/{index,create,show,text} + materials/partials/ (overview, summary, key-points,
                       flashcards, ai-empty, ai-progress, ai-notices, ai-unavailable), study-lab/index,
                       profile/edit, pagination/default, errors/{403,404,413,419,429,500,503}
                       quizzes/{index,show,result} + partials/{row,attempt-row}
                       New components: x-tabs, x-ai-disclaimer, x-ai-generate-button, x-ai-report-button,
                       x-report-ai-modal, x-progress-bar
routes/web.php         session routes; routes/api.php  /api/v1 routes; routes/console.php  scheduler
```

### Models and conventions

- Laravel 13 attribute style: `#[Fillable([...])]`, `#[Hidden([...])]`, `#[Table('...')]` on models, and
  `casts()` as a method.
- Enums are stored as **strings** (`string(20)` / `string(10)` columns, not DB enums) and cast on models.
  Defaults are mirrored in `$attributes`.
- Outside production, `Model::preventLazyLoading()` and `preventSilentlyDiscardingAttributes()` are on:
  eager-load relations, and never pass unfillable keys to `create()`/`fill()` (they throw).
- Password rule: `Password::defaults()` = min 8 characters, letters + numbers, max 72.
- `Material` hides `extracted_text` and `file_path`; lists select `Material::LIST_COLUMNS` (no text).
  `hasFile()`, `downloadName()`. Status/counts are written by the job with `forceFill`.
- `Quiz::questions()` is ordered by `position`. `Question::isCorrect(?int)`, `QuizAttempt::isSubmitted()`.

### Data model (all migrations exist; most tables are unused until their milestone)

`users` (role, status, last_login_at) → `materials` (source pdf|txt|paste, file_path nullable for pasted
text, original_name, mime, size, extracted_text, page_count, word_count, char_count, is_truncated, status,
error_message, processed_at; index user_id+subject) → `summaries` (1:1 per material, key_points JSON, model) ·
`flashcards` (ease_factor, interval_days, repetitions, due_at, last_reviewed_at) · `topics` (unique per
user + subject + name) · `quizzes` (material_id nullable for cross-material revision quizzes) → `questions`
(options JSON, correct_index 0-based, explanation, difficulty) → `quiz_attempts` (score, total,
started/submitted_at, `client_uuid` unique per user for idempotent mobile submissions) → `attempt_answers`
(selected_index null = skipped, unique per attempt + question) · `topic_performance` (attempted, correct,
recent/overall accuracy 0–100, level; unique per user + topic) · `revision_tasks` (due_date, status,
human-readable `reason` ≤ 500) · `ai_usage_logs` (feature, provider, model, token counts, latency, status,
error_code) · `ai_generations` (M3: one per material + type; status, error, provider/model, input/source chars,
is_partial, chunk/request counts, options) · `material_topic` (pivot with position) · `ai_reports`.
`summaries` gained `key_terms` JSON + `provider`. Topics are set once per material (first AI run); a quiz may add a missing one.
M4: `quizzes` has topic_id, requested_count and the generation columns (status, error_*, provider, model, ...);
`quiz_attempts` has percentage and time_spent_seconds; `topic_performance.level` is nullable (null until M5).

Deleting a **quiz** cascades questions, attempts and answers but keeps `topic_performance` counters.
Deletion semantics: deleting a **user** cascades to all their data, except `ai_usage_logs.user_id`, which is set
to null and kept for cost reporting. Deleting a **material** (`MaterialService::delete`: row in a
transaction, then the file) cascades its summary, flashcards and ai_generations but **keeps** topics, ai_reports, quizzes and attempt
history (`material_id` set to null).

### Rate limiters (AppServiceProvider, documented in contract §4)

`api` 60/min per user or IP (whole `/api/v1` group) · `login` 5/min per email+IP **and** 20/min per IP ·
`register` 5/min per IP · `password` 5/min per user (`PATCH /me/password`, `PUT /profile/password`) · `uploads` `MATERIALS_UPLOADS_PER_MINUTE` (10)/min per user on `POST materials`
(web + API) · `ai` `AI_REQUESTS_PER_MINUTE` (6)/min per user on the generate POSTs (web + API) · `quiz-submit` 20/min · `ai-report`
10/min. Login/register limiters are used on the web POSTs too. AI quota + cooldown are separate (`AiQuota`).

### Current API (contract version v1, Milestone 4)

Auth: `POST auth/register` (201) · `POST auth/login` (wrong credentials → 422, suspended → 403) ·
`POST auth/logout` · `POST auth/logout-all` (all tokens + web sessions) · `GET me`.
Profile: `PATCH me` (name only; `data.user`) · `PATCH me/password` (current + new + confirmation; keeps the
calling token, revokes the others and the web sessions; 5/min).
Materials (Bearer, owner-only): `GET materials` (paginated, `search`/`subject`/`status`/`per_page` ≤ 50,
newest first) · `POST materials` (multipart `file` or `text`, + `title`, `subject`; 201 with
`data.material`) · `GET materials/{id}` (`data.material` with `preview`) · `GET materials/{id}/text`
(409 until ready) · `PATCH materials/{id}` · `DELETE materials/{id}` · `GET materials/{id}/download`
(binary) · `GET subjects` (`data.subjects`).
AI (Bearer, owner-only): `POST/GET materials/{id}/summary` (`regenerate=1`) · `POST/GET materials/{id}/flashcards`
(`count` 5–30) · `GET materials/{id}/topics` · `POST ai/report` · `GET ai/usage`. POST: 200 saved result reused,
201 generated, 202 queued, 409 not ready / in progress, 429 quota/cooldown, 502/503 AI failure
(`data.generation.error_code`). Errors that carry data use `ApiResponse::failure()`.
Quizzes: `POST materials/{id}/quizzes` (`count`, `difficulty`, `topic_id`) · `GET quizzes` (`material_id`, `status`) ·
`GET/DELETE quizzes/{id}` · `POST quizzes/{id}/retry` · `GET/POST quizzes/{id}/attempts` · `GET attempts` ·
`GET attempts/{id}` (409 before submission). Submit: 201 new, 200 same `client_uuid` again.
Tokens: one per `device_name`, expire after `API_TOKEN_EXPIRATION_DAYS` (30) days, no refresh endpoint.

### Website routes

`/` landing · `/login`, `/register` (guest) · `/dashboard` (stat cards + recent materials) ·
`/materials` (list, filters, auto-refresh while processing) · `/materials/create` (upload / paste tabs) ·
`/materials/{id}?tab=overview|summary|key-points|flashcards|quiz` (detail, AI tabs, rename, delete, download) ·
`POST /materials/{id}/summary|flashcards`, `GET /materials/{id}/ai-status` (poller JSON), `POST /ai/reports` ·
`/quizzes` (`?tab=history`), `/quizzes/{id}` (take), `POST /quizzes/{id}/attempts` (fetch → JSON redirect),
`/attempts/{id}` (result), `/quizzes/statuses` (poller) · `/study-lab` · `/materials/{id}/text` · `/materials/statuses`
(JSON for the poller) · `/profile` (edit name, `PUT /profile/password`, `POST /profile/logout-all` which
also signs out this browser) · `/admin` (`role:admin`) · `POST /logout` · `/up` health. All signed-in
routes: `auth` + `active`. Sidebar items not built yet (Progress, Revision) show "Soon".
Sidebar header: logo + collapse toggle (`#sidebar-collapse`, tooltip); collapsed = logo mark only, which
is the expand toggle (`#sidebar-expand`).

---

## 6. Tests

- PHPUnit classes (not Pest) in `tests/Feature/{Api/V1,Api/V1/Materials,Web,Materials,Database}` and
  `tests/Unit`, using `RefreshDatabase`.
- Helpers in `tests/TestCase.php`: `$this->assertApiEnvelope($response, bool $success)`,
  `$this->bearerFor($user)` (real Sanctum token), `$this->fixtureUpload('sample.pdf')` and
  `$this->uploadFromString($name, $contents)` (real `UploadedFile`s whose MIME is sniffed from content).
  `withoutVite()` is applied globally.
- Fixtures in `tests/Fixtures`: `sample.pdf` (2 pages of text), `scanned.pdf` (image only), `notes.txt`.
- Use `Storage::fake('local')` in any test that stores files.
- After revoking a token or switching users inside a test, call `$this->app['auth']->forgetGuards()`
  before the next request.
- Every factory must produce a consistent record (`SchemaTest` checks all of them). `MaterialFactory` has
  `ready()`, `processing()`, `failed()`, `plainText()` states.
- **Status:** 300 tests, all passing; Pint clean; `npm run build` OK (2026-12-28, M4). The quiz tests also
  pass on MySQL 8.4. Dark mode + 390 px width checked with axe-core on the quiz pages and dashboard (0 violations).
- Quiz tests live in `tests/Feature/Quizzes`; `Quiz::factory()->withQuestions($count, $topic, $correctIndex)`,
  `quizPayload()` in `FakesGemini`.
- AI tests live in `tests/Feature/Ai` (+ `tests/Unit/TextChunkerTest`) and use `Tests\Concerns\FakesGemini`
  (`fakeGemini(...responses)`, `geminiOk(payload)`, `geminiError(status, …)`, `summaryPayload()`, …).
- Migration `2026_12_21_100000_normalize_user_name_case` rewrites existing ALL CAPS / all-lowercase names
  (no-op `down`). Run `php artisan migrate` on MySQL to apply it.

---

## 7. Milestones

| # | Scope | Status |
|---|---|---|
| 1 | Project setup, migrations + models + factories for all tables, Sanctum auth (web session + API tokens), landing / login / register / dashboard / admin placeholder, error pages, tests | **Done** |
| 2 | Design system (DESIGN.md, tokens, light/dark, Blade components, all pages redesigned, responsive + accessible) and study materials: upload PDF/TXT or paste text, private storage, smalot text extraction in a queued job, list/search/show/rename/delete/download, web + API, tests, docs | **Done** (2026-12-20; UI polish + Profile page 2026-12-21), verified by the user |
| 3 | AI Study Lab with Gemini: provider + prompts + validation, summary / key points / key terms, flashcards (5–30, study mode), topics (3–10), saved results + regenerate, queued jobs with status, quota + cooldown + rate limits, `ai_usage_logs`, `ai_reports`, Study Lab page, `studymate:ai-check` | **Done** (2026-12-22), verified by the user |
| 4 | Quizzes + attempts (MCQ generation, idempotent `client_uuid`, scoring, no answer leaks) | **Done** (2026-12-28), awaiting user confirmation |
| 5 | Adaptive engine (rule-based, explainable) + spaced repetition + revision planner | Next (wait for the go-ahead) |
| 6 | Analytics (streak, progress, weak topics) + admin panel (users, AI usage) | Planned |

### Workflow for every milestone (definition of done)

1. Build only that milestone's scope, following §4.
2. Write feature tests (API + web, including ownership/404 and validation cases).
3. Run **all** tests (`php artisan test`), `vendor/bin/pint` and `npm run build`. Everything must pass.
4. Give the user manual test steps for the **browser** (desktop + mobile width) and **Postman** (with
   example requests and bodies).
5. Update `README.md`, `docs/API_CONTRACT.md` (endpoints, index, changelog, status line) and, for UI,
   `docs/DESIGN.md`.
6. Update §7 of this file.
7. **Stop and wait for the user's confirmation** before starting the next milestone.
