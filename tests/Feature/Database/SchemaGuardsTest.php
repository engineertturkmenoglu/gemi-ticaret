<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Structural rules from SPEC §2 enforced against the real MySQL schema.
 */
final class SchemaGuardsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<object{table_name: string, column_name: string, data_type: string}>
     */
    private function columnsOfType(string ...$types): array
    {
        $placeholders = implode(',', array_fill(0, count($types), '?'));

        /** @var list<object{table_name: string, column_name: string, data_type: string}> */
        return DB::select(
            "select table_name as table_name, column_name as column_name, data_type as data_type
             from information_schema.columns
             where table_schema = database() and data_type in ({$placeholders})",
            $types,
        );
    }

    #[Test]
    public function no_column_uses_binary_floating_point(): void
    {
        $this->assertSame([], $this->columnsOfType('float', 'double', 'real'), 'Money and quantities must be DECIMAL.');
    }

    #[Test]
    public function no_column_uses_the_timestamp_type(): void
    {
        $this->assertSame([], $this->columnsOfType('timestamp'), 'Use UTC datetime columns (ADR-014).');
    }

    #[Test]
    public function tenant_owned_tables_index_company_id_first(): void
    {
        $tables = DB::select(
            "select distinct table_name as table_name from information_schema.columns
             where table_schema = database() and column_name = 'company_id'",
        );

        foreach ($tables as $table) {
            $leading = DB::selectOne(
                "select count(*) as c from information_schema.statistics
                 where table_schema = database() and table_name = ? and column_name = 'company_id' and seq_in_index = 1",
                [$table->table_name],
            );

            $this->assertGreaterThan(0, $leading->c, "Table [{$table->table_name}] has no index starting with company_id.");
        }
    }
}
