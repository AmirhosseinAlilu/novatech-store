<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Catalog schema
|--------------------------------------------------------------------------
|
| Phase 4 §5 (InnoDB, utf8mb4, foreign keys, indexes, unique constraints,
| explicit deletion behavior, no redundant indexes) and §6 (integer Iranian
| Rials, never floating point).
|
| These assertions read MySQL's own information_schema rather than the
| migration files, so they describe the schema that was actually built — a
| migration that silently loses a constraint fails here even though its source
| still reads correctly.
|
| The loops collect offenders into an array and assert the array is empty, so a
| failure names every table at once instead of stopping at the first.
|
| Set-up migrates the configured testing connection only; see Tests\TestCase,
| which refuses any connection but mysql/shop_testing.
*/

/** Every table Phase 4 creates. */
function catalogTables(): array
{
    return [
        'categories',
        'brands',
        'attributes',
        'attribute_values',
        'products',
        'category_product',
        'product_attribute',
        'product_variants',
        'variant_attribute_values',
        'product_attribute_values',
        'product_images',
    ];
}

/** @return array{engine: string, collation: string}|null */
function catalogTable(string $table): ?array
{
    $row = DB::selectOne(
        'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    );

    return $row ? ['engine' => (string) $row->ENGINE, 'collation' => (string) $row->TABLE_COLLATION] : null;
}

/**
 * @return array<string, array{type: string, nullable: bool, default: mixed}>
 */
function catalogColumns(string $table): array
{
    $rows = DB::select(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    );

    $columns = [];

    foreach ($rows as $row) {
        $columns[(string) $row->COLUMN_NAME] = [
            'type' => strtolower((string) $row->COLUMN_TYPE),
            'nullable' => $row->IS_NULLABLE === 'YES',
            'default' => $row->COLUMN_DEFAULT,
        ];
    }

    return $columns;
}

/**
 * Every index on a table, keyed by name, with its columns in index order.
 *
 * @return array<string, array{columns: list<string>, unique: bool}>
 */
function catalogIndexes(string $table): array
{
    $rows = DB::select(
        'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         ORDER BY INDEX_NAME, SEQ_IN_INDEX',
        [$table]
    );

    $indexes = [];

    foreach ($rows as $row) {
        $name = (string) $row->INDEX_NAME;
        $indexes[$name] ??= ['columns' => [], 'unique' => (int) $row->NON_UNIQUE === 0];
        $indexes[$name]['columns'][] = (string) $row->COLUMN_NAME;
    }

    return $indexes;
}

/**
 * Indexes on a table whose column list is exactly this one, in this order.
 *
 * @param  list<string>  $columns
 * @return list<string>
 */
function catalogIndexesOver(string $table, array $columns, ?bool $unique = null): array
{
    $names = [];

    foreach (catalogIndexes($table) as $name => $index) {
        if ($index['columns'] !== $columns) {
            continue;
        }

        if ($unique !== null && $index['unique'] !== $unique) {
            continue;
        }

        $names[] = $name;
    }

    return $names;
}

/** The foreign key on one column, or null when the column has none. */
function catalogForeignKey(string $table, string $column): ?array
{
    $row = DB::selectOne(
        'SELECT rc.DELETE_RULE, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE kcu
         JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
           ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
          AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
         WHERE kcu.TABLE_SCHEMA = DATABASE()
           AND kcu.TABLE_NAME = ?
           AND kcu.COLUMN_NAME = ?
           AND kcu.REFERENCED_TABLE_NAME IS NOT NULL',
        [$table, $column]
    );

    return $row ? [
        'rule' => (string) $row->DELETE_RULE,
        'table' => (string) $row->REFERENCED_TABLE_NAME,
        'column' => (string) $row->REFERENCED_COLUMN_NAME,
    ] : null;
}

it('builds every catalog table on InnoDB', function () {
    // §5: foreign keys and transactions are the reason. The MyISAM engine
    // silently ignores both, so a multi-table catalog write would stop being
    // atomic without anything to notice.
    $notInnoDb = [];

    foreach (catalogTables() as $table) {
        $schema = catalogTable($table);

        if ($schema === null || $schema['engine'] !== 'InnoDB') {
            $notInnoDb[$table] = $schema['engine'] ?? 'missing table';
        }
    }

    expect($notInnoDb)->toBe([]);
});

it('stores every catalog table in utf8mb4', function () {
    // §5: Persian catalog content is the baseline case, not an edge case. A
    // utf8 (3-byte) column cannot hold an emoji or any 4-byte character.
    $collations = [];

    foreach (catalogTables() as $table) {
        $collations[$table] = catalogTable($table)['collation'] ?? 'missing table';
    }

    expect(array_filter($collations, fn (string $c): bool => ! str_starts_with($c, 'utf8mb4_')))->toBe([]);
});

it('persists status and type as validated strings, not native enums', function () {
    // A native MySQL ENUM is a schema change every time a state is added, and a
    // value list the application cannot see. The PHP enums (ProductStatus,
    // AttributeType) are the source of truth instead.
    $products = catalogColumns('products');
    $attributes = catalogColumns('attributes');

    expect($products['status']['type'])->toBe('varchar(20)')
        ->and($products['status']['default'])->toBe('draft')
        ->and($attributes['type']['type'])->toBe('varchar(20)')
        ->and($attributes['type']['default'])->toBe('variant');
});

it('stores money as unsigned integers', function () {
    // §6: "Never use floating-point arithmetic for money". The column type is
    // where that either holds or does not, whatever the PHP code does.
    $variants = catalogColumns('product_variants');
    $images = catalogColumns('product_images');

    expect($variants['price_cents']['type'])->toBe('bigint unsigned')
        ->and($variants['price_cents']['nullable'])->toBeFalse()
        ->and($variants['compare_price_cents']['type'])->toBe('bigint unsigned')
        ->and($variants['compare_price_cents']['nullable'])->toBeTrue()
        ->and($images['size_bytes']['type'])->toBe('bigint unsigned');
});

it('has no decimal or floating-point column anywhere in the catalog', function () {
    $offenders = [];

    foreach (catalogTables() as $table) {
        foreach (catalogColumns($table) as $name => $column) {
            foreach (['decimal', 'float', 'double'] as $forbidden) {
                if (str_contains($column['type'], $forbidden)) {
                    $offenders["{$table}.{$name}"] = $column['type'];
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps price, sku and stock off the products table', function () {
    // ADR-004: the variant is the sellable unit. §4: "Do not use
    // products.stock as the inventory architecture" — and there is no
    // inventory architecture in this phase at all, so there is no column
    // standing in for one.
    $columns = catalogColumns('products');

    foreach (['sku', 'price', 'price_cents', 'compare_price_cents', 'stock', 'quantity', 'inventory'] as $absent) {
        expect($columns)->not->toHaveKey($absent);
    }
});

it('puts the sellable unit on the variant', function () {
    $columns = catalogColumns('product_variants');

    expect($columns)->toHaveKeys(['sku', 'barcode', 'price_cents', 'is_default', 'is_active', 'product_id'])
        // §4: a variant-specific SKU, and a unique one — the constraint is the
        // backstop for the validation rule and the index a SKU lookup (§9)
        // rides on.
        ->and(catalogIndexesOver('product_variants', ['sku'], unique: true))->not->toBeEmpty()
        ->and(catalogIndexesOver('product_variants', ['barcode'], unique: true))->not->toBeEmpty();
});

it('enforces the unique constraints the catalog depends on', function () {
    $expected = [
        ['categories', ['slug']],
        ['brands', ['slug']],
        ['attributes', ['slug']],
        ['products', ['slug']],
        ['product_variants', ['sku']],
        ['product_variants', ['barcode']],
        ['attribute_values', ['attribute_id', 'value']],
        ['attribute_values', ['attribute_id', 'slug']],
        ['category_product', ['product_id', 'category_id']],
        ['product_attribute', ['product_id', 'attribute_id']],
        ['variant_attribute_values', ['product_variant_id', 'attribute_value_id']],
        ['product_attribute_values', ['product_id', 'attribute_value_id']],
    ];

    $missing = [];

    foreach ($expected as [$table, $columns]) {
        if (catalogIndexesOver($table, $columns, unique: true) === []) {
            $missing[] = "{$table}(".implode(', ', $columns).')';
        }
    }

    expect($missing)->toBe([]);
});

it('declares the delete behavior of every catalog relationship', function () {
    // §5: "explicit deletion behavior". Nothing here is left at MySQL's
    // default, and the two shapes are deliberate: rows a parent owns go with
    // it, rows that history references refuse to go.
    $expected = [
        ['categories', 'parent_id', 'categories', 'SET NULL'],
        ['products', 'brand_id', 'brands', 'SET NULL'],
        ['product_variants', 'product_id', 'products', 'CASCADE'],
        ['product_images', 'product_id', 'products', 'CASCADE'],
        ['product_images', 'variant_id', 'product_variants', 'SET NULL'],
        ['attribute_values', 'attribute_id', 'attributes', 'CASCADE'],
        ['category_product', 'product_id', 'products', 'CASCADE'],
        ['category_product', 'category_id', 'categories', 'RESTRICT'],
        ['product_attribute', 'product_id', 'products', 'CASCADE'],
        ['product_attribute', 'attribute_id', 'attributes', 'RESTRICT'],
        ['variant_attribute_values', 'product_variant_id', 'product_variants', 'CASCADE'],
        ['variant_attribute_values', 'attribute_value_id', 'attribute_values', 'RESTRICT'],
        ['product_attribute_values', 'product_id', 'products', 'CASCADE'],
        ['product_attribute_values', 'attribute_value_id', 'attribute_values', 'RESTRICT'],
    ];

    $wrong = [];

    foreach ($expected as [$table, $column, $refTable, $rule]) {
        $foreignKey = catalogForeignKey($table, $column);

        if ($foreignKey === null) {
            $wrong["{$table}.{$column}"] = 'no foreign key';
        } elseif ($foreignKey['table'] !== $refTable || $foreignKey['rule'] !== $rule) {
            $wrong["{$table}.{$column}"] = "{$foreignKey['table']} ON DELETE {$foreignKey['rule']}";
        }
    }

    expect($wrong)->toBe([]);
});

it('has nothing that cascades into a category tree or a brand', function () {
    // §4: "Do not cascade-delete large product trees or historical data without
    // a clear reason." Deleting a category detaches its children rather than
    // deleting them, and refuses outright while products are filed under it.
    expect(catalogForeignKey('categories', 'parent_id')['rule'])->toBe('SET NULL')
        ->and(catalogForeignKey('category_product', 'category_id')['rule'])->toBe('RESTRICT')
        // A brand is a label on a product, never its owner.
        ->and(catalogForeignKey('products', 'brand_id')['rule'])->toBe('SET NULL');
});

it('soft-deletes only the tables whose history has to survive', function () {
    $softDeleted = ['categories', 'brands', 'attributes', 'products', 'product_variants', 'product_images'];
    $hardDeleted = [
        'attribute_values',
        'category_product',
        'product_attribute',
        'variant_attribute_values',
        'product_attribute_values',
    ];

    $softDeleteMismatch = [];

    foreach ($softDeleted as $table) {
        if (! array_key_exists('deleted_at', catalogColumns($table))) {
            $softDeleteMismatch[$table] = 'should soft-delete but has no deleted_at';
        }
    }

    foreach ($hardDeleted as $table) {
        if (array_key_exists('deleted_at', catalogColumns($table))) {
            $softDeleteMismatch[$table] = 'should hard-delete but has deleted_at';
        }
    }

    expect($softDeleteMismatch)->toBe([]);
});

it('names its long composite index explicitly', function () {
    // §5: MySQL caps identifiers at 64 characters. Laravel's generated name for
    // this one — variant_attribute_values_product_variant_id_attribute_value_id_unique
    // — is 68, so it is named by hand. The sweep covers every index on every
    // catalog table, including any MySQL added on a foreign key's behalf.
    $tooLong = [];

    foreach (catalogTables() as $table) {
        foreach (array_keys(catalogIndexes($table)) as $name) {
            if (strlen($name) > 64) {
                $tooLong["{$table}.{$name}"] = strlen($name);
            }
        }
    }

    expect($tooLong)->toBe([])
        ->and(array_keys(catalogIndexes('variant_attribute_values')))->toContain('variant_value_unique');
});

it('adds the indexes the catalog queries actually need', function () {
    // §5: "indexes on slugs, publication status, category/brand relationships,
    // SKUs" and efficient catalog queries. Each of these is the access path for
    // a documented query, not an index added on spec.
    $expected = [
        ['categories', ['parent_id', 'sort_order']],
        ['categories', ['is_active']],
        ['brands', ['is_active']],
        ['attributes', ['type']],
        ['products', ['status', 'is_featured']],
        ['products', ['status', 'brand_id']],
        ['product_variants', ['product_id', 'is_active']],
        ['product_variants', ['is_default']],
        ['product_images', ['product_id', 'position']],
        ['product_images', ['variant_id', 'position']],
        ['category_product', ['category_id', 'product_id']],
        ['product_attribute', ['attribute_id']],
        ['variant_attribute_values', ['attribute_value_id']],
        ['product_attribute_values', ['attribute_value_id']],
    ];

    $missing = [];

    foreach ($expected as [$table, $columns]) {
        if (catalogIndexesOver($table, $columns) === []) {
            $missing[] = "{$table}(".implode(', ', $columns).')';
        }
    }

    expect($missing)->toBe([]);
});

it('carries no two indexes over the same column list', function () {
    // §5: "Avoid redundant indexes". An index repeating another's columns in
    // the same order costs writes and buys nothing. MySQL's own indexes — the
    // PRIMARY key, the uniques, and whatever a foreign key needed — all have
    // distinct column lists, and this is what keeps a hand-written duplicate
    // from joining them unnoticed.
    $duplicates = [];

    foreach (catalogTables() as $table) {
        $seen = [];

        foreach (catalogIndexes($table) as $name => $index) {
            $key = implode(',', $index['columns']);

            if (isset($seen[$key])) {
                $duplicates["{$table}.{$name}"] = "repeats {$seen[$key]} over ({$key})";
            }

            $seen[$key] = $name;
        }
    }

    expect($duplicates)->toBe([]);
});

it('indexes every foreign key column so no lookup needs a table scan', function () {
    // MySQL creates an index for a foreign key only when no existing index has
    // the column as its leftmost part. That the access path exists is the
    // point; which index provides it is not.
    $unindexed = [];

    foreach (catalogTables() as $table) {
        foreach (array_keys(catalogColumns($table)) as $column) {
            if (catalogForeignKey($table, $column) === null) {
                continue;
            }

            $leadsWith = array_filter(
                catalogIndexes($table),
                fn (array $index): bool => ($index['columns'][0] ?? null) === $column
            );

            if ($leadsWith === []) {
                $unindexed[] = "{$table}.{$column}";
            }
        }
    }

    expect($unindexed)->toBe([]);
});
