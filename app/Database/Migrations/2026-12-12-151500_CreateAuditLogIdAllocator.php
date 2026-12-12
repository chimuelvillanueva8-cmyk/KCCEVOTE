<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAuditLogIdAllocator extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('audit_logs')) {
            throw new \RuntimeException('Cannot initialize audit log ID allocation because the audit_logs table does not exist.');
        }

        if (! $this->db->tableExists('audit_log_id_allocator')) {
            $this->forge->addField([
                'allocator_id' => [
                    'type' => 'TINYINT',
                    'constraint' => 3,
                    'unsigned' => true,
                ],
                'next_id' => [
                    'type' => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'null' => false,
                ],
            ]);
            $this->forge->addKey('allocator_id', true);
            $this->forge->createTable('audit_log_id_allocator');
        }

        $maxId = (int) $this->db->table('audit_logs')
            ->selectMax('id', 'max_id')
            ->get()
            ->getRow()
            ->max_id;
        $nextId = max(1, $maxId + 1);

        if ($this->db->table('audit_log_id_allocator')->ignore(true)->insert([
            'allocator_id' => 1,
            'next_id' => $nextId,
        ]) === false) {
            throw new \RuntimeException('Unable to initialize the audit log ID allocator.');
        }

        $allocator = $this->db->table('audit_log_id_allocator')
            ->where('allocator_id', 1)
            ->get()
            ->getRowArray();
        if (! $allocator) {
            throw new \RuntimeException('Audit log ID allocator row could not be loaded.');
        }

        $nextId = max((int) $allocator['next_id'], $nextId);
        if ($this->db->table('audit_log_id_allocator')
            ->where('allocator_id', 1)
            ->update(['next_id' => $nextId]) === false) {
            throw new \RuntimeException('Unable to set the next audit log ID.');
        }
    }

    public function down()
    {
        // Keep the allocator table so audit logging remains writable after a migration rollback.
    }
}
