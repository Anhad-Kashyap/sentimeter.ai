<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $analysis->wasReported() ? 'Chat report' : 'Your chat summary' }} · {{ config('centimiter.name') }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc;padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                style="max-width:640px;background-color:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(15,23,42,0.1);">

                {{-- Header --}}
                <tr>
                    <td style="padding:22px 24px;background-color:#4f46e5;background:linear-gradient(120deg,#4f46e5,#9333ea);">
                        <span style="color:#ffffff;font-size:18px;font-weight:700;">✦ {{ config('centimiter.name') }}</span>
                        <p style="margin:4px 0 0;color:#e0e7ff;font-size:12px;">
                            {{ $isStaffAudience ? 'Student wellbeing report' : 'A summary of your conversation with Mito' }}
                        </p>
                    </td>
                </tr>

                {{-- Student and risk --}}
                <tr>
                    <td style="padding:24px 24px 0;">
                        <h1 style="margin:0;font-size:19px;font-weight:600;line-height:1.4;">
                            {{ $isStaffAudience ? 'Chat review' : 'How your chat went' }}
                        </h1>

                        <p style="margin:8px 0 0;color:#475569;font-size:14px;line-height:1.6;">
                            <strong>{{ $student->name }}</strong>
                            @if ($student->classLabel())
                                &middot; {{ $student->classLabel() }}
                            @endif
                            @if ($student->school_name)
                                &middot; {{ $student->school_name }}
                            @endif
                            <br>
                            {{ $analysis->analyzed_at?->translatedFormat('j M Y, H:i') }}
                        </p>

                        @if ($isStaffAudience)
                            <p style="margin:16px 0 0;">
                                @include('mail.partials.risk-pill', ['analysis' => $analysis])
                            </p>
                        @endif
                    </td>
                </tr>

                {{-- Summary --}}
                <tr>
                    <td style="padding:20px 24px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                            style="background-color:#f8fafc;border-radius:10px;">
                            <tr>
                                <td style="padding:16px;">
                                    <p style="margin:0 0 6px;color:#64748b;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                        Summary
                                    </p>
                                    <p style="margin:0;color:#1e293b;font-size:14px;line-height:1.65;">
                                        {{ $analysis->summary }}
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Headline numbers --}}
                <tr>
                    <td style="padding:16px 24px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td width="50%" valign="top" style="padding:0 6px 0 0;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border:1px solid #e2e8f0;border-radius:10px;">
                                        <tr>
                                            <td style="padding:12px 14px;">
                                                <p style="margin:0;color:#64748b;font-size:11px;">Dominant emotion</p>
                                                <p style="margin:2px 0 0;color:#0f172a;font-size:15px;font-weight:600;">
                                                    {{ $analysis->dominant_emotion->emoji() }}
                                                    {{ $analysis->dominant_emotion->label() }}
                                                </p>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                <td width="50%" valign="top" style="padding:0 0 0 6px;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border:1px solid #e2e8f0;border-radius:10px;">
                                        <tr>
                                            <td style="padding:12px 14px;">
                                                <p style="margin:0;color:#64748b;font-size:11px;">
                                                    {{ $isStaffAudience ? 'Bullying score' : 'Messages' }}
                                                </p>
                                                <p style="margin:2px 0 0;color:#0f172a;font-size:15px;font-weight:600;">
                                                    @if ($isStaffAudience)
                                                        {{ $analysis->bully_score }} / 100
                                                    @else
                                                        {{ $analysis->conversation->message_count }}
                                                    @endif
                                                </p>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Emotion bars --}}
                @if ($emotions->isNotEmpty())
                    <tr>
                        <td style="padding:20px 24px 0;">
                            <p style="margin:0 0 10px;color:#64748b;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                {{ $isStaffAudience ? 'Emotions detected' : 'How you were feeling' }}
                            </p>

                            @foreach ($emotions as $entry)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                    style="margin-bottom:9px;">
                                    <tr>
                                        <td width="110" style="color:#334155;font-size:13px;">
                                            {{ $entry['emotion']->emoji() }} {{ $entry['emotion']->label() }}
                                        </td>
                                        <td>
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                                style="background-color:#f1f5f9;border-radius:99px;">
                                                <tr>
                                                    <td width="{{ max(2, min(100, $entry['score'])) }}%"
                                                        style="background-color:#6366f1;border-radius:99px;font-size:0;line-height:0;">&nbsp;</td>
                                                    <td style="font-size:0;line-height:0;">&nbsp;</td>
                                                </tr>
                                            </table>
                                        </td>
                                        <td width="28" align="right" style="color:#64748b;font-size:12px;">
                                            {{ $entry['score'] }}
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        </td>
                    </tr>
                @endif

                {{-- Categories --}}
                @if ($isStaffAudience && $categories->isNotEmpty())
                    <tr>
                        <td style="padding:8px 24px 0;">
                            <p style="margin:0 0 8px;color:#64748b;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                Categories flagged
                            </p>
                            <p style="margin:0;color:#334155;font-size:13px;line-height:1.7;">
                                {{ $categories->map(fn ($category) => $category->label())->implode(' &middot; ') }}
                            </p>
                        </td>
                    </tr>
                @endif

                {{-- Quotes --}}
                @if ($quotes->isNotEmpty())
                    <tr>
                        <td style="padding:20px 24px 0;">
                            <p style="margin:0 0 10px;color:#64748b;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                {{ $isStaffAudience ? 'What the student said' : 'What you told me' }}
                            </p>

                            @foreach ($quotes as $quote)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                    style="margin-bottom:10px;border-left:3px solid #a5b4fc;">
                                    <tr>
                                        <td style="padding:2px 0 2px 12px;">
                                            <p style="margin:0;color:#1e293b;font-size:13px;font-style:italic;line-height:1.6;">
                                                &ldquo;{{ $quote['quote'] }}&rdquo;
                                            </p>
                                            @if (! empty($quote['why']))
                                                <p style="margin:4px 0 0;color:#64748b;font-size:12px;line-height:1.5;">
                                                    {{ $quote['why'] }}
                                                </p>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        </td>
                    </tr>
                @endif

                {{-- Recommendations --}}
                @if ($isStaffAudience && $recommendations->isNotEmpty())
                    <tr>
                        <td style="padding:20px 24px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                style="background-color:#eef2ff;border-radius:10px;">
                                <tr>
                                    <td style="padding:16px;">
                                        <p style="margin:0 0 8px;color:#3730a3;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                            Suggested next steps
                                        </p>
                                        <ul style="margin:0;padding-left:18px;color:#312e81;font-size:13px;line-height:1.7;">
                                            @foreach ($recommendations as $recommendation)
                                                <li>{{ $recommendation }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                {{-- Full transcript --}}
                @if ($transcript->isNotEmpty())
                    <tr>
                        <td style="padding:20px 24px 0;">
                            <p style="margin:0 0 10px;color:#64748b;font-size:11px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;">
                                Full conversation ({{ $transcript->count() }} messages)
                            </p>

                            @foreach ($transcript as $message)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                    style="margin-bottom:8px;background-color:{{ $message->isStudentAuthored() ? '#f8fafc' : '#eef2ff' }};border-radius:8px;">
                                    <tr>
                                        <td style="padding:10px 12px;">
                                            <p style="margin:0;color:#64748b;font-size:11px;font-weight:600;">
                                                {{ $message->isStudentAuthored() ? 'STUDENT' : 'AI COMPANION' }} &middot; {{ $message->created_at?->format('H:i') }}
                                            </p>
                                            <p style="margin:4px 0 0;color:#1e293b;font-size:13px;line-height:1.6;">
                                                {{ $message->content }}
                                            </p>
                                            @if ($message->hasVoiceTone())
                                                <p style="margin:4px 0 0;color:#64748b;font-size:11px;">
                                                    &#127908; Spoken &middot; voice tone: {{ $message->voice_emotion->emoji() }}
                                                    {{ $message->voice_emotion->label() }} ({{ $message->voice_emotion_score }}/100)@if ($message->voice_cues) &middot; {{ implode(', ', $message->voice_cues) }}@endif
                                                </p>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        </td>
                    </tr>
                @endif

                {{-- Support for the student --}}
                @unless ($isStaffAudience)
                    <tr>
                        <td style="padding:20px 24px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                style="background-color:#fff7ed;border-radius:10px;">
                                <tr>
                                    <td style="padding:16px;color:#7c2d12;font-size:13px;line-height:1.65;">
                                        <strong>If you ever feel unsafe, please talk to a real person.</strong> Tell a
                                        teacher, a parent, or a school counsellor. You do not have to handle it alone,
                                        and I am an AI, so a trained adult is the right person for real help.
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endunless

                {{-- Footer --}}
                <tr>
                    <td style="padding:24px;">
                        <p style="margin:0;color:#94a3b8;font-size:11px;line-height:1.7;border-top:1px solid #e2e8f0;padding-top:16px;">
                            {{ $appName }} is an automated wellbeing support tool, not a doctor, therapist, or
                            emergency service.
                            @if ($isStaffAudience)
                                <br>Analysed by the model <strong>{{ $analysis->model_used ?? 'unknown' }}</strong>.
                                Handle this report according to your school&rsquo;s safeguarding policy.
                            @else
                                <br>If you are in immediate danger, contact your local emergency number.
                            @endif
                            @if ($isStaffAudience)
                                <br><br><a href="{{ $conversationUrl }}" style="display:inline-block;background-color:#4f46e5;color:#ffffff;font-size:13px;font-weight:600;text-decoration:none;padding:10px 20px;border-radius:8px;">Open the full report →</a>
                            @endif
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>