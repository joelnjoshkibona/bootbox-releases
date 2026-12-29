@php
    $action = strtolower((string) ($data['action_type'] ?? ''));
    $purpose = str_contains($action, 'confirm') ? 'confirm' : (str_contains($action, 'reset') ? 'reset' : (str_contains($action, 'activ') ? 'activation' : (str_contains($action, 'login') ? 'login' : 'default')));
    $app = $data['app_name'] ?? config('app.name');
    $code = (string) ($data['code'] ?? '');
    // the code once more in another of the product's languages: English, or for an English email the next one (none when English is the only one)
    $others = array_values(array_diff(\App\Platform\Support\Languages::codes(), [app()->getLocale()]));
    $other = in_array('en', $others, true) ? 'en' : ($others[0] ?? null);
@endphp
@extends('notifications::emails.layout')
@section('preheader', __('mail.otp.preheader', ['code' => $code]))
@section('heading', __('mail.otp.heading'))
@section('content')
<p style="margin:0 0 12px;">{{ __('mail.hello', ['name' => $data['user_name'] ?? '']) }}</p>
<p style="margin:0;">{{ __("mail.otp.intro.{$purpose}", ['app' => $app]) }}</p>
@endsection
@section('code', $code)
@section('after')
<p style="margin:0 0 10px;">{{ __('mail.otp.expires') }}</p>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('mail.otp.ignore') }}</p>
<hr style="border:none;border-top:1px solid #e2e8f0;margin:22px 0 16px;">
@if ($other)
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('mail.otp.other', ['app' => $app, 'code' => $code], $other) }}</p>
@endif
@endsection
