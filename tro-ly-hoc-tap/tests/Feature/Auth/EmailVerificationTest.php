<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user, ?string $email = null, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes),
            ['id' => $user->id, 'hash' => sha1($email ?? $user->email)]);
    }

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/verify-email')->assertOk();
    }

    /** Hay gặp: đăng ký trên máy tính, mở email trên điện thoại hoặc trình duyệt khác. */
    public function test_link_verifies_the_account_without_being_logged_in(): void
    {
        $user = User::factory()->unverified()->create();
        Event::fake();

        $this->get($this->link($user))->assertOk()->assertSee('Xác minh email thành công')->assertSee(route('login'));

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest(); // link chỉ xác minh, không đăng nhập hộ

        $this->get($this->link($user))->assertOk()->assertSee('Xác minh email thành công'); // bấm lần hai không báo lỗi
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_logged_in_owner_goes_straight_to_the_dashboard_from_the_success_page(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get($this->link($user))->assertOk()->assertSee('Xác minh email thành công')->assertSee(route('dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_verifies_its_own_account_when_someone_else_is_logged_in(): void
    {
        [$user, $other] = [User::factory()->unverified()->create(), User::factory()->unverified()->create()];
        $this->actingAs($other)->get($this->link($user))->assertOk()->assertSee('Xác minh email thành công');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_wrong_expired_or_altered_links_do_not_verify_and_say_what_to_do(): void
    {
        $user = User::factory()->unverified()->create();
        $links = [$this->link($user, 'email-cu@example.com'), $this->link($user, null, -1), $this->link($user).'x', $this->link((new User)->forceFill(['id' => 9999, 'email' => 'x']))];
        foreach ($links as $link) {
            $this->get($link)->assertForbidden()->assertSee('Liên kết xác minh không còn dùng được')->assertSee(route('login'));
        }
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
