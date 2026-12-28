<?php

/*
| Read an integer env value; empty or missing falls back to the default.
| Null as the default means "no limit".
*/
$int = static function (string $key, ?int $default): ?int {
    $value = env($key);

    return $value === null || $value === '' ? $default : (int) $value;
};

return [

    /*
    |--------------------------------------------------------------------------
    | API token lifetime
    |--------------------------------------------------------------------------
    |
    | Number of days a personal access token issued by POST /api/v1/auth/login
    | or /register stays valid. Null (empty env value) means tokens never
    | expire. Expired tokens are rejected with 401 and pruned daily.
    |
    */

    'api_token_expiration_days' => $int('API_TOKEN_EXPIRATION_DAYS', null),

    /*
    |--------------------------------------------------------------------------
    | Study materials
    |--------------------------------------------------------------------------
    |
    | Limits for uploads and text extraction. Files are stored on the private
    | "local" disk under materials/{user_id}/ and are only ever served by the
    | authenticated download endpoint.
    |
    */

    'materials' => [

        // Maximum size of one uploaded file, in megabytes.
        'max_upload_mb' => $int('MATERIALS_MAX_UPLOAD_MB', 10),

        // Allowed file extensions. Each one is also checked against the real
        // (content-sniffed) MIME type, see App\Rules\MaterialFile.
        'allowed_types' => array_values(array_filter(array_map(
            static fn (string $type) => strtolower(trim($type)),
            explode(',', (string) env('MATERIALS_ALLOWED_TYPES', 'pdf,txt')),
        ))),

        // Maximum number of materials one student may keep. Null = unlimited.
        'max_per_user' => $int('MATERIALS_MAX_PER_USER', 100),

        // Extracted text is truncated to this many characters (and flagged).
        // Pasted text longer than this is rejected instead.
        'max_extracted_chars' => $int('MATERIALS_MAX_EXTRACTED_CHARS', 200000),

        // Minimum length of pasted text, in characters.
        'min_text_chars' => $int('MATERIALS_MIN_TEXT_CHARS', 50),

        // A PDF with fewer readable letters than this is treated as scanned.
        'min_readable_letters' => $int('MATERIALS_MIN_READABLE_LETTERS', 20),

        // Uploads (file or pasted text) per user per minute, web + API.
        'uploads_per_minute' => $int('MATERIALS_UPLOADS_PER_MINUTE', 10),

        // Length of the text preview returned with a material's details.
        'preview_chars' => 600,

    ],

    /*
    |--------------------------------------------------------------------------
    | AI Study Lab (Gemini, server-side only)
    |--------------------------------------------------------------------------
    |
    | The provider credentials and model live in config/services.php
    | (GEMINI_API_KEY, GEMINI_MODEL). Everything here is a limit or a knob.
    |
    | Quota: "requests" are calls to the AI provider. A short material costs
    | one request per generation; a long one costs one per chunk (+1 to
    | combine summaries). Calls that fail because the provider was down,
    | timed out or was out of quota are not counted.
    |
    */

    'ai' => [

        'provider' => env('AI_PROVIDER', 'gemini'),

        // Seconds to wait for one provider response (and to connect).
        'timeout' => $int('AI_TIMEOUT', 60),
        'connect_timeout' => $int('AI_CONNECT_TIMEOUT', 10),

        // Extra attempts on 429 / 5xx from the provider, with exponential
        // backoff starting at retry_base_ms (1 s, 2 s, ...).
        'retries' => $int('AI_RETRIES', 2),
        'retry_base_ms' => $int('AI_RETRY_BASE_MS', 1000),

        // At most this many characters of a material are sent to the AI. Longer
        // materials are cut and the student is told only part was used.
        'max_input_chars' => $int('AI_MAX_INPUT_CHARS', 100000),

        // Size of one chunk (one provider request). Text longer than this is
        // split; summaries are then combined in a final request (map-reduce).
        'chunk_chars' => $int('AI_CHUNK_CHARS', 25000),

        'max_output_tokens' => $int('AI_MAX_OUTPUT_TOKENS', 8192),

        'temperature' => (float) env('AI_TEMPERATURE', 0.3),

        // Per-student requests per day (resets at midnight, app timezone).
        'daily_requests_per_user' => $int('AI_DAILY_REQUESTS_PER_USER', 40),

        // Optional cap for the whole site per day (protects the API key's
        // own quota). Empty = no cap.
        'daily_requests_global' => $int('AI_DAILY_REQUESTS_GLOBAL', null),

        // Seconds a student must wait between two generations.
        'cooldown_seconds' => $int('AI_COOLDOWN_SECONDS', 15),

        // Route rate limit for the generate endpoints (per user per minute).
        'requests_per_minute' => $int('AI_REQUESTS_PER_MINUTE', 6),

        // A generation still "pending"/"generating" after this many minutes
        // is treated as interrupted (worker died) and can be started again.
        'stale_after_minutes' => $int('AI_STALE_AFTER_MINUTES', 15),

        // Worker timeout for one generation job (all chunks together).
        'job_timeout' => $int('AI_JOB_TIMEOUT', 600),

        'flashcards' => [
            'min' => 5,
            'max' => 30,
            'default' => 10,
        ],

        'topics' => [
            'min' => 3,
            'max' => 10,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Quizzes and attempts
    |--------------------------------------------------------------------------
    */

    'quiz' => [

        // Questions per quiz.
        'min' => 5,
        'max' => 30,
        'default' => 10,

        // Optional countdown: seconds per question. 0 = no timer (default).
        // When the time is up the website submits what was answered.
        'timer_seconds_per_question' => $int('QUIZ_TIMER_SECONDS_PER_QUESTION', 0),

        // topic_performance.recent_accuracy covers the last N answers of a topic.
        'recent_answers' => $int('QUIZ_RECENT_ANSWERS', 20),

        // Attempt submissions per user per minute (web + API).
        'submits_per_minute' => $int('QUIZ_SUBMITS_PER_MINUTE', 20),

    ],

];
