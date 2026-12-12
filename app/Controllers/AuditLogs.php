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

        $sessionActions = ['ADMIN LOGIN', 'ADMIN LOGOUT', 'ADMIN SESSION ACTIVE'];
        $auditLogModel = new AuditLogModel();
        $builder = $auditLogModel
            ->groupStart()
            ->where('actor_type', 'admin')
            ->orWhereIn('action', $sessionActions)
            ->groupEnd()
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC');
        if ($filter === 'logins') {
            $builder->whereIn('action', ['ADMIN LOGIN', 'ADMIN SESSION ACTIVE']);
        } elseif ($filter === 'changes') {
            $builder->whereNotIn('action', $sessionActions);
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
                'auditWriteFailed' => ! session()->get('admin_login_audit_written'),
                'auditWriteError' => session()->get('admin_login_audit_error'),
            ]));
    }
}
