<?php
session_start();
$_SESSION['user'] = [
    'id' => 1,
    'username' => 'admin',
    'role_id' => 1,
];
$_SESSION['accessrights'] = [
    'master_items' => 'all',
];
$_GET = [
    'model' => 'master_items',
    'action' => 'store',
    'quickCreate' => '1',
    'quickField' => 'purchase_head',
    'quickLabel' => 'Add Purchase Head',
];
$_POST = [
    'quick_create' => '1',
    'item_name' => 'CLI Test ' . rand(1000, 9999),
    'item_type' => 'goods',
];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['REQUEST_URI'] = '/custom_php_mvc/public/index.php?model=master_items&action=store';
require __DIR__ . '/public/index.php';
