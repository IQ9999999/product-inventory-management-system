<?php

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED_TABLES = [
        'categories',
        'suppliers',
        'products',
        'product_supplier',
        'users',
        'personal_access_tokens',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $driver = DB::connection()->getDriverName();

        if ($driver !== 'mysql') {
            $this->markTestSkipped(
                "Migration smoke test requires MySQL (information_schema); got [{$driver}]."
            );
        }
    }

    public function test_all_expected_tables_exist(): void
    {
        foreach (self::EXPECTED_TABLES as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Expected table [{$table}] to exist after migrating."
            );
        }
    }

    public function test_all_expected_tables_use_innodb_engine(): void
    {
        $database = DB::connection()->getDatabaseName();

        foreach (self::EXPECTED_TABLES as $table) {
            $engine = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', $database)
                ->where('TABLE_NAME', $table)
                ->value('ENGINE');

            $this->assertNotNull($engine, "No information_schema row for table [{$table}].");
            $this->assertSame(
                'InnoDB',
                $engine,
                "Expected table [{$table}] to use the InnoDB engine, got [{$engine}]."
            );
        }
    }

    public function test_pivot_has_foreign_keys_to_products_and_suppliers(): void
    {
        $database = DB::connection()->getDatabaseName();

        $foreignKeys = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'product_supplier')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->get();

        $references = $foreignKeys->pluck('REFERENCED_TABLE_NAME', 'COLUMN_NAME')->all();

        $this->assertArrayHasKey(
            'product_id',
            $references,
            'product_supplier.product_id should have a foreign-key constraint.'
        );
        $this->assertSame(
            'products',
            $references['product_id'],
            'product_supplier.product_id should reference the products table.'
        );

        $this->assertArrayHasKey(
            'supplier_id',
            $references,
            'product_supplier.supplier_id should have a foreign-key constraint.'
        );
        $this->assertSame(
            'suppliers',
            $references['supplier_id'],
            'product_supplier.supplier_id should reference the suppliers table.'
        );

        $constraintCount = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', $database)
            ->where('TABLE_NAME', 'product_supplier')
            ->count();

        $this->assertSame(
            2,
            $constraintCount,
            "Expected 2 referential constraints on product_supplier, found {$constraintCount}."
        );
    }

    public function test_products_deleted_at_is_nullable(): void
    {
        $this->assertTrue(
            Schema::hasColumn('products', 'deleted_at'),
            'products table should have a deleted_at soft-delete column.'
        );

        $database = DB::connection()->getDatabaseName();

        $isNullable = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'products')
            ->where('COLUMN_NAME', 'deleted_at')
            ->value('IS_NULLABLE');

        $this->assertSame(
            'YES',
            $isNullable,
            'products.deleted_at should be nullable for soft deletes.'
        );
    }
}
