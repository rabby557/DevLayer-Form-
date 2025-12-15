<?php

namespace Platform\Console;

use Platform\Plugin\PluginManager;
use Symfony\Component\Console\Application as SymfonyApplication;
use Symfony\Component\Console\Command\Command;

class Application extends SymfonyApplication
{
    private PluginManager $pluginManager;

    public function __construct(PluginManager $pluginManager)
    {
        parent::__construct('Platform Core', '1.0.0');
        $this->pluginManager = $pluginManager;
        $this->addCommands($this->getCommands());
    }

    private function getCommands(): array
    {
        return [
            new MakePluginCommand($this->pluginManager),
            new PluginActivateCommand($this->pluginManager),
            new PluginDeactivateCommand($this->pluginManager),
            new PluginListCommand($this->pluginManager),
        ];
    }

    public function getPluginManager(): PluginManager
    {
        return $this->pluginManager;
    }
}
