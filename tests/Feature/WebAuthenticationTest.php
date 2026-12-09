<?php

namespace Tests\Feature;

use App\Models\Distributor;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Wilayah;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MembangunSkemaYoke;
use Tests\TestCase;

class WebAuthenticationTest extends TestCase
{
    use MembangunSkemaYoke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bangunSkemaYoke();
    }

    protected function tearDown(): void
    {
        $this->bongkarSkemaYoke();
        parent::tearDown();
    }

    public function test_root_redirects_guests_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_internal_pages_redirect_guests_to_login(): void
    {
        $this->get(route('e-po.distributor.hitung-forecast'))
            ->assertRedirect(route('login'));
    }

    public function test_user_cannot_open_another_role_dashboard(): void
    {
        $user = $this->buatPengguna('Distributor');

        $this->actingAs($user)->get(route('admin.ringkasan'))->assertForbidden();
    }

    public function test_distributor_pages_use_the_authenticated_accounts_company(): void
    {
        $wilayah = Wilayah::factory()->create();
        $assignedDistributor = Distributor::factory()->create([
            'nama' => 'PT Akun Terdaftar',
            'id_wilayah' => $wilayah->id_wilayah,
        ]);
        $otherDistributor = Distributor::factory()->create([
            'nama' => 'PT Perusahaan Lain',
            'id_wilayah' => $wilayah->id_wilayah,
        ]);
        $user = Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => 'Distributor'])->id_peran,
            'id_distributor' => $assignedDistributor->id_distributor,
        ]);

        $this->actingAs($user)
            ->withSession(['active_distributor_id' => $otherDistributor->id_distributor])
            ->get(route('e-po.distributor.hitung-forecast'))
            ->assertOk()
            ->assertSee('PT Akun Terdaftar')
            ->assertDontSee('PT Perusahaan Lain')
            ->assertDontSee('Perusahaan simulasi');
    }

    public function test_authenticated_user_is_redirected_to_the_dashboard_for_their_role(): void
    {
        $user = $this->buatPengguna('Distributor');

        $this->actingAs($user)->get(route('login'))
            ->assertRedirect(route('e-po.distributor.hitung-forecast'));
    }

    public function test_simulation_routes_are_no_longer_available(): void
    {
        $this->get('/distributor')->assertNotFound();
        $this->get('/logistik')->assertNotFound();
        $this->get('/sam')->assertNotFound();
        $this->get('/simulasi/admin')->assertNotFound();
    }

    public function test_login_page_displays_forgot_password_link(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Lupa Password?')
            ->assertSee(route('password.request'))
            ->assertDontSee('Ingat saya di perangkat ini');
    }

    public function test_login_page_returns_security_headers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
    }

    public function test_login_attempts_are_rate_limited_per_account_and_ip(): void
    {
        $email = 'probe@example.test';
        RateLimiter::clear('login:'.sha1('127.0.0.1|'.$email));
        RateLimiter::clear('login-ip:127.0.0.1');

        try {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->from(route('login'))->post('/login', ['email' => $email, 'password' => 'salah'])
                    ->assertStatus(302);
            }

            $this->from(route('login'))->post('/login', ['email' => $email, 'password' => 'salah'])
                ->assertStatus(429);
        } finally {
            RateLimiter::clear('login:'.sha1('127.0.0.1|'.$email));
            RateLimiter::clear('login-ip:127.0.0.1');
        }
    }

    public function test_logout_accepts_post_only_and_invalidates_the_session(): void
    {
        $user = $this->buatPengguna('Admin');

        $this->actingAs($user)->get(route('logout'))->assertMethodNotAllowed();
        $this->actingAs($user)->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_forgot_password_warns_honestly_when_mail_delivery_is_not_configured(): void
    {
        Config::set('mail.default', 'log');
        $user = $this->buatPengguna('Admin');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Konfigurasi pengiriman email aktif (SMTP) belum tersedia');

        $response = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email]);

        $response->assertRedirect(route('password.request'))
            ->assertSessionHas('warning')
            ->assertSessionMissing('status');

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_forgot_password_prevents_user_enumeration_and_ignores_inactive_users(): void
    {
        Notification::fake();

        $activeUser = $this->buatPengguna('Admin');
        $inactiveUser = Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => 'SAM'])->id_peran,
            'status_aktif' => false,
        ]);

        $resUnknown = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'tidak-ada@example.test']);
        $resInactive = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $inactiveUser->email]);
        $resActive = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $activeUser->email]);

        $resUnknown->assertRedirect(route('password.request'));
        $resInactive->assertRedirect(route('password.request'));
        $resActive->assertRedirect(route('password.request'));

        $this->assertSame(session('status'), $resActive->getSession()->get('status'));
        $this->assertSame($resUnknown->getSession()->get('status'), $resInactive->getSession()->get('status'));
        $this->assertSame($resUnknown->getSession()->get('status'), $resActive->getSession()->get('status'));

        Notification::assertNothingSentTo($inactiveUser);
        Notification::assertSentTo($activeUser, ResetPasswordNotification::class);
    }

    public function test_forgot_password_rate_limits_repeated_requests_without_user_enumeration(): void
    {
        Notification::fake();
        RateLimiter::clear('password-reset:'.sha1('127.0.0.1|probe@example.test'));
        RateLimiter::clear('password-reset-ip:127.0.0.1');

        for ($i = 0; $i < 3; $i++) {
            $this->from(route('password.request'))
                ->post(route('password.email'), ['email' => 'probe@example.test'])
                ->assertSessionHas('status');
        }

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'probe@example.test'])
            ->assertSessionHasErrors('email');
    }

    public function test_full_password_reset_flow_enforces_strength_single_use_expiration_and_allows_login(): void
    {
        Notification::fake();

        $user = Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => 'Admin'])->id_peran,
            'kata_sandi' => Hash::make('OldPass123'),
            'status_aktif' => true,
        ]);

        // 1. Minta reset link
        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $capturedToken = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$capturedToken) {
            $capturedToken = $notification->token;

            return true;
        });
        $this->assertNotNull($capturedToken);

        // 2. Buka halaman reset form
        $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Atur Ulang Kata Sandi')
            ->assertSee('Simpan Kata Sandi Baru');

        // 3. Validasi kekuatan password dan konfirmasi
        $this->from(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $capturedToken,
                'email' => $user->email,
                'password' => 'lemah',
                'password_confirmation' => 'beda',
            ])->assertSessionHasErrors('password');

        // 4. Reset sukses dengan password kuat
        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'YokeBaru2026',
            'password_confirmation' => 'YokeBaru2026',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('success');

        // 5. Token hanya 1 kali pakai: memakai ulang token yang sama harus ditolak
        $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Tautan Reset Tidak Valid atau Kedaluwarsa');

        $this->from(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $capturedToken,
                'email' => $user->email,
                'password' => 'YokeLagi2026',
                'password_confirmation' => 'YokeLagi2026',
            ])->assertSessionHasErrors('email');

        // 6. Password lama gagal, password baru berhasil login
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'OldPass123',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'YokeBaru2026',
        ])->assertRedirect(route('admin.ringkasan'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertDatabaseHas('log_aktivitas', [
            'id_pengguna' => $user->id_pengguna,
            'modul' => 'Autentikasi',
            'aksi' => 'Reset Kata Sandi',
        ]);
    }

    public function test_expired_password_reset_token_is_rejected(): void
    {
        Notification::fake();
        $user = $this->buatPengguna('Admin');

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $capturedToken = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$capturedToken) {
            $capturedToken = $notification->token;

            return true;
        });

        $this->travel(61)->minutes();

        try {
            $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
                ->assertOk()
                ->assertSee('Tautan Reset Tidak Valid atau Kedaluwarsa');

            $this->post(route('password.update'), [
                'token' => $capturedToken,
                'email' => $user->email,
                'password' => 'YokeBaru2026',
                'password_confirmation' => 'YokeBaru2026',
            ])->assertSessionHasErrors('email');
        } finally {
            $this->travelBack();
        }
    }

    private function buatPengguna(string $namaPeran): Pengguna
    {
        return Pengguna::factory()->create([
            'id_peran' => Peran::factory()->create(['nama_peran' => $namaPeran])->id_peran,
        ]);
    }
}
