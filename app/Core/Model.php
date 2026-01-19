<?php
require_once __DIR__ . '/Database.php';
class Model {
    public $db;
    protected $table;
    protected $schema;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    // CRUD and relation methods will be added here
}
