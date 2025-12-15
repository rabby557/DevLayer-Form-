<?php

namespace Platform\Bootstrap;

use Platform\Core\ConfigRepository;
use Platform\Hook\HookBus;
use Platform\Plugin\PluginManager;
use Platform\Repository\SettingsRepository;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;

class Kernel
{
    private ContainerBuilder $container;
    private ConfigRepository $config;
    private Logger $logger;
    private HookBus $hookBus;
    private PluginManager $pluginManager;
    private SettingsRepository $settingsRepository;
    private bool $isBootstrapped = false;

    public function __construct()
    {
        $this->initializeLogger();
        $this->initializeConfig();
        $this->initializeContainer();
        $this->initializeHookBus();
        $this->initializeServices();
    }

    private function initializeLogger(): void
    {
        $this->logger = new Logger('platform');
        $this->logger->pushHandler(new StreamHandler(
            dirname(__DIR__, 2) . '/storage/logs/platform.log',
            Logger::DEBUG
        ));
    }

    private function initializeConfig(): void
    {
        $this->config = new ConfigRepository();
    }

    private function initializeContainer(): void
    {
        $this->container = new ContainerBuilder();
        $this->container->setParameter('app.root', dirname(__DIR__, 2));
        $this->container->setParameter('app.storage_path', dirname(__DIR__, 2) . '/storage');
        $this->container->setParameter('app.plugins_path', dirname(__DIR__, 2) . '/plugins');
    }

    private function initializeHookBus(): void
    {
        $this->hookBus = new HookBus();
    }

    private function initializeServices(): void
    {
        $this->settingsRepository = new SettingsRepository();
        $this->pluginManager = new PluginManager(
            $this->hookBus,
            $this->settingsRepository,
            $this->logger
        );

        // Register services in container
        $this->container->set('logger', $this->logger);
        $this->container->set('config', $this->config);
        $this->container->set('hook_bus', $this->hookBus);
        $this->container->set('plugin_manager', $this->pluginManager);
        $this->container->set('settings_repository', $this->settingsRepository);
    }

    public function bootstrap(): void
    {
        if ($this->isBootstrapped) {
            return;
        }

        $this->logger->info('Bootstrapping Platform Core');

        // Fire early bootstrap hooks
        $this->hookBus->fire('bootstrap.before', [$this]);

        // Initialize database
        $this->initializeDatabase();

        // Load plugins
        $this->pluginManager->discoverPlugins();
        $this->pluginManager->loadActivePlugins();

        // Fire post-bootstrap hooks
        $this->hookBus->fire('bootstrap.after', [$this]);

        $this->isBootstrapped = true;
        $this->logger->info('Platform Core bootstrapped successfully');
    }

    private function initializeDatabase(): void
    {
        try {
            // Create core_plugins table if it doesn't exist
            $pdo = new \PDO(
                'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
                $_ENV['DB_USER'],
                $_ENV['DB_PASSWORD']
            );
            
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS core_plugins (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(255) NOT NULL UNIQUE,
                    version VARCHAR(50) NOT NULL,
                    status ENUM('installed', 'active', 'inactive') DEFAULT 'installed',
                    metadata JSON,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS plugin_settings (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    plugin_name VARCHAR(255) NOT NULL,
                    tenant_id VARCHAR(255) DEFAULT 'default',
                    setting_key VARCHAR(255) NOT NULL,
                    setting_value JSON,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY unique_setting (plugin_name, tenant_id, setting_key)
                )
            ");

            $this->logger->info('Database tables created successfully');
        } catch (\Exception $e) {
            $this->logger->error('Database initialization failed: ' . $e->getMessage());
        }
    }

    public function handle(?Request $request = null): Response
    {
        $this->bootstrap();

        if ($request === null) {
            $request = Request::createFromGlobals();
        }

        // Fire request hooks
        $this->hookBus->fire('request.before', [$request]);

        // Simple response for now
        $response = new Response('Platform Core is running!', 200, [
            'Content-Type' => 'text/plain'
        ]);

        // Fire response hooks
        $this->hookBus->fire('request.after', [$request, $response]);

        return $response;
    }

    public function getContainer(): ContainerBuilder
    {
        return $this->container;
    }

    public function getConfig(): ConfigRepository
    {
        return $this->config;
    }

    public function getLogger(): Logger
    {
        return $this->logger;
    }

    public function getHookBus(): HookBus
    {
        return $this->hookBus;
    }

    public function getPluginManager(): PluginManager
    {
        return $this->pluginManager;
    }
}
