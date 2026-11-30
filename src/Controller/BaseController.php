<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use PDOException;
use SaigonBite\Database;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\CapacityError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Repository\AuditLogRepository;
use SaigonBite\Repository\StaffAccountRepository;
use SaigonBite\Result;

/** Common dispatch: execute($data) runs $data['action'] and turns rule violations into a failed Result. */
abstract class BaseController
{
    /** @var array<string,string> action name => method name */
    protected array $actions = [];

    public function __construct(protected Database $db, protected array $config)
    {
    }

    public function validate(array $data): array
    {
        return [];
    }

    public function execute(array $data): Result
    {
        $method = $this->actions[$data['action'] ?? ''] ?? null;
        if ($method === null) {
            return new Result(false, 'unknown action');
        }
        try {
            return $this->$method($data);
        } catch (ValidationError $e) {
            return new Result(false, 'Invalid data', [], $e->errors);
        } catch (CapacityError $e) {
            return new Result(false, $e->getMessage(), ['alternatives' => $e->alternatives]);
        } catch (AuthorizationError $e) {
            $this->auditDenied($data);
            return new Result(false, $e->getMessage());
        } catch (BusinessRuleError $e) {
            return new Result(false, $e->getMessage());
        } catch (PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? 0);
            if ($code === 1062) {
                return new Result(false, 'this value already exists');
            }
            if (in_array($code, [4025, 3819], true)) {
                return new Result(false, 'the data violates a rule of the database');
            }
            if ($code === 1406) {                                        // data too long for a column
                return new Result(false, 'a value is too long');
            }
            if (in_array($code, [1264, 1265, 1366], true)) {             // out of range / truncated / bad character
                return new Result(false, 'a value is out of range or contains characters that cannot be stored');
            }
            throw $e;
        }
    }

    /** Role check of staff actions (T-23). */
    protected function requireStaff(PDO $pdo, mixed $staffId, string $role): array
    {
        $staff = $staffId ? (new StaffAccountRepository($pdo))->findById((int) $staffId) : null;
        if (!$staff || $staff['status'] !== 'ACTIVE' || $staff['role'] !== $role) {
            throw new AuthorizationError('this action is reserved for an active ' . strtolower(str_replace('_', ' ', $role)));
        }
        return $staff;
    }

    /** One audit row (actor, entity, action, time); details never hold personal data (NFR4). */
    protected function audit(PDO $pdo, string $actorType, ?int $actorId, string $entity, ?int $entityId,
                             string $action, ?string $details = null): void
    {
        (new AuditLogRepository($pdo))->record($actorType, $actorId, $entity, $entityId, $action, $details);
    }

    /** A refused action is audited in its own transaction (the failed one was rolled back); no personal data. */
    private function auditDenied(array $data): void
    {
        try {
            $this->db->transaction(function (PDO $pdo) use ($data) {
                $isStaff = !empty($data['staff_id']);
                (new AuditLogRepository($pdo))->record($isStaff ? 'STAFF' : 'CUSTOMER',
                    (int) ($data['staff_id'] ?? $data['customer_id'] ?? 0) ?: null, 'Access', null,
                    'ACCESS_DENIED', substr((string) ($data['action'] ?? ''), 0, 60));
            });
        } catch (\Throwable) {
            // auditing must never hide the original refusal
        }
    }
}
