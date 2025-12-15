<?php

use Platform\Bootstrap\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Load environment variables
$dotenv = new Dotenv();
$dotenv->loadEnv(dirname(__DIR__) . '/.env');

// Create and handle the request
$kernel = new Kernel();
$response = $kernel->handle();

$response->send();
