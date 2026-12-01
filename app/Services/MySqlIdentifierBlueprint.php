<?php

namespace App\Services;

use Illuminate\Database\Schema\Blueprint;

/**
 * Shortens generated index and foreign key names that exceed the 64-character identifier limit of MySQL and MariaDB.
 * Other databases keep the framework's names, so migrations that were already applied on SQLite still match.
 */
class MySqlIdentifierBlueprint extends Blueprint
{
    public const MAX_IDENTIFIER_LENGTH = 64;

    private const HASH_LENGTH = 8;

    /**
     * @param  string  $type
     * @param  array<int, string>  $columns
     */
    protected function createIndexName($type, array $columns): string
    {
        $name = parent::createIndexName($type, $columns);

        if (strlen($name) <= self::MAX_IDENTIFIER_LENGTH
            || ! in_array($this->connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $name;
        }

        $prefix = substr($name, 0, self::MAX_IDENTIFIER_LENGTH - self::HASH_LENGTH - 1);

        return rtrim($prefix, '_').'_'.substr(sha1($name), 0, self::HASH_LENGTH);
    }
}
