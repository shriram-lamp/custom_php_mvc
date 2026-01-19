<?php

require_once __DIR__ . '/../../Core/Database.php';

abstract class BaseRepository
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }
}
