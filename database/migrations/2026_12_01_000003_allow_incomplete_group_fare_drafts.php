<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration
{
    /**
     * Columns that may remain empty while an offer is a draft.
     */
    private array $nullableColumns = [
        'group_fare_offers' => [
            'airline_name',
            'departure_date',
            'fare',
            'total_seats',
            'available_seats',
        ],

        'group_fare_offer_dates' => [
            'airline_name',
            'flight_number',
            'fare',
            'flight_type',
            'connection_type',
            'total_seats',
            'available_seats',
        ],
    ];

    public function up(): void
    {
        foreach ($this->nullableColumns as $table => $columns) {
            foreach ($columns as $column) {
                $this->changeColumnNullability(
                    $table,
                    $column,
                    true
                );
            }
        }
    }

    public function down(): void
    {
        // Check all columns first, before changing any column.
        foreach ($this->nullableColumns as $table => $columns) {
            foreach ($columns as $column) {
                $hasNullValues = DB::table($table)
                    ->whereNull($column)
                    ->exists();

                if ($hasNullValues) {
                    throw new RuntimeException(
                        "Cannot rollback: {$table}.{$column} contains NULL values."
                    );
                }
            }
        }

        // Restore NOT NULL only after all checks pass.
        foreach ($this->nullableColumns as $table => $columns) {
            foreach ($columns as $column) {
                $this->changeColumnNullability(
                    $table,
                    $column,
                    false
                );
            }
        }
    }

    /**
     * Preserve the existing database column type and default
     * while changing only its NULL / NOT NULL property.
     */
    private function changeColumnNullability(
        string $table,
        string $column,
        bool $nullable
    ): void {
        $metadata = DB::selectOne(
            '
            SELECT
                COLUMN_TYPE,
                IS_NULLABLE,
                COLUMN_DEFAULT,
                EXTRA,
                COLUMN_COMMENT,
                CHARACTER_SET_NAME,
                COLLATION_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            ',
            [$table, $column]
        );

        if (!$metadata) {
            throw new RuntimeException(
                "Column {$table}.{$column} was not found."
            );
        }

        $type = $metadata->COLUMN_TYPE;

        if (
            $metadata->CHARACTER_SET_NAME &&
            $metadata->COLLATION_NAME
        ) {
            $type .= ' CHARACTER SET ' .
                $metadata->CHARACTER_SET_NAME;

            $type .= ' COLLATE ' .
                $metadata->COLLATION_NAME;
        }

        $nullDefinition = $nullable ? 'NULL' : 'NOT NULL';

        $defaultDefinition = '';

        if ($metadata->COLUMN_DEFAULT !== null) {
            $default = $metadata->COLUMN_DEFAULT;

            if (is_numeric($default)) {
                $defaultDefinition = ' DEFAULT ' . $default;
            } elseif (
                preg_match(
                    '/^(CURRENT_TIMESTAMP(?:\(\d+\))?|NULL)$/i',
                    $default
                )
            ) {
                $defaultDefinition = ' DEFAULT ' . $default;
            } else {
                $quotedDefault = DB::getPdo()->quote($default);

                $defaultDefinition = ' DEFAULT ' . $quotedDefault;
            }
        }

        $commentDefinition = '';

        if ($metadata->COLUMN_COMMENT !== '') {
            $comment = DB::getPdo()->quote(
                $metadata->COLUMN_COMMENT
            );

            $commentDefinition = ' COMMENT ' . $comment;
        }

        $extra = trim($metadata->EXTRA ?? '');

        $extraDefinition = $extra !== ''
            ? ' ' . $extra
            : '';

        $sql = sprintf(
            'ALTER TABLE `%s` MODIFY `%s` %s %s%s%s%s',
            $table,
            $column,
            $type,
            $nullDefinition,
            $defaultDefinition,
            $extraDefinition,
            $commentDefinition
        );

        DB::statement($sql);
    }
};
