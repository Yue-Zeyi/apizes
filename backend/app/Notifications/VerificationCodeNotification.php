<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerificationCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly int $expiresInSeconds,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = max(1, (int) ceil($this->expiresInSeconds / 60));

        return (new MailMessage())
            ->subject('注册验证码 - '.(string) config('app.name', 'API 聚合平台'))
            ->greeting('您好！')
            ->line('您正在注册 '.(string) config('app.name', 'API 聚合平台').' 账户。')
            ->line('本次注册验证码为：')
            ->line('【'.$this->code.'】')
            ->line('验证码 '.$minutes.' 分钟内有效，仅可使用一次。')
            ->line('如非本人操作，请忽略此邮件。');
    }
}

