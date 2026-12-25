Password Reset Required — {!! $data['app_name'] ?? '' !!}

Hello {!! $data['name'] ?? '' !!},

{!! __(($data['reason'] ?? null) === 'not_me' ? 'mail.reset.intro_not_me' : 'mail.reset.intro') !!}

Reset your password here: {!! $data['reset_url'] ?? '' !!}

This link expires in 7 days.

{!! __('mail.reset.rules', ['n' => $data['min_length'] ?? 8]) !!}

If you did not expect this, contact your administrator immediately.