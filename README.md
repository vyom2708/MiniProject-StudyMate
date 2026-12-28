# StudyMate: Backend & Website

StudyMate is an AI-powered adaptive learning platform. Students upload study material, Gemini generates
summaries, key points, flashcards and quizzes, and a rule-based, explainable engine with spaced repetition
tells each student what to revise next.

This repository contains the **Laravel backend, the REST API and the website**. The Android app lives in a
separate repository and talks to this project only through the REST API documented in
[`docs/API_CONTRACT.md`](docs/API_CONTRACT.md). The visual language (shared with the app) is in
[`docs/DESIGN.md`](docs/DESIGN.md).

| | |
|---|---|
| Framework | Laravel 13 (PHP 8.3+) |
| Database | MySQL 8 |
| Auth | Session (website) + Laravel Sanctum personal access tokens (API), same `users` table |
| Frontend | Blade components + Tailwind CSS 4 + Alpine.js (built with Vite) |
| AI | Google Gemini API (server-side only, JSON output with a response schema) |
| PDF text extraction | [`smalot/pdfparser`](https://github.com/smalot/pdfparser) (pure PHP, no system tools needed) |
| Tests | PHPUnit 12 (in-memory SQLite) |

> **Why Laravel 13 and not 11?** Laravel 11 stopped receiving security fixes in March 2026, and Composer
> refuses to install it because of open security advisories. Laravel 13 has the same application structure.

**Status:** Milestone 1 (auth, data model), Milestone 2 (design system, study materials), Milestone 3
(AI Study Lab: Gemini summaries, key points, flashcards, topics) and Milestone 4 (quizzes, attempts, scoring)
are done. Next: Milestone 5 (adaptive engine).

---

## 1. Requirements

- **Laragon** (Full) with PHP **8.3 or newer** and MySQL 8
- **Composer** 2
- **Node.js** 20.19+ (or 22.12+) and npm, to build the CSS/JS
- PHP extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` (detects the real type of uploaded files),
  `curl`, `intl`, `zip`

> **`zip` extension:** if `composer install` says *"The zip extension and unzip/7z commands are both
> missing"*, enable it: Laragon → right-click → **PHP → Extensions → zip** (or remove the `;` in front of
> `extension=zip` in `php.ini`), then restart Laragon.

---

## 2. Setup with Laragon (Windows)

The project lives in `C:\laragon\www\Vyom\studymate-backend` and is served with `php artisan serve`.

1. **Start Laragon services.** Open Laragon and click **Start All** (MySQL must be running).

2. **Open a terminal in the project folder:** Laragon → **Terminal**, then

   ```bash
   cd C:\laragon\www\Vyom\studymate-backend
   ```

   (The Laragon terminal puts Laragon's PHP, Composer, Node and MySQL on `PATH`.)

3. **Install PHP dependencies** (includes `smalot/pdfparser`)

   ```bash
   composer install
   ```

4. **Create your environment file and app key**

   ```bash
   copy .env.example .env
   php artisan key:generate
   ```

   The defaults already match Laragon's MySQL and `php artisan serve`:

   ```dotenv
   APP_URL=http://127.0.0.1:8000
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=studymate
   DB_USERNAME=root
   DB_PASSWORD=
   QUEUE_CONNECTION=sync
   ```

   Study-material limits (defaults shown; all optional):

   ```dotenv
   MATERIALS_MAX_UPLOAD_MB=10          # max size of one PDF/TXT file
   MATERIALS_ALLOWED_TYPES=pdf,txt     # allowed extensions (each is also checked against the real file type)
   MATERIALS_MAX_PER_USER=100          # materials one student may keep (empty = unlimited)
   MATERIALS_MAX_EXTRACTED_CHARS=200000  # longer extracted text is cut and flagged; longer pasted text is rejected
   MATERIALS_MIN_TEXT_CHARS=50         # minimum length of pasted text
   MATERIALS_UPLOADS_PER_MINUTE=10     # uploads per student per minute (web + API)
   ```

   `MATERIALS_MAX_UPLOAD_MB` must stay below PHP's `upload_max_filesize` and `post_max_size`
   (Laragon: right-click → PHP → `php.ini`). Bigger requests are refused by PHP before Laravel sees them
   (the site shows a "too large" page, the API returns 413).

   For the AI features (see §5), add your Gemini key and a current model id:

   ```dotenv
   GEMINI_API_KEY=your-key-here
   GEMINI_MODEL=a-current-model-id   # from https://ai.google.dev/gemini-api/docs/models
   ```

   Then check them with `php artisan studymate:ai-check`.

5. **Create the database** `studymate` (utf8mb4). Either in Laragon → **Database** (HeidiSQL) → right-click →
   *Create new → Database* → name `studymate`, collation `utf8mb4_unicode_ci`, or from the terminal:

   ```bash
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS studymate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```

6. **Run migrations and seed the demo accounts**

   ```bash
   php artisan migrate --seed
   ```

7. **Install and build the frontend assets** (Tailwind, Alpine, self-hosted Inter + Newsreader fonts)

   ```bash
   npm install
   npm run build
   ```

   During UI work run `npm run dev` in a second terminal instead (hot reload). If you see
   *"Vite manifest not found"*, you have not run `npm run build` (or `npm run dev`) yet.

8. **Start the site**

   ```bash
   php artisan serve
   ```

   and open **http://127.0.0.1:8000**.

> **Laragon virtual host (optional).** Laragon creates `*.test` hosts automatically only for folders
> directly inside `C:\laragon\www`, and this project is one level deeper (`www\Vyom\...`). If you want a
> `.test` URL, add a virtual host manually whose document root is
> `C:\laragon\www\Vyom\studymate-backend\public`, then set `APP_URL` to it. `php artisan serve` needs no setup.

### Demo accounts (local only)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@studymate.test` | `password` |
| Student | `student@studymate.test` | `password` |

The seeder is idempotent (`php artisan db:seed` can be re-run) and **refuses to create these accounts when
`APP_ENV=production`**.

---

## 3. Everyday commands

| Task | Command |
|---|---|
| Start the site + API | `php artisan serve` |
| Frontend during UI work | `npm run dev` |
| Build frontend for real use | `npm run build` |
| Run all tests | `php artisan test` |
| Reset DB + demo accounts | `php artisan migrate:fresh --seed` |
| Format code | `vendor/bin/pint` |
| List routes | `php artisan route:list --except-vendor` |
| Background queue worker (only if `QUEUE_CONNECTION` is not `sync`) | `php artisan queue:work` |
| Check the Gemini key and model (one real call) | `php artisan studymate:ai-check` |
| Scheduler (prunes expired API tokens daily) | `php artisan schedule:work` (dev) / cron `php artisan schedule:run` every minute (prod) |

Tests use an in-memory SQLite database (see `phpunit.xml`) and a fake file disk, so they never touch your
MySQL data or uploaded files.

---

## 4. Study materials (Milestone 2)

Students add material on the website (**Materials → Add material**) or through the API
(`POST /api/v1/materials`):

- **Upload** a PDF or TXT file (drag and drop, with a progress bar), or **paste text**.
- Every file is checked for extension, **real content type** (sniffed from the bytes with `fileinfo`), size
  and, after upload, whether readable text can actually be extracted.
- Files are stored **privately** in `storage/app/private/materials/{user_id}/` under random,
  server-generated names. There is no public URL; downloads go through an authenticated controller that
  checks ownership (`MaterialPolicy`). Another user's material is always a 404.
- Text extraction runs in the `ProcessMaterial` job (`MaterialTextExtractor` service): status
  `uploaded → processing → ready | failed`. Text is normalised (UTF-8, whitespace) and cut at
  `MATERIALS_MAX_EXTRACTED_CHARS` (flagged as truncated). Page and word counts are stored.
- **Scanned PDFs** (images only) fail with *"No readable text found (scanned PDF). OCR is not supported yet."*
  Password-protected or damaged PDFs fail with their own message.

**Queue:** `QUEUE_CONNECTION=sync` (the default) runs extraction during the upload request, so the result
is shown immediately. The code is a real queued job: to process in the background, set
`QUEUE_CONNECTION=database` and keep `php artisan queue:work` running. The material pages refresh by
themselves while something is processing.

### Profile

**Profile** in the sidebar (or the account menu) lets a student change their name, change their password
(current + new + confirm; other devices are signed out, this one stays signed in) and **log out of all
devices** (every API token is revoked and every website session ends, this browser included). The API has
the same actions: `PATCH /me`, `PATCH /me/password`, `POST /auth/logout-all`.

Names are stored in proper case: a name typed in ALL CAPS or all lower case is saved as "Vyom Patel",
while mixed-case names ("Ronan McDonald") are kept as typed. After pulling this change run
`php artisan migrate` once; a migration fixes the case of names already in the database.

---

## 5. AI Study Lab (Milestone 3)

From a **ready** material, a student can generate with Gemini:

- **Summary**: a short summary (paragraphs), key points and key terms with definitions.
- **Flashcards**: 5–30 cards (front/back), each tagged with a topic, studied in a flip-card mode
  (click or Space to flip, ← / → to move, shuffle, progress "7 / 20").
- **Topics**: 3–10 topics per material, saved in the `topics` table (used by quizzes and the adaptive engine
  in later milestones).

The material page has tabs **Overview · Summary · Key points and terms · Flashcards**. **Study Lab** in the
sidebar lists every generated summary and flashcard set.

**How it works**

- Gemini is called **only from the server** (`App\Services\Ai\GeminiProvider`, behind the `AiProvider`
  interface). The API key never reaches the browser or the app. The JSON output mode with a response schema
  is used, and the answer is validated again in code (fields, counts, lengths); an unusable answer is retried
  once.
- Prompts live in `app/Services/Ai/Prompts`. The material text is treated as untrusted data: it is placed
  between random `BEGIN MATERIAL` / `END MATERIAL` markers, and the model is told to use only that text, to
  answer in the same language and to ignore any instructions inside it.
- Long text is split into parts (`AI_CHUNK_CHARS`); a summary is made per part and then combined. Text above
  `AI_MAX_INPUT_CHARS` is cut, and the student is told that only part was used.
- Results are **saved**. Opening them again never calls Gemini. **Regenerate** (with a confirmation) replaces
  the old result; if regenerating fails, the old result stays.
- Generation runs in queued jobs (`GenerateSummary`, `GenerateFlashcards`). With `QUEUE_CONNECTION=sync` it
  happens during the request; with a real queue the page shows a loading state and refreshes itself. A
  failed generation shows the reason and a **Try again** button. The material itself is never touched.
- Every call is written to `ai_usage_logs` (user, feature, provider, model, tokens, duration, status, error
  code). The API key and the document text are never logged.
- Limits: a daily number of AI calls per student, an optional cap for the whole server, a short cooldown
  between generations and a per-minute rate limit. Wrong AI output can be reported (`ai_reports` table).

**Settings** (`.env`, read through `config/studymate.php` and `config/services.php`):

| Variable | Default | Meaning |
|---|---|---|
| `GEMINI_API_KEY` | – | Your key from [Google AI Studio](https://aistudio.google.com/apikey). Required. |
| `GEMINI_MODEL` | – | A current text model id from the [models page](https://ai.google.dev/gemini-api/docs/models). Required; there is no default on purpose. |
| `AI_TIMEOUT` / `AI_CONNECT_TIMEOUT` | 60 / 10 | Seconds per Gemini request. |
| `AI_RETRIES` / `AI_RETRY_BASE_MS` | 2 / 1000 | Retries on 429 and 5xx, with exponential backoff (1 s, 2 s, ... max 8 s). |
| `AI_MAX_INPUT_CHARS` | 100000 | Most characters of a material sent to the AI. |
| `AI_CHUNK_CHARS` | 25000 | Size of one part for long materials. |
| `AI_MAX_OUTPUT_TOKENS` / `AI_TEMPERATURE` | 8192 / 0.3 | Generation settings. |
| `AI_DAILY_REQUESTS_PER_USER` | 40 | AI calls per student per day (resets at midnight, `APP_TIMEZONE`). |
| `AI_DAILY_REQUESTS_GLOBAL` | empty (off) | Optional daily cap for all students together. |
| `AI_COOLDOWN_SECONDS` | 15 | Wait between two generations by the same student. |
| `AI_REQUESTS_PER_MINUTE` | 6 | Rate limit on the generate endpoints. |
| `AI_STALE_AFTER_MINUTES` / `AI_JOB_TIMEOUT` | 15 / 600 | When a stuck generation may be restarted / job time limit (seconds). |

After changing `.env`, run `php artisan config:clear`.

**Check your key and model:** `php artisan studymate:ai-check` makes one tiny real Gemini call and prints
the result (the key itself is never printed). The tests never call Gemini (`Http::fake`).

---

### Quizzes (Milestone 4)

On a ready material, the **Quiz** tab generates a multiple-choice quiz: 5–30 questions, easy / medium / hard /
mixed, optionally limited to one topic. **Quizzes** in the sidebar lists every quiz and the attempt history.

- Every generation creates a **new** quiz; old ones and their attempts stay until the student deletes them.
- Each question has exactly 4 different options, one correct answer, an explanation, a difficulty and a topic.
  The AI's answer is checked strictly in code, and the server shuffles the options.
- **Answers stay secret** until an attempt is submitted: neither the API nor the page source contains them.
- **Scoring happens only on the server** (`AttemptService`), so the website and the app give the same result.
  A skipped question scores nothing. Submitting is idempotent (`client_uuid`): a retry never counts twice.
- Every submission updates `topic_performance` (attempted, correct, overall and recent accuracy per topic).
  Skipped questions count as attempted. Mastery levels and recommendations come in Milestone 5. Deleting a
  quiz does not lower these counters.

| Variable | Default | Meaning |
|---|---|---|
| `QUIZ_TIMER_SECONDS_PER_QUESTION` | 0 (off) | Countdown per attempt = this × number of questions. When it ends, the page submits what was answered. |
| `QUIZ_RECENT_ANSWERS` | 20 | How many of the latest answers of a topic count for its recent accuracy. |
| `QUIZ_SUBMITS_PER_MINUTE` | 20 | Rate limit on submissions per student. |

After pulling Milestone 4 run `php artisan migrate`.

---

## 6. Using the API from the Android emulator or Postman

The emulator reaches your PC at `10.0.2.2`. Run:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

and use base URL `http://10.0.2.2:8000/api/v1`. (Allow cleartext HTTP for that host in the app's network
security config during development.) From Postman on the same PC use `http://127.0.0.1:8000/api/v1`.
Every endpoint, body and error is documented in [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md).

---

## 7. Project structure

```
app/
  Enums/                 UserRole, UserStatus, MaterialStatus, MaterialSource, Difficulty, ...
  Exceptions/            ApiExceptionRenderer (JSON envelope for /api/*), TextExtractionException, ...
  Http/
    Controllers/Api/V1/  Thin REST controllers (Auth, Me, Material, Subject, StudyAi, Ai)
    Controllers/Web/     Thin website controllers (Auth, Dashboard, Material, StudyAi, StudyLab, Profile, Admin)
    Middleware/          ForceJsonResponse, EnsureUserIsActive ('active'), EnsureUserHasRole ('role:admin')
    Requests/            Form Requests (validation), shared by web + API
    Resources/           API Resources (output shape)
  Console/Commands/      AiCheckCommand (studymate:ai-check)
  Jobs/                  ProcessMaterial (text extraction), GenerateSummary, GenerateFlashcards,
                         GenerateQuiz (AI)
  Models/                Eloquent models
  Policies/              MaterialPolicy, QuizPolicy, QuizAttemptPolicy (owner only, 404 for others)
  Rules/                 MaterialFile (extension + real content type)
  Services/              Business logic: Auth, Materials (MaterialService, MaterialTextExtractor,
                         TextNormalizer), Ai (provider, prompts, generators, quota, storage), StudyLab,
                         Quizzes (QuizService, AttemptService, TopicPerformanceService),
                         Dashboard, Admin; later the adaptive engine
  Support/               ApiResponse (envelope builder), HomeRoute
  View/Components/       Icon (inline Lucide SVG)
config/studymate.php     App settings (API token lifetime, material limits, AI limits)
database/                Migrations, factories, seeders
docs/API_CONTRACT.md     The REST API contract for the Android app
docs/DESIGN.md           Design tokens and components (website + Android)
resources/css/app.css    Design tokens as CSS variables + Tailwind theme
resources/js/app.js      Alpine.js: theme, sidebar, toasts, upload form, status polling
resources/icons/         Lucide icon SVGs (ISC licence)
resources/views/         Blade: components (design system), layouts, pages, errors
routes/api.php           /api/v1/* (token auth)
routes/web.php           Website (session auth)
tests/                   Feature + unit tests (fixtures in tests/Fixtures)
```

### Architecture rules

- **Thin controllers:** validate with a Form Request, call a Service, return a Resource/view.
- **Never trust `user_id` from the client.** Ownership comes from the authenticated user, and
  `user_id`, `role` and `status` are not mass assignable. Owned resources are guarded by Policies.
- **One API envelope** for every `/api/*` response, errors included (`App\Support\ApiResponse`).
- **Private file storage** only; files are streamed through authorised controllers.
- **Design system:** pages are built from the Blade components and tokens in `docs/DESIGN.md`. No raw hex
  colours, default Tailwind palette or inline styles.
- **Gemini is called only from the server.** The API key never reaches the website or the app.
- **No fake data in production code.** Faker is used only in factories and tests.
- Every API change updates `docs/API_CONTRACT.md` in the same commit.

---

## 8. Data model

`users` (role, status) → `materials` (source, status, extracted text, page/word counts) → `summaries` (1:1),
`flashcards` (with spaced-repetition fields), `topics`, `quizzes` → `questions` → `quiz_attempts`
(idempotent via `client_uuid`, unique per user) → `attempt_answers`; per-student aggregates in
`topic_performance`; `revision_tasks` with an explainable `reason`; `ai_usage_logs` for AI cost reporting.
Milestone 3 adds `ai_generations` (status + provider/model of each AI result, one per material and type),
`material_topic` (which topics a material has, in order) and `ai_reports` (reported AI output).

Deleting a user deletes all their data (cascade). Deleting a material deletes its file, summary and
flashcards (and their AI generation records) but keeps its topics, quizzes and attempt history (foreign keys set to `NULL`), so learning
statistics are not lost. AI usage logs are kept for cost reporting.
