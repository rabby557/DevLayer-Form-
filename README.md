# Platform Core

A comprehensive PHP 8.2 bootstrap platform with plugin system, HookBus event management, and CLI tooling.

## Features

- **PHP 8.2** with PSR-4 autoloading
- **Docker stack** (nginx + php-fpm + MySQL)
- **Plugin Management System** with lifecycle hooks
- **Event-driven HookBus** supporting action/filter semantics
- **Persistent Plugin Settings** with tenant scoping
- **Symfony Console Commands** for plugin management
- **Comprehensive Unit Tests** covering core functionality
- **Logging & Configuration Management**

## Quick Start

### Prerequisites

- Docker and Docker Compose
- PHP 8.2 (for CLI development)
- Composer

### Installation

1. **Clone and setup the project:**
   ```bash
   git clone <repository-url> platform-core
   cd platform-core
   ```

2. **Copy environment file:**
   ```bash
   cp .env.example .env
   ```

3. **Install PHP dependencies:**
   ```bash
   composer install
   ```

4. **Start the Docker stack:**
   ```bash
   docker-compose up -d
   ```

5. **Run migrations and setup:**
   ```bash
   docker-compose exec php-fpm php bin/console.php plugin:list
   ```

## Architecture

### Core Components

- **Kernel** (`src/Bootstrap/Kernel.php`): Application bootstrap and DI container
- **HookBus** (`src/Hook/HookBus.php`): Event system with action/filter hooks
- **PluginManager** (`src/Plugin/PluginManager.php`): Plugin discovery and lifecycle management
- **SettingsRepository** (`src/Repository/SettingsRepository.php`): Persistent plugin settings storage
- **ConfigRepository** (`src/Core/ConfigRepository.php`): Configuration management

### Plugin System

Plugins are self-contained modules stored in the `/plugins` directory. Each plugin must have:

1. **plugin.json** - Plugin metadata and configuration
2. **Main class** - Implements plugin activation/deactivation logic
3. **Hook registration** - Registers with the HookBus for events

### HookBus Event System

Supports two types of hooks:

- **Actions**: Fire and forget events
- **Filters**: Modify and return values through a chain

#### Example Usage

```php
// Register an action hook
$hookBus->addAction('user.created', function($user) {
    echo "User {$user['name']} was created";
});

// Register a filter hook
$hookBus->addFilter('user.email', function($email) {
    return strtolower($email);
});

// Fire action hooks
$hookBus->fire('user.created', [$userData]);

// Apply filter hooks
$filteredEmail = $hookBus->apply('user.email', $userEmail);
```

## CLI Commands

### Plugin Management

```bash
# List all plugins
php bin/console.php plugin:list

# Create a new plugin
php bin/console.php make:plugin MyPlugin --description "My custom plugin"

# Activate a plugin
php bin/console.php plugin:activate MyPlugin

# Deactivate a plugin
php bin/console.php plugin:deactivate MyPlugin
```

## Plugin Development

### Creating a Plugin

1. **Use the make plugin command:**
   ```bash
   php bin/console.php make:plugin MyPlugin --description "My custom plugin"
   ```

2. **Or manually create the structure:**
   ```
   plugins/MyPlugin/
   ├── plugin.json
   └── MyPlugin.php
   ```

### Plugin Structure

#### plugin.json
```json
{
    "name": "my-plugin",
    "version": "1.0.0",
    "description": "A custom plugin",
    "author": "Your Name",
    "class": "MyPlugin",
    "main": "MyPlugin.php"
}
```

#### Main Plugin Class
```php
<?php

namespace MyPlugin;

use Platform\Hook\HookBus;
use Platform\Repository\SettingsRepository;
use Monolog\Logger;

class MyPlugin
{
    private HookBus $hookBus;
    private SettingsRepository $settingsRepository;
    private Logger $logger;

    public function __construct(HookBus $hookBus, SettingsRepository $settingsRepository, Logger $logger)
    {
        $this->hookBus = $hookBus;
        $this->settingsRepository = $settingsRepository;
        $this->logger = $logger;
    }

    public function activate(): void
    {
        // Register hooks
        $this->hookBus->addAction('bootstrap.after', [$this, 'onBootstrapAfter']);
        
        // Initialize settings
        $this->settingsRepository->set('my-plugin', 'enabled', true);
    }

    public function deactivate(): void
    {
        // Clean up hooks and resources
        $this->hookBus->removeHook('bootstrap.after');
    }

    public function onBootstrapAfter($kernel): void
    {
        // React to platform bootstrap
        $this->logger->info('My Plugin is ready!');
    }
}
```

### Plugin Settings

Plugins can store persistent settings:

```php
// Set a setting
$settingsRepository->set('my-plugin', 'api_key', 'secret-key');

// Get a setting
$apiKey = $settingsRepository->get('my-plugin', 'api_key');

// Bulk set multiple settings
$settingsRepository->bulkSet('my-plugin', [
    'api_key' => 'secret-key',
    'timeout' => 30,
    'enabled' => true
]);
```

## Configuration

### Environment Variables

Configuration is loaded from `.env` files:

```bash
# Application
APP_NAME="Platform Core"
APP_ENV=local
APP_DEBUG=true

# Database
DB_HOST=mysql
DB_NAME=platform
DB_USER=platform
DB_PASSWORD=platform123
```

### Configuration Files

Configuration files are stored in `/config`:

- `app.php` - Application configuration
- `database.php` - Database configuration
- `plugins.php` - Plugin system configuration

## Testing

Run the test suite:

```bash
# Run all tests
composer test

# Run with coverage
composer test-coverage
```

### Test Structure

- **HookBus Tests**: `/tests/Unit/Hook/HookBusTest.php`
- **Plugin Manager Tests**: `/tests/Unit/Plugin/PluginManagerTest.php`
- **Settings Repository Tests**: `/tests/Unit/Repository/SettingsRepositoryTest.php`

## Database Schema

### Core Tables

#### core_plugins
```sql
CREATE TABLE core_plugins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL UNIQUE,
    version VARCHAR(50) NOT NULL,
    status ENUM('installed', 'active', 'inactive') DEFAULT 'installed',
    metadata JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

#### plugin_settings
```sql
CREATE TABLE plugin_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plugin_name VARCHAR(255) NOT NULL,
    tenant_id VARCHAR(255) DEFAULT 'default',
    setting_key VARCHAR(255) NOT NULL,
    setting_value JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_setting (plugin_name, tenant_id, setting_key)
);
```

## API Reference

### HookBus API

- `addAction(string $hook, callable $callback, int $priority = 10)`
- `removeAction(string $hook, callable $callback, int $priority = 10)`
- `addFilter(string $hook, callable $callback, int $priority = 10)`
- `removeFilter(string $hook, callable $callback, int $priority = 10)`
- `fire(string $hook, array $args = [])`
- `apply(string $hook, mixed $value, mixed ...$args)`

### PluginManager API

- `discoverPlugins()`
- `install(string $pluginName)`
- `activate(string $pluginName)`
- `deactivate(string $pluginName)`
- `listPlugins()`

### SettingsRepository API

- `get(string $pluginName, string $key, mixed $default = null, string $tenantId = 'default')`
- `set(string $pluginName, string $key, mixed $value, string $tenantId = 'default')`
- `delete(string $pluginName, string $key, string $tenantId = 'default')`
- `getAll(string $pluginName, string $tenantId = 'default')`
- `bulkSet(string $pluginName, array $settings, string $tenantId = 'default')`

## Development

### Adding New Features

1. Follow PSR-4 autoloading standards
2. Write unit tests for new functionality
3. Document public APIs
4. Use dependency injection where appropriate

### Code Style

- Follow PSR-12 coding standards
- Use meaningful variable and method names
- Add type hints and return types
- Document complex logic

## Troubleshooting

### Common Issues

1. **Database connection fails**: Check `.env` file and ensure MySQL container is running
2. **Plugin not loading**: Verify `plugin.json` is valid and main class exists
3. **Hooks not firing**: Check hook registration and priority settings

### Debugging

Enable debug logging:
```bash
# In .env
APP_DEBUG=true
LOG_LEVEL=debug
```

## License

This project is licensed under the MIT License.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Add tests for new functionality
4. Ensure all tests pass
5. Submit a pull request
