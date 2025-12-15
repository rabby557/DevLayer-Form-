<?php

namespace Platform\Repository;

class SettingsRepository
{
    private \PDO $pdo;

    public function __construct()
    {
        $this->pdo = new \PDO(
            'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'],
            $_ENV['DB_USER'],
            $_ENV['DB_PASSWORD']
        );
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Get a setting value for a plugin and tenant
     */
    public function get(string $pluginName, string $key, mixed $default = null, string $tenantId = 'default'): mixed
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT setting_value 
                FROM plugin_settings 
                WHERE plugin_name = ? AND setting_key = ? AND tenant_id = ?
            ");
            $stmt->execute([$pluginName, $key, $tenantId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result) {
                return json_decode($result['setting_value'], true);
            }
            
            return $default;
        } catch (\Exception $e) {
            error_log('SettingsRepository get error: ' . $e->getMessage());
            return $default;
        }
    }

    /**
     * Set a setting value for a plugin and tenant
     */
    public function set(string $pluginName, string $key, mixed $value, string $tenantId = 'default'): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO plugin_settings (plugin_name, tenant_id, setting_key, setting_value) 
                VALUES (?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            
            return $stmt->execute([
                $pluginName,
                $tenantId,
                $key,
                json_encode($value)
            ]);
        } catch (\Exception $e) {
            error_log('SettingsRepository set error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a setting for a plugin and tenant
     */
    public function delete(string $pluginName, string $key, string $tenantId = 'default'): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM plugin_settings 
                WHERE plugin_name = ? AND setting_key = ? AND tenant_id = ?
            ");
            
            return $stmt->execute([$pluginName, $key, $tenantId]);
        } catch (\Exception $e) {
            error_log('SettingsRepository delete error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all settings for a plugin and tenant
     */
    public function getAll(string $pluginName, string $tenantId = 'default'): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT setting_key, setting_value 
                FROM plugin_settings 
                WHERE plugin_name = ? AND tenant_id = ?
            ");
            $stmt->execute([$pluginName, $tenantId]);
            $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            $settings = [];
            foreach ($results as $row) {
                $settings[$row['setting_key']] = json_decode($row['setting_value'], true);
            }
            
            return $settings;
        } catch (\Exception $e) {
            error_log('SettingsRepository getAll error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Check if a setting exists for a plugin and tenant
     */
    public function has(string $pluginName, string $key, string $tenantId = 'default'): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 1 
                FROM plugin_settings 
                WHERE plugin_name = ? AND setting_key = ? AND tenant_id = ?
            ");
            $stmt->execute([$pluginName, $key, $tenantId]);
            
            return $stmt->fetch() !== false;
        } catch (\Exception $e) {
            error_log('SettingsRepository has error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete all settings for a plugin (across all tenants)
     */
    public function deleteAllForPlugin(string $pluginName): bool
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM plugin_settings WHERE plugin_name = ?");
            return $stmt->execute([$pluginName]);
        } catch (\Exception $e) {
            error_log('SettingsRepository deleteAllForPlugin error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete all settings for a tenant (across all plugins)
     */
    public function deleteAllForTenant(string $tenantId): bool
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM plugin_settings WHERE tenant_id = ?");
            return $stmt->execute([$tenantId]);
        } catch (\Exception $e) {
            error_log('SettingsRepository deleteAllForTenant error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all plugins that have settings for a specific tenant
     */
    public function getPluginsForTenant(string $tenantId = 'default'): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT plugin_name 
                FROM plugin_settings 
                WHERE tenant_id = ?
            ");
            $stmt->execute([$tenantId]);
            
            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Exception $e) {
            error_log('SettingsRepository getPluginsForTenant error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Bulk set multiple settings for a plugin and tenant
     */
    public function bulkSet(string $pluginName, array $settings, string $tenantId = 'default'): bool
    {
        try {
            $this->pdo->beginTransaction();
            
            $stmt = $this->pdo->prepare("
                INSERT INTO plugin_settings (plugin_name, tenant_id, setting_key, setting_value) 
                VALUES (?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            
            foreach ($settings as $key => $value) {
                $stmt->execute([
                    $pluginName,
                    $tenantId,
                    $key,
                    json_encode($value)
                ]);
            }
            
            $this->pdo->commit();
            return true;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            error_log('SettingsRepository bulkSet error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get tenant IDs that have settings for a specific plugin
     */
    public function getTenantsForPlugin(string $pluginName): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tenant_id 
                FROM plugin_settings 
                WHERE plugin_name = ?
            ");
            $stmt->execute([$pluginName]);
            
            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Exception $e) {
            error_log('SettingsRepository getTenantsForPlugin error: ' . $e->getMessage());
            return [];
        }
    }
}
