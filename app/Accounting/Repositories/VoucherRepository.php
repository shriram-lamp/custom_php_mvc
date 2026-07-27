<?php

require_once __DIR__ . '/BaseRepository.php';

class VoucherRepository extends BaseRepository
{
    public function create(array $data): int
    {
        $stmt = $this->db->prepare('INSERT INTO vouchers (org_id, voucher_type_id, module, row_id, voucher_no, voucher_date, narration, reference_no, total_amount, party_account_id, created_by, status) VALUES (:org_id, :voucher_type_id, :module, :row_id, :voucher_no, :voucher_date, :narration, :reference_no, :total_amount, :party_account_id, :created_by, :status)');
        $stmt->execute([
            'org_id' => $data['org_id'],
            'voucher_type_id' => $data['voucher_type_id'],
            'module' => $data['module'] ?? null,
            'row_id' => $data['row_id'] ?? 0,
            'voucher_no' => $data['voucher_no'],
            'voucher_date' => $data['voucher_date'],
            'narration' => $data['narration'] ?? null,
            'reference_no' => $data['reference_no'] ?? null,
            'total_amount' => $data['total_amount'] ?? 0,
            'party_account_id' => $data['party_account_id'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'status' => $data['status'] ?? 1,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function find(int $id, int $orgId): ?array
    {
        $stmt = $this->db->prepare('SELECT v.*, vt.name AS voucher_type_name, vt.code AS voucher_type_code FROM vouchers v INNER JOIN voucher_types vt ON vt.id = v.voucher_type_id WHERE v.id = :id AND v.org_id = :org_id');
        $stmt->execute(['id' => $id, 'org_id' => $orgId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function all(int $orgId, array $filters = []): array
    {
        $where = ['v.org_id = :org_id'];
        $params = ['org_id' => $orgId];

        if (!empty($filters['voucher_type_id'])) {
            $where[] = 'v.voucher_type_id = :voucher_type_id';
            $params['voucher_type_id'] = $filters['voucher_type_id'];
        }
        if (!empty($filters['from_date'])) {
            $where[] = 'v.voucher_date >= :from_date';
            $params['from_date'] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[] = 'v.voucher_date <= :to_date';
            $params['to_date'] = $filters['to_date'];
        }

        $limit = !empty($filters['limit']) ? (int)$filters['limit'] : 200;
        if ($limit <= 0 || $limit > 500) {
            $limit = 200;
        }

        $sql = 'SELECT v.*, vt.name AS voucher_type_name, vt.code AS voucher_type_code
            FROM vouchers v
            INNER JOIN voucher_types vt ON vt.id = v.voucher_type_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY v.voucher_date DESC, v.id DESC
            LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateCore(int $id, int $orgId, array $data): void
    {
        $stmt = $this->db->prepare('UPDATE vouchers SET voucher_date = :voucher_date, narration = :narration, reference_no = :reference_no, total_amount = :total_amount WHERE id = :id AND org_id = :org_id');
        $stmt->execute([
            'voucher_date' => $data['voucher_date'],
            'narration' => $data['narration'] ?? null,
            'reference_no' => $data['reference_no'] ?? null,
            'total_amount' => $data['total_amount'] ?? 0,
            'id' => $id,
            'org_id' => $orgId,
        ]);
    }

    public function delete(int $id, int $orgId): void
    {
        $stmt = $this->db->prepare('DELETE FROM vouchers WHERE id = :id AND org_id = :org_id');
        $stmt->execute(['id' => $id, 'org_id' => $orgId]);
    }
}
