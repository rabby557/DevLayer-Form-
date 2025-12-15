<?php

namespace Platform\Console;

use Platform\Plugin\PluginManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class MakePluginCommand extends Command
{
    protected static $defaultName = 'make:plugin';
    protected static $defaultDescription = 'Create a new plugin';

    private PluginManager $pluginManager;

    public function __construct(PluginManager $pluginManager)
    {
        $this->pluginManager = $pluginManager;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription(self::$defaultDescription)
            ->addArgument('name', InputArgument::REQUIRED, 'Plugin name')
            ->addOption('description', 'd', InputOption::VALUE_OPTIONAL, 'Plugin description')
            ->addOption('version', 'v', InputOption::VALUE_OPTIONAL, 'Plugin version', '1.0.0')
            ->addOption('author', 'a', InputOption::VALUE_OPTIONAL, 'Plugin author')
            ->addOption('class', 'c', InputOption::VALUE_OPTIONAL, 'Main plugin class name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $pluginName = $input->getArgument('name');
        $description = $input->getOption('description') ?? 'A new platform plugin';
        $version = $input->getOption('version');
        $author = $input->getOption('author');
        $className = $input->getOption('class') ?? $this->formatClassName($pluginName);

        $pluginsPath = dirname(__DIR__, 2) . '/plugins';
        $pluginPath = $pluginsPath . '/' . $pluginName;

        if (file_exists($pluginPath)) {
            $io->error("Plugin directory already exists: {$pluginPath}");
            return Command::FAILURE;
        }

        // Create plugin directory
        if (!mkdir($pluginPath, 0755, true) && !is_dir($pluginPath)) {
            $io->error("Failed to create plugin directory: {$pluginPath}");
            return Command::FAILURE;
        }

        // Create plugin.json
        $pluginJson = [
            'name' => $pluginName,
            'version' => $version,
            'description' => $description,
            'author' => $author ?? 'Unknown',
            'class' => $className,
            'main' => $className . '.php',
            'autoload' => [
                'psr-4' => [
                    $className . '\\' => 'src/'
                ]
            ]
        ];

        file_put_contents($pluginPath . '/plugin.json', json_encode($pluginJson, JSON_PRETTY_PRINT));

        // Create plugin class
        $classContent = $this->generatePluginClass($className, $pluginName, $description);
        $classPath = $pluginPath . '/' . $className . '.php';
        file_put_contents($classPath, $classContent);

        // Create src directory
        mkdir($pluginPath . '/src', 0755, true);

        // Create composer.json for plugin
        $composerJson = [
            'name' => 'platform/plugin-' . strtolower(str_replace(['_', '-'], '', $pluginName)),
            'description' => $description,
            'type' => 'platform-plugin',
            'require' => [
                'php' => '>=8.0'
            ],
            'autoload' => [
                'psr-4' => [
                    $className . '\\' => 'src/'
                ]
            ]
        ];

        file_put_contents($pluginPath . '/composer.json', json_encode($composerJson, JSON_PRETTY_PRINT));

        $io->success("Plugin '{$pluginName}' created successfully!");
        $io->table(
            ['Property', 'Value'],
            [
                ['Name', $pluginName],
                ['Version', $version],
                ['Description', $description],
                ['Class', $className],
                ['Path', $pluginPath]
            ]
        );

        return Command::SUCCESS;
    }

    private function formatClassName(string $pluginName): string
    {
        return str_replace([' ', '-', '_'], '', ucwords($pluginName, ' _-'));
    }

    private function generatePluginClass(string $className, string $pluginName, string $description): string
    {
        return <<<PHP
<?php

namespace {$className};

use Platform\\Hook\\HookBus;
use Platform\\Repository\\SettingsRepository;
use Monolog\\Logger;

class {$className}
{
    private HookBus \$hookBus;
    private SettingsRepository \$settingsRepository;
    private Logger \$logger;

    public function __construct(HookBus \$hookBus, SettingsRepository \$settingsRepository, Logger \$logger)
    {
        \$this->hookBus = \$hookBus;
        \$this->settingsRepository = \$settingsRepository;
        \$this->logger = \$logger;
    }

    public function activate(): void
    {
        \$this->logger->info("Activating plugin: {$pluginName}");
        
        // Register hooks
        \$this->registerHooks();
        
        // Initialize plugin
        \$this->initialize();
    }

    public function deactivate(): void
    {
        \$this->logger->info("Deactivating plugin: {$pluginName}");
        
        // Clean up hooks
        \$this->cleanupHooks();
    }

    private function registerHooks(): void
    {
        // Example action hook
        \$this->hookBus->addAction('bootstrap.after', [\$this, 'onBootstrapAfter']);
        
        // Example filter hook
        \$this->hookBus->addFilter('response.content', [\$this, 'modifyResponseContent']);
    }

    private function cleanupHooks(): void
    {
        \$this->hookBus->removeHook('bootstrap.after');
        \$this->hookBus->removeHook('response.content');
    }

    public function onBootstrapAfter(\$kernel): void
    {
        \$this->logger->debug("Plugin {$pluginName} reacting to bootstrap completion");
    }

    public function modifyResponseContent(\$content)
    {
        // Example filter modification
        return \$content . " <!-- Processed by {$pluginName} -->";
    }

    private function initialize(): void
    {
        \$this->logger->info("Initializing {$pluginName}");
        
        // Initialize plugin settings if needed
        \$defaultSettings = [
            'enabled' => true,
            'version' => '1.0.0'
        ];
        
        \$existingSettings = \$this->settingsRepository->getAll('{$pluginName}');
        if (empty(\$existingSettings)) {
            \$this->settingsRepository->bulkSet('{$pluginName}', \$defaultSettings);
        }
    }
}
PHP;
    }
}
