<?php

namespace Tests\Feature;

use App\Mail\ContactSubmissionMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactCaptchaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);
    }

    public function test_contact_page_displays_hcaptcha_checkbox(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertSee('class="h-captcha"', false)
            ->assertSee('data-sitekey="test-site-key"', false);
    }

    public function test_quote_request_is_sent_after_hcaptcha_verification(): void
    {
        Http::fake([
            'api.hcaptcha.com/siteverify' => Http::response(['success' => true]),
        ]);
        Mail::fake();

        $response = $this->from('/contact')->post('/contact', [
            'name' => 'Taylor Traveler',
            'email' => 'taylor@example.com',
            'phone' => '+1 555 0100',
            'destination' => 'Destination: Kandy',
            'h-captcha-response' => 'valid-hcaptcha-token',
        ]);

        $response->assertRedirect('/contact');
        $response->assertSessionHasNoErrors();
        Mail::assertSent(ContactSubmissionMail::class);
        Http::assertSent(fn ($request) => $request['secret'] === 'test-secret-key'
            && $request['response'] === 'valid-hcaptcha-token'
            && $request['sitekey'] === 'test-site-key');
    }

    public function test_quote_request_is_not_sent_when_hcaptcha_verification_fails(): void
    {
        Http::fake([
            'api.hcaptcha.com/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);
        Mail::fake();

        $response = $this->from('/contact')->post('/contact', [
            'name' => 'Taylor Traveler',
            'email' => 'taylor@example.com',
            'phone' => '+1 555 0100',
            'destination' => 'Destination: Kandy',
            'h-captcha-response' => 'invalid-hcaptcha-token',
        ]);

        $response->assertRedirect('/contact');
        $response->assertSessionHasErrors('captcha');
        Mail::assertNothingSent();
    }
}
