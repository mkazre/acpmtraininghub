<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\Quiz;
use App\Services\LearnDashAnswers;
use App\Services\QuizGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearnDashAnswersTest extends TestCase
{
    use RefreshDatabase;

    /** The way LearnDash stores it: serialised objects with protected properties. */
    private function data(array $options): string
    {
        $s = 'a:'.count($options).':{';
        foreach (array_values($options) as $i => [$text, $correct]) {
            $s .= "i:$i;O:27:\"WpProQuiz_Model_AnswerTypes\":4:{s:10:\"\0*\0_answer\";s:".strlen($text).":\"$text\";s:8:\"\0*\0_html\";b:0;s:10:\"\0*\0_points\";i:1;s:11:\"\0*\0_correct\";b:".(int) $correct.';}';
        }

        return $s.'}';
    }

    private function sql(string $s): string
    {
        return "'".strtr($s, ['\\' => '\\\\', "\0" => '\\0', "'" => "\\'", "\n" => '\\n', "\r" => '\\r', '"' => '\\"'])."'";
    }

    private function question(Quiz $quiz, int $pro): Question
    {
        return Question::create(['quiz_id' => $quiz->id, 'type' => 'single', 'prompt' => 'Q', 'wp_pro_id' => $pro, 'sort' => $pro]);
    }

    public function test_answers_are_matched_from_an_sql_export_and_can_be_repeated(): void
    {
        $quiz = Quiz::create(['title' => 'CIC', 'slug' => 'cic']);
        [$a, $b, $c, $d] = array_map(fn ($n) => $this->question($quiz, $n)->fresh(), [1, 2, 3, 4]);
        $yes = $this->data([['Yes', true], ['No', false]]);
        $odd = $this->data([["It's a \"risk\"; (a, b);\r\nnext\\line", true], ['Né', false], ['Third', true]]);
        $cols = '(`id`, `points`, `correct_msg`, `incorrect_msg`, `correct_same_text`, `answer_type`, `answer_data`)';
        $sql = "-- dump\nCREATE TABLE `wp_x` (\n  `a` int\n);\nINSERT INTO `wp_learndash_pro_quiz_question` $cols VALUES\n"
            ."(1, 1, '<p>Well done</p>', '', 1, 'single', {$this->sql($yes)}),\n(2, 2, '', NULL, 0, 'multiple', {$this->sql($odd)});\n"
            ."INSERT INTO `wp_learndash_pro_quiz_question` $cols VALUES\n(3, 1, '', '', 0, 'single', 0x".bin2hex($yes)."),\n(4, 1, '', '', 0, 'single', {$this->sql($this->data([['None marked', false]]))}),\n(99, 1, '', '', 0, 'single', {$this->sql($yes)});\n";
        $file = tempnam(sys_get_temp_dir(), 'sql');
        foreach (['plain', 'gz'] as $round => $kind) {
            file_put_contents($file, $kind === 'gz' ? gzencode($sql) : $sql);
            $r = app(LearnDashAnswers::class)->import($file);
            $this->assertSame([5, $round ? 0 : 3, $round ? 3 : 0, 1, 1, 1], [$r['rows'], $r['added'], $r['existing'], $r['unmatched'], count($r['manual']), $r['missing']]);
        }
        unlink($file);

        $this->assertSame([['Yes', true], ['No', false]], $a->answers->map(fn ($x) => [$x->text, $x->is_correct])->all());
        $this->assertSame('Well done', $a->fresh()->incorrect_feedback);
        $this->assertSame("It's a \"risk\"; (a, b);\r\nnext\\line", $b->answers[0]->text);
        $this->assertSame('multiple', $b->fresh()->type);
        $this->assertCount(2, $c->answers);
        $this->assertCount(0, $d->answers);
        $this->assertTrue(app(QuizGrader::class)->grade($a, (string) $a->answers[0]->id)[0]);
        $this->assertFalse(app(QuizGrader::class)->grade($a, (string) $a->answers[1]->id)[0]);
    }
}
