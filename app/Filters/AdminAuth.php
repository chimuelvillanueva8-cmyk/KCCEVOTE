<?php

namespace App\Filters;

use App\Models\AuditLogModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (session()->get('role') === 'admin') {
            $session = session();
            $loginAt = $session->get('admin_login_at');
            if (! $loginAt) {
                $loginAt = date('Y-m-d H:i:s');
                $session->set([
                    'admin_login_at' => $loginAt,
                    'admin_login_audit_action' => 'ADMIN SESSION ACTIVE',
                    'admin_login_audit_description' => 'Administrator session became active after audit tracking was enabled at ' . $loginAt . '.',
                    'admin_login_audit_written' => false,
                ]);
            }

            if (! $session->get('admin_login_audit_written')) {
                $auditAction = (string) ($session->get('admin_login_audit_action') ?? 'ADMIN LOGIN');
                $auditDescription = (string) (
                    $session->get('admin_login_audit_description')
                    ?? 'Administrator logged in at ' . $loginAt . '.'
                );
                $auditLogModel = new AuditLogModel();
                $auditRecorded = $auditLogModel->record(
                    $auditAction,
                    $auditDescription,
                    $loginAt,
                    [
                        'type' => 'admin',
                        'id' => $session->get('admin_id'),
                        'name' => $session->get('admin_name') ?? $session->get('username') ?? 'Administrator',
                    ]
                );
                if ($auditRecorded) {
                    $session->set([
                        'admin_login_audit_written' => true,
                        'admin_login_audit_error' => null,
                    ]);
                } else {
                    $session->set('admin_login_audit_error', $auditLogModel->getLastError());
                }
            }

            $adminId = filter_var(session()->get('admin_id'), FILTER_VALIDATE_INT);
            $db = \Config\Database::connect();
            $isBuiltInAdmin = false;

            if ($adminId !== false && $adminId > 0 && $db->fieldExists('is_builtin_admin', 'admins')) {
                $isBuiltInAdmin = $db->table('admins')
                    ->where('id', $adminId)
                    ->where('is_builtin_admin', 1)
                    ->countAllResults() === 1;
            }

            session()->set('is_builtin_admin', $isBuiltInAdmin);

            return null;
        }

        if (
            $request instanceof IncomingRequest
            && ($request->isAJAX() || str_starts_with(trim($request->getUri()->getPath(), '/'), 'api/'))
        ) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON(['error' => 'Unauthorized']);
        }

        return redirect()->to(base_url('login?action=admin'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
