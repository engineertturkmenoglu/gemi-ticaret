<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The front door shows a visitor what CargoFlow is for and where to sign in; a signed-in member goes to work.
 */
final class WelcomePageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_visitor_sees_the_welcome_page_with_the_ways_in(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(__('welcome.hero.title'))
            ->assertSee(route('login'), false)
            ->assertSee(route('register'), false)
            ->assertSee(__('welcome.sample.label'));

        $this->get('/login')->assertOk()->assertSee(__('welcome.panel.headline'))->assertSee(route('welcome'), false);
    }

    #[Test]
    public function a_signed_in_member_goes_straight_to_the_dashboard(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }
}
