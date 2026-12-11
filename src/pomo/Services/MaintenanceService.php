<?php

namespace Pomo\Services;

use Core\Maintenance\MaintenanceTaskInterface;

class MaintenanceService implements MaintenanceTaskInterface
{
    private bool $dryRun;

    public function __construct(bool $dryRun = false)
    {
        $this->dryRun = $dryRun;
    }

    public function getName(): string
    {
        return 'pomo';
    }

    public function run(\PDO $db): array
    {
        $result = [
            'rows_deleted' => [],
            'rows_updated' => [],
            'rows_counted' => [],
            'errors'       => [],
            'warnings'     => [],
        ];

        // Aucune opération : pomo_engagements (Ph1A) retirée (directive #701).

        return $result;
    }
}
