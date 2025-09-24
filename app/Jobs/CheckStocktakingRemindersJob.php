<?php

namespace App\Jobs;

use App\Events\Event;
use App\Models\StocktakingReminder;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CheckStocktakingRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        //
        $reminder = StocktakingReminder::first();

        if ($reminder && now()->greaterThanOrEqualTo($reminder->next_reminder_at)) {
            $admins = User::whereHas('roles', function ($query) {
                $query->where('name', 'Admin');
            })
                ->whereDoesntHave('roles', function ($query) {
                    $query->where('name', 'Inactive');
                })
                ->get();

            $message = 'تذكير!.. تحقق من جرد المواد';

            event(new Event('StocktakingReminder', 'Admin', ['message' => $message]));

            foreach ($admins as $admin) {
                $admin->notificationLogs()->create([
                    'message' => $message,
                    'user_id' => $admin->id,
                ]);
            }
            $reminder->update([
                'next_reminder_at' => now()->addDays($reminder->period),
            ]);
        }

        $this->dispatch()->delay(now()->addDays($reminder->period));
    }
}
