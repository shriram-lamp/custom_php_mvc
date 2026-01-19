<?php

namespace App\Core;

class MenuRegistry
{
    private static array $cache = [];

    public static function all(): array
    {
        if (!self::$cache) {
            $configPath = dirname(__DIR__, 2) . '/config/menu.php';
            $menu = file_exists($configPath) ? include $configPath : [];
            self::$cache = is_array($menu) ? $menu : [];
        }

        return self::$cache;
    }

    public static function sidebar(array $accessModules = []): array
    {
        $items = self::all();
        if (empty($accessModules)) {
            return $items;
        }

        $normalized = array_values(array_unique(array_map(function ($value) {
            return strtolower((string)$value);
        }, $accessModules)));

        return self::filterByAccess($items, $normalized);
    }

    private static function filterByAccess(array $items, array $allowed): array
    {
        $filtered = [];

        foreach ($items as $item) {
            $current = $item;
            if (!empty($item['children']) && is_array($item['children'])) {
                $current['children'] = self::filterByAccess($item['children'], $allowed);

                $hasVisibleChildren = !empty($current['children']);
                $forceVisible = !empty($current['always_show']);

                if ($hasVisibleChildren || $forceVisible) {
                    $filtered[] = $current;
                }
                continue;
            }

            if (self::isAllowed($current, $allowed)) {
                $filtered[] = $current;
            }
        }

        return $filtered;
    }

    private static function isAllowed(array $item, array $allowed): bool
    {
        if (!empty($item['always_show'])) {
            return true;
        }

        if (empty($item['module'])) {
            return true;
        }

        $candidates = array_filter([
            $item['module'] ?? null,
            $item['label'] ?? null,
            $item['caption'] ?? null,
        ]);

        foreach ($candidates as $candidate) {
            if (in_array(strtolower($candidate), $allowed, true)) {
                return true;
            }
        }

        return false;
    }
}
