<?php

namespace App\Notifications\Ticketing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The in-app copy is written at once. The e-mail, if any, goes through the queue. */
class DeskNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $path address inside this site, e.g. /ticketing/tickets/5 */
    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public string $path,
    ) {}

    public function via(object $notifiable): array
    {
        $mail = config('ticketing.mail_enabled') && in_array($this->kind, config('ticketing.mail_kinds'), true);

        return $mail ? ['database', 'mail'] : ['database'];
    }

    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'path' => $this->path];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->line($this->body)->action('Open in AAIB', url($this->path));
    }
}
