@extends('notifications::emails.layout')
@section('preheader', __('user_invitation.steps'))
@section('heading', __('user_invitation.heading', ['org' => $organizationName]))
@section('content')
<p style="margin:0;">{{ $inviterName ? __('user_invitation.intro_by', ['inviter' => $inviterName, 'org' => $organizationName]) : __('user_invitation.intro', ['org' => $organizationName]) }}</p>
@endsection
@section('button')
@include('notifications::emails.button', ['url' => $link, 'label' => __('user_invitation.button')])
<p style="margin:14px 0 12px;">{{ __('user_invitation.steps') }}</p>
<p style="margin:0 0 12px;color:#64748b;font-size:13px;">{{ __('user_invitation.fallback') }}<br><a href="{{ $link }}" style="color:#475569;word-break:break-all;">{{ $link }}</a></p>
<p style="margin:0 0 6px;color:#64748b;font-size:13px;">{{ __('user_invitation.expires') }}</p>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('user_invitation.ignore') }}</p>
@endsection
