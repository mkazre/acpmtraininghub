<?php

namespace App\Filament\Support;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\User;
use App\Services\AccessService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** "Which programmes may this person take?", the same questions wherever staff give access or add tokens. */
class AccessForm
{
    public const CHOICES = [
        'courses_all' => 'Specific programmes',
        'all' => 'All programmes',
        'any_n' => 'A number of programmes, any of them',
        'category_all' => 'All programmes in certain categories',
        'category_n' => 'A number of programmes in certain categories',
        'courses_n' => 'A number of programmes from a list',
    ];

    private const HELP = [
        'courses_all' => 'Enrolled straight away in every programme you pick.',
        'all' => 'Can start any programme, including ones added later.',
        'any_n' => 'For example any 5 programmes. Bundles are left out; to offer a bundle, pick it from a list or by category.',
        'category_all' => 'Can start anything in those categories, including programmes added later.',
        'category_n' => 'For example any 4 programmes in ACPM Masterclasses.',
        'courses_n' => 'For example any 4 of these 8 programmes.',
    ];

    public static function access(): array
    {
        return [
            Radio::make('access')->label('What may they take?')->options(self::CHOICES)->descriptions(self::HELP)->default('courses_all')->required()->live(),
            TextInput::make('quantity')->label('How many programmes?')->numeric()->integer()->minValue(1)->maxValue(1000)->required()
                ->visible(fn (Get $get) => str_ends_with((string) $get('access'), '_n')),
            ...self::programmes(fn (Get $get) => (string) $get('access')),
            DatePicker::make('use_by')->label('Last day to choose (optional)')->native(false)->minDate(today())
                ->visible(fn (Get $get) => $get('access') !== 'courses_all'),
            DatePicker::make('access_until')->label('Programmes close on (optional)')->native(false)->minDate(today())
                ->helperText('Empty = the normal access period of each programme.'),
            TextInput::make('note')->label('Internal note (optional)')->maxLength(250)->visible(fn (Get $get) => $get('access') !== 'courses_all'),
        ];
    }

    /** The programme, category and "by invitation" fields. @param callable(Get): string $scope starts with courses, category, or anything else for all */
    public static function programmes(callable $scope, string $prefix = ''): array
    {
        return [
            Select::make($prefix.'course_ids')->label('Programmes')->multiple()->searchable()->required()
                ->options(fn () => Course::orderBy('title')->pluck('title', 'id'))
                ->minItems(fn (Get $get) => str_ends_with($scope($get), '_n') ? max(1, (int) $get('quantity')) : 1)
                ->visible(fn (Get $get) => str_starts_with($scope($get), 'courses')),
            Select::make($prefix.'category_ids')->label('Categories')->multiple()->searchable()->required()
                ->options(fn () => CourseCategory::orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => str_starts_with($scope($get), 'category')),
            Toggle::make($prefix.'include_closed')->label('Include “By invitation” programmes')->default(true)
                ->visible(fn (Get $get) => ! str_starts_with($scope($get), 'courses')),
        ];
    }

    public static function people(): Select
    {
        $label = fn (Collection $users) => $users->mapWithKeys(fn (User $u) => [$u->id => "$u->name ($u->email)"]);

        return Select::make('users')->label('People')->multiple()->searchable()->required()
            ->getSearchResultsUsing(fn (string $search) => $label(User::where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->orWhere('company', 'like', "%$search%")->limit(30)->get()))
            ->getOptionLabelsUsing(fn (array $values) => $label(User::whereIn('id', $values)->get()));
    }

    /** "Give access" for people chosen in the form. */
    public static function action(): Action
    {
        return Action::make('giveAccess')->label('Give access')->icon(Heroicon::OutlinedKey)->modalSubmitActionLabel('Give access')
            ->schema([self::people(), ...self::access()])
            ->action(fn (array $data) => self::give(User::whereIn('id', $data['users'])->get(), $data));
    }

    public static function give(iterable $users, array $data): void
    {
        $n = 0;
        foreach ($users as $user) {
            app(AccessService::class)->give($user, $data, auth()->user());
            $n++;
        }
        Notification::make()->title($n === 1 ? 'Access given' : 'Access given to '.$n.' people')->body('They have been emailed.')->success()->send();
    }
}
