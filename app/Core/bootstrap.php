<?php
// Bootstrap file: autoload, config, routing
require_once __DIR__ . '/Router.php';
// ...autoload and config loading here...
$router = new Router();
$router->dispatch();
