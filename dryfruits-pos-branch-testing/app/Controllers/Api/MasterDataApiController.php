<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use App\Validators\Validator;
use Throwable;

final class MasterDataApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'categories' => Category::all($pdo),
                'brands' => Brand::all($pdo),
                'units' => Unit::all($pdo),
                'permissions' => [
                    'categories' => Auth::hasPermission($pdo, 'categories.edit') || Auth::hasPermission($pdo, 'categories.create'),
                    'brands' => Auth::hasPermission($pdo, 'brands.edit') || Auth::hasPermission($pdo, 'brands.create'),
                    'units' => Auth::hasPermission($pdo, 'units.edit') || Auth::hasPermission($pdo, 'units.create'),
                ],
            ],
        ]);
    }

    public function saveCategory(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'categories.edit' : 'categories.create');

        $body = $this->jsonBody();
        $data = [
            'name' => trim((string) ($body['name'] ?? '')),
            'parent_id' => (int) ($body['parent_id'] ?? 0),
            'description' => trim((string) ($body['description'] ?? '')),
            'label_discount_percent' => max(0.0, min(100.0, (float) ($body['label_discount_percent'] ?? 0))),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
            'created_by' => Auth::id(),
        ];

        $validator = (new Validator())
            ->required($data, 'name', 'Category name')
            ->unique($pdo, 'categories', 'name', $data['name'], 'Category name', $id);
        if ($id > 0 && $data['parent_id'] === $id) {
            $validator->add('A category cannot be its own parent.');
        }
        if ($validator->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $validator->errors()[0]], 422);
        }

        if ($id > 0) {
            Category::update($pdo, $id, $data);
            AuditLog::log($pdo, Auth::id(), 'update', 'categories', (string) $id, 'Category updated (React): ' . $data['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Category updated.']);
        }

        $newId = Category::create($pdo, $data);
        AuditLog::log($pdo, Auth::id(), 'create', 'categories', (string) $newId, 'Category created (React): ' . $data['name']);
        $this->jsonResponse(['ok' => true, 'message' => 'Category created.', 'id' => $newId], 201);
    }

    public function deleteCategory(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'categories.delete');
        $id = (int) ($params['id'] ?? 0);

        if (Category::usageCount($pdo, $id) > 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Category is in use by products or sub-categories and cannot be deleted.'], 422);
        }
        Category::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'categories', (string) $id, 'Category deleted (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Category deleted.']);
    }

    public function saveBrand(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'brands.edit' : 'brands.create');

        $body = $this->jsonBody();
        $data = [
            'name' => trim((string) ($body['name'] ?? '')),
            'description' => trim((string) ($body['description'] ?? '')),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
            'created_by' => Auth::id(),
        ];

        $validator = (new Validator())
            ->required($data, 'name', 'Brand name')
            ->unique($pdo, 'brands', 'name', $data['name'], 'Brand name', $id);
        if ($validator->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $validator->errors()[0]], 422);
        }

        if ($id > 0) {
            Brand::update($pdo, $id, $data);
            AuditLog::log($pdo, Auth::id(), 'update', 'brands', (string) $id, 'Brand updated (React): ' . $data['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Brand updated.']);
        }

        $newId = Brand::create($pdo, $data);
        AuditLog::log($pdo, Auth::id(), 'create', 'brands', (string) $newId, 'Brand created (React): ' . $data['name']);
        $this->jsonResponse(['ok' => true, 'message' => 'Brand created.', 'id' => $newId], 201);
    }

    public function deleteBrand(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'brands.delete');
        $id = (int) ($params['id'] ?? 0);

        if (Brand::usageCount($pdo, $id) > 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Brand is attached to products and cannot be deleted.'], 422);
        }
        Brand::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'brands', (string) $id, 'Brand deleted (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Brand deleted.']);
    }

    public function saveUnit(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'units.edit' : 'units.create');

        $body = $this->jsonBody();
        $data = [
            'name' => trim((string) ($body['name'] ?? '')),
            'symbol' => trim((string) ($body['symbol'] ?? '')),
            'conversion_to_base' => (float) ($body['conversion_to_base'] ?? 1),
            'description' => trim((string) ($body['description'] ?? '')),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
        ];

        $validator = (new Validator())
            ->required($data, 'name', 'Unit name')
            ->required($data, 'symbol', 'Unit symbol')
            ->unique($pdo, 'units', 'name', $data['name'], 'Unit name', $id)
            ->unique($pdo, 'units', 'symbol', $data['symbol'], 'Unit symbol', $id);
        if ($data['conversion_to_base'] <= 0) {
            $validator->add('Conversion to base must be greater than zero.');
        }
        if ($validator->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $validator->errors()[0]], 422);
        }

        try {
            if ($id > 0) {
                Unit::update($pdo, $id, $data);
                AuditLog::log($pdo, Auth::id(), 'update', 'units', (string) $id, 'Unit updated (React): ' . $data['name']);
                $this->jsonResponse(['ok' => true, 'message' => 'Unit updated.']);
            }
            $newId = Unit::create($pdo, $data);
            AuditLog::log($pdo, Auth::id(), 'create', 'units', (string) $newId, 'Unit created (React): ' . $data['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Unit created.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Could not save unit: ' . $e->getMessage()], 422);
        }
    }

    public function deleteUnit(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'units.delete');
        $id = (int) ($params['id'] ?? 0);

        if (Unit::usageCount($pdo, $id) > 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Unit is referenced by products and cannot be deleted.'], 422);
        }
        Unit::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'units', (string) $id, 'Unit deleted (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Unit deleted.']);
    }
}
