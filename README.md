# Sentimeter.ai

**Sentimeter.ai** is a school wellbeing companion built around **Mito**, a friendly AI star students can type or talk to. Mito listens without judgement, notices how a student seems to be feeling, watches for bullying and self-harm signals, and makes sure a trusted adult is told when something matters.

It is a Laravel web application with two very different sides:

- a **private, low-pressure chat** for students, with text and voice input; and
- a **safeguarding review desk** for teachers and admins, with transcripts, emotion and bullying reports, email alerts, and an acknowledgement trail.

> Sentimeter is a listening and escalation tool, not a diagnosis, a therapist, or an emergency service. If someone is in immediate danger, contact local emergency services.

---

## Contents

- [What it does](#what-it-does)
- [Feature tour](#feature-tour)
- [How it works](#how-it-works)
- [Data model](#data-model)
- [Project structure](#project-structure)
- [Getting started](#getting-started)
- [Configuration](#configuration)
- [Artisan commands](#artisan-commands)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)
- [Safeguarding and privacy](#safeguarding-and-privacy)
- [The original prototypes](#the-original-prototypes)

---

## What it does

A student opens a chat and talks to Mito the way they would text a friend. Every message is read by a fast local lexicon and by the language model configured for the deployment. The app builds a picture of:

- **how the student feels** — 12 emotions, from anger and sadness to hope and gratitude;
- **whether bullying is present** — name-calling, verbal abuse, threats, exclusion, cyberbullying, physical intimidation, sexual harassment, stereotyping, and self-harm ideation;
- **how urgent it is** — a 0–100 bully score mapped to low, moderate, high, or critical risk.

When the conversation ends, a structured report is generated, stored, emailed to the right adult, and placed in the teacher review queue. Students never see the risk analysis attached to themselves; they get supportive reassurance, while the full safeguarding report goes to their parent/guardian or the reviewing staff.

The app **degrades safely**: if the AI gateway is unreachable or no API key is configured, chat still works with a local lexicon-based reply, and reports still fall back to a local assessment. A student is never left with a broken screen or silence.

## Feature tour

### For students

- **Talk naturally** — type, or use the microphone; speech is transcribed in the browser and appears live.
- **Mito replies like a person** — short, warm messages (under 120 words), one idea at a time, no lecturing.
- **Live emotion awareness** — each turn is labelled with the feeling the words suggest.
- **Crisis support** — self-harm or harm-to-others language triggers an immediate, explicit safety response and configurable crisis hotlines.
- **Read replies aloud** — Mito can speak with a natural human voice, with the browser's built-in speech as a fallback.
- **Private chat list** — past conversations are visible only to the student who owns them.
- **Leave a review** — rate a conversation, say whether it helped, and add tags or a comment.

### For teachers and admins

- **Review dashboard** — headline counts for students, conversations, reports, awaiting review, high risk, critical, unreported, and negative reviews.
- **Filters** — by risk level, class/year, and unacknowledged reports.
- **Emotion breakdown** — how often each feeling appears across analysed chats.
- **Student view** — one student's chats, reports, and review history in one place.
- **Analysis view** — the summary, bully score, risk level, categories, emotion timeline, verified key quotes, recommendations, and the full transcript.
- **Listen back** — play the private voice recording attached to a spoken message.
- **Acknowledge and annotate** — mark a report as seen and leave an internal teacher note.
- **Email reports** — the full safeguarding version goes to staff/guardians; a gentler version can go to the student when no guardian address exists.

### For admins

- Everything teachers can do, plus:
- **Delete a user** — removes the account and, by cascade, their conversations, messages, analyses, and reviews.
- **Delete a conversation** — removes the thread and everything attached to it.

Admins are seeded staff accounts and cannot be created through public registration.

## How it works

### Stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.3+, Laravel 13 |
| Frontend | Blade templates, vanilla ES modules, Tailwind CSS 4, Vite 8 |
| Database | SQLite by default; any Laravel-supported database |
| Queue / cache / sessions | Database drivers by default |
| AI | Any OpenRouter-compatible chat-completions gateway (xkiro by default) |
| Voice in | Browser `SpeechRecognition`, `MediaRecorder`, and Web Audio |
| Voice out | xkiro text-to-speech, cached on disk, with `speechSynthesis` fallback |
| Mail | Any Laravel mailer (SMTP, Brevo, Postmark, Resend, SES, log, …) |
| Tests | PHPUnit 12, with a fake AI gateway and array mailer |

There is no JavaScript framework and no separate API tier: the app is server-rendered Blade plus small, focused ES modules in `resources/js`.

### The shape of a chat turn

```mermaid
flowchart LR
    A[Student browser] -->|text or voice| B[Chat UI]
    B --> C[MessageController]
    C --> D[ChatAgent]
    D --> E[LexiconScanner]
    D --> F[PromptFactory]
    D --> G[AiGateway]
    G --> H[OpenRouter-compatible API]
    D --> I[(messages)]
    C --> J[ConversationIdleMonitor]
```

1. **The browser sends a turn** — plain text, or a transcript plus recording metadata (confidence, locale, loudness, pitch, pace, pauses) and an optional audio blob.
2. **`LexiconScanner` reads it first.** This is a small, weighted, dependency-free lexicon. It always succeeds, costs nothing, and produces the live emotion label plus a risk score and harm categories. It is what keeps the app useful when the model is down.
3. **`ChatAgent` asks the model for two things in one round trip** — the conversational reply and a structured read of the student's emotion. The prompt lives in `PromptFactory` so persona and safety rules can be reviewed in one place.
4. **Safeguarding is enforced in code, not left to the model.** If the message contains crisis language, a safety response is prepended before the model's reply, so the important part cannot be lost to an unlucky generation.
5. **The turn is stored** with its emotion, risk score, flags, and voice metadata. The first message also names the conversation.
6. **The UI receives** the student message, the assistant message, the live emotion, the risk score, a `degraded` flag when the fallback was used, and the idle timeout for the page's own timer.

### Ending a conversation

A chat can end in four different ways, and all of them lead to the same `ConversationIdleMonitor` so the "close, analyse, report" rule is written once:

1. the student presses **End chat**;
2. the browser's **idle timer** fires after `SENTIMETER_AI_IDLE_TIMEOUT_MINUTES` of quiet (default: 1 minute);
3. the tab is closed or navigated away from — a signed `sendBeacon` request on `pagehide` (mobile browsers do not fire `unload` reliably); and
4. the scheduled **`chats:analyze-idle`** sweep finds a thread that went quiet without the browser managing to tell the server. This is the safety net for a closed laptop or a lost connection.

The monitor closes the conversation once, dispatches `AnalyzeConversation`, and the report is generated asynchronously. The job is unique per conversation, so the four paths cannot race each other into duplicate work.

### Analysis and reporting

```mermaid
flowchart LR
    A[Conversation closed] --> B[AnalyzeConversation job]
    B --> C[ConversationAnalyzer]
    C --> D[PromptFactory report prompt]
    C --> E[AiGateway]
    C --> F[Local fallback]
    C --> G[(chat_analyses)]
    G --> H[SendChatAnalysisReport job]
    H --> I[ReportRecipients]
    I --> J[Guardian / staff email]
    G --> K[Teacher dashboard]
```

`ConversationAnalyzer` treats the model as a judgement source, not as the source of truth. It:

- writes an `analyzing` placeholder first, so a crash leaves a readable record rather than a half-written one;
- **clamps every score** to 0–100 and fills in the complete emotion vocabulary, so the dashboard can always draw the full picture;
- **verifies every key quote actually appears in the transcript**, because a convincing quotation that was never said is worse than no quotation;
- **reconciles the model with the lexicon**, so a strong keyword signal the model missed is not discarded;
- **falls back to a purely local assessment** when the gateway is unavailable; and
- records the model that actually answered (`model_used`), including when a fallback model was used.

Reporting is split into its own queued job (`SendChatAnalysisReport`) so an SMTP outage cannot lose the analysis. `ReportRecipients` decides who hears about it:

| Conversation owner | Recipient |
|---|---|
| Student | `users.guardian_email`, falling back to the student's own email if none is stored |
| Teacher / admin | That staff member's own login email |

Guardians and staff get the full safeguarding version with risk score, categories, quotes, and next steps. Only a student receiving their own fallback copy gets the gentler wellbeing summary without the score. Two config switches (`SENTIMETER_AI_REPORT_TO_STUDENT`, `SENTIMETER_AI_REPORT_TO_TEACHERS`) and `SENTIMETER_AI_ALERT_TEACHERS_ON_HIGH_RISK_ONLY` let a deployment change that policy without touching code.

### Voice, in and out

**Voice input** is browser-native. `SpeechRecognition` turns speech into text (Chrome, Edge, and Safari), while `MediaRecorder` captures the audio and a `VoiceToneMeter` samples loudness, pitch, pace, and pauses every 50 ms. Only summary measurements and the optional audio blob are sent to the server — no third-party transcription key is required. `VoiceToneAnalyzer` turns those measurements into cues ("quiet voice", "fast speech", "long pauses") and votes for the emotions they are typically associated with, using the words' emotion as a tie-breaker.

Tone is explicitly labelled as an estimate, never a diagnosis, and is shown next to the words rather than replacing them. Recordings are stored on the **private** local disk and served only through an authorised route to the owner, teachers, and admins — never from `public/`.

**Voice output** uses the gateway's text-to-speech endpoint (xkiro by default) through `MitoVoice`. Audio is cached on disk keyed by the exact text, voice, speed, model, and format, so a repeated reply costs nothing and plays instantly. If the service is unavailable or voice is disabled, the chat falls back to the browser's `speechSynthesis` and keeps working.

### Roles and access

| Role | Can chat | Review dashboard | Listen to recordings | Acknowledge reports | Delete users/chats |
|---|---|---|---|---|---|
| Student | Yes | No | Own recordings only | No | No |
| Teacher | Yes | Yes | Yes | Yes | No |
| Admin | Yes | Yes | Yes | Yes | Yes |

- Roles live in `App\Enums\UserRole`; staff access is enforced by the `teacher` and `admin` middleware aliases.
- `ChatAnalysisPolicy` and `ConversationPolicy` enforce ownership and review access at the model level as well.
- Public registration offers **Student** and **Teacher** only. A student must supply a parent or school email, so there is always a trusted adult to reach.
- Admins are created by the seeder, never by the registration form.
- Teachers land on the review dashboard after login; students land on their chat list.

## Data model

```mermaid
erDiagram
    USER ||--o{ CONVERSATION : starts
    USER ||--o{ CHAT_ANALYSIS : owns
    USER ||--o{ REVIEW : writes
    CONVERSATION ||--o{ MESSAGE : contains
    CONVERSATION ||--o| CHAT_ANALYSIS : produces
    CONVERSATION ||--o| REVIEW : receives
```

| Table | What it holds |
|---|---|
| `users` | Name, email, password, role, school, year/class/section, subject, guardian email, last seen and last report timestamps. |
| `conversations` | Owner, title, `active`/`closed` status, end trigger, message count, last activity, idle marker, closed/analysed timestamps. |
| `messages` | Role (`student`/`assistant`/`system`), content, emotion, risk score and flags, voice transcript metadata, tone features and cues, and private audio path/MIME/size. |
| `chat_analyses` | Status, complete emotion map, dominant emotion, emotion timeline, bullying flag/score/level/categories, verified quotes, summary, recommendations, model used, report recipients/date, acknowledgement and teacher note. |
| `reviews` | One per conversation: rating, helpful flag, sentiment, comment, tags, reviewed timestamp. |
| `jobs`, `failed_jobs`, `cache`, `sessions` | Framework tables used by the default database queue, cache, and session drivers. |

Key enums: `UserRole`, `ConversationStatus`, `AnalysisStatus`, `Emotion` (12 values), `BullyCategory` (9 values), `RiskLevel` (low/moderate/high/critical), and `MessageRole`.

## Project structure

```text
app/
├── Console/Commands/          chats:analyze-idle, mail:test
├── Enums/                     roles, emotions, risk, analysis status, categories
├── Http/
│   ├── Controllers/
│   │   ├── Admin/             user and conversation deletion
│   │   ├── Auth/              login, registration, logout
│   │   ├── Chat/              conversations, messages, speech, audio playback
│   │   ├── Review/            student reviews
│   │   └── Teacher/           dashboard, student view, analysis view
│   ├── Middleware/            teacher/admin guards
│   └── Requests/              validation for auth, chat, review, acknowledgement
├── Jobs/                      AnalyzeConversation, SendChatAnalysisReport
├── Mail/                      ChatAnalysisReport, TestMailMessage
├── Models/                    User, Conversation, Message, ChatAnalysis, Review
├── Policies/                  ownership and review access
└── Services/
    ├── Ai/                    AiGateway, OpenRouterGateway, schema reader
    └── Chat/                  ChatAgent, PromptFactory, LexiconScanner,
                               ConversationAnalyzer, ConversationIdleMonitor,
                               ReportRecipients, MitoVoice, VoiceToneAnalyzer

config/sentimeter.php          identity, gateway, chat, voice, reporting, risk, crisis
database/                      migrations, factories, seeders
resources/js/                  chat.js, voice-input.js, voice-tone.js,
                               conversation-reporter.js, welcome.js
resources/views/               auth, chat, teacher, reviews, mail, components
routes/web.php                 every HTTP route
routes/console.php             the every-minute idle sweep
tests/Feature/                 end-to-end behaviour with a fake AI gateway
tests/Unit/                    lexicon, risk levels, recipients, schema reader
bullying-detector-ai           early Python prototype (not part of the app)
bullying-detector-basic        early Python prototype (not part of the app)
```

## Getting started

### Requirements

- PHP **8.3+** with the usual Laravel extensions (`pdo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`)
- Composer 2
- Node.js 20.19+ or 22.12+ and npm (required by Vite 8)
- A database: SQLite is enough for a first run; MySQL/MariaDB/PostgreSQL work too
- An API key for an OpenRouter-compatible gateway (optional for a UI-only demo; chat and reports will use local fallbacks without one)
- A mail transport for real report delivery (`log` is fine for local development)

### Install

```bash
git clone git@github.com:Anhad-Kashyap/sentimeter.ai.git
cd sentimeter.ai

composer install
cp .env.example .env
php artisan key:generate

# SQLite (the default)
touch database/database.sqlite

php artisan migrate --seed
npm install
npm run build
```

For MySQL, set `DB_CONNECTION=mysql` and the host/database/user/password in `.env` before running `migrate`.

### Configure the essentials

Add these to `.env`. Only the API key is strictly required for full AI behaviour; everything else has a sensible default.

```dotenv
APP_NAME="Sentimeter.ai"
APP_URL=http://localhost:8000

# AI gateway (any OpenRouter-compatible endpoint)
SENTIMETER_AI_BASE_URL=https://api.xkiro.com/v1
SENTIMETER_AI_API_KEY=
SENTIMETER_AI_MODEL=qwen/qwen-plus-2025-07-28:free
SENTIMETER_AI_FALLBACK_MODELS=mistralai/ministral-14b,qwen/qwen3-omni-flash:free,mistralai/mistral-small-2603

# How long a silent chat waits before it is analysed and reported
SENTIMETER_AI_IDLE_TIMEOUT_MINUTES=1

# Mail used for reports (defaults to the app mailer when omitted)
# SENTIMETER_AI_REPORT_MAIL_MAILER=smtp

# Crisis contacts shown when self-harm or harm-to-others language appears
SENTIMETER_AI_CRISIS_HOTLINES="Childline 0800 1111 (UK)"
```

Set `MAIL_*` in `.env` to a real transport before relying on report emails. The app can verify delivery with `php artisan mail:test you@example.com`.

### Demo accounts

`php artisan migrate --seed` creates:

| Role | Email | Password |
|---|---|---|
| Teacher | `teacher@school.test` | `password` |
| Admin | `admin@school.test` | `password` |

It also creates eight students at Riverside High School with randomised emails (all use `password`). Change or remove these accounts before putting a real deployment online.

### Run it

The quickest development loop starts the PHP server, a queue listener, Vite, and log tailing together:

```bash
composer run dev
```

The scheduler is not part of that command. Run it in a second terminal so idle chats are swept even when no browser is open:

```bash
php artisan schedule:work
```

If you prefer separate processes:

```bash
php artisan serve
php artisan queue:work
npm run dev
php artisan schedule:work   # separate terminal
```

Open the URL printed by `artisan serve` (usually <http://localhost:8000>).

### Production checklist

- Set `APP_ENV=production`, `APP_DEBUG=false`, and a real `APP_URL`.
- Run `npm run build` and `php artisan migrate --force`.
- Keep a supervised queue worker running: `php artisan queue:work --tries=3` (or Horizon, if you add it).
- Add the scheduler to cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`.
- Configure a real mailer and verify the sender domain.
- Persist `storage/app/private` — it holds student voice recordings and cached text-to-speech audio.
- Serve over HTTPS. Browsers require a secure context (or `localhost`) for microphone access.
- Run `php artisan optimize` after deployment, and clear caches when config changes.
- Replace the seeded accounts and set your own crisis hotlines.

## Configuration

All application settings live in `config/sentimeter.php` and are driven by environment variables. Defaults are chosen so a local demo works without editing the file.

### Identity

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_NAME` | `Sentimeter.ai` | Public product name. |
| `SENTIMETER_AI_AGENT_NAME` | `Mito` | Name the assistant introduces itself with. |
| `SENTIMETER_AI_AGENT_AVATAR` | `/images/mito/mito-star.png` | Avatar shown beside assistant messages. |
| `SENTIMETER_AI_SITE_URL` | `APP_URL` | Sent to the gateway as the referring site. |
| `SENTIMETER_AI_SITE_NAME` | `APP_NAME` | Sent to the gateway as the app title. |

### AI gateway

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_BASE_URL` | `https://api.xkiro.com/v1` | Any OpenRouter-compatible base URL. |
| `SENTIMETER_AI_API_KEY` | — | Gateway key. Without it, the app uses local fallbacks. |
| `SENTIMETER_AI_MODEL` | `qwen/qwen-plus-2025-07-28:free` | First model tried. |
| `SENTIMETER_AI_FALLBACK_MODELS` | `mistralai/ministral-14b,qwen/qwen3-omni-flash:free,mistralai/mistral-small-2603` | Comma-separated models tried in order when the first fails. |
| `SENTIMETER_AI_CONNECT_TIMEOUT` | `5` | Connection timeout in seconds. |
| `SENTIMETER_AI_TIMEOUT` | `60` | Total request timeout in seconds. |
| `SENTIMETER_AI_MAX_TOKENS` | `1024` | Completion token cap. |
| `SENTIMETER_AI_TEMPERATURE` | `0.7` | Sampling temperature. |
| `SENTIMETER_AI_ATTEMPTS` | `2` | HTTP retry attempts for transient failures. |

### Chat behaviour

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_IDLE_TIMEOUT_MINUTES` | `1` | Silence before a chat is analysed and reported. |
| `SENTIMETER_AI_HISTORY_MESSAGES` | `30` | Messages of context sent to the model. |
| `SENTIMETER_AI_MAX_INPUT_LENGTH` | `4000` | Maximum typed message length. |
| `SENTIMETER_AI_MAX_VOICE_INPUT_LENGTH` | `8000` | Maximum spoken transcript length. |

### Mito's voice

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_VOICE_ENABLED` | `true` | Master switch for human-sounding speech. |
| `SENTIMETER_AI_VOICE_MODEL` | `xkiro-voice` | Text-to-speech model. |
| `SENTIMETER_AI_VOICE` | `british-female` | Default voice. |
| `SENTIMETER_AI_VOICE_SPEED` | `1.0` | Speaking rate. |
| `SENTIMETER_AI_VOICE_FORMAT` | `mp3` | Audio format. |
| `SENTIMETER_AI_VOICE_TIMEOUT` | `30` | TTS timeout in seconds. |
| `SENTIMETER_AI_VOICE_MAX_CHARS` | `1500` | Text cap per spoken reply. |

### Student recordings

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_STUDENT_VOICE_DISK` | `local` | Private disk for recordings. |
| `SENTIMETER_AI_STUDENT_VOICE_DIR` | `voice-messages` | Directory on that disk. |
| `SENTIMETER_AI_STUDENT_VOICE_MAX_KB` | `10240` | Maximum upload size (10 MB). |

### Reporting

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_REPORT_MAIL_MAILER` | app default | Mailer used only for reports. |
| `SENTIMETER_AI_REPORT_TO_STUDENT` | `true` | Send the student/guardian channel. |
| `SENTIMETER_AI_REPORT_TO_TEACHERS` | `true` | Send the staff channel. |
| `SENTIMETER_AI_ALERT_TEACHERS_ON_HIGH_RISK_ONLY` | `false` | Suppress calm reports. |
| `SENTIMETER_AI_REPORT_MAX_EXCERPT_LENGTH` | `180` | Quote/excerpt length in emails. |
| `SENTIMETER_AI_REPORT_MAX_TRANSCRIPT_MESSAGES` | `60` | Transcript cap in emails. |

### Risk and crisis

| Variable | Default | Purpose |
|---|---|---|
| `SENTIMETER_AI_RISK_FLAG_SCORE` | `30` | Per-message score that flags a turn to the model. |
| `SENTIMETER_AI_RISK_MODERATE` | `30` | Moderate-risk threshold. |
| `SENTIMETER_AI_RISK_HIGH` | `60` | High-risk threshold. |
| `SENTIMETER_AI_RISK_CRITICAL` | `85` | Critical-risk threshold. |
| `SENTIMETER_AI_CRISIS_HOTLINES` | `Childline 0800 1111 (UK)` | Pipe-separated list shown in crisis responses. Set these for your region. |

## Artisan commands

| Command | What it does |
|---|---|
| `php artisan chats:analyze-idle` | Finds conversations silent past the timeout and reports them. Scheduled every minute. |
| `php artisan mail:test you@example.com` | Sends a diagnostic email through the configured mailer. Add `--mailer=log` to test a specific transport. |
| `php artisan schedule:work` | Runs the scheduler in the foreground (development). |
| `php artisan queue:work` | Processes analysis and report jobs. |
| `php artisan migrate --seed` | Creates the schema and demo accounts. |
| `php artisan test --compact` | Runs the full test suite. |
| `vendor/bin/pint --dirty` | Formats changed PHP files. |

## Testing

```bash
php artisan test --compact
```

The suite covers 180 tests across feature and unit layers: chat turns with a fake gateway, reporting and recipients, idle sweeps, login/registration, teacher access, admin deletion, reviews, voice tone and audio, TTS fallback, schema reading, and the lexicon.

Useful narrower runs:

```bash
php artisan test --compact tests/Feature/ChatTurnTest.php
php artisan test --compact --filter=it_reports_an_idle_conversation
```

External services are never called: `tests/FakeAiGateway.php` replaces the gateway, mail uses the `array` transport, and the queue runs synchronously. `phpunit.xml` overrides the database to MySQL (`sentimeter_ai_test`) because `pdo_sqlite` is unavailable on some hosts, so create that database or adjust the `DB_*` values for your environment before running the suite.

## Troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| “Unable to locate file in Vite manifest” | Assets were not built. Run `npm run build` (or `npm run dev`). |
| Mito replies are generic or marked degraded | The gateway key/model is missing or unreachable. Check `SENTIMETER_AI_API_KEY`, `SENTIMETER_AI_BASE_URL`, the model IDs, and `storage/logs/laravel.log`. The local fallback is doing its job. |
| Reports are not emailed | Start a queue worker, check `MAIL_*` and `SENTIMETER_AI_REPORT_MAIL_MAILER`, then run `php artisan mail:test you@example.com`. |
| Chats are never analysed when a tab closes | The scheduler is not running. Use `php artisan schedule:work` locally or the cron entry in production. |
| Microphone button does nothing | Microphone access needs HTTPS or `localhost`, browser permission, and a browser with speech recognition (Chrome, Edge, or Safari). Typing always works. |
| “Mito's human voice is unavailable” | The TTS endpoint or key is unavailable; the browser voice takes over automatically. Disable human voice with `SENTIMETER_AI_VOICE_ENABLED=false` if you prefer. |
| No report recipients | Check the `SENTIMETER_AI_REPORT_*` switches. With `ALERT_TEACHERS_ON_HIGH_RISK_ONLY=true`, calm reports are intentionally skipped. |
| `database/database.sqlite` missing | Create it with `touch database/database.sqlite`, then run `php artisan migrate --seed`. |
| Tests fail connecting to the database | Create `sentimeter_ai_test` (MySQL) or point `DB_*` in `phpunit.xml` at a database you have. |

## Safeguarding and privacy

- **Students cannot see their own risk analysis.** The score, categories, and full report belong to the adults responsible for safeguarding; the student sees support, not a verdict.
- **Voice recordings are private.** They live on the `local` disk (outside `public/`) and are streamed only through an authorised route to the owner, teachers, and admins.
- **Crisis language gets a deterministic response.** The safety message is prepended in code, so it does not depend on the model choosing to mention it.
- **Emails go to a trusted adult.** For a student chat, the guardian address collected at sign-up is used; the student address is only a fallback so a report is never silently dropped.
- **Teacher notes are internal.** They are stored on the analysis and are not part of the student-facing summary.
- **Deletion is real.** Deleting a user or conversation cascades through messages, analyses, and reviews.
- **Retention is deployment policy.** There is no automatic pruning job. If your school requires a retention period, add a scheduled cleanup for conversations, analyses, emails, and voice files.
- **Tone is an estimate.** Voice emotion is inferred from loudness, pitch, pace, and pauses; it must not be presented as a clinical assessment.
- **Configure local crisis contacts.** The default hotline is UK-specific. Set `SENTIMETER_AI_CRISIS_HOTLINES` for the deployment's region.

## The original prototypes

The repository also keeps two early Python experiments that predate the Laravel application:

- **`bullying-detector-ai`** — a script that records microphone audio, transcribes it with `speech_recognition`, runs a Hugging Face transformer over the text, translates results, and sends an alert through Brevo.
- **`bullying-detector-basic`** — a minimal voice recorder used to prove the capture loop.

They are preserved for context and are **not** used by the web application. The Laravel app replaces them with browser-based speech recognition, a proper data model, a review dashboard, and queued email reporting.
