<?php

namespace SamplePlugin;

use Platform\Hook\HookBus;
use Platform\Repository\SettingsRepository;
use Monolog\Logger;

class SamplePlugin
{
    private HookBus $hookBus;
    private SettingsRepository $settingsRepository;
    private Logger $logger;
    private bool $isActivated = false;

    public function __construct(HookBus $hookBus, SettingsRepository $settingsRepository, Logger $logger)
    {
        $this->hookBus = $hookBus;
        $this->settingsRepository = $settingsRepository;
        $this->logger = $logger;
    }

    public function activate(): void
    {
        $this->logger->info("Activating Sample Plugin");
        
        $this->isActivated = true;
        
        // Register hooks
        $this->registerHooks();
        
        // Initialize plugin settings
        $this->initializeSettings();
        
        // Fire custom plugin activation hooks
        $this->hookBus->fire('sample.plugin.activated', [$this]);
    }

    public function deactivate(): void
    {
        $this->logger->info("Deactivating Sample Plugin");
        
        $this->isActivated = false;
        
        // Clean up hooks
        $this->cleanupHooks();
        
        // Fire custom plugin deactivation hooks
        $this->hookBus->fire('sample.plugin.deactivated', [$this]);
    }

    public function isActive(): bool
    {
        return $this->isActivated;
    }

    private function registerHooks(): void
    {
        // Example action hooks
        $this->hookBus->addAction('bootstrap.after', [$this, 'onBootstrapAfter']);
        $this->hookBus->addAction('request.before', [$this, 'onRequestBefore']);
        $this->hookBus->addAction('request.after', [$this, 'onRequestAfter']);
        
        // Example filter hooks
        $this->hookBus->addFilter('response.content', [$this, 'modifyResponseContent']);
        $this->hookBus->addFilter('app.config', [$this, 'modifyAppConfig']);
        
        // Custom sample plugin hooks
        $this->hookBus->addAction('sample.greet', [$this, 'greetUser']);
        $this->hookBus->addFilter('sample.process', [$this, 'processData']);
    }

    private function cleanupHooks(): void
    {
        // Remove all hooks registered by this plugin
        $hooksToRemove = [
            'bootstrap.after',
            'request.before', 
            'request.after',
            'response.content',
            'app.config',
            'sample.greet',
            'sample.process'
        ];
        
        foreach ($hooksToRemove as $hook) {
            $this->hookBus->removeHook($hook);
        }
    }

    public function onBootstrapAfter($kernel): void
    {
        $this->logger->debug("Sample Plugin reacting to bootstrap completion");
        
        // Example of using settings
        $enabled = $this->settingsRepository->get('sample-plugin', 'enabled', true);
        if ($enabled) {
            $this->logger->info("Sample Plugin is enabled and functioning");
        }
    }

    public function onRequestBefore($request): void
    {
        $this->logger->debug("Sample Plugin processing request");
        
        // Example of modifying request data via filter
        $modifiedRequest = $this->hookBus->apply('sample.request.modify', $request);
        
        // You could store request metrics here
        $requestCount = $this->settingsRepository->get('sample-plugin', 'request_count', 0);
        $this->settingsRepository->set('sample-plugin', 'request_count', $requestCount + 1);
    }

    public function onRequestAfter($request, $response): void
    {
        $this->logger->debug("Sample Plugin finished processing request");
    }

    public function modifyResponseContent($content)
    {
        if (!$this->isActivated) {
            return $content;
        }
        
        $appendText = $this->settingsRepository->get('sample-plugin', 'append_text', '<!-- Sample Plugin Active -->');
        
        return $content . "\n" . $appendText;
    }

    public function modifyAppConfig($config)
    {
        // Example of modifying app configuration
        $sampleConfig = [
            'sample_plugin' => [
                'enabled' => $this->settingsRepository->get('sample-plugin', 'enabled', true),
                'version' => '1.0.0',
                'author' => 'Platform Core Team'
            ]
        ];
        
        return array_merge($config, $sampleConfig);
    }

    public function greetUser($name = 'World'): void
    {
        $greeting = "Hello, {$name}! This is from the Sample Plugin.";
        $this->logger->info($greeting);
        
        // Could store greeting in database or settings
        $this->hookBus->fire('sample.greeting.logged', [$greeting]);
    }

    public function processData($data)
    {
        $processing = $this->settingsRepository->get('sample-plugin', 'processing_enabled', true);
        
        if (!$processing) {
            return $data;
        }
        
        // Example data processing
        if (is_array($data)) {
            $data['_processed_by_sample_plugin'] = true;
            $data['_processed_at'] = date('c');
        }
        
        return $data;
    }

    private function initializeSettings(): void
    {
        $defaultSettings = [
            'enabled' => true,
            'append_text' => '<!-- Sample Plugin Active -->',
            'processing_enabled' => true,
            'request_count' => 0,
            'version' => '1.0.0'
        ];
        
        $existingSettings = $this->settingsRepository->getAll('sample-plugin');
        if (empty($existingSettings)) {
            $this->settingsRepository->bulkSet('sample-plugin', $defaultSettings);
            $this->logger->info("Sample Plugin default settings initialized");
        } else {
            $this->logger->debug("Sample Plugin settings already exist, skipping initialization");
        }
    }

    public function getSettings(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->settingsRepository->getAll('sample-plugin');
        }
        
        return $this->settingsRepository->get('sample-plugin', $key, $default);
    }

    public function updateSetting(string $key, $value): bool
    {
        return $this->settingsRepository->set('sample-plugin', $key, $value);
    }
}
