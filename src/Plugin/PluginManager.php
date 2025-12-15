<?php

namespace Platform\Plugin;

use Platform\Hook\HookBus;
use Platform\Repository\SettingsRepository;
use Monolog\Logger;
use JsonException;

class PluginManager
{
    private HookBus $hookBus;
    private SettingsRepository $settingsRepository;
    private Logger $logger;
    private string $pluginsPath;
    private array $plugins = [];
    private array $pluginInstances = [];

    public function __construct(
        HookBus $hookBus,
        SettingsRepository $settingsRepository,
        Logger $logger
    ) {
        $this->hookBus = $hookBus;
        $this->settingsRepository = $settingsRepository;
        $this->logger = $logger;
        $this->pluginsPath = dirname(__DIR__, 2) . '/plugins';
    }

    /**
     * Discover all plugins in the plugins directory
     */
    public function discoverPlugins(): array
    {
        $this->logger->info('Discovering plugins');

        if (!is_dir($this->pluginsPath)) {
            $this->logger->warning('Plugins directory does not exist: ' . $this->pluginsPath);
            return [];
        }

        $plugins = [];
        $directories = array_filter(glob($this->pluginsPath . '/*'), 'is_dir');

        foreach ($directories as $directory) {
            $pluginJsonPath = $directory . '/plugin.json';
            
            if (file_exists($pluginJsonPath)) {
                try {
                    $metadata = json_decode(file_get_contents($pluginJsonPath), true, 512, JSON_THROW_ON_ERROR);
                    $plugins[$metadata['name']] = $metadata;
                } catch (JsonException $e) {
                    $this->logger->error('Failed to parse plugin.json: ' . $pluginJsonPath, ['error' => $e->getMessage()]);
                }
            }
        }

        $this->plugins = $plugins;
        $this->logger->info('Discovered ' . count($plugins) . ' plugins');
        
        return $plugins;
    }

    /**
     * Install a plugin
     */
    public function install(string $pluginName): bool
    {
        if (!isset($this->plugins[$pluginName])) {
            $this->logger->error('Plugin not found: ' . $pluginName);
            return false;
        }

        $plugin = $this->plugins[$pluginName];
        
        try {
            // Fire pre-install hooks
            $this->hookBus->fire('plugin.install.before', [$pluginName, $plugin]);

            // Persist plugin to database
            $this->persistPlugin($pluginName, 'installed');

            // Fire post-install hooks
            $this->hookBus->fire('plugin.install.after', [$pluginName, $plugin]);

            $this->logger->info("Plugin installed: {$pluginName}");
            return true;
        } catch (\Exception $e) {
            $this->logger->error("Failed to install plugin {$pluginName}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Activate a plugin
     */
    public function activate(string $pluginName): bool
    {
        try {
            $plugin = $this->plugins[$pluginName];
            
            if (!$this->isInstalled($pluginName)) {
                $this->install($pluginName);
            }

            // Fire pre-activate hooks
            $this->hookBus->fire('plugin.activate.before', [$pluginName, $plugin]);

            // Load plugin
            $this->loadPlugin($pluginName);

            // Update database status
            $this->updatePluginStatus($pluginName, 'active');

            // Fire post-activate hooks
            $this->hookBus->fire('plugin.activate.after', [$pluginName, $plugin]);

            $this->logger->info("Plugin activated: {$pluginName}");
            return true;
        } catch (\Exception $e) {
            $this->logger->error("Failed to activate plugin {$pluginName}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Deactivate a plugin
     */
    public function deactivate(string $pluginName): bool
    {
        try {
            if (!$this->isActive($pluginName)) {
                $this->logger->warning("Plugin is not active: {$pluginName}");
                return false;
            }

            $plugin = $this->plugins[$pluginName];
            
            // Fire pre-deactivate hooks
            $this->hookBus->fire('plugin.deactivate.before', [$pluginName, $plugin]);

            // Unload plugin
            $this->unloadPlugin($pluginName);

            // Update database status
            $this->updatePluginStatus($pluginName, 'inactive');

            // Fire post-deactivate hooks
            $this->hookBus->fire('plugin.deactivate.after', [$pluginName, $plugin]);

            $this->logger->info("Plugin deactivated: {$pluginName}");
            return true;
        } catch (\Exception $e) {
            $this->logger->error("Failed to deactivate plugin {$pluginName}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Load all active plugins
     */
    public function loadActivePlugins(): void
    {
        $activePlugins = $this->getActivePlugins();
        
        foreach ($activePlugins as $pluginName) {
            if ($this->loadPlugin($pluginName)) {
                $this->logger->debug("Loaded active plugin: {$pluginName}");
            }
        }
    }

    /**
     * Load a specific plugin
     */
    private function loadPlugin(string $pluginName): bool
    {
        if (isset($this->pluginInstances[$pluginName])) {
            return true;
        }

        $plugin = $this->plugins[$pluginName];
        $pluginPath = $this->pluginsPath . '/' . $pluginName;

        // Check if plugin class exists
        if (isset($plugin['class'])) {
            $className = $plugin['class'];
            $classFile = $pluginPath . '/' . str_replace('\\', '/', $className) . '.php';
            
            if (file_exists($classFile)) {
                require_once $classFile;
                
                if (class_exists($className)) {
                    $instance = new $className($this->hookBus, $this->settingsRepository, $this->logger);
                    $instance->activate();
                    
                    $this->pluginInstances[$pluginName] = $instance;
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Unload a plugin
     */
    private function unloadPlugin(string $pluginName): void
    {
        if (isset($this->pluginInstances[$pluginName])) {
            $instance = $this->pluginInstances[$pluginName];
            if (method_exists($instance, 'deactivate')) {
                $instance->deactivate();
            }
            unset($this->pluginInstances[$pluginName]);
        }
    }

    /**
     * Get all discovered plugins
     */
    public function getPlugins(): array
    {
        return $this->plugins;
    }

    /**
     * Get plugin by name
     */
    public function getPlugin(string $pluginName): ?array
    {
        return $this->plugins[$pluginName] ?? null;
    }

    /**
     * Check if plugin is installed
     */
    private function isInstalled(string $pluginName): bool
    {
        try {
            $pdo = new \PDO(
                'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
                $_ENV['DB_USER'],
                $_ENV['DB_PASSWORD']
            );
            
            $stmt = $pdo->prepare("SELECT status FROM core_plugins WHERE name = ?");
            $stmt->execute([$pluginName]);
            $result = $stmt->fetch();
            
            return $result !== false;
        } catch (\Exception $e) {
            $this->logger->error('Database error checking plugin status: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if plugin is active
     */
    private function isActive(string $pluginName): bool
    {
        try {
            $pdo = new \PDO(
                'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
                $_ENV['DB_USER'],
                $_ENV['DB_PASSWORD']
            );
            
            $stmt = $pdo->prepare("SELECT status FROM core_plugins WHERE name = ?");
            $stmt->execute([$pluginName]);
            $result = $stmt->fetch();
            
            return $result && $result['status'] === 'active';
        } catch (\Exception $e) {
            $this->logger->error('Database error checking plugin status: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all active plugins from database
     */
    private function getActivePlugins(): array
    {
        try {
            $pdo = new \PDO(
                'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
                $_ENV['DB_USER'],
                $_ENV['DB_PASSWORD']
            );
            
            $stmt = $pdo->query("SELECT name FROM core_plugins WHERE status = 'active'");
            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Exception $e) {
            $this->logger->error('Database error fetching active plugins: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Persist plugin to database
     */
    private function persistPlugin(string $pluginName, string $status = 'installed'): void
    {
        $pdo = new \PDO(
            'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
            $_ENV['DB_USER'],
            $_ENV['DB_PASSWORD']
        );
        
        $stmt = $pdo->prepare("
            INSERT INTO core_plugins (name, version, status, metadata) 
            VALUES (?, ?, ?, ?) 
            ON DUPLICATE KEY UPDATE 
            version = VALUES(version), 
            status = VALUES(status), 
            metadata = VALUES(metadata)
        ");
        
        $plugin = $this->plugins[$pluginName];
        $stmt->execute([
            $pluginName,
            $plugin['version'],
            $status,
            json_encode($plugin)
        ]);
    }

    /**
     * Update plugin status in database
     */
    private function updatePluginStatus(string $pluginName, string $status): void
    {
        $pdo = new \PDO(
            'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
            $_ENV['DB_USER'],
            $_ENV['DB_PASSWORD']
        );
        
        $stmt = $pdo->prepare("UPDATE core_plugins SET status = ? WHERE name = ?");
        $stmt->execute([$status, $pluginName]);
    }

    /**
     * Get plugin status from database
     */
    public function getPluginStatus(string $pluginName): ?string
    {
        try {
            $pdo = new \PDO(
                'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
                $_ENV['DB_USER'],
                $_ENV['DB_PASSWORD']
            );
            
            $stmt = $pdo->prepare("SELECT status FROM core_plugins WHERE name = ?");
            $stmt->execute([$pluginName]);
            $result = $stmt->fetch();
            
            return $result['status'] ?? null;
        } catch (\Exception $e) {
            $this->logger->error('Database error fetching plugin status: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * List all plugins with their status
     */
    public function listPlugins(): array
    {
        $plugins = [];
        
        foreach ($this->plugins as $name => $plugin) {
            $plugins[] = [
                'name' => $name,
                'version' => $plugin['version'],
                'description' => $plugin['description'] ?? '',
                'status' => $this->getPluginStatus($name) ?? 'not installed'
            ];
        }
        
        return $plugins;
    }
}
