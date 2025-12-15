<?php

namespace Platform\Core;

class ConfigRepository
{
    private array $config = [];
    private string $configPath;

    public function __construct()
    {
        $this->configPath = dirname(__DIR__, 2) . '/config';
        $this->loadConfig();
    }

    private function loadConfig(): void
    {
        // Load environment-specific config files
        $this->loadFile('app.php');
        
        // Load database config
        $this->loadFile('database.php');
        
        // Load plugin config
        $this->loadFile('plugins.php');

        // Override with environment-specific config
        $environment = $_ENV['APP_ENV'] ?? 'production';
        $this->loadFile("app.{$environment}.php");
    }

    private function loadFile(string $filename): void
    {
        $filePath = $this->configPath . '/' . $filename;
        if (file_exists($filePath)) {
            $config = require $filePath;
            if (is_array($config)) {
                $this->config = array_merge($this->config, $config);
            }
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        $keys = explode('.', $key);
        $config = &$this->config;

        foreach ($keys as $segment) {
            if (!isset($config[$segment]) || !is_array($config[$segment])) {
                $config[$segment] = [];
            }
            $config = &$config[$segment];
        }

        $config = $value;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function all(): array
    {
        return $this->config;
    }
}
