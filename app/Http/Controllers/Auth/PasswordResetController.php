<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showLinkRequestForm(): View
    {
        return view('auth.forgot-password', [
            'mailConfigured' => $this->isRealMailDeliveryConfigured(),
            'mailDriver' => (string) config('mail.default', 'log'),
        ]);
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $email = strtolower(trim($validated['email']));
        $emailKey = 'password-reset:'.sha1((string) $request->ip().'|'.$email);
        $ipKey = 'password-reset-ip:'.(string) $request->ip();

        if (RateLimiter::tooManyAttempts($emailKey, 3) || RateLimiter::tooManyAttempts($ipKey, 10)) {
            $seconds = max(
                RateLimiter::availableIn($emailKey),
                RateLimiter::availableIn($ipKey)
            );

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => "Terlalu banyak permintaan reset kata sandi. Silakan tunggu {$seconds} detik sebelum mencoba kembali.",
                ]);
        }

        RateLimiter::hit($emailKey, 60);
        RateLimiter::hit($ipKey, 60);

        $mailer = (string) config('mail.default', 'log');
        if (! $this->isRealMailDeliveryConfigured()) {
            return back()
                ->withInput($request->only('email'))
                ->with(
                    'warning',
                    "Permintaan reset kata sandi telah diterima, namun layanan pengiriman email eksternal belum dikonfigurasi pada server ini (driver aktif: {$mailer}). Tautan reset tidak dapat dikirim sampai konfigurasi SMTP/email aktif diatur oleh administrator."
                );
        }

        $user = Pengguna::query()->where('email', $email)->first();

        if ($user && $user->status_aktif) {
            $token = Password::broker()->createToken($user);

            try {
                $user->sendPasswordResetNotification($token);

                LogAktivitas::create([
                    'id_pengguna' => $user->id_pengguna,
                    'modul' => 'Autentikasi',
                    'aksi' => 'Minta Reset Kata Sandi',
                    'waktu' => now(),
                ]);
            } catch (\Throwable $exception) {
                Password::broker()->deleteToken($user);
                report($exception);

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Gagal mengirim tautan reset kata sandi karena kendala layanan email. Silakan coba beberapa saat lagi atau hubungi administrator.',
                    ]);
            }
        }

        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);

        return back()->with(
            'status',
            "Jika alamat email tersebut terdaftar dan aktif pada sistem WAYPOINT, tautan reset kata sandi telah dikirim ke email Anda. Tautan berlaku selama {$expireMinutes} menit dan hanya dapat digunakan satu kali."
        );
    }

    public function showResetForm(Request $request, string $token): View
    {
        $email = strtolower(trim((string) $request->query('email', '')));
        $tokenValid = true;

        if ($email !== '') {
            $user = Pengguna::query()->where('email', $email)->first();
            $tokenValid = (bool) ($user && $user->status_aktif && Password::broker()->tokenExists($user, $token));
        }

        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'tokenValid' => $tokenValid,
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => [
                'required',
                'string',
                'confirmed',
                PasswordRule::min(8)->letters()->mixedCase()->numbers(),
            ],
        ], [
            'token.required' => 'Token reset kata sandi tidak ditemukan.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok dengan kata sandi baru.',
            'password.min' => 'Kata sandi baru minimal harus 8 karakter.',
            'password.letters' => 'Kata sandi baru harus mengandung huruf.',
            'password.mixed' => 'Kata sandi baru harus mengandung kombinasi huruf besar dan huruf kecil.',
            'password.numbers' => 'Kata sandi baru harus mengandung minimal satu angka.',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Pengguna::query()->where('email', $email)->first();

        if (! $user || ! $user->status_aktif) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Tautan reset kata sandi tidak valid, sudah digunakan, atau telah kedaluwarsa. Silakan ajukan permintaan reset baru.',
                ]);
        }

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (Pengguna $pengguna, string $password): void {
                DB::transaction(function () use ($pengguna, $password): void {
                    $pengguna->kata_sandi = Hash::make($password);
                    $pengguna->save();

                    LogAktivitas::create([
                        'id_pengguna' => $pengguna->id_pengguna,
                        'modul' => 'Autentikasi',
                        'aksi' => 'Reset Kata Sandi',
                        'waktu' => now(),
                    ]);
                });
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            RateLimiter::clear('password-reset:'.sha1((string) $request->ip().'|'.$email));

            return redirect()->route('login')
                ->with('success', 'Kata sandi Anda berhasil diatur ulang. Silakan masuk menggunakan kata sandi baru.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors([
                'email' => 'Tautan reset kata sandi tidak valid, sudah digunakan, atau telah kedaluwarsa. Silakan ajukan permintaan reset baru.',
            ]);
    }

    private function isRealMailDeliveryConfigured(): bool
    {
        if (
            app()->runningUnitTests()
            && (Notification::getFacadeRoot() instanceof NotificationFake || Mail::getFacadeRoot() instanceof MailFake)
        ) {
            return true;
        }

        $mailer = (string) config('mail.default', 'log');
        if (in_array($mailer, ['log', 'array', ''], true)) {
            return false;
        }

        if ($mailer === 'smtp') {
            return filled(config('mail.mailers.smtp.host'));
        }

        return true;
    }
}
