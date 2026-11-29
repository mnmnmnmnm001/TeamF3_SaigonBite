<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

/** Actor and time of every audited change (tests T-23 and T-24); details never hold personal data (NFR4). */
final class AuditLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(string $actorType, ?int $actorId, string $entity, ?int $entityId, string $action, ?string $details = null): void
    {
        $this->pdo->prepare('INSERT INTO AuditLog (actor_type, actor_id, entity_name, entity_id, action, details) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$actorType, $actorId, $entity, $entityId, $action, $details]);
    }

    /** Audited actions on one record, oldest first (used for the customer's order timeline). */
    public function forEntity(string $entity, int $entityId): array
    {
        $st = $this->pdo->prepare('SELECT action, actor_type, details, changed_at FROM AuditLog
                                   WHERE entity_name = ? AND entity_id = ? ORDER BY changed_at, audit_id');
        $st->execute([$entity, $entityId]);
        return $st->fetchAll();
    }
}
