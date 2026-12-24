@extends('notifications::emails.layout')
@section('preheader', __('member_invitation.steps'))
@section('heading', __('member_invitation.heading', ['org' => $organizationName]))
@section('content')
<p style="margin:0;">{{ $inviterName ? __('member_invitation.intro_by', ['inviter' => $inviterName, 'org' => $organizationName]) : __('member_invitation.intro', ['org' => $organizationName]) }}</p>
@endsection
@section('button')
@include('notifications::emails.button', ['url' => $link, 'label' => __('member_invitation.button')])
<p style="margin:14px 0 12px;">{{ __('member_invitation.steps') }}</p>
<p style="margin:0 0 12px;color:#64748b;font-size:13px;">{{ __('member_invitation.fallback') }}<br><a href="{{ $link }}" style="color:#475569;word-break:break-all;">{{ $link }}</a></p>
<p style="margin:0 0 6px;color:#64748b;font-size:13px;">{{ __('member_invitation.expires') }}</p>
<p style="margin:0;color:#64748b;font-size:13px;">{{ __('member_invitation.ignore') }}</p>
@endsection
