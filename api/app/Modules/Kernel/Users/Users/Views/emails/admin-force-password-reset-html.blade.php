@extends('notifications::emails.layout')
@section('preheader', __('mail.reset.heading'))
@section('heading', __('mail.reset.heading'))
@section('content')
<p style="margin:0 0 12px;">{{ __('mail.hello', ['name' => $data['name'] ?? '']) }}</p>
<p style="margin:0;">{{ __(($data['reason'] ?? null) === 'not_me' ? 'mail.reset.intro_not_me' : 'mail.reset.intro') }}</p>
@endsection
@section('button')
@include('notifications::emails.button', ['url' => $data['reset_url'] ?? '', 'label' => $data['action_label'] ?? ''])
<p style="margin:18px 0 6px;font-weight:600;color:#0f172a;">{{ __('mail.reset.important') }}</p>
<ul style="margin:0 0 16px;padding-left:20px;color:#475569;">
<li>{{ __('mail.reset.expires') }}</li><li>{{ __('mail.reset.rules', ['n' => $data['min_length'] ?? 8]) }}</li><li>{{ __('mail.reset.ignore') }}</li>
</ul>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __(($data['reason'] ?? null) === 'not_me' ? 'mail.reset.by_not_me' : 'mail.reset.by', ['app' => $data['app_name'] ?? config('app.name')]) }}</p>
@endsection
