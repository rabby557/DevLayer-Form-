<?php

namespace Platform\Tests\Unit\Plugin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Platform\Hook\HookBus;
use Platform\Repository\SettingsRepository;
use Monolog\Logger;
use Platform\Plugin\PluginManager;

class PluginManagerTest extends TestCase
{
    private HookBus $hookBus;
    private SettingsRepository $settingsRepository;
    private Logger $logger;
    private PluginManager $pluginManager;
    private string $pluginsPath;

    protected function setUp(): void
    {
        $this->hookBus = new HookBus();
        $this->settingsRepository = $this->createMock(SettingsRepository::class);
        $this->logger = $this->createMock(Logger::class);
        
        $this->pluginsPath = dirname(__DIR__, 2) . '/test_plugins';
        $this->pluginManager = new PluginManager(
            $this->hookBus,
            $this->settingsRepository,
            $this->logger
        );

        // Create test plugins directory
        if (!is_dir($this->pluginsPath)) {
            mkdir($this->pluginsPath, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        // Clean up test plugins directory
        if (is_dir($this->pluginsPath)) {
            $this->removeDirectory($this->pluginsPath);
        }
    }

    private function createTestPlugin(string $name, array $metadata = []): void
    {
        $pluginPath = $this->pluginsPath . '/' . $name;
        mkdir($pluginPath, 0755, true);

        $defaultMetadata = [
            'name' => $name,
            'version' => '1.0.0',
            'description' => 'Test plugin',
            'author' => 'Test Author',
            'class' => ucfirst($name),
            'main' => ucfirst($name) . '.php',
        ];

        $metadata = array_merge($defaultMetadata, $metadata);
        file_put_contents($pluginPath . '/plugin.json', json_encode($metadata));
    }

    public function testDiscoverPlugins(): void
    {
        $this->createTestPlugin('test-plugin-1');
        $this->createTestPlugin('test-plugin-2');

        $plugins = $this->pluginManager->discoverPlugins();

        $this->assertCount(2, $plugins);
        $this->assertArrayHasKey('test-plugin-1', $plugins);
        $this->assertArrayHasKey('test-plugin-2', $plugins);
        $this->assertEquals('1.0.0', $plugins['test-plugin-1']['version']);
    }

    public function testDiscoverPluginsWithInvalidJson(): void
    {
        $pluginPath = $this->pluginsPath . '/invalid-plugin';
        mkdir($pluginPath, 0755, true);
        file_put_contents($pluginPath . '/plugin.json', '{"invalid": json');

        $plugins = $this->pluginManager->discoverPlugins();

        $this->assertEmpty($plugins);
    }

    public function testInstallPlugin(): void
    {
        $this->createTestPlugin('test-plugin');
        $this->pluginManager->discoverPlugins();

        $this->hookBus->addAction('plugin.install.before', function($pluginName, $plugin) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $this->hookBus->addAction('plugin.install.after', function($pluginName, $plugin) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $result = $this->pluginManager->install('test-plugin');

        $this->assertTrue($result);
    }

    public function testInstallNonExistentPlugin(): void
    {
        $result = $this->pluginManager->install('non-existent-plugin');

        $this->assertFalse($result);
    }

    public function testActivatePlugin(): void
    {
        $this->createTestPlugin('test-plugin');
        $this->pluginManager->discoverPlugins();

        // Mock database operations
        $this->settingsRepository->expects($this->once())
            ->method('getAll')
            ->willReturn([]);

        $this->hookBus->addAction('plugin.activate.before', function($pluginName) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $this->hookBus->addAction('plugin.activate.after', function($pluginName) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $result = $this->pluginManager->activate('test-plugin');

        $this->assertTrue($result);
    }

    public function testDeactivatePlugin(): void
    {
        $this->createTestPlugin('test-plugin');
        $this->pluginManager->discoverPlugins();
        
        $this->hookBus->addAction('plugin.deactivate.before', function($pluginName) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $this->hookBus->addAction('plugin.deactivate.after', function($pluginName) {
            $this->assertEquals('test-plugin', $pluginName);
        });

        $result = $this->pluginManager->deactivate('test-plugin');

        $this->assertTrue($result);
    }

    public function testGetPlugins(): void
    {
        $this->createTestPlugin('plugin-1');
        $this->createTestPlugin('plugin-2');

        $plugins = $this->pluginManager->getPlugins();

        $this->assertCount(2, $plugins);
        $this->assertArrayHasKey('plugin-1', $plugins);
        $this->assertArrayHasKey('plugin-2', $plugins);
    }

    public function testGetPlugin(): void
    {
        $this->createTestPlugin('test-plugin', [
            'version' => '2.0.0',
            'description' => 'Updated test plugin'
        ]);

        $plugin = $this->pluginManager->getPlugin('test-plugin');

        $this->assertNotNull($plugin);
        $this->assertEquals('2.0.0', $plugin['version']);
        $this->assertEquals('Updated test plugin', $plugin['description']);
    }

    public function testGetNonExistentPlugin(): void
    {
        $plugin = $this->pluginManager->getPlugin('non-existent');

        $this->assertNull($plugin);
    }

    public function testPluginLifecycleHooks(): void
    {
        $hooksFired = [];

        $this->hookBus->addAction('plugin.install.before', function($name) use (&$hooksFired) {
            $hooksFired[] = "install.before:{$name}";
        });

        $this->hookBus->addAction('plugin.install.after', function($name) use (&$hooksFired) {
            $hooksFired[] = "install.after:{$name}";
        });

        $this->hookBus->addAction('plugin.activate.before', function($name) use (&$hooksFired) {
            $hooksFired[] = "activate.before:{$name}";
        });

        $this->hookBus->addAction('plugin.activate.after', function($name) use (&$hooksFired) {
            $hooksFired[] = "activate.after:{$name}";
        });

        $this->hookBus->addAction('plugin.deactivate.before', function($name) use (&$hooksFired) {
            $hooksFired[] = "deactivate.before:{$name}";
        });

        $this->hookBus->addAction('plugin.deactivate.after', function($name) use (&$hooksFired) {
            $hooksFired[] = "deactivate.after:{$name}";
        });

        $this->createTestPlugin('lifecycle-test');
        $this->pluginManager->discoverPlugins();

        $this->pluginManager->install('lifecycle-test');
        $this->pluginManager->activate('lifecycle-test');
        $this->pluginManager->deactivate('lifecycle-test');

        $expectedHooks = [
            'install.before:lifecycle-test',
            'install.after:lifecycle-test',
            'activate.before:lifecycle-test',
            'activate.after:lifecycle-test',
            'deactivate.before:lifecycle-test',
            'deactivate.after:lifecycle-test'
        ];

        $this->assertEquals($expectedHooks, $hooksFired);
    }

    public function testListPlugins(): void
    {
        $this->createTestPlugin('plugin-1');
        $this->createTestPlugin('plugin-2', [
            'version' => '2.0.0',
            'description' => 'Another plugin'
        ]);

        $plugins = $this->pluginManager->listPlugins();

        $this->assertCount(2, $plugins);
        
        $plugin1 = array_filter($plugins, fn($p) => $p['name'] === 'plugin-1')[0];
        $plugin2 = array_filter($plugins, fn($p) => $p['name'] === 'plugin-2')[0];

        $this->assertEquals('1.0.0', $plugin1['version']);
        $this->assertEquals('2.0.0', $plugin2['version']);
        $this->assertEquals('Another plugin', $plugin2['description']);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
