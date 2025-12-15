<?php

namespace Platform\Console;

use Platform\Plugin\PluginManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class PluginListCommand extends Command
{
    protected static $defaultName = 'plugin:list';
    protected static $defaultDescription = 'List all plugins';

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
            ->addOption('status', 's', InputOption::VALUE_OPTIONAL, 'Filter by status (installed, active, inactive)', null)
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        // Discover plugins if not already done
        $this->pluginManager->discoverPlugins();
        $plugins = $this->pluginManager->listPlugins();

        // Filter by status if requested
        $statusFilter = $input->getOption('status');
        if ($statusFilter) {
            $plugins = array_filter($plugins, fn($plugin) => $plugin['status'] === $statusFilter);
        }

        if ($input->getOption('json')) {
            $io->write(json_encode($plugins, JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }

        if (empty($plugins)) {
            $io->warning('No plugins found');
            return Command::SUCCESS;
        }

        // Group plugins by status
        $pluginsByStatus = [
            'active' => [],
            'installed' => [],
            'inactive' => [],
            'not installed' => []
        ];

        foreach ($plugins as $plugin) {
            $status = $plugin['status'];
            if (!isset($pluginsByStatus[$status])) {
                $pluginsByStatus[$status] = [];
            }
            $pluginsByStatus[$status][] = $plugin;
        }

        foreach ($pluginsByStatus as $status => $statusPlugins) {
            if (empty($statusPlugins)) {
                continue;
            }

            $io->section(ucfirst($status) . ' Plugins (' . count($statusPlugins) . ')');
            
            $tableData = [];
            foreach ($statusPlugins as $plugin) {
                $tableData[] = [
                    $plugin['name'],
                    $plugin['version'],
                    $plugin['description'] ?? '',
                ];
            }

            $io->table(
                ['Name', 'Version', 'Description'],
                $tableData
            );
        }

        return Command::SUCCESS;
    }
}
