{{--
    The one look of every email the platform sends to a user: a light page, the product's name on a colored tile, a
    white card with a heading, the words, an optional big code and an optional button, and a quiet footer. Inline styles
    and tables only (mail programs ignore the rest). A mail view extends it:

        @extends('notifications::emails.layout')
        @section('preheader', 'The line mail programs show beside the subject')
        @section('heading', 'Your verification code')
        @section('content') <p>…</p> @endsection
        @section('code', '482913')                      (optional: a big code)
        @section('button') @include('notifications::emails.button', ['url' => $url, 'label' => 'Open']) @endsection

    The color is MAIL_BRAND_COLOR (config mail.brand_color), the name is the app's.
--}}
@php
    $brand = config('mail.brand_color', '#2563eb');
    $appName = $data['app_name'] ?? config('app.name');
    $initial = mb_strtoupper(mb_substr(trim((string) $appName) ?: 'A', 0, 1));
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>@yield('heading')</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">@yield('preheader')&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;">
<tr><td align="center" style="padding:32px 12px;">
  <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;">
    <tr><td style="padding:0 4px 16px;">
      <table role="presentation" cellpadding="0" cellspacing="0"><tr>
        <td width="36" height="36" align="center" style="width:36px;height:36px;background:{{ $brand }};border-radius:10px;color:#ffffff;font:700 18px/36px {{ $font }};">{{ $initial }}</td>
        <td style="padding-left:10px;font:600 16px/1 {{ $font }};color:#0f172a;">{{ $appName }}</td>
      </tr></table>
    </td></tr>
    <tr><td style="background:#ffffff;border:1px solid #e2e8f0;border-top:4px solid {{ $brand }};border-radius:14px;padding:32px 32px 28px;font-family:{{ $font }};color:#334155;font-size:15px;line-height:1.6;">
      <h1 style="margin:0 0 16px;font:700 24px/1.25 {{ $font }};color:#0f172a;">@yield('heading')</h1>
      @yield('content')
      @hasSection('code')
        @include('notifications::emails.code', ['code' => trim($__env->yieldContent('code'))])
      @endif
      @yield('button')
      @yield('after')
    </td></tr>
    <tr><td style="padding:18px 8px 0;font:12px/1.6 {{ $font }};color:#64748b;text-align:center;">
      @hasSection('footer')
        @yield('footer')
      @else
        {{ __('mail.footer', ['app' => $appName]) }}
      @endif
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
