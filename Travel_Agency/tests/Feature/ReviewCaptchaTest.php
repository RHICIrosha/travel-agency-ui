<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReviewCaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviews_page_displays_hcaptcha_checkbox_when_configured(): void
    {
        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);

        $this->get('/reviews')
            ->assertOk()
            ->assertSee('class="h-captcha"', false)
            ->assertSee('src="https://js.hcaptcha.com/1/api.js"', false)
            ->assertSee('data-sitekey="test-site-key"', false)
            ->assertDontSee('cf-turnstile');
    }

    public function test_review_is_created_after_hcaptcha_verification(): void
    {
        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'api.hcaptcha.com/siteverify' => Http::response(['success' => true]),
        ]);

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'reviewer_email' => 'taylor@example.com',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
            'h-captcha-response' => 'valid-hcaptcha-token',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'status' => 'pending',
        ]);

        Http::assertSent(fn ($request) => $request['secret'] === 'test-secret-key'
            && $request['response'] === 'valid-hcaptcha-token'
            && $request['sitekey'] === 'test-site-key');
    }

    public function test_review_is_rejected_without_hcaptcha_response(): void
    {
        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);

        Http::fake();

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasErrors('h-captcha-response');
        $this->assertDatabaseCount('reviews', 0);
        Http::assertNothingSent();
    }

    public function test_review_is_rejected_when_hcaptcha_verification_fails(): void
    {
        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'api.hcaptcha.com/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
            'h-captcha-response' => 'invalid-hcaptcha-token',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_review_is_rejected_when_hcaptcha_is_not_configured(): void
    {
        config([
            'services.hcaptcha.site_key' => null,
            'services.hcaptcha.secret_key' => null,
        ]);

        $response = $this->from('/reviews')->post('/reviews', []);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('reviews', 0);
    }
}
