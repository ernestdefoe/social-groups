<?php

namespace ErnestDefoe\SocialGroups\Tests\integration;

/**
 * 🚨 MySQL and MariaDB FULLTEXT indexes see committed rows only, and the
 * harness wraps each test in a transaction. A test that searches commits its
 * seed there and removes it again in tearDown(), narrowly: only what
 * seedGroups() and the tests insert, never a whole core table.
 */
trait CommitsForFulltext
{
    private bool $committed = false;

    protected function commitForFulltext(): void
    {
        if (in_array($this->database()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->database()->commit();
            $this->database()->beginTransaction();
            $this->committed = true;
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if (! $this->committed) {
            return;
        }

        $db = $this->database();
        foreach ([
            'notifications' => ['type', 'like', 'socialGroup%'],
            'social_group_articles' => ['id', '>', 0],
            'social_group_post_reactions' => ['post_id', '>', 0],
            'social_group_posts' => ['id', '>', 0],
            'social_group_discussions' => ['id', '>', 0],
            'social_group_members' => ['id', '>', 0],
            'social_groups' => ['id', '>', 0],
            'group_user' => ['group_id', 5],
            'group_permission' => ['group_id', 5],
            'groups' => ['id', 5],
            'users' => ['id', '>', 1],
            'settings' => ['key', 'like', 'ernestdefoe-social-groups.%'],
        ] as $table => $where) {
            $db->table($table)->where(...$where)->delete();
        }
    }
}
