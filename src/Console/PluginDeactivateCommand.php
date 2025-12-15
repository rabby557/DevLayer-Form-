<?php

namespace Platform\Console;

use Platform\Plugin\PluginManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class PluginDeactivateCommand extends Command
{
    protected static $defaultName = 'plugin:deactivate';
    protected static $defaultDescription = 'Deactivate a plugin';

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
            ->addArgument('name', InputArgument::REQUIRED, 'Plugin name to deactivate');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $pluginName = $input->getArgument('name');
        
        if ($this->pluginManager->deactivate($pluginName)) {
            $io->success("Plugin '{$pluginName}' deactivated successfully!");
            return Command::SUCCESS;
        } else {
            $io->error("Failed to deactivate plugin '{$pluginName}'");
            return Command::FAILURE;
        }
    }
}
