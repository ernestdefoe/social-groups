<?php

namespace ErnestDefoe\SocialGroups\Search;

use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Word-prefix matching for the forum-wide search, the way core searches
 * discussions: MATCH … AGAINST on MySQL and MariaDB (FULLTEXT indexes added
 * by this extension), to_tsvector on PostgreSQL, and LIKE only where core
 * uses it too (SQLite, and CJK mode, which fulltext tokenisers cannot split).
 */
class GroupFulltext
{
    /** Search terms past this many words are dropped. */
    public const MAX_WORDS = 8;

    /**
     * InnoDB's default stopwords and its minimum token size: such a word is
     * never indexed, so a required `+about*` would match nothing at all.
     */
    private const INNODB_STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    private const INNODB_MIN_TOKEN = 3;

    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    /**
     * The words of a query: letters, digits, marks and underscores only, so
     * nothing reaches a boolean-mode or tsquery operator.
     *
     * @return list<string>
     */
    public function words(string $term): array
    {
        $words = preg_split('/[^\p{L}\p{N}\p{M}_]+/u', mb_strtolower($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * Adds "every word, as a prefix, appears in these columns" to the query.
     * The columns are qualified (`table.column`) and, on MySQL, exactly the
     * set one FULLTEXT index covers.
     *
     * Raw SQL because the builder's whereFullText() has no prefix match on
     * PostgreSQL (plainto_tsquery) and no boolean `+word*` on MySQL, and
     * as-you-type search needs both. Column names go through the grammar, so
     * table prefixes hold; the words are bound, never spliced.
     *
     * @param list<string> $columns
     * @param list<string> $words
     */
    public function match(Builder $base, array $columns, array $words, string $boolean = 'and'): void
    {
        $grammar = $base->getGrammar();
        $wrapped = array_map(fn (string $column) => $grammar->wrap($column), $columns);

        if ($this->settings->get('search_cjk_mode')) {
            $this->like($base, $columns, $words, $boolean);

            return;
        }

        switch ($base->getConnection()->getDriverName()) {
            case 'mysql':
            case 'mariadb':
                $words = array_values(array_filter($words, fn (string $word) => mb_strlen($word) >= self::INNODB_MIN_TOKEN && ! in_array($word, self::INNODB_STOPWORDS, true)));
                if ($words === []) {
                    $base->whereIn(strstr($columns[0], '.', true).'.id', [], $boolean);

                    return;
                }

                $against = implode(' ', array_map(fn (string $word) => '+'.$word.'*', $words));
                $base->whereRaw('MATCH('.implode(', ', $wrapped).') AGAINST (? IN BOOLEAN MODE)', [$against], $boolean);

                return;

            case 'pgsql':
                $config = (string) $this->settings->get('pgsql_search_configuration');
                $document = implode(" || ' ' || ", array_map(fn (string $column) => "coalesce($column, '')", $wrapped));
                $tsquery = implode(' & ', array_map(fn (string $word) => $word.':*', $words));
                $base->whereRaw("to_tsvector(?::regconfig, $document) @@ to_tsquery(?::regconfig, ?)", [$config, $config, $tsquery], $boolean);

                return;

            default:
                $this->like($base, $columns, $words, $boolean);
        }
    }

    /**
     * Threads whose title or any post matches every word. No words, no
     * threads.
     *
     * @param EloquentBuilder<\ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion> $threads
     * @param list<string> $words
     */
    public function threads(EloquentBuilder $threads, array $words): void
    {
        if ($words === []) {
            $threads->whereIn('social_group_discussions.id', []);

            return;
        }

        $threads->where(function (EloquentBuilder $q) use ($words) {
            $this->match($q->getQuery(), ['social_group_discussions.title'], $words);
            $q->orWhereExists(function (Builder $posts) use ($words) {
                $posts->selectRaw('1')
                    ->from('social_group_posts')
                    ->whereColumn('social_group_posts.discussion_id', 'social_group_discussions.id');
                $this->match($posts, ['social_group_posts.content'], $words);
            });
        });
    }

    /**
     * Core's own fallback, for the same two cases (SQLite has no fulltext
     * index here, and CJK text has no word boundaries to index): a substring
     * match per word, escaped so `%` and `_` stay literal.
     *
     * @param list<string> $columns
     * @param list<string> $words
     */
    private function like(Builder $query, array $columns, array $words, string $boolean): void
    {
        $query->where(function (Builder $all) use ($columns, $words) {
            foreach ($words as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $all->where(function (Builder $any) use ($columns, $like) {
                    foreach ($columns as $column) {
                        $any->orWhere($column, 'like', $like);
                    }
                });
            }
        }, null, null, $boolean);
    }
}
