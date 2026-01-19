<?php
require_once __DIR__ . '/../Core/AutoCrudController.php';
class EmployeeController extends AutoCrudController {
    public function __construct() {
        parent::__construct('Employee');
    }
    // You can override CRUD methods here if needed
    public function show($id)
    {
        echo "Custom Index";
    }
}
