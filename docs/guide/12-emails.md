# 12 · Emails

Every email the platform sends to a user has one look: a light page, the product's name on a colored tile, a white card with a heading and the words, a big code or a button where the email needs one, and a quiet footer. The look lives in one file, `notifications::emails.layout` (`api/app/Modules/Kernel/Messages/Notifications/Views/emails/layout.blade.php`); the words live in `lang/{en,sw}/mail.php`.

## What is sent

| Email | When | Look |
| --- | --- | --- |
| Verification code | signing in, resetting a password, activating an account, confirming a new email address | big spaced code, what it is for, the other language underneath |
| Invitation to an organization | an admin invites someone | button and the link written out |
| Account created | a user is created | button, "good to know" list |
| Forced password reset | an admin starts one, or the user chooses "It wasn't me" in a sign-in email | button, the rules for the new password |
| Sign-in details changed | the email, phone or username changed (to the old email; the old phone gets a text) | what changed, by whom |
| New sign-in | every successful sign-in | when, IP address, where, device, trusted or not; a "Sign this device out" button and an "It wasn't me" link |
| Report ready | a report finishes | the report's name and where to download it |
| System error alert | the app fails (to the developer account) | plain: it is for developers |
| Announcements | an admin sends one | the admin's own text |

## Making an email

```blade
@extends('notifications::emails.layout')
@section('preheader', 'The line mail programs show beside the subject')
@section('heading', __('mail.report.heading'))
@section('content') <p style="margin:0">…</p> @endsection
@section('code', '482913')                                  {{-- optional: the big code --}}
@section('button') @include('notifications::emails.button', ['url' => $url, 'label' => 'Open']) @endsection
@section('after') <p>Anything after the button or code</p> @endsection
```

- Inline styles and tables only: mail programs ignore the rest. Use the layout's partials, not your own colors.
- Put the words in `lang/en/mail.php` and `lang/sw/mail.php`, and ask for them as `__('mail.…')`. A code that has to be spoken in both languages (the verification code) shows the second one under a rule.
- Always give the email a plain-text view too (`->text(...)`).

## Making it yours

- **The color** is `MAIL_BRAND_COLOR` (default `#2563eb`, the blue accent); **the name** is `APP_NAME`.
- A product can replace the whole look by shipping its own `notifications::emails.layout` in its provider; the five emails above follow.
- To see an email while you work, render it: `php artisan tinker --execute="echo (new App\Modules\Kernel\Messages\Notifications\Mail\OtpVerificationMail(['code' => '482913', 'user_name' => 'Ana', 'action_type' => 'Login']))->render();" > /tmp/otp.html`, then open the file in a browser.

## Sending from a queue

A queue worker keeps its mail connection open between emails, and mail servers close an idle one sooner than the mail library checks it (100 seconds by default). Bootbox checks a connection idle for more than `MAIL_PING_THRESHOLD` seconds (default 10) before the next email, so a sign-in code sent after a quiet spell doesn't fail and wait a few minutes for its next try. Lower it if your mail server closes connections in under 10 seconds (`MailConnectionTest`).

`tests` in `Modules/Kernel/Messages/Notifications/Tests/MailLayoutTest.php` render every email in both languages and fail on a missing string, a missing link or a missing layout.
