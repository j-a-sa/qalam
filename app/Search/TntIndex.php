<?php

declare(strict_types=1);

namespace App\Search;

use Illuminate\Support\Facades\File;
use PDO;
use TeamTNT\TNTSearch\Stemmer\NoStemmer;
use TeamTNT\TNTSearch\TNTSearch;
use TeamTNT\TNTSearch\Tokenizer\Tokenizer;

/**
 * The local index: an SQLite file under storage/app/search, kept by TNTSearch. Documents arrive
 * already analyzed, so TNTSearch only splits on spaces and never stems again. A rebuild writes a
 * second file and swaps it in at the end, so searches keep working while it runs.
 */
class TntIndex
{
    public const NAME = 'posts.index';

    public const BUILDING = 'posts.index.building';

    private const FIELDS = ['title', 'excerpt', 'tags', 'body'];

    /** @var array<string, TNTSearch> */
    private array $open = [];

    public function directory(): string
    {
        return rtrim((string) config('qalam.search.path'), '/\\');
    }

    public function exists(string $name = self::NAME): bool
    {
        return is_file($this->directory().DIRECTORY_SEPARATOR.$name);
    }

    public function create(string $name = self::BUILDING): void
    {
        $this->close($name);
        File::ensureDirectoryExists($this->directory());

        $tnt = $this->tnt();
        $tnt->setDatabaseHandle(new PDO('sqlite::memory:'));
        $indexer = $tnt->createIndex($name, true);
        $indexer->setPrimaryKey('id');
    }

    public function finishBuilding(): void
    {
        $this->close(self::BUILDING);
        $this->close(self::NAME);

        $directory = $this->directory().DIRECTORY_SEPARATOR;

        foreach (['-wal', '-shm'] as $suffix) {
            @unlink($directory.self::NAME.$suffix);
        }

        if (is_file($directory.self::BUILDING)) {
            @unlink($directory.self::NAME);
            rename($directory.self::BUILDING, $directory.self::NAME);
        }

        foreach (['-wal', '-shm'] as $suffix) {
            @unlink($directory.self::BUILDING.$suffix);
        }
    }

    public function drop(): void
    {
        foreach ([self::NAME, self::BUILDING] as $name) {
            $this->close($name);

            foreach (['', '-wal', '-shm'] as $suffix) {
                @unlink($this->directory().DIRECTORY_SEPARATOR.$name.$suffix);
            }
        }
    }

    /** @param  array<string, mixed>  $document */
    public function put(array $document, ?string $name = null): void
    {
        foreach ($name !== null ? [$name] : $this->writable() as $index) {
            $indexer = $this->select($index)->getIndex();
            $indexer->setPrimaryKey('id');
            $indexer->update($document['id'], ['id' => $document['id']] + array_intersect_key($document, array_flip(self::FIELDS)));
        }
    }

    public function remove(int|string $id): void
    {
        foreach ($this->writable() as $index) {
            $this->select($index)->getIndex()->delete($id);
        }
    }

    /**
     * Documents matching each term exactly, as a word beginning (three letters or more) or, when a
     * term matches nothing, within a typo or two.
     *
     * @param  list<string>  $terms
     * @return array<int, array{score: float, coverage: float}>
     */
    public function search(array $terms, int $limit): array
    {
        if ($terms === [] || ! $this->exists()) {
            return [];
        }

        $pdo = $this->select(self::NAME)->engine->index;
        $info = $pdo->query("SELECT value FROM info WHERE key = 'total_documents'");
        $total = max(1, (int) $info->fetchColumn());
        $info->closeCursor();
        $scores = [];
        $matched = [];

        foreach ($terms as $term) {
            $words = $this->words($pdo, $term);

            if ($words === []) {
                continue;
            }

            $documents = max(1, max(array_column($words, 'num_docs')));
            $idf = log(1 + $total / $documents);
            $weights = array_column($words, 'weight', 'id');
            $placeholders = implode(',', array_fill(0, count($weights), '?'));
            $statement = $pdo->prepare("SELECT doc_id, term_id, hit_count FROM doclist WHERE term_id IN ({$placeholders}) ORDER BY hit_count DESC LIMIT 5000");
            $statement->execute(array_keys($weights));
            $best = [];

            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $hits = (int) $row['hit_count'];
                $score = $idf * $weights[$row['term_id']] * (2 * $hits) / ($hits + 1);
                $best[$row['doc_id']] = max($best[$row['doc_id']] ?? 0, $score);
            }

            foreach ($best as $doc => $score) {
                $scores[$doc] = ($scores[$doc] ?? 0) + $score;
                $matched[$doc] = ($matched[$doc] ?? 0) + 1;
            }
        }

        $results = [];

        foreach ($scores as $doc => $score) {
            $results[(int) $doc] = ['score' => (float) $score, 'coverage' => $matched[$doc] / count($terms)];
        }

        uasort($results, fn (array $a, array $b) => [$b['coverage'], $b['score']] <=> [$a['coverage'], $a['score']]);

        return array_slice($results, 0, $limit, true);
    }

    /**
     * Index words for a term with a weight: exact 1, word beginnings 0.7, typos 0.5 or 0.35.
     *
     * @return list<array{id: int, num_docs: int, weight: float}>
     */
    private function words(PDO $pdo, string $term): array
    {
        $exact = $pdo->prepare('SELECT id, num_docs FROM wordlist WHERE term = ?');
        $exact->execute([$term]);
        $words = array_map(fn (array $w) => ['id' => (int) $w['id'], 'num_docs' => (int) $w['num_docs'], 'weight' => 1.0], $exact->fetchAll(PDO::FETCH_ASSOC));

        if (mb_strlen($term) >= 3) {
            $prefix = $pdo->prepare('SELECT id, num_docs FROM wordlist WHERE term LIKE ? AND term <> ? ORDER BY num_docs DESC LIMIT 20');
            $prefix->execute([$term.'%', $term]);

            foreach ($prefix->fetchAll(PDO::FETCH_ASSOC) as $w) {
                $words[] = ['id' => (int) $w['id'], 'num_docs' => (int) $w['num_docs'], 'weight' => 0.7];
            }
        }

        if ($words !== [] || ($typos = Analyzer::allowedTypos($term)) === 0) {
            return $words;
        }

        $length = mb_strlen($term);
        $fuzzy = $pdo->prepare('SELECT id, term, num_docs FROM wordlist WHERE (term LIKE ? OR term LIKE ?) AND length(term) BETWEEN ? AND ? LIMIT 400');
        $fuzzy->bindValue(1, mb_substr($term, 0, 1).'%');
        $fuzzy->bindValue(2, '_'.mb_substr($term, 1, 1).'%');
        $fuzzy->bindValue(3, $length - $typos, PDO::PARAM_INT);
        $fuzzy->bindValue(4, $length + $typos, PDO::PARAM_INT);
        $fuzzy->execute();

        foreach ($fuzzy->fetchAll(PDO::FETCH_ASSOC) as $w) {
            $distance = Analyzer::distance($term, (string) $w['term']);

            if ($distance <= $typos) {
                $words[] = ['id' => (int) $w['id'], 'num_docs' => (int) $w['num_docs'], 'weight' => $distance === 1 ? 0.5 : 0.35];
            }
        }

        return $words;
    }

    /** @return list<string> */
    private function writable(): array
    {
        return array_values(array_filter([self::NAME, self::BUILDING], fn (string $name) => $this->exists($name)));
    }

    private function select(string $name): TNTSearch
    {
        if (! isset($this->open[$name])) {
            $tnt = $this->tnt();
            $tnt->selectIndex($name);
            $tnt->engine->index->setAttribute(PDO::ATTR_TIMEOUT, 5);
            $this->open[$name] = $tnt;
        }

        return $this->open[$name];
    }

    private function close(string $name): void
    {
        unset($this->open[$name]);
        gc_collect_cycles();
    }

    private function tnt(): TNTSearch
    {
        $tnt = new TNTSearch;
        $tnt->loadConfig([
            'storage' => $this->directory(),
            'driver' => 'sqlite',
            'database' => ':memory:',
            'stemmer' => NoStemmer::class,
            'tokenizer' => Tokenizer::class,
            'wal' => false,
        ]);

        return $tnt;
    }
}
