<?php

namespace App\Jobs;

use App\Events\ProjectStepCompletionCheckEvent;
use App\Events\StepCompletionCheckEvent;
use App\Models\Project;
use App\Models\ProjectStep;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BroadcastProjectStepCheckingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $step;

    public function __construct(ProjectStep $step)
    {
        $this->step = $step;
    }


    public function handle()
    {

        if (!$this->step->exists || $this->step->is_completed) {
            return;
        }

        $project = $this->step->project;

        $this->step->notificationLogs()->create([
            'message' => "يرجى مراجعة خطوة {$this->step->name} لمشروع {$project->name}",
            'user_id' => $project->supervisor->id,
        ]);

        $admins = User::notificationLogsAdmins('طلبات توريد مواد المشاريع')->get();

        foreach ($admins as $admin) {
            $this->step->notificationLogs()->create([
                'message' => "يرجى مراجعة خطوة {$this->step->name} لمشروع {$project->name}",
                'user_id' => $admin->id,
            ]);
        }

        broadcast(new ProjectStepCompletionCheckEvent($this->step));
    }

}
