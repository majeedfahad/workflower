<?php

namespace Majeedfahad\Workflower\Traits;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Majeedfahad\Workflower\Events\TransitionApplied;
use Majeedfahad\Workflower\Models\Status;
use Majeedfahad\Workflower\Models\Transition;
use Majeedfahad\Workflower\Models\TransitionLog;

trait HasStatus {

    use HasWorkflow;
    use StatusChecker;

    public function status(): MorphOne
    {
        return $this->morphOne(Status::class, 'model');
    }

    public function transitionLogs(): MorphMany
    {
        return $this->morphMany(TransitionLog::class, 'model');
    }

    public function applyTransition(string $transition, array $meta = [], array $parameters = []): void
    {
        DB::beginTransaction();

        $transition = $this->validatedTransition($transition);

        if ($transition->hasBehaviours()) {
            $behaviourMeta = $transition->runBehaviours($this, $meta, $parameters);
            $meta = array_merge($meta, $behaviourMeta);
        }

        $this->status()->updateOrCreate(
            ['model_id' => $this->id,'model_type' => $this->getMorphClass()],
            ['state_id' => $transition->toState->id]
        );
        
        DB::commit();
        
        event(new TransitionApplied($transition, $this, request()->user(), $meta));
    }

    private function validatedTransition(string $transition): Transition
    {
        $t = Transition::whereName($transition)->firstOr(function () use ($transition) {
            throw ValidationException::withMessages([
                'transition' => trans('workflower::workflower.transition.not_found_on_workflow', ['transition' => $transition, 'workflow' => $this->workflow->name]),
            ]);
        });

        if(!$this->status || $this->status->state->transitions()->count() === 0 || $t->doesntHaveFromState()) {
            return $this->workflow->transitions()->where('name', $transition)->firstOr(function () use ($transition) {
                throw ValidationException::withMessages([
                    'transition' => trans('workflower::workflower.transition.not_found_on_workflow', ['transition' => $transition, 'workflow' => $this->workflow->name]),
                ]);
            });
        }

        return $this->status->state->transitions()->where('name', $transition)->firstOr(function () use ($t) {
            throw ValidationException::withMessages([
                'transition' => trans('workflower::workflower.transition.not_found_on_state', ['transition' => $t->label, 'state' => $this->status->state->label]),
            ]);
        });
        }
}
