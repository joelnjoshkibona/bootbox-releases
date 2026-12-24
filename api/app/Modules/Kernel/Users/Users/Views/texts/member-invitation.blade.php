{{ __('member_invitation.heading', ['org' => $organizationName]) }}

{{ $inviterName ? __('member_invitation.intro_by', ['inviter' => $inviterName, 'org' => $organizationName]) : __('member_invitation.intro', ['org' => $organizationName]) }}

{{ __('member_invitation.button') }}: {{ $link }}

{{ __('member_invitation.steps') }}

{{ __('member_invitation.expires') }}

{{ __('member_invitation.ignore') }}
