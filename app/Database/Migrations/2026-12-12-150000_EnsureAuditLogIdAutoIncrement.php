<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class EnsureAuditLogIdAutoIncrement extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('audit_logs')) {
            throw new \RuntimeException('Cannot repair audit log ID allocation because the audit_logs table does not exist.');
        }

        $idColumn = $this->db->query("SHOW COLUMNS FROM `audit_logs` LIKE 'id'")->getRowArray();
        if (! $idColumn) {
            throw new \RuntimeException('Cannot repair audit log ID allocation because audit_logs.id does not exist.');
        }

        $extra = strtolower((string) ($idColumn['Extra'] ?? $idColumn['extra'] ?? ''));
        $columnType = strtolower((string) ($idColumn['Type'] ?? $idColumn['type'] ?? ''));
        if (! preg_match('/\Aint(?:\(\d+\))? unsigned\z/', $columnType)) {
            throw new \RuntimeException('Unexpected audit_logs.id type; refusing to alter the column automatically.');
        }

        if (! str_contains($extra, 'auto_increment')) {
            $this->db->query(
                'ALTER TABLE `audit_logs` MODIFY COLUMN `id` ' . $columnType . ' NOT NULL AUTO_INCREMENT'
            );
        }

        $maxId = (int) $this->db->table('audit_logs')
            ->selectMax('id', 'max_id')
            ->get()
            ->getRow()
            ->max_id;

        $this->db->query('ALTER TABLE `audit_logs` AUTO_INCREMENT = ' . max(1, $maxId + 1));
    }

    public function down()
    {
        // Keep the allocator beyond existing audit log IDs to prevent primary-key collisions.
    }
}
