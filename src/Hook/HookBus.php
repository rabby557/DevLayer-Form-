<?php

namespace Platform\Hook;

class HookBus
{
    private array $actions = [];
    private array $filters = [];
    private int $priority = 10;

    /**
     * Register an action hook
     */
    public function addAction(string $hook, callable $callback, int $priority = 10): void
    {
        if (!isset($this->actions[$hook])) {
            $this->actions[$hook] = [];
        }

        if (!isset($this->actions[$hook][$priority])) {
            $this->actions[$hook][$priority] = [];
        }

        $this->actions[$hook][$priority][] = $callback;
        ksort($this->actions[$hook]);
    }

    /**
     * Remove an action hook
     */
    public function removeAction(string $hook, callable $callback, int $priority = 10): bool
    {
        if (!isset($this->actions[$hook][$priority])) {
            return false;
        }

        $key = array_search($callback, $this->actions[$hook][$priority], true);
        if ($key === false) {
            return false;
        }

        unset($this->actions[$hook][$priority][$key]);
        
        // Clean up empty priority arrays
        if (empty($this->actions[$hook][$priority])) {
            unset($this->actions[$hook][$priority]);
        }
        
        // Clean up empty hook arrays
        if (empty($this->actions[$hook])) {
            unset($this->actions[$hook]);
        }

        return true;
    }

    /**
     * Register a filter hook
     */
    public function addFilter(string $hook, callable $callback, int $priority = 10): void
    {
        if (!isset($this->filters[$hook])) {
            $this->filters[$hook] = [];
        }

        if (!isset($this->filters[$hook][$priority])) {
            $this->filters[$hook][$priority] = [];
        }

        $this->filters[$hook][$priority][] = $callback;
        ksort($this->filters[$hook]);
    }

    /**
     * Remove a filter hook
     */
    public function removeFilter(string $hook, callable $callback, int $priority = 10): bool
    {
        if (!isset($this->filters[$hook][$priority])) {
            return false;
        }

        $key = array_search($callback, $this->filters[$hook][$priority], true);
        if ($key === false) {
            return false;
        }

        unset($this->filters[$hook][$priority][$key]);
        
        // Clean up empty priority arrays
        if (empty($this->filters[$hook][$priority])) {
            unset($this->filters[$hook][$priority]);
        }
        
        // Clean up empty hook arrays
        if (empty($this->filters[$hook])) {
            unset($this->filters[$hook]);
        }

        return true;
    }

    /**
     * Fire an action hook (fire and forget)
     */
    public function fire(string $hook, array $args = []): void
    {
        if (!isset($this->actions[$hook])) {
            return;
        }

        foreach ($this->actions[$hook] as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                try {
                    $callback(...$args);
                } catch (\Exception $e) {
                    // Log error but continue with other callbacks
                    error_log("HookBus Action Error in '{$hook}': " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Apply filter hooks (modify value through callbacks)
     */
    public function apply(string $hook, mixed $value, mixed ...$args): mixed
    {
        if (!isset($this->filters[$hook])) {
            return $value;
        }

        foreach ($this->filters[$hook] as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                try {
                    $value = $callback($value, ...$args);
                } catch (\Exception $e) {
                    // Log error but continue with other callbacks
                    error_log("HookBus Filter Error in '{$hook}': " . $e->getMessage());
                }
            }
        }

        return $value;
    }

    /**
     * Check if a hook has registered callbacks
     */
    public function hasHook(string $hook): bool
    {
        return isset($this->actions[$hook]) || isset($this->filters[$hook]);
    }

    /**
     * Check if an action hook exists
     */
    public function hasAction(string $hook): bool
    {
        return isset($this->actions[$hook]) && !empty($this->actions[$hook]);
    }

    /**
     * Check if a filter hook exists
     */
    public function hasFilter(string $hook): bool
    {
        return isset($this->filters[$hook]) && !empty($this->filters[$hook]);
    }

    /**
     * Get all registered hooks
     */
    public function getHooks(): array
    {
        return [
            'actions' => $this->actions,
            'filters' => $this->filters,
        ];
    }

    /**
     * Remove all hooks
     */
    public function removeAll(): void
    {
        $this->actions = [];
        $this->filters = [];
    }

    /**
     * Remove all hooks for a specific hook name
     */
    public function removeHook(string $hook): void
    {
        unset($this->actions[$hook]);
        unset($this->filters[$hook]);
    }
}
