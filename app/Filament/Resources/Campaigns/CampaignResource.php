<?php

namespace App\Filament\Resources\Campaigns;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\Course;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;

class CampaignResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?string $navigationLabel = 'Email campaigns';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('subject')->required()->maxLength(150),
            TextInput::make('heading')->required()->maxLength(150)->helperText('The large line at the top of the email.'),
            Textarea::make('body')->label('Message')->required()->rows(7)->helperText('Leave an empty line between paragraphs. The greeting and the unsubscribe link are added for you.'),
            Select::make('course_ids')->label('Programmes to show')->multiple()->searchable()->maxItems(8)->options(fn () => Course::published()->orderBy('title')->pluck('title', 'id')),
            CheckboxList::make('audiences')->label('Send to')->options(Campaign::AUDIENCES)->required(),
            TextInput::make('per_hour')->label('Emails per hour')->numeric()->integer()->minValue(10)->maxValue(5000)->default(200)->required()
                ->helperText('Hosting companies limit how many emails a website may send per hour. Ask yours before raising this.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['recipients', 'recipients as sent_count' => fn ($q) => $q->where('status', 'sent'), 'recipients as failed_count' => fn ($q) => $q->where('status', 'failed')]))
            ->columns([
                TextColumn::make('subject')->searchable()->weight('semibold')->wrap(),
                TextColumn::make('status')->badge()->state(fn (Campaign $r) => $r->status === 'draft' ? 'Draft' : ($r->recipients()->where('status', 'queued')->exists() ? 'Sending' : 'Sent'))
                    ->color(fn ($state) => ['Draft' => 'gray', 'Sending' => 'warning', 'Sent' => 'success'][$state]),
                TextColumn::make('sent_count')->label('Sent')->state(fn (Campaign $r) => $r->status === 'draft' ? '—' : $r->sent_count.' of '.$r->recipients_count.($r->failed_count ? ', '.$r->failed_count.' failed' : '')),
                TextColumn::make('sent_at')->label('Started')->dateTime('j M Y, H:i')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('test')->label('Send me a test')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                    ->action(function (Campaign $r) {
                        $me = auth()->user();
                        Mail::to($me->email)->send(new CampaignMail($r, $me->email, $me->first_name));
                        Notification::make()->title('Test sent to '.$me->email)->success()->send();
                    }),
                Action::make('send')->icon(Heroicon::OutlinedMegaphone)->color('success')->requiresConfirmation()
                    ->visible(fn (Campaign $r) => $r->status === 'draft')
                    ->modalHeading(fn (Campaign $r) => 'Send to '.$r->audience()->count().' people?')
                    ->modalDescription(fn (Campaign $r) => 'Only people who agreed to marketing are included. At '.$r->per_hour.' an hour this takes about '.max(1, (int) ceil($r->audience()->count() / $r->per_hour)).' hour(s). It cannot be undone.')
                    ->action(function (Campaign $r) {
                        if (! Campaign::canSend()) {
                            Notification::make()->title('Not sent: the scheduled task is not running')
                                ->body(Campaign::CRON_HELP)
                                ->danger()->persistent()->send();

                            return;
                        }
                        // Only the first click counts
                        if (! Campaign::whereKey($r->id)->where('status', 'draft')->update(['status' => 'sending', 'sent_at' => now()])) {
                            return;
                        }
                        $people = $r->audience();
                        foreach ($people->chunk(500) as $chunk) {
                            $r->recipients()->insert($chunk->map(fn ($name, $email) => ['campaign_id' => $r->id, 'email' => $email, 'first_name' => $name, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()])->values()->all());
                        }
                        $i = $people->count();
                        Notification::make()->title($i.' emails are on their way')->success()->send();
                    }),
                EditAction::make()->visible(fn (Campaign $r) => $r->status === 'draft'),
                DeleteAction::make()->visible(fn (Campaign $r) => $r->status === 'draft'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCampaigns::route('/')];
    }
}
