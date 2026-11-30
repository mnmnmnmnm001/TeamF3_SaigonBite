<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use DateTimeImmutable;
use PDO;
use SaigonBite\Database;
use SaigonBite\Domain\ManagementReport;
use SaigonBite\Error\ValidationError;
use SaigonBite\Repository\ManagementReportRepository;
use SaigonBite\Result;

/** UC6 Produce management reports - author 524k0005. */
final class ManagementReportController extends BaseController
{
    protected array $actions = ['generate' => 'generate'];
    /** @var callable */
    private $clock;

    public function __construct(Database $db, array $config, ?callable $clock = null)
    {
        parent::__construct($db, $config);
        $this->clock = $clock ?? fn () => $this->db->now();
    }

    public function validate(array $data): array
    {
        try {
            ManagementReport::validateRequest($data['type'] ?? null, $data['start'] ?? null, $data['end'] ?? null);
        } catch (ValidationError $e) {
            return $e->errors;
        }
        return [];
    }

    /** Flow 4-6: validate parameters and access, aggregate, return totals, breakdown and generation time. */
    public function generate(array $data): Result
    {
        ManagementReport::validateRequest($data['type'] ?? null, $data['start'] ?? null, $data['end'] ?? null);
        $hubId = !empty($data['hub_id']) ? (int) $data['hub_id'] : null;
        $report = new ManagementReport($data['type'], $data['start'], $data['end'], $hubId);
        [$dataset, $distinctOrders] = $this->db->transaction(function (PDO $pdo) use ($data, $report) {
            $this->requireStaff($pdo, $data['staff_id'] ?? null, 'MANAGER');
            $repo = new ManagementReportRepository($pdo);
            return [$repo->aggregate($report->type, $report->start, $report->end, $report->hubId),
                $report->type === 'sales' ? $repo->countSoldOrders($report->start, $report->end, $report->hubId) : null];
        });
        $report->build($dataset, ($this->clock)(), $distinctOrders);
        $message = $report->isEmpty() ? 'No data for this period' : 'Report generated';
        return new Result(true, $message, ['report' => $report]);
    }
}
