@php
    $action = strtolower((string) ($data['action_type'] ?? ''));
    $purpose = str_contains($action, 'confirm') ? 'confirm' : (str_contains($action, 'reset') ? 'reset' : (str_contains($action, 'activ') ? 'activation' : (str_contains($action, 'login') ? 'login' : 'default')));
    $app = $data['app_name'] ?? config('app.name');
    // the code once more in another of the product's languages: English, or for an English email the next one (none when English is the only one)
    $others = array_values(array_diff(\App\Platform\Support\Languages::codes(), [app()->getLocale()]));
    $other = in_array('en', $others, true) ? 'en' : ($others[0] ?? null);
@endphp
{!! __('mail.otp.heading') !!}

{!! __('mail.hello', ['name' => $data['user_name'] ?? '']) !!}

{!! __("mail.otp.intro.{$purpose}", ['app' => $app]) !!}

    {!! $data['code'] ?? '' !!}

{!! __('mail.otp.expires') !!}
{!! __('mail.otp.ignore') !!}

--
@if ($other)
{!! __('mail.otp.other', ['app' => $app, 'code' => $data['code'] ?? '', ], $other) !!}
@endif
