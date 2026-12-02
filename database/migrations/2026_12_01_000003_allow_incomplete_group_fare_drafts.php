<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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
        // Verify every column exists before changing anything.
        $this->validateColumnsExist();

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
        // Check every column first, before changing any column.
        foreach ($this->nullableColumns as $table => $columns) {
            foreach ($columns as $column) {
                $hasNullValues = DB::table($table)
                    ->whereNull($column)
                    ->exists();

                if ($hasNullValues) {
                    throw new \RuntimeException(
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
     * Verify all required columns exist before migration changes.
     */
    private function validateColumnsExist(): void
    {
        foreach ($this->nullableColumns as $table => $columns) {
            foreach ($columns as $column) {
                $exists = DB::selectOne(
                    '
                    SELECT COLUMN_NAME
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = ?
                      AND COLUMN_NAME = ?
                    ',
                    [$table, $column]
                );

                if (!$exists) {
                    throw new \RuntimeException(
                        "Column {$table}.{$column} was not found."
                    );
                }
            }
        }
    }

    /**
     * Preserve the existing database column definition
     * while changing only NULL / NOT NULL.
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
            throw new \RuntimeException(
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

        $nullDefinition = $nullable
            ? 'NULL'
            : 'NOT NULL';

        // Preserve the existing default value.
        $defaultDefinition = '';

        if ($metadata->COLUMN_DEFAULT !== null) {
            $default = $metadata->COLUMN_DEFAULT;

            if (is_numeric($default)) {
                $defaultDefinition = ' DEFAULT ' . $default;
            } elseif (
                preg_match(
                    '/^(CURRENT_TIMESTAMP(?:\(\d+\))?)$/i',
                    $default
                )
            ) {
                $defaultDefinition = ' DEFAULT ' . $default;
            } else {
                $quotedDefault = DB::getPdo()->quote($default);

                $defaultDefinition = ' DEFAULT ' . $quotedDefault;
            }
        }

        // Preserve the column comment.
        $commentDefinition = '';

        if ($metadata->COLUMN_COMMENT !== '') {
            $comment = DB::getPdo()->quote(
                $metadata->COLUMN_COMMENT
            );

            $commentDefinition = ' COMMENT ' . $comment;
        }

        /*
         * DEFAULT_GENERATED is MySQL metadata, not an ALTER
         * TABLE attribute. Remove it, but preserve other EXTRA
         * attributes such as ON UPDATE CURRENT_TIMESTAMP.
         */
        $extra = trim($metadata->EXTRA ?? '');

        $extra = preg_replace(
            '/\bDEFAULT_GENERATED\b/i',
            '',
            $extra
        );

        $extra = trim(preg_replace('/\s+/', ' ', $extra));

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
