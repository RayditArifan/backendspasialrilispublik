<?php

namespace Modules\Auth\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(
        public string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim(config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:3000')), '/');

        $resetUrl = $frontendUrl
            .'/reset-password?token='.$this->token
            .'&email='.urlencode($notifiable->getEmailForPasswordReset());

        return (new MailMessage)
            ->subject('Reset Password – '.config('app.name'))
            ->greeting('Halo, '.($notifiable->nama_panjang ?? 'Pengguna').'!')
            ->line('Kami menerima permintaan untuk mereset password akun Anda.')
            ->line('Klik tombol di bawah untuk melanjutkan. Link ini berlaku selama **60 menit**.')
            ->action('Reset Password', $resetUrl)
            ->line('Jika Anda tidak merasa meminta reset password, abaikan email ini.')
            ->line('Password Anda tidak akan berubah jika Anda tidak mengklik tombol di atas.')
            ->salutation('Salam, '.config('app.name'));
    }
}
