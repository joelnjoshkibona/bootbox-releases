<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Access\Auth\Mail\SignInAlertMail;
use App\Modules\Kernel\Access\Auth\Mail\SignInDetailsChangedMail;
use App\Modules\Kernel\Messages\Notifications\Mail\AdminForcePasswordResetMail;
use App\Modules\Kernel\Messages\Notifications\Mail\OtpVerificationMail;
use App\Modules\Kernel\Messages\Notifications\Mail\ReportCompletedMail;
use App\Modules\Kernel\Messages\Notifications\Mail\UserAccountActivationMail;
use App\Modules\Kernel\Users\Users\Mail\MemberInvitationMail;
use App\Platform\Support\Languages;
use Illuminate\Mail\Mailable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every email to a user shares one look (notifications::emails.layout) and says what it should, in both languages. */
class MailLayoutTest extends TestCase
{
    /** @return array<string, array{0: Mailable, 1: string[]}> */
    public static function mails(): array
    {
        $data = ['app_name' => 'Example Tasks', 'name' => 'Debbie', 'user_name' => 'Debbie'];

        return [
            'login code' => [new OtpVerificationMail($data + ['action_type' => 'Login', 'code' => '482913']), ['482913', 'Example Tasks']],
            'reset code' => [new OtpVerificationMail($data + ['action_type' => 'Reset Password', 'code' => '107359']), ['107359']],
            'activation' => [new UserAccountActivationMail($data + ['invitation_url' => 'https://x.test/activate/abc', 'action_label' => 'Activate me']), ['https://x.test/activate/abc', 'Activate me']],
            'forced reset' => [new AdminForcePasswordResetMail($data + ['reset_url' => 'https://x.test/reset/abc', 'action_label' => 'Set it']), ['https://x.test/reset/abc', 'Set it']],
            'report' => [new ReportCompletedMail($data + ['report_type' => 'Tasks by project', 'report_uuid' => 'r-1']), ['Tasks by project', 'r-1']],
            'sign-in' => [new SignInAlertMail($data + ['when' => '2026-12-06T08:00:00Z', 'ip' => '41.59.0.10', 'place' => 'Arusha, Tanzania', 'device_name' => 'Chrome on Android', 'trusted' => false, 'sign_out_url' => 'https://x.test/sign-in-alert?token=t&do=sign_out', 'not_me_url' => 'https://x.test/sign-in-alert?token=t&do=not_me']), ['41.59.0.10', 'Arusha, Tanzania', 'Chrome on Android', 'do=sign_out', 'do=not_me']],
            'details changed' => [new SignInDetailsChangedMail($data + ['field' => 'email', 'new' => 'd•••@example.com', 'by_admin' => true]), ['d•••@example.com', 'Example Tasks']],
            'confirm a new email' => [new OtpVerificationMail($data + ['action_type' => 'Confirm Email', 'code' => '551203']), ['551203']],
            'invitation' => [new MemberInvitationMail('https://x.test/join/abc', 'Example', 'Joel'), ['https://x.test/join/abc', 'Example']],
        ];
    }

    #[DataProvider('mails')]
    public function test_each_email_uses_the_layout_and_carries_its_content_in_every_language(Mailable $mail, array $expected): void
    {
        if ($mail instanceof ReportCompletedMail) {
            $this->needsModule('Reports'); // its view is the Reports module's
        }
        foreach (Languages::codes() as $locale) {
            app()->setLocale($locale);
            $html = $mail->render();
            foreach ($expected as $needle) {
                $this->assertStringContainsString($needle, $html, "{$locale}: {$needle}");
            }
            $this->assertStringContainsString('border-top:4px solid', $html, 'the layout card');
            $this->assertStringContainsString('role="presentation"', $html);
            $this->assertDoesNotMatchRegularExpression('/\bmail\.(otp|footer|hello|activation|reset|report|sign_in|changed)\b/', $html, "{$locale}: a missing string would show its key");
            $this->assertStringNotContainsString('member_invitation.', $html);
        }
    }

    public function test_the_login_code_is_big_bilingual_and_says_what_it_is_for(): void
    {
        app()->setLocale('en');
        $html = (new OtpVerificationMail(['app_name' => 'Example Tasks', 'user_name' => 'Joel', 'action_type' => 'Login', 'code' => '482913']))->render();

        $this->assertStringContainsString('finish signing in to Example Tasks', $html);
        $this->assertStringContainsString('letter-spacing:10px', $html);
        $this->assertStringContainsString('Nambari yako ya uthibitisho ya Example Tasks ni 482913', $html, 'the other language, like a message from a neighbor');
    }

    public function test_the_brand_color_is_configurable(): void
    {
        $this->needsModule('Reports'); // the report mail is the example
        config(['mail.brand_color' => '#7c3aed']);
        $html = (new ReportCompletedMail(['app_name' => 'X', 'report_type' => 'r', 'report_uuid' => 'u']))->render();

        $this->assertStringContainsString('#7c3aed', $html);
    }
}
