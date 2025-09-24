<?php

namespace App\Events;

use App\Models\ProjectStep;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProjectStepCompletionCheckEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $step;

    public function __construct(ProjectStep $step)
    {
        $this->step = $step;
    }

    public function broadcastOn(): array
    {
        return ['Admin', 'ProjectsSupervisors'];
    }

    public function broadcastWith()
    {
        return [
            'step_id' => $this->step->id,
            'step_name' => $this->step->name,
            'project_id' => $this->step->project_id,
            'supervisor_id' => $this->step->project->supervisor_id,
            'message' => "يرجى مراجعة خطوة {$this->step->name} لمشروع {$this->step->project->name}",
        ];
    }

    public function broadcastAs()
    {
        return "ProjectStepCheck";
    }

}
