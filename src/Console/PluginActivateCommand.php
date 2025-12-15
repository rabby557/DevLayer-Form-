<?php

namespace Platform\Console;

use Platform\Plugin\PluginManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class PluginActivateCommand extends Command
{
    protected static $defaultName = 'plugin:activate';
    protected static $defaultDescription = 'Activate a plugin';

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
            ->addArgument('name', InputArgument::REQUIRED, 'Plugin name to activate');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $pluginName = $input->getArgument('name');
        
        // First discover plugins if not already done
        $this->pluginManager->discoverPlugins();
        
        if ($this->pluginManager->activate($pluginName)) {
            $io->success("Plugin '{$pluginName}' activated successfully!");
            return Command::SUCCESS;
        } else {
            $io->error("Failed to activate plugin '{$pluginName}'");
            return Command::FAILURE;
        }
    }
}
