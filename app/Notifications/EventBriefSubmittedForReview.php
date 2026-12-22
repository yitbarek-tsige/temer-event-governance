<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventBriefSubmittedForReview extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $eventId,
        public string $eventTitle,
        public string $eventDate,
        public string $ownerName,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New event brief requires budget review')
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->eventTitle} has been submitted for L&D budget review.")
            ->line("Event date: {$this->eventDate}")
            ->line("Submitted by: {$this->ownerName}")
            ->action('Review brief', route('events.show', ['id' => $this->eventId]));
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event_id' => $this->eventId,
            'event_title' => $this->eventTitle,
            'event_date' => $this->eventDate,
            'owner_name' => $this->ownerName,
        ];
    }
}
