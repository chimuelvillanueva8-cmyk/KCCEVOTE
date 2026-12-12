<?php

namespace App\Models;

use CodeIgniter\Model;

class AuditLogModel extends Model
{
    protected $table = 'audit_logs';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'id',
        'actor_type',
        'actor_id',
        'actor_name',
        'action',
        'description',
        'created_at',
    ];
    protected $useTimestamps = false;
    private ?array $lastError = null;

    public function getLastError(): ?array
    {
        return $this->lastError;
    }

    public function record(
        string $action,
        string $description,
        ?string $createdAt = null,
        ?array $actor = null
    ): bool
    {
        $session = session();
        $actorType = (string) ($actor['type'] ?? $session->get('role') ?? 'system');
        $actorId = $actorType === 'admin'
            ? ($actor['id'] ?? $session->get('admin_id'))
            : ($actorType === 'student' ? $session->get('user_id') : null);
        $actorName = $actorType === 'admin'
            ? (string) ($actor['name'] ?? $session->get('admin_name') ?? $session->get('username') ?? 'Administrator')
            : ($actorType === 'student'
                ? (string) ($session->get('full_name') ?? $session->get('student_id') ?? 'Student')
                : 'System');

        $db = $this->db;
        if (! $db->transBegin()) {
            return $this->recordFailure($action, $db->error());
        }

        try {
            $allocator = $db->query(
                'SELECT next_id FROM audit_log_id_allocator WHERE allocator_id = 1 FOR UPDATE'
            )->getRowArray();
            if (! $allocator) {
                throw new \RuntimeException('Audit log ID allocator is not initialized.');
            }

            $maxId = (int) $db->table('audit_logs')
                ->selectMax('id', 'max_id')
                ->get()
                ->getRow()
                ->max_id;
            $id = max((int) $allocator['next_id'], $maxId + 1);
            if ($id > 4294967295) {
                throw new \RuntimeException('Audit log IDs have exceeded the supported integer range.');
            }

            if ($db->table('audit_log_id_allocator')
                ->where('allocator_id', 1)
                ->update(['next_id' => $id + 1]) === false) {
                $error = $db->error();
                $db->transRollback();
                return $this->recordFailure($action, $error);
            }

            if (! $this->insert([
                'id' => $id,
                'actor_type' => $actorType,
                'actor_id' => is_numeric($actorId) ? (int) $actorId : null,
                'actor_name' => $actorName,
                'action' => $action,
                'description' => $description,
                'created_at' => $createdAt ?? date('Y-m-d H:i:s'),
            ], false)) {
                $error = $db->error();
                $db->transRollback();
                return $this->recordFailure($action, $error);
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Audit log transaction failed.');
            }
            if (! $db->transCommit()) {
                throw new \RuntimeException('Audit log transaction could not be committed.');
            }
        } catch (\Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }

        $this->lastError = null;
        return true;
    }

    private function recordFailure(string $action, array $error): bool
    {
        $this->lastError = [
            'code' => $error['code'] ?? 'unknown',
            'message' => $error['message'] ?? 'No database error details available.',
        ];
        log_message(
            'error',
            'Unable to save audit log for action ' . $action
            . ' (database error ' . $this->lastError['code'] . '): '
            . $this->lastError['message']
        );

        return false;
    }
}
