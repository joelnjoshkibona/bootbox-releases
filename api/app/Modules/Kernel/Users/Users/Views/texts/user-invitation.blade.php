{!! __('user_invitation.heading', ['org' => $organizationName]) !!}

{!! $inviterName ? __('user_invitation.intro_by', ['inviter' => $inviterName, 'org' => $organizationName]) : __('user_invitation.intro', ['org' => $organizationName]) !!}

{!! __('user_invitation.button') !!}: {!! $link !!}

{!! __('user_invitation.steps') !!}

{!! __('user_invitation.expires') !!}

{!! __('user_invitation.ignore') !!}
