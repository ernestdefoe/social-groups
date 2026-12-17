<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/**
 * MATCH … AGAINST needs a FULLTEXT index over exactly the columns it reads.
 * MySQL and MariaDB only: PostgreSQL matches with to_tsvector and SQLite falls
 * back to LIKE, as core's own search does. Index names are left to Laravel so
 * two installs sharing one database never collide.
 */
$mysql = fn (Builder $schema) => in_array($schema->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

return [
    'up' => function (Builder $schema) use ($mysql) {
        if (! $mysql($schema)) {
            return;
        }

        $schema->table('social_groups', fn (Blueprint $table) => $table->fullText(['name', 'description']));
        $schema->table('social_group_discussions', fn (Blueprint $table) => $table->fullText(['title']));
        $schema->table('social_group_posts', fn (Blueprint $table) => $table->fullText(['content']));
    },
    'down' => function (Builder $schema) use ($mysql) {
        if (! $mysql($schema)) {
            return;
        }

        $schema->table('social_groups', fn (Blueprint $table) => $table->dropFullText(['name', 'description']));
        $schema->table('social_group_discussions', fn (Blueprint $table) => $table->dropFullText(['title']));
        $schema->table('social_group_posts', fn (Blueprint $table) => $table->dropFullText(['content']));
    },
];
