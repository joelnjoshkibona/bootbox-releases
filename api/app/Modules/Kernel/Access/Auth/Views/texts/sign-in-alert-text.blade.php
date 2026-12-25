{!! __('mail.sign_in.heading') !!} · {!! $app !!}

{!! __('mail.hello', ['name' => $data['name'] ?? '']) !!}

{!! __('mail.sign_in.intro', ['app' => $app]) !!}

{!! __('mail.sign_in.when') !!}: {!! $when !!}
{!! __('mail.sign_in.ip') !!}: {!! $data['ip'] ?? '' !!}
{!! __('mail.sign_in.place') !!}: {!! ($data['place'] ?? null) ?: __('mail.sign_in.place_unknown') !!}
{!! __('mail.sign_in.device') !!}: {!! $data['device_name'] ?? '' !!}
{!! __('mail.sign_in.trusted') !!}: {!! ! empty($data['trusted']) ? __('mail.sign_in.trusted_yes') : __('mail.sign_in.trusted_no') !!}

{!! __('mail.sign_in.sign_out') !!}: {!! $data['sign_out_url'] ?? '' !!}

{!! __('mail.sign_in.not_me_help') !!}
{!! __('mail.sign_in.not_me') !!}: {!! $data['not_me_url'] ?? '' !!}

{!! __('mail.sign_in.expires') !!}
