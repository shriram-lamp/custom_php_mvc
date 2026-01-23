<?php

require_once __DIR__ . '/BaseRepository.php';

class VoucherTypeRepository extends BaseRepository
{
    public function all(): array
    {
        $stmt = $this->db->query('SELECT * FROM voucher_types ORDER BY name');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM voucher_types WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare('INSERT INTO voucher_types (name, code, nature, tally_voucher_type, status, createdby, updatedby) VALUES (:name, :code, :nature, :tally, :status, :createdby, :updatedby)');
        $stmt->execute([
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

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare('UPDATE voucher_types SET name = :name, code = :code, nature = :nature, tally_voucher_type = :tally, status = :status, updatedby = :updatedby WHERE id = :id');
        return $stmt->execute([
            'name' => $data['name'],
            'code' => $data['code'],
            'nature' => $data['nature'],
            'tally' => $data['tally_voucher_type'] ?? null,
            'status' => $data['status'] ?? 1,
            'updatedby' => $data['user_id'] ?? null,
            'id' => $id,
        ]);
    }
}
