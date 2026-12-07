<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identity
    |--------------------------------------------------------------------------
    |
    | The name the AI introduces itself with, and the public identity sent to
    | the model gateway in request headers.
    |
    */

    'name' => env('SENTIMETER_AI_NAME', 'Sentimeter.ai'),

    // The friendly agent students actually talk to inside the product.
    'agent_name' => env('SENTIMETER_AI_AGENT_NAME', 'Mito'),

    // Mito's cute 3D face, shown in the chat next to every assistant message.
    'agent_avatar' => env('SENTIMETER_AI_AGENT_AVATAR', '/images/mito/mito-star.png'),

    'site' => [
        'url' => env('SENTIMETER_AI_SITE_URL', env('APP_URL', 'http://localhost')),
        'name' => env('SENTIMETER_AI_SITE_NAME', env('APP_NAME', 'Sentimeter.ai')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Gateway
    |--------------------------------------------------------------------------
    |
    | Any OpenRouter-compatible chat completions endpoint works. Point the base
    | URL at xkiro (or any other compatible gateway) and change nothing else.
    |
    | `model` is tried first. If the gateway rejects it (unknown id, or the
    | ":free" tier is unavailable), each entry in `fallback_models` is tried in
    | order until one succeeds. The resolved model is stored on every analysis.
    |
    */

    'gateway' => [
        'base_url' => rtrim(env('SENTIMETER_AI_BASE_URL', 'https://api.xkiro.com/v1'), '/'),
        'api_key' => env('SENTIMETER_AI_API_KEY'),
        'model' => env('SENTIMETER_AI_MODEL', 'qwen/qwen-plus-2025-07-28:free'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SENTIMETER_AI_FALLBACK_MODELS', 'mistralai/ministral-14b,qwen/qwen3-omni-flash:free,mistralai/mistral-small-2603')),
        ))),
        'connect_timeout' => (int) env('SENTIMETER_AI_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('SENTIMETER_AI_TIMEOUT', 60),
        'max_tokens' => (int) env('SENTIMETER_AI_MAX_TOKENS', 1024),
        'temperature' => (float) env('SENTIMETER_AI_TEMPERATURE', 0.7),
        'attempts' => (int) env('SENTIMETER_AI_ATTEMPTS', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Chat Behaviour
    |--------------------------------------------------------------------------
    |
    | `idle_timeout_minutes` is how long a chat may sit silent before it is
    | analysed and reported. The browser also fires its own timer, and the
    | `chats:analyze-idle` scheduled command is the server-side safety net, so
    | a closed laptop or a crashed tab still gets reported.
    |
    */

    'chat' => [
        'idle_timeout_minutes' => (int) env('SENTIMETER_AI_IDLE_TIMEOUT_MINUTES', 1),
        'history_messages' => (int) env('SENTIMETER_AI_HISTORY_MESSAGES', 30),
        'max_input_length' => (int) env('SENTIMETER_AI_MAX_INPUT_LENGTH', 4000),
        'max_voice_input_length' => (int) env('SENTIMETER_AI_MAX_VOICE_INPUT_LENGTH', 8000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mito's Voice
    |--------------------------------------------------------------------------
    |
    | "Read replies aloud" can speak with a natural human voice from xkiro's
    | text-to-speech API, or fall back to the browser's built-in voice when the
    | API is unreachable. Audio is cached on disk keyed by the exact text, voice
    | and speed, so a repeated reply costs nothing.
    |
    */

    'voice' => [
        'enabled' => (bool) env('SENTIMETER_AI_VOICE_ENABLED', true),
        'model' => env('SENTIMETER_AI_VOICE_MODEL', 'xkiro-voice'),
        'default' => env('SENTIMETER_AI_VOICE', 'british-female'),
        'speed' => (float) env('SENTIMETER_AI_VOICE_SPEED', 1.0),
        'format' => env('SENTIMETER_AI_VOICE_FORMAT', 'mp3'),
        'timeout' => (int) env('SENTIMETER_AI_VOICE_TIMEOUT', 30),
        'max_chars' => (int) env('SENTIMETER_AI_VOICE_MAX_CHARS', 1500),
        'voices' => [
            'british-female' => 'British Female (Mito default)',
            'charming-female' => 'Charming Female',
            'female-storyteller' => 'Female Storyteller',
            'calm-girl' => 'Calm Girl',
            'peaceful-female' => 'Peaceful Female',
            'american-female' => 'American Female',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Student Voice Recordings
    |--------------------------------------------------------------------------
    |
    | The browser records microphone audio alongside speech recognition, so a
    | teacher or admin can listen back during review. Files stay on the private
    | `local` disk and are served through an authorised route — never publicly.
    |
    */

    'student_voice' => [
        'disk' => env('SENTIMETER_AI_STUDENT_VOICE_DISK', 'local'),
        'directory' => env('SENTIMETER_AI_STUDENT_VOICE_DIR', 'voice-messages'),
        'max_size_kb' => (int) env('SENTIMETER_AI_STUDENT_VOICE_MAX_KB', 10240),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reporting
    |--------------------------------------------------------------------------
    |
    | Who receives the emotion and bullying analysis. Teachers hold the review
    | accounts, so they are the alerting audience; the student receives a
    | private wellbeing summary of their own chat.
    |
    */

    'report' => [
        'mailer' => env('SENTIMETER_AI_REPORT_MAIL_MAILER'), // null = the app default mailer
        'to_student' => (bool) env('SENTIMETER_AI_REPORT_TO_STUDENT', true),
        'to_teachers' => (bool) env('SENTIMETER_AI_REPORT_TO_TEACHERS', true),
        'teachers_high_risk_only' => (bool) env('SENTIMETER_AI_ALERT_TEACHERS_ON_HIGH_RISK_ONLY', false),
        'max_excerpt_length' => (int) env('SENTIMETER_AI_REPORT_MAX_EXCERPT_LENGTH', 180),
        'max_transcript_messages' => (int) env('SENTIMETER_AI_REPORT_MAX_TRANSCRIPT_MESSAGES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Risk Thresholds
    |--------------------------------------------------------------------------
    |
    | A `bully_score` at or above `risk_thresholds` is promoted to the matching
    | risk level. The per-message scan uses the lower `flag` threshold so that
    | a single concerning message is surfaced to the AI straight away.
    |
    */

    'risk' => [
        'flag_score' => (int) env('SENTIMETER_AI_RISK_FLAG_SCORE', 30),
        'risk_thresholds' => [
            'moderate' => (int) env('SENTIMETER_AI_RISK_MODERATE', 30),
            'high' => (int) env('SENTIMETER_AI_RISK_HIGH', 60),
            'critical' => (int) env('SENTIMETER_AI_RISK_CRITICAL', 85),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Crisis Support
    |--------------------------------------------------------------------------
    |
    | Surfaced by the AI whenever self-harm or harm-to-others language appears.
    |
    */

    'crisis' => [
        'hotlines' => array_values(array_filter(array_map(
            'trim',
            explode('|', (string) env('SENTIMETER_AI_CRISIS_HOTLINES', 'Childline 0800 1111 (UK)')),
        ))),
    ],

];
