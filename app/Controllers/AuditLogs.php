<?php

namespace App\Controllers;

use App\Models\AuditLogModel;

class AuditLogs extends BaseController
{
    public function index()
    {
        $filter = (string) ($this->request->getGet('filter') ?? 'all');
        if (! in_array($filter, ['all', 'logins', 'changes', 'logouts'], true)) {
            $filter = 'all';
        }

        $auditLogModel = new AuditLogModel();
        $builder = $auditLogModel
            ->groupStart()
            ->where('actor_type', 'admin')
            ->orWhereIn('action', ['ADMIN LOGIN', 'ADMIN LOGOUT'])
            ->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC');
        if ($filter === 'logins') {
            $builder->where('action', 'ADMIN LOGIN');
        } elseif ($filter === 'changes') {
            $builder->whereNotIn('action', ['ADMIN LOGIN', 'ADMIN LOGOUT']);
        } elseif ($filter === 'logouts') {
            $builder->where('action', 'ADMIN LOGOUT');
        }

        return $this->response
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setBody(view('admin/audit_logs', [
                'logs' => $builder->paginate(50, 'admin_audit_logs'),
                'pager' => $auditLogModel->pager,
                'filter' => $filter,
            ]));
    }
}
