{{-- A bulletproof button: @include('notifications::emails.button', ['url' => …, 'label' => …]) --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;"><tr>
  <td align="center" bgcolor="{{ config('mail.brand_color', '#2563eb') }}" style="border-radius:10px;background:{{ config('mail.brand_color', '#2563eb') }};">
    <a href="{{ $url }}" style="display:inline-block;padding:13px 26px;font:600 15px/1 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#ffffff;text-decoration:none;border-radius:10px;">{{ $label }}</a>
  </td>
</tr></table>
