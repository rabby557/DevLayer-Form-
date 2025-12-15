<?php

namespace Platform\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Platform\Repository\SettingsRepository;

class SettingsRepositoryTest extends TestCase
{
    private SettingsRepository $settingsRepository;
    private \PDO $pdo;

    protected function setUp(): void
    {
        // Create in-memory SQLite database for testing
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        
        // Create test tables
        $this->pdo->exec("
            CREATE TABLE plugin_settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                plugin_name TEXT NOT NULL,
                tenant_id TEXT DEFAULT 'default',
                setting_key TEXT NOT NULL,
                setting_value TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(plugin_name, tenant_id, setting_key)
            )
        ");

        // Use reflection to inject test PDO
        $reflection = new \ReflectionClass(SettingsRepository::class);
        $pdoProperty = $reflection->getProperty('pdo');
        $pdoProperty->setAccessible(true);
        $pdoProperty->setValue($this, $this->pdo);
        
        $this->settingsRepository = new SettingsRepository();
    }

    public function testSetAndGetSetting(): void
    {
        $result = $this->settingsRepository->set('test-plugin', 'test-key', 'test-value');
        $this->assertTrue($result);

        $value = $this->settingsRepository->get('test-plugin', 'test-key');
        $this->assertEquals('test-value', $value);
    }

    public function testGetNonExistentSetting(): void
    {
        $value = $this->settingsRepository->get('non-existent', 'key', 'default-value');
        $this->assertEquals('default-value', $value);
    }

    public function testSettingWithDifferentTenants(): void
    {
        // Set value for default tenant
        $this->settingsRepository->set('test-plugin', 'key', 'default-value');
        
        // Set value for tenant-1
        $this->settingsRepository->set('test-plugin', 'key', 'tenant1-value', 'tenant-1');

        // Get values for different tenants
        $defaultValue = $this->settingsRepository->get('test-plugin', 'key');
        $tenant1Value = $this->settingsRepository->get('test-plugin', 'key', null, 'tenant-1');

        $this->assertEquals('default-value', $defaultValue);
        $this->assertEquals('tenant1-value', $tenant1Value);
    }

    public function testSetJsonValue(): void
    {
        $data = [
            'key1' => 'value1',
            'key2' => 123,
            'key3' => true,
            'key4' => ['nested' => 'array']
        ];

        $this->settingsRepository->set('test-plugin', 'json-data', $data);

        $stored = $this->settingsRepository->get('test-plugin', 'json-data');
        $this->assertEquals($data, $stored);
    }

    public function testDeleteSetting(): void
    {
        // Set a value first
        $this->settingsRepository->set('test-plugin', 'delete-me', 'value');
        $this->assertEquals('value', $this->settingsRepository->get('test-plugin', 'delete-me'));

        // Delete the setting
        $result = $this->settingsRepository->delete('test-plugin', 'delete-me');
        $this->assertTrue($result);

        // Verify it's gone
        $value = $this->settingsRepository->get('test-plugin', 'delete-me', 'not-found');
        $this->assertEquals('not-found', $value);
    }

    public function testDeleteNonExistentSetting(): void
    {
        $result = $this->settingsRepository->delete('non-existent', 'key');
        $this->assertTrue($result);
    }

    public function testGetAllForPlugin(): void
    {
        $settings = [
            'key1' => 'value1',
            'key2' => 'value2',
            'key3' => ['nested' => 'data']
        ];

        foreach ($settings as $key => $value) {
            $this->settingsRepository->set('test-plugin', $key, $value);
        }

        $allSettings = $this->settingsRepository->getAll('test-plugin');
        $this->assertEquals($settings, $allSettings);
    }

    public function testGetAllForNonExistentPlugin(): void
    {
        $allSettings = $this->settingsRepository->getAll('non-existent-plugin');
        $this->assertEquals([], $allSettings);
    }

    public function testHasSetting(): void
    {
        $this->settingsRepository->set('test-plugin', 'exists', 'value');

        $this->assertTrue($this->settingsRepository->has('test-plugin', 'exists'));
        $this->assertFalse($this->settingsRepository->has('test-plugin', 'non-existent'));
    }

    public function testDeleteAllForPlugin(): void
    {
        // Set multiple settings for different plugins
        $this->settingsRepository->set('plugin1', 'key1', 'value1');
        $this->settingsRepository->set('plugin1', 'key2', 'value2');
        $this->settingsRepository->set('plugin2', 'key1', 'value3');

        // Delete all settings for plugin1
        $result = $this->settingsRepository->deleteAllForPlugin('plugin1');
        $this->assertTrue($result);

        // Verify plugin1 settings are gone but plugin2 remains
        $this->assertEquals([], $this->settingsRepository->getAll('plugin1'));
        $this->assertEquals(['key1' => 'value3'], $this->settingsRepository->getAll('plugin2'));
    }

    public function testDeleteAllForTenant(): void
    {
        // Set settings for different tenants
        $this->settingsRepository->set('plugin1', 'key1', 'value1', 'tenant1');
        $this->settingsRepository->set('plugin1', 'key2', 'value2', 'tenant1');
        $this->settingsRepository->set('plugin1', 'key3', 'value3', 'tenant2');
        $this->settingsRepository->set('plugin2', 'key1', 'value4', 'tenant1');

        // Delete all settings for tenant1
        $result = $this->settingsRepository->deleteAllForTenant('tenant1');
        $this->assertTrue($result);

        // Verify tenant1 settings are gone but tenant2 remains
        $this->assertEquals(['key3' => 'value3'], $this->settingsRepository->getAll('plugin1', 'tenant2'));
        $this->assertEquals([], $this->settingsRepository->getAll('plugin1', 'tenant1'));
        $this->assertEquals([], $this->settingsRepository->getAll('plugin2', 'tenant1'));
    }

    public function testGetPluginsForTenant(): void
    {
        // Set settings for different plugins and tenants
        $this->settingsRepository->set('plugin1', 'key1', 'value1', 'tenant1');
        $this->settingsRepository->set('plugin2', 'key1', 'value2', 'tenant1');
        $this->settingsRepository->set('plugin3', 'key1', 'value3', 'tenant2');

        $plugins = $this->settingsRepository->getPluginsForTenant('tenant1');
        sort($plugins);

        $this->assertEquals(['plugin1', 'plugin2'], $plugins);
    }

    public function testGetTenantsForPlugin(): void
    {
        // Set settings for the same plugin with different tenants
        $this->settingsRepository->set('plugin1', 'key1', 'value1', 'tenant1');
        $this->settingsRepository->set('plugin1', 'key2', 'value2', 'tenant2');
        $this->settingsRepository->set('plugin1', 'key3', 'value3', 'tenant3');

        $tenants = $this->settingsRepository->getTenantsForPlugin('plugin1');
        sort($tenants);

        $this->assertEquals(['tenant1', 'tenant2', 'tenant3'], $tenants);
    }

    public function testBulkSet(): void
    {
        $settings = [
            'key1' => 'value1',
            'key2' => 42,
            'key3' => ['nested' => 'data'],
            'key4' => true
        ];

        $result = $this->settingsRepository->bulkSet('test-plugin', $settings, 'tenant1');
        $this->assertTrue($result);

        // Verify all settings were stored
        $stored = $this->settingsRepository->getAll('test-plugin', 'tenant1');
        $this->assertEquals($settings, $stored);
    }

    public function testBulkSetWithTransaction(): void
    {
        $settings = [
            'key1' => 'value1',
            'key2' => 'value2'
        ];

        $this->assertTrue($this->settingsRepository->bulkSet('test-plugin', $settings));

        // Verify the bulk insert worked
        $this->assertEquals('value1', $this->settingsRepository->get('test-plugin', 'key1'));
        $this->assertEquals('value2', $this->settingsRepository->get('test-plugin', 'key2'));
    }

    public function testUpdateExistingSetting(): void
    {
        // Set initial value
        $this->settingsRepository->set('test-plugin', 'key', 'original');

        // Update the value
        $this->settingsRepository->set('test-plugin', 'key', 'updated');

        // Verify the value was updated
        $value = $this->settingsRepository->get('test-plugin', 'key');
        $this->assertEquals('updated', $value);
    }

    public function testComplexJsonData(): void
    {
        $complexData = [
            'metadata' => [
                'created' => '2023-01-01T00:00:00Z',
                'author' => 'Test User',
                'version' => '1.2.3'
            ],
            'config' => [
                'enabled' => true,
                'timeout' => 30,
                'endpoints' => [
                    'https://api.example.com/v1',
                    'https://api.example.com/v2'
                ]
            ],
            'simple_value' => 'just a string'
        ];

        $this->settingsRepository->set('complex-plugin', 'config', $complexData);

        $stored = $this->settingsRepository->get('complex-plugin', 'config');
        $this->assertEquals($complexData, $stored);
    }
}
