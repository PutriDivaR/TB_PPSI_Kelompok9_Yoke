<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public string $token
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);

        return (new MailMessage)
            ->subject('Reset Kata Sandi Akun WAYPOINT')
            ->greeting('Halo, '.($notifiable->nama ?? 'Pengguna WAYPOINT').',')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun WAYPOINT PT Yoke Food Industries Indonesia Anda.')
            ->action('Atur Ulang Kata Sandi', $resetUrl)
            ->line("Tautan reset kata sandi ini hanya berlaku selama {$expireMinutes} menit dan hanya dapat digunakan satu kali.")
            ->line('Jika Anda tidak pernah mengajukan permintaan ini, abaikan email ini dan kata sandi Anda tidak akan berubah.')
            ->salutation("Hormat kami,\nTim WAYPOINT — PT Yoke Food Industries Indonesia");
    }
}
