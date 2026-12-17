<?php

use Flarum\Database\Migration;

/**
 * Whether the thread's title was written by its author (shown as a heading)
 * or taken from the first words of the post (kept only for links and meta).
 */
return Migration::addColumns('social_group_discussions', [
    'has_heading' => ['boolean', 'default' => false],
]);
