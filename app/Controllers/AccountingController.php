<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Accounting/Services/AccountingService.php';

use Throwable;

class AccountingController extends Controller
{
    private AccountingService $service;

    public function __construct()
    {
        $this->service = new AccountingService();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $voucherTypes = $this->service->listVoucherTypes($orgId);
        $recent = $this->service->listVouchers($orgId, ['limit' => 10]);
        $content = $this->renderView('accounting/index', [
            'voucherTypes' => $voucherTypes,
            'recentVouchers' => $recent,
        ]);
        $this->render('layout', ['content' => $content]);
    }

    public function voucherTypes(): void
    {
        $this->ensureRequestMethod('GET');
        $data = $this->service->listVoucherTypes($this->currentOrgId());
        $this->jsonResponse(['data' => $data]);
    }

    public function saveVoucherType(): void
    {
        $this->ensureRequestMethod('POST');
        try {
            $payload = $this->payload();
            $payload['user_id'] = $this->currentUserId();
            $record = $this->service->saveVoucherType($this->currentOrgId(), $payload);
            $this->jsonResponse(['message' => 'Voucher type saved.', 'data' => $record]);
        } catch (Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 422);
        }
    }

    public function listVouchers(): void
    {
        $this->ensureRequestMethod('GET');
        $filters = [
            'voucher_type_id' => $_GET['voucher_type_id'] ?? null,
            'from_date' => $_GET['from_date'] ?? null,
            'to_date' => $_GET['to_date'] ?? null,
            'limit' => $_GET['limit'] ?? null,
        ];
        $data = $this->service->listVouchers($this->currentOrgId(), $filters);
        $this->jsonResponse(['data' => $data]);
    }

    public function showVoucher(): void
    {
        $this->ensureRequestMethod('GET');
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->jsonResponse(['error' => 'Voucher id is required.'], 400);
            return;
        }
        try {
            $data = $this->service->getVoucher($this->currentOrgId(), $id);
            $this->jsonResponse(['data' => $data]);
        } catch (Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 404);
        }
    }

    public function createVoucher(): void
    {
        $this->ensureRequestMethod('POST');
        try {
            $payload = $this->payload();
            $payload['user_id'] = $this->currentUserId();
            $voucher = $this->service->createVoucher($this->currentOrgId(), $payload);
            $this->jsonResponse(['message' => 'Voucher created.', 'data' => $voucher], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 422);
        }
    }

    private function payload(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException('Invalid JSON payload.');
            }
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function currentOrgId(): int
    {
        if (!empty($_GET['org_id'])) {
            return (int)$_GET['org_id'];
        }
        return (int)($_SESSION['user']['org_id'] ?? 0);
    }

    private function currentUserId(): ?int
    {
        return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    }

    private function ensureRequestMethod(string $method): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
            $this->jsonResponse(['error' => 'Method not allowed.'], 405);
        }
    }

    private function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }
}
