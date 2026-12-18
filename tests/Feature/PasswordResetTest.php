<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Modules\Auth\Models\User;
use Modules\Auth\Notifications\ResetPasswordNotification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'nama_panjang' => 'Tester Reset',
            'email' => 'tester.reset@example.com',
            'password' => 'OldPassword123',
            'nik' => '3509012345670099',
            'alamat' => 'Jl. Mawar No. 10',
            'no_hp' => '081234567890',
            'id_role' => User::ROLE_WARGA,
            'is_active' => true,
        ]);
    }

    public function test_user_can_request_password_reset_link(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/password/forgot', [
            'email' => $this->user->email,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Jika email terdaftar dan aktif, link reset password telah dikirim.',
            ]);

        Notification::assertSentTo(
            $this->user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) {
                $mailMessage = $notification->toMail($this->user);
                $actionUrl = $mailMessage->actionUrl;

                $this->assertStringContainsString('token='.$notification->token, $actionUrl);
                $this->assertStringContainsString('email='.urlencode($this->user->email), $actionUrl);
                $this->assertStringContainsString(config('app.frontend_url'), $actionUrl);

                return true;
            }
        );
    }

    public function test_forgot_password_fails_when_email_not_registered(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/password/forgot', [
            'email' => 'unknown.account@example.com',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        Notification::assertNothingSent();
    }

    public function test_forgot_password_validates_email_input(): void
    {
        $response = $this->postJson('/api/v1/password/forgot', [
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        // Buat token reset password via broker Laravel
        $resetToken = Password::createToken($this->user);

        $newPassword = 'NewSecretPassword123';

        $response = $this->postJson('/api/v1/password/reset', [
            'token' => $resetToken,
            'email' => $this->user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Password berhasil diperbarui',
            ]);

        // Verifikasi password baru dapat diverifikasi dengan Hash::check
        $this->assertTrue(Hash::check($newPassword, $this->user->fresh()->password));
    }

    public function test_reset_password_fails_with_invalid_token(): void
    {
        $response = $this->postJson('/api/v1/password/reset', [
            'token' => 'invalid-token-1234567890',
            'email' => $this->user->email,
            'password' => 'NewSecretPassword123',
            'password_confirmation' => 'NewSecretPassword123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    }

    public function test_reset_password_fails_if_password_confirmation_does_not_match(): void
    {
        $resetToken = Password::createToken($this->user);

        $response = $this->postJson('/api/v1/password/reset', [
            'token' => $resetToken,
            'email' => $this->user->email,
            'password' => 'NewSecretPassword123',
            'password_confirmation' => 'DifferentPassword123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }
}
