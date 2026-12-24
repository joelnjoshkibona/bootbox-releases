@extends('notifications::emails.layout')
@section('preheader', __('mail.activation.intro'))
@section('heading', __('mail.activation.heading', ['app' => $data['app_name'] ?? config('app.name')]))
@section('content')
<p style="margin:0 0 12px;">{{ __('mail.hello', ['name' => $data['name'] ?? '']) }}</p>
<p style="margin:0;">{{ __('mail.activation.intro') }}</p>
@endsection
@section('button')
@include('notifications::emails.button', ['url' => $data['invitation_url'] ?? '', 'label' => $data['action_label'] ?? ''])
<p style="margin:18px 0 6px;font-weight:600;color:#0f172a;">{{ __('mail.activation.important') }}</p>
<ul style="margin:0 0 16px;padding-left:20px;color:#475569;">
<li>{{ __('mail.activation.expires') }}</li><li>{{ __('mail.activation.verify') }}</li><li>{{ __('mail.activation.secure') }}</li>
</ul>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('mail.activation.ignore') }}</p>
@endsection
