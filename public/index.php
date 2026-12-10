<?php
declare(strict_types=1);

use Basic\Bootstrap\BootstrapApp;

// Production requests must never display exception traces or configuration values.
ini_set('display_errors', '0');
require dirname(__DIR__) . '/vendor/autoload.php';

(new BootstrapApp())->run();
