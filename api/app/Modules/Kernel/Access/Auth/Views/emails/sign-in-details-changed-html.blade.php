@extends('notifications::emails.layout')
@section('preheader', __('mail.changed.heading'))
@section('heading', __('mail.changed.heading'))
@section('content')
@php
    $words = ['app' => $app, 'new' => $data['new'] ?? ''];
    $intro = match ($data['field'] ?? '') {
        'phone' => __('mail.changed.intro.phone', $words),
        'username' => __('mail.changed.intro.username', $words),
        default => __('mail.changed.intro.email', $words),
    };
@endphp
<p style="margin:0 0 12px;">{{ __('mail.hello', ['name' => $data['name'] ?? '']) }}</p>
<p style="margin:0 0 12px;">{{ $intro }}</p>
<p style="margin:0 0 12px;">{{ ! empty($data['by_admin']) ? __('mail.changed.by_admin', ['app' => $app]) : __('mail.changed.by_you') }}</p>
<p style="margin:0;color:#475569;">{{ __('mail.changed.not_you') }}</p>
@endsection
