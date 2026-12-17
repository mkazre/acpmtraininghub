<?php

namespace App\Filament\Support;

use App\Services\Bunny\VideoLibrary;
use App\Support\Media;
use App\Support\Money;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;

/** Shared, brand-consistent form building blocks used across the admin. */
class Fields
{
    /** Title input that auto-fills the slug on create. */
    public static function title(string $name = 'title', string $label = 'Title'): TextInput
    {
        return TextInput::make($name)->label($label)->required()->maxLength(255)
            ->live(onBlur: true)
            ->afterStateUpdated(function (Set $set, ?string $state, string $operation) {
                if ($operation === 'create') {
                    $set('slug', Str::slug((string) $state));
                }
            });
    }

    public static function slug(string $prefix = '/'): TextInput
    {
        return TextInput::make('slug')->required()->maxLength(255)->prefix(url($prefix).($prefix === '/' ? '' : '/'))
            ->rule('alpha_dash')->helperText('Lowercase, hyphenated. Changing this on a live page? Add a redirect.');
    }

    /** Rand amount stored as integer cents. */
    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->prefix('R')->numeric()->minValue(0)->step('0.01')
            ->formatStateUsing(fn ($state) => $state === null ? null : number_format($state / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn ($state) => ($state === null || $state === '') ? null : (int) round(((float) $state) * 100));
    }

    public static function moneyColumn(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)->formatStateUsing(fn ($state) => $state === null ? '—' : Money::format((int) $state))->sortable()->alignEnd();
    }

    public static function image(string $name, string $label = 'Image', string $dir = 'images'): FileUpload
    {
        return FileUpload::make($name)->label($label)->image()->disk('public')->directory($dir)->imageEditor()->maxSize(10240);
    }

    public static function videoUrl(string $name, string $label = 'Video link'): TextInput
    {
        return TextInput::make($name)->label($label)->url()->maxLength(255)->placeholder('https://www.youtube.com/watch?v=…')
            ->helperText('YouTube, Vimeo, Bunny Stream or a direct .mp4 link.')
            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                if (filled($value) && ! Media::playable($value)) {
                    $fail('This link cannot be played here. Use a YouTube, Vimeo, Bunny Stream or direct .mp4 link to the video itself.');
                }
            });
    }

    /** Sends a video from the browser straight to Bunny Stream and puts its link in the field with this name. */
    public static function videoUpload(string $target): ViewField
    {
        return ViewField::make($target.'_upload')->hiddenLabel()->dehydrated(false)->view('filament.video-upload')->viewData(['target' => $target])
            ->visible(fn () => VideoLibrary::ready())->columnSpanFull();
    }

    public static function videoFile(string $name, string $label = 'Video file', string $dir = 'videos'): FileUpload
    {
        return FileUpload::make($name)->label($label)->disk('public')->directory($dir)->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(51200)
            ->helperText('MP4 or WebM, up to 50 MB. For longer videos use a link.');
    }

    public static function richBody(string $name = 'body', string $label = 'Content'): RichEditor
    {
        return RichEditor::make($name)->label($label)->columnSpanFull()
            ->fileAttachmentsDisk('public')->fileAttachmentsDirectory('editor');
    }

    public static function status(): Select
    {
        return Select::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'private' => 'Private', 'scheduled' => 'Scheduled'])->default('draft')->required()->native(false);
    }

    public static function seo(): Section
    {
        return Section::make('Search & social')
            ->icon('heroicon-o-magnifying-glass')
            ->description('How this appears on Google and when shared on LinkedIn, WhatsApp, etc.')
            ->collapsible()->collapsed()
            ->schema([
                TextInput::make('seo_title')->label('SEO title')->maxLength(70)->helperText('Up to 60–70 characters. Leave blank to use the title.'),
                Textarea::make('seo_description')->label('Meta description')->maxLength(170)->rows(2)->helperText('About 150–160 characters.'),
                static::image('og_image', 'Social share image (1200×630)', 'og'),
            ]);
    }

    public static function publishedAt(): DateTimePicker
    {
        return DateTimePicker::make('published_at')->label('Publish date')->native(false)->seconds(false);
    }

    public static function active(string $name = 'is_active', string $label = 'Active'): Toggle
    {
        return Toggle::make($name)->label($label)->default(true);
    }
}
