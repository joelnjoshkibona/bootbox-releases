@extends('notifications::emails.layout')
@section('preheader', __('mail.report.intro', ['type' => $data['report_type'] ?? 'report']))
@section('heading', __('mail.report.heading'))
@section('content')
<p style="margin:0 0 12px;">{{ __('mail.report.intro', ['type' => $data['report_type'] ?? 'report']) }}</p>
<p style="margin:0 0 12px;">{{ __('mail.report.how', ['app' => $data['app_name'] ?? config('app.name')]) }}</p>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('mail.report.reference', ['reference' => $data['report_uuid'] ?? '']) }}</p>
@endsection
