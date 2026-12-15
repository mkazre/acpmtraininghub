<?php

namespace App\Filament\Resources\Quizzes\Pages;

use App\Filament\Resources\Quizzes\QuizResource;
use App\Models\Question;
use App\Services\LearnDashAnswers;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

class ListQuizzes extends ListRecords
{
    protected static string $resource = QuizResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->importAnswers(), CreateAction::make()];
    }

    /** Only there while questions imported from the old site still have no answers. */
    protected function importAnswers(): Action
    {
        return Action::make('importAnswers')->label('Import old answers')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
            ->visible(fn () => auth()->user()->hasRole('admin') && Question::whereNotNull('wp_pro_id')->where('type', '!=', 'essay')->doesntHave('answers')->exists())
            ->modalHeading('Import quiz answers from the old site')
            ->modalDescription('The answers are read directly from the old site on this server. Nothing on the old site changes, and questions that already have answers are left as they are.')
            ->modalSubmitActionLabel('Import answers')
            ->schema([
                FileUpload::make('file')->label('Database backup (leave empty)')->helperText('Only needed if the old site cannot be read: cPanel → Backup → download the old site\'s MySQL database (.sql.gz).')->storeFiles(false)->maxSize(51200)
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if ($value instanceof UploadedFile && ! preg_match('/\.(sql|gz)$/i', $value->getClientOriginalName())) {
                            $fail('Upload a .sql or .sql.gz file.');
                        }
                    }),
            ])
            ->action(function (array $data) {
                $file = $data['file'] ?? null;
                try {
                    $r = app(LearnDashAnswers::class)->import($file?->getRealPath());
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->danger()->persistent()->title('Nothing was imported')->body($e instanceof \RuntimeException && ! $e instanceof \PDOException ? $e->getMessage() : 'The file could not be read.')->send();

                    return;
                } finally {
                    $file?->delete(); // it contains the answers
                }
                if (! $r['rows']) {
                    Notification::make()->danger()->persistent()->title('No quiz answers in this file')->body('Use a backup of the old WordPress database.')->send();

                    return;
                }
                $body = 'Questions still without answers: '.$r['missing'].'.';
                if ($r['manual']) {
                    $body .= ' Please add these by hand: '.implode('; ', array_slice($r['manual'], 0, 15)).(count($r['manual']) > 15 ? ' and '.(count($r['manual']) - 15).' more' : '').'.';
                }
                Notification::make()->title('Answers added to '.$r['added'].' questions')->body($body)->persistent()->status($r['missing'] ? 'warning' : 'success')->send();
            });
    }
}
