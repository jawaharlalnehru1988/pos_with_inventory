<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Services\BackupService;
use Throwable;

final class BackupController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        try {
            BackupService::autoBackupIfDue($pdo, Auth::id());
        } catch (Throwable $e) {
            error_log('Automatic backup failed: ' . $e->getMessage());
        }

        $this->view('backups/index', $this->pageData($pdo, 'Backup and Restore', 'backup', [
            'rows' => Backup::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'backup.create'),
            'canDownload' => Auth::hasPermission($pdo, 'backup.download'),
            'canRestore' => Auth::hasPermission($pdo, 'backup.restore'),
            'retentionDays' => (int) settings_get($pdo, 'backup_retention_days', '30'),
            'autoBackup' => settings_get($pdo, 'auto_backup', '0') === '1',
        ]));
    }

    public function create(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'backup.create');
        try {
            $meta = BackupService::create($pdo, Auth::id(), 'manual', trim((string) $request->input('notes', '')));
            $id = Backup::record($pdo, $meta);
            AuditLog::log($pdo, Auth::id(), 'create', 'backup', (string) $id, 'Manual database backup created: ' . $meta['filename']);
            flash('Backup created successfully.');
        } catch (Throwable $e) {
            error_log('Backup creation failed: ' . $e->getMessage());
            flash('Backup could not be created.', 'error');
        }
        $this->redirect('backup');
    }

    public function upload(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'backup.restore');
        try {
            $meta = BackupService::importUpload(
                $_FILES['backup_file'] ?? null,
                Auth::id(),
                mb_substr(trim((string) $request->input('notes', '')), 0, 255),
                trim((string) $request->input('expected_checksum', ''))
            );
            $id = Backup::record($pdo, $meta);
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'backup',
                (string) $id,
                'Backup uploaded for restore: ' . $meta['filename']
            );
            flash('Backup uploaded and checksum verified. Use the Restore button on its row.');
        } catch (Throwable $e) {
            error_log('Backup upload failed: ' . $e->getMessage());
            flash('Backup upload failed: ' . $e->getMessage(), 'error');
        }
        $this->redirect('backup');
    }

    public function download(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'backup.download');
        $row = Backup::find($pdo, (int) ($params['id'] ?? 0));
        $path = $row ? BackupService::absolutePath((string) ($row['file_path'] ?? '')) : null;
        if (!$row || $path === null) {
            http_response_code(404);
            echo 'Backup file not found.';
            return;
        }
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $row['filename']) ?: 'backup.sql';
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public function restore(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'backup.restore');
        $id = (int) ($params['id'] ?? 0);
        $row = Backup::find($pdo, $id);
        if (!$row) {
            $this->redirect('backup');
        }
        if ((string) $request->input('confirm', '') !== 'yes') {
            flash('Restore was not confirmed.', 'error');
            $this->redirect('backup');
        }
        $path = BackupService::absolutePath((string) ($row['file_path'] ?? ''));
        if ($path === null) {
            flash('Backup file not found.', 'error');
            $this->redirect('backup');
        }
        try {
            BackupService::restore($pdo, $path, (string) ($row['checksum'] ?? ''));
            $marker = 'restore_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(3)) . '.log';
            $markerPath = BackupService::storageDir() . DIRECTORY_SEPARATOR . $marker;
            file_put_contents($markerPath, 'Restored from ' . $row['filename'] . ' at ' . date('Y-m-d H:i:s') . "\n", LOCK_EX);
            Backup::record($pdo, [
                'filename' => $marker,
                'file_path' => 'storage/backups/' . $marker,
                'size_bytes' => (int) @filesize($markerPath),
                'checksum' => hash_file('sha256', $markerPath) ?: null,
                'backup_type' => 'manual',
                'status' => 'restored',
                'notes' => 'Restored from ' . $row['filename'],
                'created_by' => Auth::id(),
                'restored_at' => date('Y-m-d H:i:s'),
            ]);
            AuditLog::log($pdo, Auth::id(), 'restore', 'backup', (string) $id, 'Database restored from ' . $row['filename']);
            flash('Database restored successfully. Please verify your data and log in again if needed.');
        } catch (Throwable $e) {
            error_log('Restore failed: ' . $e->getMessage());
            Backup::markFailed($pdo, $id, mb_substr($e->getMessage(), 0, 255));
            AuditLog::log($pdo, Auth::id(), 'restore_failed', 'backup', (string) $id, $e->getMessage());
            flash('Restore failed: ' . $e->getMessage(), 'error');
        }
        $this->redirect('backup');
    }
}
