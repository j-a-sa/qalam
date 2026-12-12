<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Support\UpdateProgress;
use App\Updater\UpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Progress of a core update for the blocking overlay, and the request that finishes a staged update. */
class UpdateProgressController
{
    public function show(): JsonResponse
    {
        $this->authorize();

        return $this->state();
    }

    /** Runs the migrations of a staged update in this fresh request, which has the new code loaded. */
    public function continue(UpdateService $updates): JsonResponse
    {
        $this->authorize();
        $state = UpdateProgress::get();

        if ($state['status'] === UpdateProgress::RUNNING && $state['stage'] === 'staged') {
            try {
                $updates->finish();
            } catch (Throwable $e) {
                if ($e->getMessage() !== 'update_in_progress') {
                    Log::error('Finishing the Qalam update failed', ['exception' => $e]);
                    UpdateProgress::fail(UpdateProgress::friendly($e->getMessage()));
                }
            }
        }

        return $this->state();
    }

    public function dismiss(): JsonResponse
    {
        $this->authorize();

        if (in_array(UpdateProgress::get()['status'], [UpdateProgress::SUCCESS, UpdateProgress::FAILED], true)) {
            UpdateProgress::clear();
        }

        return $this->state();
    }

    private function authorize(): void
    {
        abort_unless(auth()->user()?->can('updates.manage'), 403);
    }

    private function state(): JsonResponse
    {
        $state = UpdateProgress::get();

        if ($state['status'] === UpdateProgress::RUNNING && ! UpdateProgress::isRunning()) {
            $state['status'] = UpdateProgress::FAILED;
            $state['error'] = __('updates.progress.stale');
        }

        return response()->json(['state' => $state, 'steps' => UpdateProgress::steps()], 200, ['Cache-Control' => 'no-store, private']);
    }
}
