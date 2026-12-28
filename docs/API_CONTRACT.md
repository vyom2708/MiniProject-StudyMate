# StudyMate REST API Contract

> **Status:** Milestone 4 (auth + study materials + profile + AI Study Lab + quizzes). **Version:** `v1`. **Last updated:** 2026-12-28
>
> This is the contract between the StudyMate backend and its clients (the Android app first).
> It is updated in the same change as any endpoint it describes. If the code and this document
> disagree, that is a bug.

---

## 1. Basics

| Item | Value |
|---|---|
| Base URL (local, `php artisan serve`) | `http://127.0.0.1:8000/api/v1` (recommended) |
| Base URL (local, Laragon virtual host) | `http://<your-vhost>/api/v1`. Only if you created a vhost whose document root is the project's `public` folder (see README §2). |
| Base URL (Android emulator to host machine) | `http://10.0.2.2:8000/api/v1` (run `php artisan serve --host=0.0.0.0`) |
| Format | JSON in, JSON out (UTF-8) |
| Auth | `Authorization: Bearer <token>` (Laravel Sanctum personal access token) |
| Dates | ISO 8601 with offset, UTC, e.g. `2026-12-20T13:34:24+00:00` |
| IDs | Positive integers |

### Required request headers

```
Accept: application/json
Content-Type: application/json        (for requests with a body; file uploads use multipart/form-data)
Authorization: Bearer <token>         (for protected endpoints)
```

One endpoint does not answer with the JSON envelope on success: `GET /materials/{id}/download` returns the
file itself (binary). Its errors are still JSON envelopes.

The server always answers with JSON under `/api/*`, even if `Accept` is missing, but clients should still send it.

### Versioning

All endpoints live under `/api/v1`. Backwards-incompatible changes go into a new version (`/api/v2`).
Within `v1` the server may **add** new fields to responses at any time. Clients must ignore unknown fields.

---

## 2. Response envelope

**Every** response under `/api/*` (success or error) has exactly this shape:

```json
{
  "success": true,
  "data": {},
  "message": "",
  "errors": {}
}
```

| Key | Type | Notes |
|---|---|---|
| `success` | boolean | `true` for 2xx, `false` otherwise. |
| `data` | object | The payload. Always an object, `{}` when empty (never `null` or `[]`). |
| `message` | string | Human-readable summary. May be `""`. Safe to show to the user. |
| `errors` | object | Field validation errors: `{ "field": ["message", ...] }`. `{}` when none. |

> In local development only (`APP_DEBUG=true`), a 500 response also carries a top-level `debug` object
> with exception details. It never appears in production. Clients must not depend on it.

### Kotlin model (suggested)

```kotlin
data class ApiEnvelope<T>(
    val success: Boolean,
    val data: T?,
    val message: String,
    val errors: Map<String, List<String>> = emptyMap(),
)
```

---

## 3. Status codes and errors

| Code | When | `message` | `errors` |
|---|---|---|---|
| 200 | OK | varies | `{}` |
| 201 | Resource created | varies | `{}` |
| 202 | Accepted: background work was queued; poll the resource | varies | `{}` |
| 401 | Missing, invalid, expired or revoked token | `Unauthenticated.` | `{}` |
| 403 | Account suspended, or not allowed to do this | e.g. `Your account has been suspended. Please contact support.` | `{}` |
| 404 | Unknown endpoint / resource not found (or not yours) | `Endpoint not found.` / `Resource not found.` | `{}` |
| 405 | Wrong HTTP method | `Method not allowed.` | `{}` |
| 409 | The resource is not in the right state yet (e.g. material text requested while it is still processing) | explains why | `{}` |
| 413 | Request body larger than the server's PHP limit (`post_max_size`) | `The upload is too large.` | `{}` |
| 422 | Validation failed, or wrong email/password at login | `The given data was invalid.` | field errors |
| 429 | Rate limit hit | `Too many requests. Please slow down and try again later.` | `{}` |
| 500 | Server error | `Server error. Please try again later.` | `{}` |
| 502 | The AI service returned an unusable or blocked answer (AI endpoints only) | friendly explanation | `{}` |
| 503 | The AI service is unavailable, timed out, over its quota or not configured (AI endpoints only) | friendly explanation | `{}` |

**Client rules:**

- **401** on any protected endpoint: delete the stored token and send the user to the login screen.
- **403** with the suspension message: show it and sign the user out.
- **422**: show `errors[field][0]` under each matching input; fall back to `message`.
- **429**: read the `Retry-After` response header (seconds) and wait before retrying.
- **Error with data:** some errors (AI quota, AI failures) carry details in `data` (for example `data.error_code`,
  `data.generation`). `data` is still always an object.

### Example 422

```json
{
  "success": false,
  "data": {},
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The email has already been taken."],
    "password": ["The password field must be at least 8 characters."]
  }
}
```

### Example 401

```json
{ "success": false, "data": {}, "message": "Unauthenticated.", "errors": {} }
```

---

## 4. Rate limits

| Scope | Limit | Key |
|---|---|---|
| All `/api/v1/*` requests | 60 / minute | user id when authenticated, otherwise IP |
| `POST /auth/login` | 5 / minute **and** 20 / minute | email + IP, and IP |
| `POST /auth/register` | 5 / minute | IP |
| `POST /materials` (file upload or pasted text) | 10 / minute (server setting `MATERIALS_UPLOADS_PER_MINUTE`) | user id |
| `PATCH /me/password` | 5 / minute (failed and successful attempts) | user id |
| `POST /materials/{id}/summary`, `POST /materials/{id}/flashcards`, `POST /materials/{id}/quizzes`, `POST /quizzes/{id}/retry` (`ai`) | 6 / minute (`AI_REQUESTS_PER_MINUTE`) | user id |
| `POST /quizzes/{id}/attempts` (`quiz-submit`) | 20 / minute (`QUIZ_SUBMITS_PER_MINUTE`) | user id |
| `POST /ai/report` (`ai-report`) | 10 / minute | user id |

**AI quota (separate from rate limits):** each student has a daily number of AI calls
(`AI_DAILY_REQUESTS_PER_USER`, default 40; see `GET /ai/usage`) and a cooldown between two generations
(`AI_COOLDOWN_SECONDS`, default 15). The server can also set a daily cap for all students
(`AI_DAILY_REQUESTS_GLOBAL`). These return 429 with `data.error_code` (§7.16).

Responses include `X-RateLimit-Limit` and `X-RateLimit-Remaining` headers. A 429 also includes `Retry-After`.

---

## 5. Authentication model

- `register` and `login` return a **plain-text token** once. Store it securely
  (e.g. EncryptedSharedPreferences / DataStore with Tink) and send it as `Authorization: Bearer <token>`.
- One token per device. Send a meaningful `device_name` (e.g. `"Pixel 8 – Android 15"`) so the user can
  manage sessions later.
- Tokens expire after **30 days** by default (server setting `API_TOKEN_EXPIRATION_DAYS`).
  `expires_at` in the login/register response says when. `null` means it never expires.
  An expired token gets **401**. Log in again; there is no refresh endpoint in v1.
- `logout` revokes only the token used for that request. Other devices stay signed in.
- `logout-all` revokes **every** token of the user and ends their website sessions (§7.15).
- Changing the password (§7.14) revokes every **other** token and website session; the token that made
  the request keeps working.
- Website session cookies **never** authenticate API requests; only Bearer tokens do.
- Clients can never choose a role or status. Every registration creates an active `student`.

---

## 6. Objects

### User

```json
{
  "id": 2,
  "name": "Demo Student",
  "email": "student@studymate.test",
  "role": "student",
  "status": "active",
  "email_verified_at": "2026-12-20T13:34:12+00:00",
  "last_login_at": "2026-12-20T13:34:24+00:00",
  "created_at": "2026-12-20T13:34:13+00:00"
}
```

| Field | Type | Notes |
|---|---|---|
| `id` | integer | |
| `name` | string | 2–100 chars, stored in proper case (see §7.1) |
| `email` | string | Always lowercase |
| `role` | string enum | `student` \| `admin` |
| `status` | string enum | `active` \| `suspended` |
| `email_verified_at` | string \| null | ISO 8601 |
| `last_login_at` | string \| null | ISO 8601. Set by login, not by register. |
| `created_at` | string | ISO 8601 |

### AuthToken (data of login/register)

| Field | Type | Notes |
|---|---|---|
| `token` | string | Plain-text token, format `<id>\|<random>`. Shown only once. |
| `token_type` | string | Always `"Bearer"` |
| `expires_at` | string \| null | ISO 8601, or `null` if it never expires |
| `user` | User | |

### Material

A study material: an uploaded PDF or TXT file, or pasted text. Its text is extracted on the server.

```json
{
  "id": 12,
  "title": "Photosynthesis notes",
  "subject": "Biology",
  "source": "pdf",
  "status": "ready",
  "error_message": null,
  "has_file": true,
  "original_name": "photosynthesis-notes.pdf",
  "mime": "application/pdf",
  "size": 48213,
  "page_count": 2,
  "word_count": 1840,
  "char_count": 11532,
  "is_truncated": false,
  "preview": "Photosynthesis basics. Plants convert light energy into chemical energy...",
  "processed_at": "2026-12-20T14:02:11+00:00",
  "created_at": "2026-12-20T14:02:10+00:00",
  "updated_at": "2026-12-20T14:02:11+00:00"
}
```

| Field | Type | Notes |
|---|---|---|
| `id` | integer | |
| `title` | string | 1–150 chars. Defaults to the file name (without extension) for uploads. |
| `subject` | string | 1–100 chars, free text chosen by the student (e.g. `"Biology"`). |
| `source` | string enum | `pdf` \| `txt` \| `paste` |
| `status` | string enum | `uploaded` → `processing` → `ready` \| `failed` (see below) |
| `error_message` | string \| null | Set when `status` is `failed`. Written for the student; show it as-is. |
| `has_file` | boolean | `true` for `pdf`/`txt` (downloadable), `false` for pasted text. |
| `original_name` | string \| null | The uploaded file's name (sanitised). `null` for pasted text. |
| `mime` | string \| null | Content type detected by the server (`application/pdf`, `text/plain`). |
| `size` | integer \| null | Bytes of the uploaded file, or of the pasted text. |
| `page_count` | integer \| null | PDFs only, once `ready`. |
| `word_count` | integer \| null | Once `ready`. |
| `char_count` | integer \| null | Characters of the extracted text, once `ready`. |
| `is_truncated` | boolean | `true` if the extracted text was cut at the server limit (200 000 characters by default). |
| `preview` | string \| null | **Only in single-material responses** (create, show, update), not in lists. The first 600 characters of the text (plus `...` if longer) when `ready`, otherwise `null`. |
| `processed_at` | string \| null | ISO 8601. When extraction finished (successfully or not). |
| `created_at`, `updated_at` | string | ISO 8601 |

The full text is never part of this object; get it from `GET /materials/{id}/text`. The server's storage
path is never exposed.

**Status lifecycle**

| Status | Meaning | Client should |
|---|---|---|
| `uploaded` | Saved, waiting for text extraction | Show "Queued", poll `GET /materials/{id}` every few seconds |
| `processing` | Text extraction running | Same as above |
| `ready` | Text available | Enable reading / (later) AI features |
| `failed` | No usable text | Show `error_message`; the student can delete it and try another file |

With the default server setup (`QUEUE_CONNECTION=sync`) extraction finishes during the upload request, so
`POST /materials` already returns `ready` or `failed`. Clients must still handle `uploaded`/`processing`,
because production may process in the background.

Typical `error_message` values:

- `No readable text found (scanned PDF). OCR is not supported yet.`
- `This PDF is password-protected or encrypted. Remove the protection and upload it again.`
- `The PDF could not be read. It may be damaged or use an unsupported format.`
- `No readable text found in this material.`

### AiGeneration (status of one AI result)

Every AI endpoint for a material returns `data.generation` for that result. There is one generation per
material and type (`summary`, `flashcards`, `topics`). A new generation replaces the old one. A quiz has the
same object in `quiz.generation` (type `quiz`), but every generation is a new quiz.

```json
{
  "type": "summary",
  "status": "ready",
  "error_code": null,
  "error_message": null,
  "provider": "gemini",
  "model": "gemini-3.5-flash-lite",
  "is_partial": false,
  "input_chars": 18342,
  "source_chars": 18342,
  "chunk_count": 1,
  "request_count": 1,
  "requested_count": null,
  "generated_at": "2026-12-22T10:15:03+00:00",
  "started_at": "2026-12-22T10:14:51+00:00",
  "finished_at": "2026-12-22T10:15:03+00:00"
}
```

| Field | Notes |
|---|---|
| `status` | `none` (never requested) · `pending` (queued) · `generating` · `ready` · `failed`. While `pending`/`generating`, poll the matching `GET` every 3–5 s. |
| `error_code`, `error_message` | Set only when `failed`. `error_message` is student-facing; show it next to a **Retry** button. Codes are listed below. |
| `provider`, `model` | Provider and model that made the **current** saved content. |
| `is_partial` | `true` when the material was longer than the server's input cap (`AI_MAX_INPUT_CHARS`, default 100 000 characters), so only the first `input_chars` of `source_chars` were used. Show a short notice. |
| `chunk_count`, `request_count` | How many parts the text was split into, and how many AI calls the result took. |
| `requested_count` | Flashcards and quizzes: the count asked for. Otherwise `null`. |

**Failed generations keep the previous content.** If a regeneration fails, `status` is `failed` but
`summary` or `flashcards` still contain the last good result. Show both the content and the error.

**`error_code` values**

| Code | Meaning | HTTP when returned by a `POST` |
|---|---|---|
| `malformed_output` | The AI answer failed validation twice (the server retries once). | 502 |
| `safety_block` | The provider refused the material under its content rules. | 502 |
| `provider_error` | The provider rejected the request. | 502 |
| `timeout` | The provider did not answer in time (`AI_TIMEOUT`, default 60 s). | 503 |
| `provider_quota` | The provider's own rate limit or quota was hit (after retries with backoff). | 503 |
| `provider_unavailable` | Provider outage or network failure (after retries). | 503 |
| `provider_auth`, `model_not_found`, `not_configured` | Server-side configuration problem. The student sees a generic message. | 503 |
| `material_not_ready` | The material stopped being ready before the job ran. | 409 |
| `interrupted` | A run stayed in progress longer than `AI_STALE_AFTER_MINUTES` (15); it can be started again. | – |
| `internal` | Unexpected server error. | 500 |

### Summary

```json
{
  "id": 7,
  "material_id": 12,
  "paragraphs": ["Cells are the basic unit of life...", "The membrane controls..."],
  "key_points": ["All living things are made of cells.", "Mitochondria release energy."],
  "key_terms": [{ "term": "Osmosis", "definition": "Movement of water across a membrane." }],
  "provider": "gemini",
  "model": "gemini-3.5-flash-lite",
  "generated_at": "2026-12-22T10:15:03+00:00"
}
```

Limits enforced by the server: 1–6 paragraphs, 1–12 key points, 0–15 key terms. All text is plain text
(no Markdown or HTML), in the same language as the material.

### Flashcard

```json
{ "id": 31, "material_id": 12, "front": "What does osmosis move?", "back": "Water, across a partially permeable membrane.", "topic": { "id": 4, "name": "Osmosis" } }
```

`topic` can be `null`. Front ≤ 300 characters, back ≤ 800. Spaced-repetition fields are not exposed yet.

### Topic

```json
{ "id": 4, "name": "Osmosis", "subject": "Biology" }
```

Topics are unique per user + subject + name, so two materials in the same subject can share a topic.
A material gets 3–10 topics on its first AI generation, in the order the AI listed them.

### AiReport

```json
{ "id": 3, "artifact_type": "flashcard", "artifact_id": 31, "material_id": 12, "reason": "The answer is wrong.", "status": "open", "created_at": "2026-12-22T10:20:00+00:00" }
```

### AiUsage

```json
{ "daily_limit": 40, "used_today": 3, "remaining_today": 37, "resets_at": "2026-12-23T00:00:00+00:00", "cooldown_seconds": 15, "available_in_seconds": 0 }
```

`used_today` counts AI calls that reached the provider and produced an answer (including answers that were
rejected as malformed or blocked for safety). Outages, timeouts and provider-quota failures are **not**
counted. Days follow the server time zone (`APP_TIMEZONE`, UTC by default).

### Quiz

```json
{
  "id": 9,
  "title": "Cell notes: Osmosis",
  "difficulty": "mixed",
  "question_count": 10,
  "status": "ready",
  "material": { "id": 12, "title": "Cell notes", "subject": "Biology" },
  "topic": { "id": 4, "name": "Osmosis" },
  "time_limit_seconds": null,
  "attempts_count": 2,
  "best_score": 8,
  "best_percentage": 80,
  "generation": { "type": "quiz", "status": "ready", "requested_count": 10, "...": "see AiGeneration" },
  "created_at": "2026-12-28T10:15:03+00:00"
}
```

| Field | Notes |
|---|---|
| `difficulty` | `easy` \| `medium` \| `hard` \| `mixed` |
| `question_count` | Questions in the quiz. Can be lower than `generation.requested_count` (short material); `0` until ready. |
| `status` | `pending` \| `generating` \| `ready` \| `failed` (same as `generation.status`). Error details are in `generation`. |
| `material` | `null` after the material was deleted; the quiz still works. |
| `topic` | The topic the quiz was limited to, or `null` for all topics. |
| `time_limit_seconds` | Countdown for one attempt, or `null` (default). The client runs the timer and submits when it ends; the server does not reject late submissions. |
| `best_score`, `best_percentage` | From submitted attempts; `null` before the first one. |

### Question (in a quiz to take)

```json
{ "id": 71, "position": 1, "text": "What does osmosis move?", "options": ["Salt", "Water", "Glucose", "Oxygen"], "difficulty": "easy", "topic": { "id": 4, "name": "Osmosis" } }
```

Always exactly 4 options, already shuffled by the server; keep their order, because `selected_index` (0–3)
refers to it. **The correct answer and explanation are never part of this object.** They come only with the
result of a submitted attempt.

### Attempt (history item)

```json
{
  "id": 21,
  "client_uuid": "7b1c1c9e-3a54-4c0e-9f0e-0b0a3f1f6a11",
  "quiz": { "id": 9, "title": "Cell notes: Osmosis", "difficulty": "mixed", "material": { "id": 12, "title": "Cell notes", "subject": "Biology" } },
  "score": 3,
  "total": 5,
  "percentage": 60,
  "time_spent_seconds": 184,
  "started_at": "2026-12-28T10:20:00+00:00",
  "submitted_at": "2026-12-28T10:23:04+00:00"
}
```

`percentage` is a number from 0 to 100 with up to 2 decimals.

### AttemptResult

An Attempt plus:

```json
{
  "correct_count": 3,
  "incorrect_count": 1,
  "skipped_count": 1,
  "topics": [ { "topic": { "id": 4, "name": "Osmosis" }, "correct": 3, "total": 5, "percentage": 60 } ],
  "questions": [
    {
      "id": 71, "position": 1, "text": "What does osmosis move?",
      "options": ["Salt", "Water", "Glucose", "Oxygen"],
      "difficulty": "easy", "topic": { "id": 4, "name": "Osmosis" },
      "result": "incorrect", "selected_index": 0, "correct_index": 1, "is_correct": false,
      "explanation": "Osmosis is the movement of water across a partially permeable membrane."
    }
  ]
}
```

`result` is `correct` \| `incorrect` \| `skipped` (`selected_index: null`). A skipped question scores 0, like an
incorrect one. `topic` can be `null`.

### Paginated list
Every list endpoint returns:

```json
{
  "items": [ /* objects */ ],
  "meta": { "current_page": 1, "per_page": 15, "total": 42, "last_page": 3 }
}
```

Request pages with `?page=N` (1-based) and `?per_page=N` (1–50). `items` is `[]` when there are no
results. A page past the end returns `items: []` with the real `meta`.

---

## 7. Endpoints

### 7.1 `POST /auth/register`

Create a student account and sign in on this device.

**Auth:** none · **Rate limit:** 5/min per IP

**Body**

| Field | Type | Rules |
|---|---|---|
| `name` | string | required, 2–100 chars. Trimmed, inner spaces collapsed; a name typed all in capitals or all in lower case is stored in proper case (`"VYOM PATEL"` → `"Vyom Patel"`). Mixed case is kept as typed (`"Ronan McDonald"`). |
| `email` | string | required, valid email, max 255, unique (trimmed + lowercased) |
| `password` | string | required, 8–72 chars, at least one letter and one number |
| `password_confirmation` | string | required, must equal `password` |
| `device_name` | string | optional, max 100. Default `"api"` |

Any other field (e.g. `role`) is ignored.

```json
{
  "name": "Asha Patel",
  "email": "asha@example.com",
  "password": "secret123",
  "password_confirmation": "secret123",
  "device_name": "Pixel 8"
}
```

**201 Created**

```json
{
  "success": true,
  "data": {
    "token": "2|wsajLVH8UKiEPTfV6m4wz08UaKESjw67BVquwvTuc1224c6f",
    "token_type": "Bearer",
    "expires_at": "2027-01-19T13:34:25+00:00",
    "user": {
      "id": 3,
      "name": "Asha Patel",
      "email": "asha@example.com",
      "role": "student",
      "status": "active",
      "email_verified_at": null,
      "last_login_at": null,
      "created_at": "2026-12-20T13:34:25+00:00"
    }
  },
  "message": "Account created.",
  "errors": {}
}
```

**Errors:** `422` validation (e.g. email taken, weak password, confirmation mismatch) · `429`

---

### 7.2 `POST /auth/login`

Exchange email + password for a token.

**Auth:** none · **Rate limit:** 5/min per email+IP, 20/min per IP

**Body**

| Field | Type | Rules |
|---|---|---|
| `email` | string | required, valid email (case-insensitive) |
| `password` | string | required |
| `device_name` | string | optional, max 100. Default `"api"` |

```json
{ "email": "student@studymate.test", "password": "password", "device_name": "Pixel 8" }
```

**200 OK:** same `data` shape as register, `message: "Logged in."`, and `user.last_login_at` set.

**Errors**

| Code | Case | Body |
|---|---|---|
| 422 | Missing/invalid fields | field errors |
| 422 | Wrong email or password (same response for both, to avoid account enumeration) | `errors.email: ["These credentials do not match our records."]` |
| 403 | Account suspended (no token is issued) | `message: "Your account has been suspended. Please contact support."` |
| 429 | Too many attempts | see §4 |

> Why 422 and not 401 for wrong credentials: 401 is reserved for "your token is invalid, sign in again",
> so the app can treat every 401 the same way.

---

### 7.3 `POST /auth/logout`

Revoke the token used for this request.

**Auth:** Bearer · **Body:** none

**200 OK**

```json
{ "success": true, "data": {}, "message": "Logged out.", "errors": {} }
```

**Errors:** `401` (missing/invalid token) · `403` (suspended)

After this call the same token returns `401`. Delete it locally whatever the response.

---

### 7.4 `GET /me`

The authenticated user's profile. Use it at app start to check that the stored token is still valid.

**Auth:** Bearer

**200 OK**

```json
{
  "success": true,
  "data": {
    "user": {
      "id": 2,
      "name": "Demo Student",
      "email": "student@studymate.test",
      "role": "student",
      "status": "active",
      "email_verified_at": "2026-12-20T13:34:12+00:00",
      "last_login_at": "2026-12-20T13:34:24+00:00",
      "created_at": "2026-12-20T13:34:13+00:00"
    }
  },
  "message": "",
  "errors": {}
}
```

**Errors:** `401` · `403` (suspended)

To edit the profile, change the password or sign out everywhere, see §7.13–7.15.

---

### Study materials

All material endpoints need **Bearer** auth and only ever see the token user's own materials. A material
that belongs to someone else returns exactly the same **404 `Resource not found.`** as one that does not
exist. `{id}` must be a positive integer (anything else is `404 Endpoint not found.`).

### 7.5 `GET /materials`

The user's materials, **newest first**, paginated (§6 Paginated list). List items have no `preview`.

**Query parameters** (all optional)

| Param | Rules | Effect |
|---|---|---|
| `search` | string, max 100 | Substring match on title, subject or original file name. `%` and `_` are matched literally. |
| `subject` | string, max 100 | Exact subject (use a value from `GET /subjects`) |
| `status` | `uploaded` \| `processing` \| `ready` \| `failed` | Only that status |
| `page` | integer ≥ 1 | Default 1 |
| `per_page` | integer 1–50 | Default 15 |

```
GET /api/v1/materials?search=photo&subject=Biology&status=ready&per_page=20
```

**200 OK**

```json
{
  "success": true,
  "data": {
    "items": [
      { "id": 12, "title": "Photosynthesis notes", "subject": "Biology", "source": "pdf", "status": "ready", "...": "..." }
    ],
    "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 }
  },
  "message": "",
  "errors": {}
}
```

**Errors:** `401` · `403` · `422` (invalid parameter, e.g. `status=done` or `per_page=500`)

---

### 7.6 `POST /materials`

Add a material: **either** upload a file **or** send pasted text.

**Auth:** Bearer · **Rate limit:** 10/min per user (plus the general 60/min) ·
**Content-Type:** `multipart/form-data` for a file; JSON or form data for pasted text.

**Body**

| Field | Type | Rules |
|---|---|---|
| `file` | file | Required unless `text` is sent. `.pdf` or `.txt`, at most **10 MB** (server setting `MATERIALS_MAX_UPLOAD_MB`), not empty. The server checks the **real content type** from the file's bytes, not the file name or the part's `Content-Type`. |
| `text` | string | Required unless `file` is sent. 50–200 000 characters. |
| `title` | string | Max 150. **Required with `text`**; optional with `file` (defaults to the file name). |
| `subject` | string | **Required**, max 100. |

Sending both `file` and `text` is a 422. Whitespace in `title`/`subject` is trimmed and collapsed. A user can
keep at most **100** materials (server setting `MATERIALS_MAX_PER_USER`).

File upload (curl):

```bash
curl -X POST http://127.0.0.1:8000/api/v1/materials \
  -H "Accept: application/json" -H "Authorization: Bearer <token>" \
  -F "subject=Biology" -F "title=Photosynthesis notes" -F "file=@photosynthesis-notes.pdf"
```

Pasted text (JSON):

```json
{ "title": "Cell structure", "subject": "Biology", "text": "The cell is the basic unit of life. ..." }
```

**201 Created**: `data.material` is a Material (with `preview`). The `message` tells the outcome:

| `material.status` | `message` |
|---|---|
| `ready` | `Material added.` |
| `failed` | `Material saved, but its text could not be extracted.` (see `material.error_message`) |
| `uploaded` / `processing` | `Material added. Text extraction is in progress.` |

A `failed` material is still created (201) so the student sees why; they can delete it.

**Errors**

| Code | Case | `errors` |
|---|---|---|
| 422 | No file and no text | `file: ["Choose a PDF or TXT file, or paste some text."]`, `text: ["Paste some text, or choose a file."]` |
| 422 | Wrong extension | `file: ["Only PDF and TXT files are allowed."]` |
| 422 | Content does not match the extension (e.g. an image renamed `.pdf`) | `file: ["The file content does not match its .pdf extension."]` |
| 422 | Empty file | `file: ["The file is empty."]` |
| 422 | File over the size limit | `file: ["The file may not be larger than 10 MB."]` |
| 422 | Both file and text | `text: ["Send either a file or pasted text, not both."]` |
| 422 | Pasted text without a title | `title: ["Give the pasted text a title."]` |
| 422 | Material limit reached | `material: ["You have reached the limit of 100 materials. Delete one to add a new one."]` |
| 413 | Body larger than the server's PHP `post_max_size` | `message: "The upload is too large."` |
| 429 | More than 10 uploads in a minute | see §4 |

---

### 7.7 `GET /materials/{id}`

One material, with `preview`. Poll this while `status` is `uploaded` or `processing`.

**200 OK**

```json
{ "success": true, "data": { "material": { "id": 12, "status": "ready", "preview": "...", "...": "..." } }, "message": "", "errors": {} }
```

**Errors:** `401` · `403` · `404`

---

### 7.8 `GET /materials/{id}/text`

The full extracted text (normalised: UTF-8, single spaces, at most one blank line between paragraphs).

**200 OK**

```json
{
  "success": true,
  "data": {
    "material_id": 12,
    "text": "Photosynthesis basics.\nPlants convert light energy into chemical energy...",
    "word_count": 1840,
    "char_count": 11532,
    "is_truncated": false
  },
  "message": "",
  "errors": {}
}
```

**Errors**

| Code | Case | `message` |
|---|---|---|
| 409 | Still `uploaded`/`processing` | `The text is not available yet. Try again in a few seconds.` |
| 409 | `failed` | `Text extraction failed: <error_message>` |
| 401 · 403 · 404 | | |

---

### 7.9 `PATCH /materials/{id}`

Rename a material or change its subject. Send at least one field.

**Body (JSON)**

| Field | Type | Rules |
|---|---|---|
| `title` | string | optional; if present: required, max 150 |
| `subject` | string | optional; if present: required, max 100 |

```json
{ "title": "Photosynthesis (chapter 3)" }
```

**200 OK:** `data.material` (with `preview`), `message: "Material updated."`

**Errors:** `422` (e.g. empty body → `errors.title: ["Send a new title or subject."]`) · `401` · `403` · `404`

---

### 7.10 `DELETE /materials/{id}`

Delete a material and its stored file. Its AI summary and flashcards are deleted with it;
quizzes and attempt history are kept.

**200 OK**

```json
{ "success": true, "data": {}, "message": "Material deleted.", "errors": {} }
```

**Errors:** `401` · `403` · `404`

---

### 7.11 `GET /materials/{id}/download`

Download the original uploaded file.

**200 OK:** the file bytes (not JSON), with headers:

```
Content-Type: application/pdf            (or text/plain; charset=UTF-8)
Content-Disposition: attachment; filename=photosynthesis-notes.pdf
Cache-Control: no-store, private
X-Content-Type-Options: nosniff
```

**Errors (JSON envelope):** `404 This material has no file to download.` (pasted text, or the file is
missing) · `404 Resource not found.` · `401` · `403`

---

### 7.12 `GET /subjects`

The distinct subjects of the user's materials, alphabetical. Use them for filter chips and as suggestions
in the upload form.

**200 OK**

```json
{ "success": true, "data": { "subjects": ["Biology", "Chemistry", "History"] }, "message": "", "errors": {} }
```

**Errors:** `401` · `403`

---

### Account

### 7.13 `PATCH /me`

Update the user's own profile. Only the name can be changed; the email is the login and cannot be changed
here. Any other field (`email`, `role`, `status`, ...) is ignored.

**Auth:** Bearer

**Body**

| Field | Type | Rules |
|---|---|---|
| `name` | string | required, 2–100 chars. Normalised like at registration (§7.1). |

```json
{ "name": "ASHA PATEL" }
```

**200 OK**

```json
{
  "success": true,
  "data": {
    "user": {
      "id": 3,
      "name": "Asha Patel",
      "email": "asha@example.com",
      "role": "student",
      "status": "active",
      "email_verified_at": null,
      "last_login_at": "2026-12-21T09:12:40+00:00",
      "created_at": "2026-12-20T13:34:25+00:00"
    }
  },
  "message": "Profile updated.",
  "errors": {}
}
```

**Errors:** `422` (`errors.name`) · `401` · `403`

---

### 7.14 `PATCH /me/password`

Change the password. On success every **other** token of the user is revoked and their website sessions
end; the token that made this request stays valid, so the app does not need to log in again.

**Auth:** Bearer · **Rate limit:** 5/min per user

**Body**

| Field | Type | Rules |
|---|---|---|
| `current_password` | string | required, must be the user's current password |
| `password` | string | required, 8–72 chars, at least one letter and one number, different from `current_password` |
| `password_confirmation` | string | required, must equal `password` |

```json
{ "current_password": "password", "password": "newSecret123", "password_confirmation": "newSecret123" }
```

**200 OK**

```json
{ "success": true, "data": {}, "message": "Password changed. Your other devices have been signed out.", "errors": {} }
```

**Errors**

| Code | Case | Body |
|---|---|---|
| 422 | Wrong current password | `errors.current_password: ["Your current password is incorrect."]` |
| 422 | Weak new password / confirmation mismatch | `errors.password: [...]` |
| 422 | New password equals the current one | `errors.password: ["The new password must be different from your current password."]` |
| 429 | More than 5 attempts in a minute | see §4 |
| 401 / 403 | Token invalid / account suspended | |

---

### 7.15 `POST /auth/logout-all`

Sign out of **all** devices: revokes every token of the user (including the one used for this request) and
ends all their website sessions.

**Auth:** Bearer · **Body:** none

**200 OK**

```json
{ "success": true, "data": {}, "message": "Logged out of all devices.", "errors": {} }
```

**Errors:** `401` · `403`

After this call the token returns `401`. Delete it locally and show the login screen.

---

### AI Study Lab

All endpoints below need a Bearer token and only work on the caller's own materials (another user's id →
**404**). The AI runs only on the server. Results are **saved**: once generated, `POST` returns the saved
result without calling the AI again, unless you send `regenerate=1`.

**How a `POST` answers**

| HTTP | `message` | Meaning |
|---|---|---|
| 200 | `Saved summary returned. Send regenerate=1 to replace it.` | Nothing generated; the saved result is in `data`. No quota used. |
| 201 | `Summary generated.` | Generated now (default server setting `QUEUE_CONNECTION=sync`). |
| 202 | `Summary generation started.` | Queued (server uses a real queue). Poll the `GET` until `generation.status` is `ready` or `failed`. |
| 409 | see below | `data.error_code`: `material_not_ready` (material still processing or failed) or `in_progress` (this result is already being generated). |
| 429 | see below | `data.error_code`: `daily_quota`, `global_quota` or `cooldown`. `Retry-After` header in seconds. Also the plain route rate limit (`Too many requests...`). |
| 502 / 503 / 500 | `generation.error_message` | Generation failed. `data` holds `generation` (with `error_code`) plus any previous content. |
| 503 | `AI features are not set up on this server yet.` | `data.error_code: "not_configured"` (no API key or model on the server). |

Example 429 (daily quota):

```json
{
  "success": false,
  "data": { "error_code": "daily_quota" },
  "message": "You have used all your AI requests for today. They reset at midnight.",
  "errors": {}
}
```

Other 429 messages: `This needs 3 AI requests and you have 1 left today. They reset at midnight.` (long
materials take several calls), `Please wait 12 seconds before generating again.` (cooldown between
generations, `AI_COOLDOWN_SECONDS`), `StudyMate has reached its AI limit for today. Please try again tomorrow.`
(optional server-wide cap).

Example 502 (AI output failed validation twice; the material is untouched):

```json
{
  "success": false,
  "data": {
    "summary": null,
    "generation": { "type": "summary", "status": "failed", "error_code": "malformed_output", "error_message": "The AI returned an answer we could not use. Please try again.", "...": "..." }
  },
  "message": "The AI returned an answer we could not use. Please try again.",
  "errors": {}
}
```

**Long materials.** Text above `AI_CHUNK_CHARS` (25 000) is split into parts. A summary is made per part
and then combined (map-reduce); flashcards are spread across the parts. Text above `AI_MAX_INPUT_CHARS`
(100 000) is cut and `generation.is_partial` is `true`.

### 7.16 `POST /materials/{id}/summary`

Generate (or return the saved) summary, key points, key terms and, on the first AI run for this material,
its topics.

**Auth:** Bearer · **Rate limit:** `ai` (6/min) · **Body (optional):** `{ "regenerate": true }`, or the
query string `?regenerate=1`

**201 Created**

```json
{
  "success": true,
  "data": {
    "summary": { "id": 7, "material_id": 12, "paragraphs": ["..."], "key_points": ["..."], "key_terms": [{ "term": "...", "definition": "..." }], "provider": "gemini", "model": "gemini-3.5-flash-lite", "generated_at": "2026-12-22T10:15:03+00:00" },
    "generation": { "type": "summary", "status": "ready", "...": "see AiGeneration" }
  },
  "message": "Summary generated.",
  "errors": {}
}
```

**Errors:** `401` · `403` · `404` · `409` · `429` · `500` · `502` · `503` (see the table above)

### 7.17 `GET /materials/{id}/summary`

Saved summary and its generation status. Never calls the AI.

**200 OK:** `data: { summary: Summary | null, generation: AiGeneration }`. `summary` is `null` and
`generation.status` is `none` before the first generation.

**Errors:** `401` · `403` · `404`

### 7.18 `POST /materials/{id}/flashcards`

Generate (or return the saved) flashcard set. If the material has no topics yet, topics are extracted first
(the cards are tagged with them).

**Auth:** Bearer · **Rate limit:** `ai` (6/min)

**Body (JSON, all optional)**

| Field | Type | Rules |
|---|---|---|
| `count` | integer | 5–30 (`AI_FLASHCARDS_MIN`/`MAX`), default 10 |
| `regenerate` | boolean | `true` replaces the saved set (all old cards are deleted). Also `?regenerate=1`. |

The AI can return fewer cards than asked for a short material; `requested_count` keeps the number you asked for.

**201 Created:** `data: { flashcards: Flashcard[], generation: AiGeneration }`, message `Flashcards generated.`

**Errors:** as 7.16, plus `422` (`count` out of range)

### 7.19 `GET /materials/{id}/flashcards`

**200 OK:** `data: { flashcards: Flashcard[], generation: AiGeneration }` (empty list before generation).

**Errors:** `401` · `403` · `404`

### 7.20 `GET /materials/{id}/topics`

**200 OK:** `data: { topics: Topic[], generation: AiGeneration }` (type `topics`). Topics are created by the
first summary or flashcards generation; there is no separate generate endpoint.

**Errors:** `401` · `403` · `404`

### 7.21 `POST /ai/report`

Report a wrong or harmful AI output. Stored for admin review.

**Auth:** Bearer · **Rate limit:** `ai-report` (10/min)

**Body (JSON)**

| Field | Type | Rules |
|---|---|---|
| `artifact_type` | string | `summary`, `flashcard`, `topic` or `question` |
| `artifact_id` | integer | id of **your own** summary, flashcard, topic or quiz question (someone else's → 404) |
| `reason` | string | 5–1000 characters |

**201 Created**

```json
{ "success": true, "data": { "report": { "id": 3, "artifact_type": "flashcard", "artifact_id": 31, "material_id": 12, "reason": "The answer is wrong.", "status": "open", "created_at": "2026-12-22T10:20:00+00:00" } }, "message": "Thanks, we will review it.", "errors": {} }
```

**Errors:** `401` · `403` · `404` · `422` · `429`

### 7.22 `GET /ai/usage`

The caller's own AI quota for today.

**200 OK:** `data: { usage: AiUsage }`

**Errors:** `401` · `403`

---

### Quizzes and attempts

All endpoints need a Bearer token and only work on the caller's own data; anything else is **404**.

### 7.23 `POST /materials/{id}/quizzes`

Generate a **new** quiz with AI. Existing quizzes are never overwritten, so there is no `regenerate`.

**Rate limit:** `ai` (6/min), plus the AI quota and cooldown.

**Body (JSON, all optional)**

| Field | Type | Rules |
|---|---|---|
| `count` | integer | 5–30, default 10 |
| `difficulty` | string | `easy`, `medium`, `hard` or `mixed` (default) |
| `topic_id` | integer | One of the material's topics (`GET /materials/{id}/topics`). Omit or `null` for all. |

```json
{ "count": 10, "difficulty": "mixed", "topic_id": 4 }
```

| HTTP | `message` | Meaning |
|---|---|---|
| 201 | `Quiz generated.` | `data.quiz` = Quiz + `questions` (Question[]) |
| 202 | `Quiz generation started.` | Queued. Poll `GET /quizzes/{id}` until `status` is `ready` or `failed`. |
| 409 | explains why | `data.error_code`: `material_not_ready`, or `in_progress` (another quiz of this material is being generated) |
| 422 | | `errors.count`, `errors.difficulty`, `errors.topic_id` |
| 429 | explains why | `data.error_code`: `daily_quota`, `global_quota`, `cooldown`; or the route rate limit |
| 500 / 502 / 503 | why it failed | `data.quiz` is the saved, failed quiz (`generation.error_code`). Retry it (7.24) or delete it. 503 with `data.error_code: "not_configured"` = AI not set up, no quiz saved. |

If the material has no topics yet, they are extracted first (extra AI calls).

### 7.24 `POST /quizzes/{id}/retry`

Generate a `failed` quiz again with the same settings. No body. Answers like 7.23 (same quiz id).
`409` with `data.error_code`: `in_progress`, `already_ready`, or `material_not_ready` (also when the material was deleted).

### 7.25 `GET /quizzes`

The caller's quizzes, newest first, **without** questions. Query: `material_id`, `status`, `per_page` (1–50,
default 15), `page`. **200:** paginated list of Quiz. **Errors:** `401` · `403` · `422`

### 7.26 `GET /quizzes/{id}`

**200:** `data.quiz` = Quiz + `questions` (Question[], `[]` until ready). Never contains answers, not even
after an attempt. **Errors:** `401` · `403` · `404`

### 7.27 `DELETE /quizzes/{id}`

Deletes the quiz with its questions, attempts and answers. Topic statistics are kept.
**200:** message `Quiz deleted.` **Errors:** `401` · `403` · `404`

### 7.28 `POST /quizzes/{id}/attempts`

Submit a finished attempt. The server scores it; any score sent by the client is ignored.

**Rate limit:** `quiz-submit` (20/min)

| Field | Type | Rules |
|---|---|---|
| `client_uuid` | string | required UUID. Create it once when the student starts, and reuse it for every retry of the same submission. |
| `answers` | array | required, may be `[]`. Each question at most once. |
| `answers[].question_id` | integer | required, must belong to this quiz |
| `answers[].selected_index` | integer \| null | 0–3. `null` or missing = skipped. |
| `started_at` | string | required, ISO 8601 with offset. A time in the future is set to the submission time. |
| `time_spent_seconds` | integer | required, ≥ 0 (values above 86400 are stored as 86400) |

```json
{
  "client_uuid": "7b1c1c9e-3a54-4c0e-9f0e-0b0a3f1f6a11",
  "started_at": "2026-12-28T10:20:00Z",
  "time_spent_seconds": 184,
  "answers": [
    { "question_id": 71, "selected_index": 1 },
    { "question_id": 72, "selected_index": null }
  ]
}
```

Questions that are not listed count as skipped.

| HTTP | `message` | Meaning |
|---|---|---|
| 201 | `Quiz submitted.` | `data.attempt` = AttemptResult |
| 200 | `This attempt was already submitted.` | Same `client_uuid` as before: the first result is returned and nothing changes, even if the answers differ |
| 409 | `This quiz is not ready yet.` / `This client_uuid was already used for another quiz.` | |
| 422 | | e.g. `errors["answers.0.question_id"]: ["This question does not belong to this quiz."]` |

Also `401` · `403` · `404` · `429`. After a network error, send the same body again: it is never saved twice.

### 7.29 `GET /quizzes/{id}/attempts`

Submitted attempts of one quiz, newest first (`per_page`, `page`). **200:** paginated list of Attempt.
**Errors:** `401` · `403` · `404` · `422`

### 7.30 `GET /attempts`

All submitted attempts of the caller, newest first (`per_page`, `page`). **200:** paginated list of Attempt.
**Errors:** `401` · `403` · `422`

### 7.31 `GET /attempts/{id}`

**200:** `data.attempt` = AttemptResult. **409** if the attempt has not been submitted. **Errors:** `401` · `403` · `404`

---

## 8. Endpoint index

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/api/v1/auth/register` | – | Create student account + token |
| POST | `/api/v1/auth/login` | – | Get token |
| POST | `/api/v1/auth/logout` | Bearer | Revoke current token |
| POST | `/api/v1/auth/logout-all` | Bearer | Revoke all tokens + website sessions |
| GET | `/api/v1/me` | Bearer | Current user |
| PATCH | `/api/v1/me` | Bearer | Update my name |
| PATCH | `/api/v1/me/password` | Bearer | Change password (signs out other devices) |
| GET | `/api/v1/materials` | Bearer | List my materials (paginated, filterable) |
| POST | `/api/v1/materials` | Bearer | Upload a PDF/TXT or paste text |
| GET | `/api/v1/materials/{id}` | Bearer | One material (+ preview, status) |
| GET | `/api/v1/materials/{id}/text` | Bearer | Full extracted text |
| PATCH | `/api/v1/materials/{id}` | Bearer | Rename / change subject |
| DELETE | `/api/v1/materials/{id}` | Bearer | Delete material and file |
| GET | `/api/v1/materials/{id}/download` | Bearer | Download the original file (binary) |
| GET | `/api/v1/subjects` | Bearer | My distinct subjects |
| POST | `/api/v1/materials/{id}/summary` | Bearer | Generate or return the saved AI summary (`regenerate=1` to replace) |
| GET | `/api/v1/materials/{id}/summary` | Bearer | Saved summary + generation status |
| POST | `/api/v1/materials/{id}/flashcards` | Bearer | Generate or return the saved flashcards (`count` 5–30) |
| GET | `/api/v1/materials/{id}/flashcards` | Bearer | Saved flashcards + generation status |
| GET | `/api/v1/materials/{id}/topics` | Bearer | Topics found by the AI |
| POST | `/api/v1/materials/{id}/quizzes` | Bearer | Generate a new quiz (`count`, `difficulty`, `topic_id`) |
| GET | `/api/v1/quizzes` | Bearer | List my quizzes (`material_id`, `status`) |
| GET | `/api/v1/quizzes/{id}` | Bearer | Quiz to take: questions without answers |
| POST | `/api/v1/quizzes/{id}/retry` | Bearer | Generate a failed quiz again |
| DELETE | `/api/v1/quizzes/{id}` | Bearer | Delete a quiz and its attempts |
| POST | `/api/v1/quizzes/{id}/attempts` | Bearer | Submit an attempt (idempotent on `client_uuid`) |
| GET | `/api/v1/quizzes/{id}/attempts` | Bearer | My attempts of one quiz |
| GET | `/api/v1/attempts` | Bearer | My attempt history |
| GET | `/api/v1/attempts/{id}` | Bearer | Full result with answers and explanations |
| POST | `/api/v1/ai/report` | Bearer | Report a wrong AI output |
| GET | `/api/v1/ai/usage` | Bearer | My remaining AI quota today |

---

## 9. Conventions for future endpoints

These rules apply to every endpoint added in later milestones:

- Resources a user owns (materials, quizzes, attempts, ...) are always scoped to the token's user.
  The server **never** reads `user_id` from the request. Another user's resource returns **404**, not 403.
- List endpoints paginate and return `data: { items: [...], meta: { current_page, per_page, total, last_page } }`
  (in use since M2, see §6).
- Work that may run in the background exposes a `status` field and is polled with the resource's `GET`
  endpoint (as materials and AI generations do). A request for a result that is not ready yet returns **409**.
- AI results are saved; a repeated `POST` returns the saved result (200) unless `regenerate=1` is sent.
  Quizzes are the exception: every `POST` creates a new one.
- Quiz submissions take a client-generated `client_uuid` (UUID v4) for idempotency: re-sending the same
  submission returns the original result instead of creating a duplicate.
- Quiz questions never include `correct_index` or `explanation` until the attempt is submitted.

---

## Changelog

| Date | Milestone | Change |
|---|---|---|
| 2026-12-20 | M1 | Initial contract: envelope, errors, rate limits, `auth/register`, `auth/login`, `auth/logout`, `me`. |
| 2026-12-20 | M2 | Study materials: `GET/POST /materials`, `GET/PATCH/DELETE /materials/{id}`, `GET /materials/{id}/text`, `GET /materials/{id}/download`, `GET /subjects`. New Material and Paginated list objects, status codes 409 and 413, upload rate limit (10/min per user). Base URL: the `studymate-backend.test` vhost no longer applies after the project move; use `php artisan serve`. |
| 2026-12-21 | M2 (polish) | Profile: `PATCH /me`, `PATCH /me/password` (5/min per user; revokes other tokens and website sessions), `POST /auth/logout-all`. Names are stored in proper case at registration and profile update. Additive only; no existing field changed. |
| 2026-12-22 | M3 | AI Study Lab: `POST/GET /materials/{id}/summary`, `POST/GET /materials/{id}/flashcards`, `GET /materials/{id}/topics`, `POST /ai/report`, `GET /ai/usage`. New objects AiGeneration, Summary, Flashcard, Topic, AiReport, AiUsage. Status codes 202, 502, 503; errors may carry `data.error_code`. Rate limits `ai` (6/min) and `ai-report` (10/min), daily AI quota and cooldown. Additive only. |
| 2026-12-28 | M4 | Quizzes and attempts (§7.23–7.31): generate, retry, list, show, delete, submit (idempotent), history, result. New objects Quiz, Question, Attempt, AttemptResult. `POST /ai/report` accepts `question`. Rate limit `quiz-submit` (20/min). Additive only. |
