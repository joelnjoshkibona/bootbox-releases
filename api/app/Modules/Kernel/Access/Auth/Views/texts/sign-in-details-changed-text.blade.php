@php
    $words = ['app' => $app, 'new' => $data['new'] ?? ''];
    $intro = match ($data['field'] ?? '') {
        'phone' => __('mail.changed.intro.phone', $words),
        'username' => __('mail.changed.intro.username', $words),
        default => __('mail.changed.intro.email', $words),
    };
@endphp
{!! __('mail.changed.heading') !!} · {!! $app !!}

{!! __('mail.hello', ['name' => $data['name'] ?? '']) !!}

{!! $intro !!}

{!! ! empty($data['by_admin']) ? __('mail.changed.by_admin', ['app' => $app]) : __('mail.changed.by_you') !!}

{!! __('mail.changed.not_you') !!}
