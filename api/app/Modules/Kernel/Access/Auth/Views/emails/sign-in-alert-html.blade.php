@extends('notifications::emails.layout')
@section('preheader', __('mail.sign_in.preheader', ['app' => $app]))
@section('heading', __('mail.sign_in.heading'))
@section('content')
<p style="margin:0 0 12px;">{{ __('mail.hello', ['name' => $data['name'] ?? '']) }}</p>
<p style="margin:0 0 16px;">{{ __('mail.sign_in.intro', ['app' => $app]) }}</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;">
@foreach ([
    [__('mail.sign_in.when'), $when],
    [__('mail.sign_in.ip'), $data['ip'] ?? ''],
    [__('mail.sign_in.place'), ($data['place'] ?? null) ?: __('mail.sign_in.place_unknown')],
    [__('mail.sign_in.device'), $data['device_name'] ?? ''],
    [__('mail.sign_in.trusted'), ! empty($data['trusted']) ? __('mail.sign_in.trusted_yes') : __('mail.sign_in.trusted_no')],
] as [$label, $value])
<tr><td style="padding:6px 12px 6px 0;color:#64748b;white-space:nowrap;vertical-align:top;">{{ $label }}</td><td style="padding:6px 0;color:#0f172a;">{{ $value }}</td></tr>
@endforeach
</table>
@endsection
@section('button')
@include('notifications::emails.button', ['url' => $data['sign_out_url'] ?? '', 'label' => __('mail.sign_in.sign_out')])
<p style="margin:8px 0 6px;color:#475569;">{{ __('mail.sign_in.not_me_help') }}</p>
<p style="margin:0 0 16px;"><a href="{{ $data['not_me_url'] ?? '' }}" style="color:#b91c1c;font-weight:600;">{{ __('mail.sign_in.not_me') }}</a></p>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('mail.sign_in.expires') }}</p>
@endsection
