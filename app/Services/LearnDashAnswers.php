<?php

namespace App\Services;

use App\Models\Question;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Adds the quiz answers that WordPress exports leave out. LearnDash keeps them in the table
 * {prefix}learndash_pro_quiz_question. This reads them from the old site's database when that site is
 * on the same server, or from an SQL export (one table or a full backup, plain or .gz), and matches
 * each row to an imported question by questions.wp_pro_id.
 */
class LearnDashAnswers
{
    private const TABLE = '`?\w*pro_quiz_question`?';

    /**
     * Questions that already have answers are left alone, so this can be repeated safely.
     *
     * @return array{rows: int, added: int, existing: int, unmatched: int, manual: list<string>, missing: int}
     */
    public function import(?string $file = null): array
    {
        $out = ['rows' => 0, 'added' => 0, 'existing' => 0, 'unmatched' => 0, 'manual' => [], 'missing' => 0];

        $rows = $file ? $this->rows($file) : $this->oldSiteRows(dirname(base_path()));

        DB::transaction(function () use ($rows, &$out) {
            foreach ($rows as $row) {
                $out['rows']++;
                $questions = Question::with('quiz')->withCount('answers')->where('wp_pro_id', (int) ($row['id'] ?? 0))->get();
                if ($questions->isEmpty()) {
                    $out['unmatched']++;
                }
                foreach ($questions as $question) {
                    if ($question->answers_count || $question->type === 'essay') {
                        $out['existing']++;

                        continue;
                    }
                    $this->add($question, $row) ? $out['added']++ : $out['manual'][] = ($question->quiz?->title ?? 'Quiz').', question '.$question->sort;
                }
            }
        });
        $out['missing'] = Question::whereNotNull('wp_pro_id')->where('type', '!=', 'essay')->doesntHave('answers')->count();

        return $out;
    }

    private function add(Question $question, array $row): bool
    {
        $options = $this->options((string) ($row['answer_data'] ?? ''));
        $type = ['single' => 'single', 'multiple' => 'multiple', 'free_answer' => 'free_text'][$row['answer_type'] ?? ''] ?? null;
        if (! $type || ! $options) {
            return false;
        }

        if ($type === 'free_text') { // one accepted answer per line
            $options = collect($options)->flatMap(fn ($o) => preg_split('/\R/', $o['text']))->map(fn ($t) => ['text' => trim($t), 'correct' => true])->filter(fn ($o) => $o['text'] !== '')->values()->all();
        }
        if (! collect($options)->contains('correct', true)) {
            return false;
        }

        foreach ($options as $i => $o) {
            $question->answers()->create(['text' => $o['text'], 'is_correct' => $o['correct'], 'sort' => $i + 1]);
        }
        $right = $this->plain($row['correct_msg'] ?? '');
        $wrong = ! empty($row['correct_same_text']) ? $right : $this->plain($row['incorrect_msg'] ?? '');
        $question->update([
            'type' => $type,
            'points' => (float) ($row['points'] ?? 0) ?: $question->points,
            'correct_feedback' => $question->correct_feedback ?: ($right ?: null),
            'incorrect_feedback' => $question->incorrect_feedback ?: ($wrong ?: null),
        ]);

        return true;
    }

    /** @return list<array{text: string, correct: bool}> */
    private function options(string $data): array
    {
        $items = @unserialize($data, ['allowed_classes' => false]);
        $out = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $values = [];
            foreach ((array) $item as $key => $value) {
                $values[preg_replace('/^.*\0_?|^_/s', '', (string) $key)] = $value; // "\0*\0_answer" => "answer"
            }
            $text = (string) ($values['answer'] ?? '');
            $text = ! empty($values['html']) ? $this->plain($text) : trim($text);
            if ($text !== '') {
                $out[] = ['text' => $text, 'correct' => ! empty($values['correct'])];
            }
        }

        return $out;
    }

    private function plain(?string $html): string
    {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Reads the table with the old site's own settings. wp-config.php is only searched for its
     * database lines, never run, and nothing is written to the old database.
     *
     * @return list<array<string, mixed>>
     */
    private function oldSiteRows(string $home): array
    {
        $configs = array_merge(glob($home.'/*/wp-config.php') ?: [], glob($home.'/*/*/wp-config.php') ?: []);
        usort($configs, fn ($a, $b) => str_contains($b, '/old.') <=> str_contains($a, '/old.'));
        $known = Question::whereNotNull('wp_pro_id')->pluck('wp_pro_id')->flip();

        foreach ($configs as $config) {
            $source = (string) @file_get_contents($config);
            $get = fn (string $name) => preg_match('/^\s*define\(\s*([\'"])'.$name.'\1\s*,\s*([\'"])(.*?)\2\s*\)/m', $source, $m) ? stripslashes($m[3]) : '';
            $prefix = preg_match('/^\s*\$table_prefix\s*=\s*[\'"](\w+)[\'"]/m', $source, $m) ? $m[1] : 'wp_';
            [$host, $port] = explode(':', $get('DB_HOST') ?: 'localhost', 2) + [1 => ''];
            $server = 'host='.$host.($port === '' ? '' : (ctype_digit($port) ? ';port='.$port : ';unix_socket='.$port));
            try {
                $db = new \PDO('mysql:'.$server.';dbname='.$get('DB_NAME').';charset='.($get('DB_CHARSET') ?: 'utf8mb4'), $get('DB_USER'), $get('DB_PASSWORD'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 10]);
                foreach (['learndash_pro_quiz_question', 'wp_pro_quiz_question'] as $table) {
                    if (! $db->query('SHOW TABLES LIKE '.$db->quote(addcslashes($prefix.$table, '_%')))->fetch()) {
                        continue;
                    }
                    $rows = $db->query('SELECT * FROM `'.$prefix.$table.'`')->fetchAll(\PDO::FETCH_ASSOC);
                    if (collect($rows)->contains(fn ($r) => $known->has((int) $r['id']))) { // the site these courses came from
                        return $rows;
                    }
                }
            } catch (\PDOException $e) {
                logger()->warning('Old site answers: '.basename(dirname($config)).' could not be read (code '.$e->getCode().').');
            }
        }

        throw new \RuntimeException('The old site\'s answers could not be found on this server. Upload a backup of its database instead.');
    }

    /** Streams the file, so a backup of the whole database works as well. */
    private function rows(string $file): Generator
    {
        $in = gzopen($file, 'rb'); // also reads files that are not compressed
        if (! $in) {
            throw new \RuntimeException('The file could not be opened.');
        }
        $columns = [];
        $inCreate = false;
        $sql = null;
        try {
            while (($line = gzgets($in)) !== false) {
                if ($sql === null) {
                    if (preg_match('/^\s*CREATE TABLE (IF NOT EXISTS )?'.self::TABLE.'\s*\(/i', $line)) {
                        $inCreate = true;
                        $columns = [];
                    } elseif ($inCreate) {
                        preg_match('/^\s*`(\w+)`/', $line, $m) ? $columns[] = $m[1] : $inCreate = false;
                    }
                    if (! preg_match('/^\s*INSERT (IGNORE )?INTO '.self::TABLE.'[\s(]/i', $line)) {
                        continue;
                    }
                    $sql = '';
                }
                $sql .= $line;
                // Line breaks inside values are escaped, so this is the real end of the statement
                if (str_ends_with(rtrim($line), ');')) {
                    yield from $this->parse($sql, $columns);
                    $sql = null;
                }
            }
            if ($sql !== null) {
                throw new \RuntimeException('The file stops in the middle of the answers. Export it again.');
            }
        } finally {
            gzclose($in);
        }
    }

    private function parse(string $sql, array $columns): Generator
    {
        if (! preg_match('/^\s*INSERT (?:IGNORE )?INTO '.self::TABLE.'\s*(?:\(([^)]*)\))?\s*VALUES\s*/i', $sql, $m)) {
            return;
        }
        if (! empty($m[1])) {
            $columns = array_map(fn ($c) => trim($c, " `\r\n\t"), explode(',', $m[1]));
        }
        $escapes = ['0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a", 'b' => "\x08"];
        $row = null;
        for ($i = strlen($m[0]), $len = strlen($sql); $i < $len;) {
            $c = $sql[$i];
            if ($row === null) {
                if ($c === '(') {
                    $row = [];
                }
                $i++;
            } elseif ($c === "'") {
                $value = '';
                for ($i++; $i < $len;) {
                    $n = strcspn($sql, "'\\", $i);
                    $value .= substr($sql, $i, $n);
                    $i += $n;
                    $next = $sql[$i + 1] ?? '';
                    if (($sql[$i] ?? '') === '\\') {
                        $value .= $escapes[$next] ?? $next;
                        $i += 2;
                    } elseif ($next === "'") {
                        $value .= "'";
                        $i += 2;
                    } else {
                        $i++;
                        break;
                    }
                }
                $row[] = $value;
            } elseif ($c === ')') {
                if (count($row) !== count($columns)) {
                    throw new \RuntimeException('The export has an unexpected layout.');
                }
                yield array_combine($columns, $row);
                $row = null;
                $i++;
            } elseif ($c === ',' || ctype_space($c)) {
                $i++;
            } else { // number, NULL, 0x… or a prefix such as _binary
                $n = strcspn($sql, ",)' \r\n", $i);
                $word = substr($sql, $i, $n);
                $i += $n;
                if (! str_starts_with($word, '_')) {
                    $row[] = strcasecmp($word, 'NULL') === 0 ? null : (preg_match('/^0x([0-9a-f]+)$/i', $word, $h) ? hex2bin($h[1]) : $word);
                }
            }
        }
    }
}
