<?php
session_id('cli-quick-create');
session_start();
$_SESSION = [
    'user' => [
        'id' => 1,
        'username' => 'cli',
        'role_id' => 1,
    ],
    'accessrights' => [
        'master_items' => 'all',
    ],
    'active_org' => [
        'id' => 1,
        'name' => 'Default Org',
    ],
    'active_org_id' => 1,
];
session_write_close();

$_COOKIE['PHPSESSID'] = 'cli-quick-create';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['REQUEST_URI'] = '/?model=master_items&action=store';
$_GET = [
    'model' => 'master_items',
    'action' => 'store',
];
$_POST = [
    'item_name' => 'Quick Item ' . uniqid(),
    'item_type' => 'goods',
    'quick_create' => '1',
    'quick_field' => 'item_id',
];

require __DIR__ . '/public/index.php';
