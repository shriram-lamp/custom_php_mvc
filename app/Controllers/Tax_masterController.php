<?php
require_once __DIR__ . '/../Core/AutoCrudController.php';

class Tax_masterController extends AutoCrudController
{
    public function __construct()
    {
        parent::__construct('tax_master');
    }
}
