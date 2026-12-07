{{ $isStaffAudience ? 'STUDENT CHAT REPORT' : 'YOUR CHAT SUMMARY' }}
{{ str_repeat('=', $isStaffAudience ? 18 : 17) }}

{{ config('centimiter.name') }}
{{ $isStaffAudience ? 'Student wellbeing report' : 'A summary of your conversation' }}

STUDENT
  {{ $student->name }}
@if ($student->classLabel())
  Class: {{ $student->classLabel() }}
@endif
@if ($student->school_name)
  School: {{ $student->school_name }}
@endif
  Analysed: {{ $analysis->analyzed_at?->format('j M Y, H:i') }}

@if ($isStaffAudience)
RISK
  {{ $analysis->risk_level->label() }} risk ({{ $analysis->bully_score }}/100)
  Bullying detected: {{ $analysis->bully_detected ? 'YES' : 'no' }}
  Dominant emotion: {{ $analysis->dominant_emotion->label() }}
@else
  Dominant emotion: {{ $analysis->dominant_emotion->label() }}
  Messages: {{ $analysis->conversation->message_count }}
@endif

SUMMARY
  {{ $analysis->summary }}

@if ($emotions->isNotEmpty())
{{ $isStaffAudience ? 'EMOTIONS DETECTED' : 'HOW YOU WERE FEELING' }}
@foreach ($emotions as $entry)
  {{ str_pad($entry['emotion']->label(), 14) }} {{ str_pad($entry['score'], 3) }} / 100
@endforeach
@endif

@if ($isStaffAudience && $categories->isNotEmpty())
CATEGORIES FLAGGED
@foreach ($categories as $category)
  - {{ $category->label() }}
@endforeach
@endif

@if ($quotes->isNotEmpty())
{{ $isStaffAudience ? 'WHAT THE STUDENT SAID' : 'WHAT YOU TOLD ME' }}
@foreach ($quotes as $index => $quote)
  {{ $index + 1 }}. "{{ $quote['quote'] }}"
@if (! empty($quote['why']))
     {{ $quote['why'] }}
@endif
@endforeach
@endif

@if ($isStaffAudience && $recommendations->isNotEmpty())
SUGGESTED NEXT STEPS
@foreach ($recommendations as $recommendation)
  - {{ $recommendation }}
@endforeach
@endif

@if ($transcript->isNotEmpty())
FULL CONVERSATION ({{ $transcript->count() }} messages)
@foreach ($transcript as $message)
  {{ $message->isStudentAuthored() ? 'STUDENT' : 'AI COMPANION' }} [{{ $message->created_at?->format('H:i') }}]: {{ $message->content }}
@if ($message->hasVoiceTone())
    (spoken, voice tone: {{ $message->voiceToneSummary() }})
@endif
@endforeach
@endif

@unless ($isStaffAudience)
IF YOU EVER FEEL UNSAFE
  Please talk to a real person: a teacher, a parent, or a school counsellor. You do
  not have to handle it alone, and I am an AI, so a trained adult is the right
  person for real help.
@endunless

{{ str_repeat('-', 60) }}
{{ config('centimiter.name') }} is an automated wellbeing support tool, not a doctor,
therapist, or emergency service.
@if ($isStaffAudience)
Analysed by the model {{ $analysis->model_used ?? 'unknown' }}.
Handle this report according to your school's safeguarding policy.
Open the full report: {{ $conversationUrl }}
@else
If you are in immediate danger, contact your local emergency number.
@endif