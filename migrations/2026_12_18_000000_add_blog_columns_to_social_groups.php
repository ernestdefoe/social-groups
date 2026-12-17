<?php

use Flarum\Database\Migration;

/**
 * A group is a feed of posts (`group`) or a blog of articles (`blog`). The
 * other three are a blog's own settings: who publishes, whether new articles
 * take comments, and the line under its name.
 */
return Migration::addColumns('social_groups', [
    'kind' => ['string', 'length' => 10, 'default' => 'group'],
    'publish_mode' => ['string', 'length' => 20, 'default' => 'editors'],
    'comments_default' => ['boolean', 'default' => true],
    'tagline' => ['string', 'length' => 150, 'nullable' => true],
]);
