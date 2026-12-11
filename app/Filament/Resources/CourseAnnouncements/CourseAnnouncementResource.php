<?php

namespace App\Filament\Resources\CourseAnnouncements;

use App\Filament\Resources\CourseAnnouncements\Pages\ManageCourseAnnouncements;
use App\Models\CourseAnnouncement;
use App\Models\User;
use App\Notifications\LmsNotification;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CourseAnnouncementResource extends Resource
{
    protected static ?string $model = CourseAnnouncement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?string $navigationLabel = 'Announcements';

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('course_id')->relationship('course', 'title')->searchable()->preload()->required(),
            TextInput::make('title')->required(),
            RichEditor::make('body')->required()->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList']),
            Toggle::make('email_learners')->label('Also email enrolled learners')->default(true),
        ]);
    }

    public static function send(CourseAnnouncement $a): int
    {
        $users = User::whereHas('enrolments', fn ($query) => $query->where('course_id', $a->course_id))->get();
        foreach ($users as $u) {
            $u->notify(new LmsNotification('announcement', [
                'subject' => $a->course->title.': '.$a->title,
                'heading' => $a->title,
                'lines' => [trim(strip_tags(str_replace(['</p>', '<br>'], "\n", $a->body)))],
                'action' => ['Open programme', route('courses.show', $a->course)],
            ]));
        }
        $a->update(['sent_at' => now()]);

        return $users->count();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('course'))
            ->columns([
                TextColumn::make('title')->weight('semibold')->description(fn ($record) => $record->course?->title),
                TextColumn::make('sent_at')->label('Emailed')->dateTime('j M Y H:i')->placeholder('Not emailed'),
                TextColumn::make('created_at')->since(),
            ])
            ->recordActions([
                Action::make('send')->label('Email learners')->icon(Heroicon::OutlinedPaperAirplane)->requiresConfirmation()
                    ->action(fn (CourseAnnouncement $r) => Notification::make()->title('Sent to '.static::send($r).' learners')->success()->send()),
                EditAction::make(), DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCourseAnnouncements::route('/')];
    }
}
