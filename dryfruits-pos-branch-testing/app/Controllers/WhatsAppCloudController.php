<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppCloudService;

final class WhatsAppCloudController extends Controller
{
    private const SETTING_KEYS = [
        'whatsapp_enabled',
        'whatsapp_phone_number_id',
        'whatsapp_business_account_id',
        'whatsapp_api_version',
        'whatsapp_webhook_verify_token',
        'whatsapp_app_secret',
        'whatsapp_sale_template',
        'whatsapp_purchase_template',
        'whatsapp_offer_template',
        'whatsapp_language_code',
        'whatsapp_require_opt_in',
        'whatsapp_auto_send_sale',
        'whatsapp_auto_send_purchase',
    ];

    public function settings(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.configure');
        $service = new WhatsAppCloudService($pdo);
        $values = [];
        foreach (self::SETTING_KEYS as $key) {
            $values[$key] = settings_get($pdo, $key, '');
        }
        $values['whatsapp_access_token'] = $service->maskedToken();
        $this->view('whatsapp/settings', $this->pageData($pdo, 'WhatsApp Cloud API', 'whatsapp-settings', [
            'values' => $values,
            'configured' => $service->isConfigured(),
            'errors' => [],
        ]));
    }

    public function settingsUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.configure');
        $service = new WhatsAppCloudService($pdo);

        $values = [];
        foreach (self::SETTING_KEYS as $key) {
            $values[$key] = trim((string) $request->input($key, ''));
        }
        foreach (['whatsapp_enabled', 'whatsapp_require_opt_in', 'whatsapp_auto_send_sale', 'whatsapp_auto_send_purchase'] as $flag) {
            $values[$flag] = (int) $request->input($flag, 0) === 1 ? '1' : '0';
        }
        $values['whatsapp_api_version'] = $values['whatsapp_api_version'] !== '' ? $values['whatsapp_api_version'] : 'v24.0';
        $values['whatsapp_language_code'] = $values['whatsapp_language_code'] !== '' ? $values['whatsapp_language_code'] : 'en';

        $errors = [];
        if (!preg_match('/^v\d+(?:\.\d+)?$/', $values['whatsapp_api_version'])) {
            $errors[] = 'Graph API version must look like v24.0.';
        }
        if (!preg_match('/^\d{5,25}$/', $values['whatsapp_phone_number_id'])) {
            $errors[] = 'Enter the numeric WhatsApp phone number ID from Meta Business Suite.';
        }
        if (!preg_match('/^[a-z0-9_]{1,100}$/', $values['whatsapp_sale_template'])) {
            $errors[] = 'Sale bill template name is invalid.';
        }
        if (!preg_match('/^[a-z0-9_]{1,100}$/', $values['whatsapp_purchase_template'])) {
            $errors[] = 'Purchase bill template name is invalid.';
        }
        if (!preg_match('/^[a-z0-9_]{1,100}$/', $values['whatsapp_offer_template'])) {
            $errors[] = 'Offer/test template name is invalid.';
        }
        if (!preg_match('/^[a-z]{2}(?:_[A-Za-z]{2})?$/', $values['whatsapp_language_code'])) {
            $errors[] = 'Template language code is invalid.';
        }

        $tokenInput = trim((string) $request->input('whatsapp_access_token', ''));
        $clearToken = (int) $request->input('clear_whatsapp_token', 0) === 1;
        $existingToken = settings_get($pdo, 'whatsapp_access_token', '');
        $newToken = $existingToken;
        if ($clearToken) {
            $newToken = '';
        } elseif ($tokenInput !== '' && !str_starts_with($tokenInput, '•') && !str_starts_with($tokenInput, WhatsAppCloudService::TOKEN_PREFIX)) {
            $newToken = $service->encryptToken($tokenInput);
            if ($newToken === '') {
                $errors[] = 'The access token could not be encrypted.';
            }
        }

        if ($errors !== []) {
            $values['whatsapp_access_token'] = $service->maskedToken();
            $values['configured'] = $service->isConfigured();
            $this->view('whatsapp/settings', $this->pageData($pdo, 'WhatsApp Cloud API', 'whatsapp-settings', [
                'values' => $values,
                'configured' => $values['configured'],
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'whatsapp');
            }
            settings_set($pdo, 'whatsapp_access_token', $newToken, 'whatsapp');
            $pdo->commit();
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'settings',
                'whatsapp',
                'WhatsApp Cloud API settings updated' . ($clearToken ? ' (token cleared)' : ($tokenInput !== '' && !str_starts_with($tokenInput, '•') ? ' (token replaced)' : ''))
            );
            flash('WhatsApp Cloud API settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('WhatsApp settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('whatsapp/settings');
    }

    public function logs(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.view');
        $status = trim((string) $request->input('status', ''));
        $referenceType = trim((string) $request->input('reference_type', ''));
        $this->view('whatsapp/logs', $this->pageData($pdo, 'WhatsApp Delivery Logs', 'whatsapp-logs', [
            'rows' => WhatsAppMessage::all($pdo, $status, $referenceType, 200),
            'status' => $status,
            'referenceType' => $referenceType,
        ]));
    }

    public function sendSale(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.send');
        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale) {
            flash('Sale not found.', 'error');
            $this->redirect('sales');
        }
        $result = (new WhatsAppCloudService($pdo))->sendSaleBill($id, Auth::id(), true);
        $this->flashResult($result);
        $this->redirect('sales/' . $id);
    }

    public function sendPurchase(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.send');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase) {
            flash('Purchase not found.', 'error');
            $this->redirect('purchases');
        }
        $result = (new WhatsAppCloudService($pdo))->sendPurchaseBill($id, Auth::id(), true);
        $this->flashResult($result);
        $this->redirect('purchases/' . $id);
    }

    public function sendOffer(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.send');
        $id = (int) ($params['id'] ?? 0);
        $product = Product::find($pdo, $id);
        if (!$product) {
            flash('Product not found.', 'error');
            $this->redirect('products');
        }
        $phone = trim((string) $request->input('offer_phone', ''));
        $regularPrice = (float) $request->input('regular_price', 0);
        $offerPrice = (float) $request->input('offer_price', 0);
        $result = (new WhatsAppCloudService($pdo))->sendProductOffer($product, $regularPrice, $offerPrice, $phone, Auth::id());
        $this->flashResult($result);
        $this->redirect('products');
    }

    public function sendTest(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'whatsapp.send');
        $phone = trim((string) $request->input('test_phone', ''));
        $result = (new WhatsAppCloudService($pdo))->sendTest($phone, Auth::id());
        $this->flashResult($result);
        $this->redirect('whatsapp/settings');
    }

    public function webhook(Request $request): void
    {
        if ($request->method() === 'GET') {
            $hub = $_GET['hub'] ?? [];
            $hub = is_array($hub) ? $hub : [];
            $challenge = (new WhatsAppCloudService($this->db()))->verifyWebhook(
                (string) ($hub['mode'] ?? ''),
                (string) ($hub['verify_token'] ?? ''),
                (string) ($hub['challenge'] ?? '')
            );
            if ($challenge === null) {
                http_response_code(403);
                echo 'Webhook verification failed.';
                return;
            }
            header('Content-Type: text/plain; charset=utf-8');
            echo $challenge;
            return;
        }

        $raw = (string) file_get_contents('php://input');
        $service = new WhatsAppCloudService($this->db());
        $signature = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        if (!$service->webhookSignatureValid($raw, $signature)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid webhook signature.'], 401);
            return;
        }
        $payload = json_decode($raw, true);
        if (is_array($payload)) {
            $service->handleWebhook($payload);
        }
        $this->jsonResponse(['ok' => true]);
    }


    /** @param array{ok:bool,message?:string,error?:string} $result */
    private function flashResult(array $result): void
    {
        if (!empty($result['ok'])) {
            flash($result['message'] ?? 'WhatsApp message processed.');
            return;
        }
        flash('WhatsApp send failed: ' . ($result['error'] ?? 'Unknown error.'), 'error');
    }
}
