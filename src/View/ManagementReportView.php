<?php
declare(strict_types=1);

namespace SaigonBite\View;

use SaigonBite\Domain\ManagementReport;

final class ManagementReportView extends View
{
    public function collectInput(array $request, int $staffId): array
    {
        return ['action' => 'generate', 'staff_id' => $staffId, 'type' => $request['type'] ?? 'sales',
            'start' => $request['start'] ?? '', 'end' => $request['end'] ?? '', 'hub_id' => $request['hub_id'] ?? ''];
    }

    public function display(array $form, array $hubs, ?ManagementReport $report, array $errors, string $csrf): string
    {
        return $this->render('reports', compact('form', 'hubs', 'report', 'errors', 'csrf'));
    }
}
