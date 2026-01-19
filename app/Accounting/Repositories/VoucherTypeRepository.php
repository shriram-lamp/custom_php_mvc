<?php

require_once __DIR__ . '/BaseRepository.php';

class VoucherTypeRepository extends BaseRepository
{
    public function all(int $orgId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM voucher_types WHERE org_id = :org_id ORDER BY name');
        $stmt->execute(['org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id, int $orgId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM voucher_types WHERE id = :id AND org_id = :org_id');
        $stmt->execute(['id' => $id, 'org_id' => $orgId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function create(int $orgId, array $data): int
    {
        $stmt = $this->db->prepare('INSERT INTO voucher_types (org_id, name, code, nature, tally_voucher_type, status, createdby, updatedby) VALUES (:org_id, :name, :code, :nature, :tally, :status, :createdby, :updatedby)');
        $stmt->execute([
            'org_id' => $orgId,
            'name' => $data['name'],
            'code' => $data['code'],
            'nature' => $data['nature'],
            'tally' => $data['tally_voucher_type'] ?? null,
            'status' => $data['status'] ?? 1,
            'createdby' => $data['user_id'] ?? null,
            'updatedby' => $data['user_id'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, int $orgId, array $data): bool
    {
        $stmt = $this->db->prepare('UPDATE voucher_types SET name = :name, code = :code, nature = :nature, tally_voucher_type = :tally, status = :status, updatedby = :updatedby WHERE id = :id AND org_id = :org_id');
        return $stmt->execute([
            'name' => $data['name'],
            'code' => $data['code'],
            'nature' => $data['nature'],
            'tally' => $data['tally_voucher_type'] ?? null,
            'status' => $data['status'] ?? 1,
            'updatedby' => $data['user_id'] ?? null,
            'id' => $id,
            'org_id' => $orgId,
        ]);
    }
}
