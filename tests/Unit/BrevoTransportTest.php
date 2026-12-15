<?php

namespace Tests\Unit;

use App\Mail\ResetPasswordOtpMail;
use App\Models\User;
use App\Services\SafeMailService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BrevoTransportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'noreply@sipaling.com',
            'mail.from.name' => 'SIPALING Security',
            'services.brevo.key' => 'xkeysib-test-secret-key',
            'services.brevo.endpoint' => 'https://api.brevo.com/v3/smtp/email',
        ]);

        Mail::purge('brevo');
    }

    public function test_it_sends_reset_password_otp_via_brevo_http_api(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<test-msg-id@brevo.com>',
            ], 201),
        ]);

        $user = new User([
            'name' => 'Sultan Syarif',
            'email' => 'sultansyarif630@gmail.com',
        ]);

        $service = new SafeMailService;
        $sent = $service->sendSafe($user->email, new ResetPasswordOtpMail('326568', $user, '127.0.0.1'));

        $this->assertTrue($sent);

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'xkeysib-test-secret-key')
                && ($data['sender']['email'] ?? null) === 'noreply@sipaling.com'
                && ($data['sender']['name'] ?? null) === 'SIPALING Security'
                && ($data['to'][0]['email'] ?? null) === 'sultansyarif630@gmail.com'
                && str_contains($data['subject'] ?? '', '326568')
                && str_contains($data['htmlContent'] ?? '', '326568');
        });
    }

    public function test_it_returns_false_when_brevo_api_returns_error(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'code' => 'unauthorized',
                'message' => 'Key not found',
            ], 401),
        ]);

        $user = new User([
            'name' => 'Sultan Syarif',
            'email' => 'sultansyarif630@gmail.com',
        ]);

        $service = new SafeMailService;
        $sent = $service->sendSafe($user->email, new ResetPasswordOtpMail('112233', $user));

        $this->assertFalse($sent);
    }

    public function test_it_returns_false_when_brevo_api_key_is_missing(): void
    {
        Http::fake();
        config(['services.brevo.key' => '']);
        Mail::purge('brevo');

        $user = new User([
            'name' => 'Sultan Syarif',
            'email' => 'sultansyarif630@gmail.com',
        ]);

        $service = new SafeMailService;
        $sent = $service->sendSafe($user->email, new ResetPasswordOtpMail('445566', $user));

        $this->assertFalse($sent);
        Http::assertNothingSent();
    }
}
