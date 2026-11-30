<?php

namespace App\Services\Search;

final class SearchIndexNames
{
    public static function products(): string
    {
        return self::indexName('products');
    }

    public static function categories(): string
    {
        return self::indexName('categories');
    }

    public static function brands(): string
    {
        return self::indexName('brands');
    }

    public static function temporary(string $name, int|string $timestamp): string
    {
        return sprintf('%s_tmp_%s', self::indexName($name), $timestamp);
    }

    public static function indexName(string $name): string
    {
        $prefix = (string) config('search.meili.index_prefix', 'shop');
        $env = (string) config('app.env', 'production');

        $cleanPrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($prefix));
        $cleanEnv = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($env));
        $cleanName = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($name));

        return sprintf('%s_%s_%s', $cleanPrefix, $cleanEnv, $cleanName);
    }
}
