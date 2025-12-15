#!/usr/bin/env php
<?php

use Platform\Bootstrap\Kernel;
use Platform\Console\Application;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Load environment variables
$dotenv = new \Symfony\Component\Dotenv\Dotenv();
$dotenv->loadEnv(dirname(__DIR__) . '/.env');

// Bootstrap the kernel
$kernel = new Kernel();
$kernel->bootstrap();

// Get plugin manager and create console application
$pluginManager = $kernel->getPluginManager();
$application = new Application($pluginManager);

exit($application->run());
