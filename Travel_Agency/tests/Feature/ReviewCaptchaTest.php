<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReviewCaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviews_page_does_not_display_hcaptcha(): void
    {
        config([
            'services.hcaptcha.site_key' => 'test-site-key',
            'services.hcaptcha.secret_key' => 'test-secret-key',
        ]);

        $this->get('/reviews')
            ->assertOk()
            ->assertDontSee('h-captcha')
            ->assertDontSee('cf-turnstile');
    }

    public function test_review_is_created_without_captcha(): void
    {
        Http::fake();

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'reviewer_email' => 'taylor@example.com',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'status' => 'pending',
        ]);

        Http::assertNothingSent();
    }
}
