<?php

namespace App\Console\Commands;

use App\Repositories\QuickGame\QuickGameFfaSessionRepository;
use App\Services\QuickGame\QuickGameFfaPresenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcileQuickGameFfaPresenceCommand extends Command
{
    protected $signature = 'quick-game:reconcile-ffa-presence';

    protected $description = 'Timeouty presence FFA each_own (scheduler co 5 min): auto-left po 6 min na turze, abort po 15 min gdy wszyscy offline';

    public function handle(
        QuickGameFfaSessionRepository $sessionRepository,
        QuickGameFfaPresenceService $presenceService,
    ): int {
        $sessions = $sessionRepository->findInProgressEachOwn();
        $acted = 0;

        foreach ($sessions as $session) {
            try {
                $result = DB::transaction(function () use ($presenceService, $session) {
                    $fresh = $session->fresh();
                    if ($fresh === null) {
                        return null;
                    }

                    return $presenceService->reconcileTimeouts($fresh);
                });

                if ($result !== null) {
                    $acted++;
                }
            } catch (Throwable $e) {
                $this->error("Sesja {$session->id}: {$e->getMessage()}");
            }
        }

        $this->info("Przejrzano {$sessions->count()} sesji each_own; akcja timeout: {$acted}.");

        return self::SUCCESS;
    }
}
