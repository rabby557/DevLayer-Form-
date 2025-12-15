<?php

namespace Platform\Tests\Unit\Hook;

use PHPUnit\Framework\TestCase;
use Platform\Hook\HookBus;

class HookBusTest extends TestCase
{
    private HookBus $hookBus;

    protected function setUp(): void
    {
        $this->hookBus = new HookBus();
    }

    public function testAddAction(): void
    {
        $called = false;
        $callback = function() use (&$called) {
            $called = true;
        };

        $this->hookBus->addAction('test.hook', $callback);

        $this->assertTrue($this->hookBus->hasAction('test.hook'));
        $this->assertFalse($this->hookBus->hasAction('non.existent.hook'));
    }

    public function testFireAction(): void
    {
        $called = false;
        $receivedArgs = [];

        $callback = function(...$args) use (&$called, &$receivedArgs) {
            $called = true;
            $receivedArgs = $args;
        };

        $this->hookBus->addAction('test.hook', $callback);
        $this->hookBus->fire('test.hook', ['arg1', 'arg2']);

        $this->assertTrue($called);
        $this->assertEquals(['arg1', 'arg2'], $receivedArgs);
    }

    public function testRemoveAction(): void
    {
        $callback = function() {};

        $this->hookBus->addAction('test.hook', $callback);
        $this->assertTrue($this->hookBus->hasAction('test.hook'));

        $this->assertTrue($this->hookBus->removeAction('test.hook', $callback));
        $this->assertFalse($this->hookBus->hasAction('test.hook'));
    }

    public function testAddFilter(): void
    {
        $callback = function($value) {
            return $value . ' modified';
        };

        $this->hookBus->addFilter('test.filter', $callback);

        $this->assertTrue($this->hookBus->hasFilter('test.filter'));
        $this->assertFalse($this->hookBus->hasFilter('non.existent.filter'));
    }

    public function testApplyFilter(): void
    {
        $callback = function($value) {
            return $value . ' modified';
        };

        $this->hookBus->addFilter('test.filter', $callback);

        $result = $this->hookBus->apply('test.filter', 'original');
        $this->assertEquals('original modified', $result);
    }

    public function testMultipleFilters(): void
    {
        $this->hookBus->addFilter('test.filter', function($value) {
            return $value . ' first';
        });

        $this->hookBus->addFilter('test.filter', function($value) {
            return $value . ' second';
        });

        $result = $this->hookBus->apply('test.filter', 'original');
        $this->assertEquals('original first second', $result);
    }

    public function testFilterWithMultipleArgs(): void
    {
        $callback = function($value, $arg1, $arg2) {
            return $value . $arg1 . $arg2;
        };

        $this->hookBus->addFilter('test.filter', $callback);

        $result = $this->hookBus->apply('test.filter', 'original', 'arg1', 'arg2');
        $this->assertEquals('originalarg1arg2', $result);
    }

    public function testPriorityOrdering(): void
    {
        $calls = [];

        $this->hookBus->addAction('test.priority', function() use (&$calls) {
            $calls[] = 'low';
        }, 10);

        $this->hookBus->addAction('test.priority', function() use (&$calls) {
            $calls[] = 'high';
        }, 5);

        $this->hookBus->fire('test.priority');

        // High priority (5) should be called before low priority (10)
        $this->assertEquals(['high', 'low'], $calls);
    }

    public function testExceptionHandlingInActions(): void
    {
        $this->hookBus->addAction('test.exception', function() {
            throw new \Exception('Test exception');
        });

        $this->hookBus->addAction('test.exception', function() {
            // This should still be called despite the exception
        });

        // Should not throw an exception
        $this->hookBus->fire('test.exception');
    }

    public function testExceptionHandlingInFilters(): void
    {
        $this->hookBus->addFilter('test.exception', function($value) {
            throw new \Exception('Test exception');
        });

        $this->hookBus->addFilter('test.exception', function($value) {
            return $value . ' fallback';
        });

        $result = $this->hookBus->apply('test.exception', 'original');
        // Should return original value since filters after exception are skipped
        $this->assertEquals('original', $result);
    }

    public function testRemoveFilter(): void
    {
        $callback = function($value) {
            return $value . ' modified';
        };

        $this->hookBus->addFilter('test.filter', $callback);
        $this->assertTrue($this->hookBus->hasFilter('test.filter'));

        $this->assertTrue($this->hookBus->removeFilter('test.filter', $callback));
        $this->assertFalse($this->hookBus->hasFilter('test.filter'));
    }

    public function testRemoveAllHooks(): void
    {
        $this->hookBus->addAction('test.hook', function() {});
        $this->hookBus->addFilter('test.filter', function($value) { return $value; });

        $this->assertTrue($this->hookBus->hasAction('test.hook'));
        $this->assertTrue($this->hookBus->hasFilter('test.filter'));

        $this->hookBus->removeAll();

        $this->assertFalse($this->hookBus->hasAction('test.hook'));
        $this->assertFalse($this->hookBus->hasFilter('test.filter'));
    }

    public function testRemoveHookByName(): void
    {
        $this->hookBus->addAction('test.hook', function() {});
        $this->hookBus->addFilter('test.hook', function($value) { return $value; });

        $this->assertTrue($this->hookBus->hasHook('test.hook'));

        $this->hookBus->removeHook('test.hook');

        $this->assertFalse($this->hookBus->hasHook('test.hook'));
    }

    public function testGetHooks(): void
    {
        $actionCallback = function() {};
        $filterCallback = function($value) { return $value; };

        $this->hookBus->addAction('test.action', $actionCallback);
        $this->hookBus->addFilter('test.filter', $filterCallback);

        $hooks = $this->hookBus->getHooks();

        $this->assertArrayHasKey('actions', $hooks);
        $this->assertArrayHasKey('filters', $hooks);
        $this->assertArrayHasKey('test.action', $hooks['actions']);
        $this->assertArrayHasKey('test.filter', $hooks['filters']);
    }

    public function testHooksWithNoCallbacks(): void
    {
        $this->assertFalse($this->hookBus->hasAction('non.existent'));
        $this->assertFalse($this->hookBus->hasFilter('non.existent'));
        $this->assertFalse($this->hookBus->hasHook('non.existent'));
    }
}
