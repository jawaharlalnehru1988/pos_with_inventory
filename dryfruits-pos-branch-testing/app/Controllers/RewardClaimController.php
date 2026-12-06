<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Reward;
use Throwable;

final class RewardClaimController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'rewards.view');

        $status = trim((string) $request->input('status', ''));
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = '';
        }
        Reward::syncAllCustomers($pdo);
        $rows = Reward::claims($pdo, $status);
        $pendingCount = 0;
        foreach ($rows as $row) {
            if ((string) $row['status'] === 'pending') {
                $pendingCount++;
            }
        }

        $this->view('reward_claims/index', $this->pageData($pdo, 'Reward Claims', 'reward-claims', [
            'rows' => $rows,
            'status' => $status,
            'pendingCount' => $pendingCount,
            'settings' => Reward::settings($pdo),
            'canClaim' => Auth::hasPermission($pdo, 'rewards.claim'),
            'canApprove' => Auth::hasPermission($pdo, 'rewards.approve'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'rewards.claim');
        Reward::syncAllCustomers($pdo);
        $this->renderForm($pdo, [
            'customer_id' => 0,
            'points' => '1',
            'claim_date' => date('Y-m-d'),
            'notes' => '',
        ], []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'rewards.claim');

        $values = [
            'customer_id' => (int) $request->input('customer_id', 0),
            'points' => trim((string) $request->input('points', '')),
            'claim_date' => trim((string) $request->input('claim_date', date('Y-m-d'))),
            'notes' => trim((string) $request->input('notes', '')),
        ];
        $errors = [];

        if ($values['customer_id'] < 1) {
            $errors[] = 'Select a customer.';
        }
        if (!ctype_digit($values['points']) || (int) $values['points'] < 1) {
            $errors[] = 'Points must be a whole number greater than zero.';
        }
        if (!$this->validDate($values['claim_date'])) {
            $errors[] = 'Enter a valid claim date.';
        }
        if (mb_strlen($values['notes']) > 500) {
            $errors[] = 'Notes must be 500 characters or fewer.';
        }

        $available = $values['customer_id'] > 0 ? Reward::availablePoints($pdo, $values['customer_id']) : 0;
        if ($values['points'] !== '' && ctype_digit($values['points']) && (int) $values['points'] > $available) {
            $errors[] = 'Only ' . $available . ' point(s) are currently available for this customer.';
        }

        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $claimNo = Reward::nextClaimNumber($pdo);
            $claimId = Reward::createClaim($pdo, [
                'claim_no' => $claimNo,
                'customer_id' => $values['customer_id'],
                'points' => (int) $values['points'],
                'claim_date' => $values['claim_date'],
                'notes' => $values['notes'],
                'created_by' => Auth::id(),
            ]);
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'rewards',
                (string) $claimId,
                'Reward claim ' . $claimNo . ' created for ' . (int) $values['points'] . ' point(s)'
            );
            flash('Reward claim ' . $claimNo . ' submitted for approval.');
        } catch (Throwable $exception) {
            flash('Reward claim could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('reward-claims');
    }

    public function approve(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'rewards.approve');
        $claimId = (int) ($params['id'] ?? 0);

        try {
            Reward::approveClaim($pdo, $claimId, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'approve', 'rewards', (string) $claimId, 'Reward claim approved');
            flash('Reward claim approved and points deducted.');
        } catch (Throwable $exception) {
            flash('Reward claim could not be approved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('reward-claims');
    }

    public function reject(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'rewards.approve');
        $claimId = (int) ($params['id'] ?? 0);
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            $reason = 'Rejected by approver';
        }

        try {
            Reward::rejectClaim($pdo, $claimId, Auth::id(), $reason);
            AuditLog::log($pdo, Auth::id(), 'reject', 'rewards', (string) $claimId, 'Reward claim rejected: ' . $reason);
            flash('Reward claim rejected; points were returned to the customer.');
        } catch (Throwable $exception) {
            flash('Reward claim could not be rejected: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('reward-claims');
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $customers = $pdo->query(
            'SELECT id, name, phone, reward_points FROM customers WHERE status = 1 ORDER BY name'
        )->fetchAll();
        $this->view('reward_claims/form', $this->pageData($pdo, 'New Reward Claim', 'reward-claims', [
            'values' => $values,
            'errors' => $errors,
            'customers' => $customers,
            'settings' => Reward::settings($pdo),
        ]));
    }

    private function validDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
