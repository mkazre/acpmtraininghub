<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Notifications\LmsNotification;
use App\Support\AlertHooks;
use App\Support\Vat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/** Site-wide settings (WordPress "Settings" + LearnDash settings + protection toggles). */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Settings';

    public ?array $data = [];

    /** key => default */
    public const DEFAULTS = [
        'site_name' => 'ACPM Training Hub', 'site_description' => 'Competency-aligned, cross-council CPD for construction project managers.',
        'legal_name' => 'Association of Construction Project Managers', 'footer_tagline' => null,
        'contact_email' => 'admin@acpm.co.za', 'events_email' => 'events@acpm.co.za', 'contact_phone' => '+27 12 003 2892', 'contact_address' => null,
        'header_cta_label' => 'Contact us', 'header_cta_url' => null, 'socials' => [],
        'announcement_enabled' => true, 'announcement_text' => null, 'announcement_url' => null, 'announcement_link_label' => 'Renew now',
        'cpd_target' => 25, 'certificate_prefix' => 'ACPM', 'councils' => [], 'membership_grades' => [],
        'auto_advance' => true, 'discussions_enabled' => true, 'moderate_discussions' => false, 'auto_approve_reviews' => false, 'gifting_enabled' => true,
        'payment_gateways' => ['payfast', 'eft'], 'vat_mode' => 'inclusive', 'vat_rate' => 15, 'vat_number' => '[ACPM VAT number]', 'vat_note' => null, 'invoice_prefix' => 'INV',
        'eft_enabled' => true, 'eft_instructions' => null,
        'copy_protection' => true, 'protect_no_copy' => true, 'protect_no_print' => true, 'protect_watermark' => true, 'protect_devtools' => true, 'protect_stamp_pdfs' => true, 'single_session' => true,
        'video_quality' => '720',
        'coming_soon_title' => 'Coming Soon', 'coming_soon_text' => 'New programmes in this category are on the way. Please check back soon.',
        'disabled_notifications' => [],
        'google_analytics_id' => null, 'global_css' => null, 'robots_txt' => null, 'discourage_search' => false, 'cookie_consent' => true, 'a11y_toolbar' => true,
        'maintenance_mode' => false, 'maintenance_message' => 'The Training Hub is being upgraded. Please check back shortly.',
    ];

    public function mount(): void
    {
        $state = [];
        foreach (self::DEFAULTS as $key => $default) {
            $state[$key] = Setting::get($key, $default);
        }
        // A type that no longer exists would stop the page from saving
        $state['disabled_notifications'] = array_values(array_intersect((array) $state['disabled_notifications'], array_keys(LmsNotification::TYPES)));
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Tabs::make('Settings')->persistTabInQueryString()->tabs([
                Tab::make('General')->icon(Heroicon::OutlinedBuildingOffice2)->columns(2)->schema([
                    TextInput::make('site_name')->required(),
                    TextInput::make('legal_name'),
                    Textarea::make('site_description')->label('Default meta description')->rows(2)->columnSpanFull(),
                    Textarea::make('footer_tagline')->rows(2)->columnSpanFull(),
                    TextInput::make('header_cta_label')->label('Header button label'),
                    TextInput::make('header_cta_url')->label('Header button link')->placeholder('/contact-us'),
                ]),
                Tab::make('Contact & social')->icon(Heroicon::OutlinedPhone)->columns(2)->schema([
                    TextInput::make('contact_email')->email(),
                    TextInput::make('events_email')->email(),
                    TextInput::make('contact_phone')->tel(),
                    Textarea::make('contact_address')->rows(2),
                    KeyValue::make('socials')->keyLabel('Network (linkedin, facebook, x, instagram, youtube)')->valueLabel('URL')->columnSpanFull(),
                ]),
                Tab::make('Announcement bar')->icon(Heroicon::OutlinedMegaphone)->columns(2)->schema([
                    Toggle::make('announcement_enabled')->label('Show the announcement bar')->columnSpanFull(),
                    TextInput::make('announcement_text')->columnSpanFull()->placeholder('Pay your 2026 membership renewal'),
                    TextInput::make('announcement_url')->url()->placeholder('https://acpm.glueup.com/'),
                    TextInput::make('announcement_link_label'),
                ]),
                Tab::make('Learning & CPD')->icon(Heroicon::OutlinedAcademicCap)->columns(2)->schema([
                    TextInput::make('cpd_target')->label('Default annual CPD target (credits)')->numeric(),
                    TextInput::make('certificate_prefix')->helperText('Certificates are numbered PREFIX-YEAR-000001'),
                    TagsInput::make('councils')->label('Professional councils')->columnSpanFull(),
                    TagsInput::make('membership_grades')->columnSpanFull(),
                    Toggle::make('auto_advance')->label('Auto-advance to the next lesson after completing'),
                    Toggle::make('discussions_enabled')->label('Lesson discussions'),
                    Toggle::make('moderate_discussions')->label('Hold new comments for approval'),
                    Toggle::make('auto_approve_reviews')->label('Publish reviews without approval'),
                    Toggle::make('gifting_enabled')->label('Allow buying programmes as gifts'),
                    TextInput::make('coming_soon_title')->label('Empty category heading')->placeholder('Coming Soon')
                        ->helperText('Shown on the programmes page for a category with no published programmes. It disappears once one is published.'),
                    TextInput::make('coming_soon_text')->label('Empty category message')->placeholder('Leave empty for no message'),
                ]),
                Tab::make('Payments')->icon(Heroicon::OutlinedCreditCard)->columns(2)->schema([
                    CheckboxList::make('payment_gateways')->label('Active payment methods')->options([
                        'payfast' => 'PayFast (cards, Instant EFT, SnapScan)', 'yoco' => 'Yoco (cards)', 'paystack' => 'Paystack', 'eft' => 'Manual EFT / bank transfer', 'test' => 'Test gateway (staging only)',
                    ])->columnSpanFull()->helperText('API keys are configured in the server .env file for security.'),
                    Select::make('vat_mode')->label('VAT')->options(Vat::MODES)->required()->native(false)->default('inclusive')
                        ->helperText('For the whole website. A programme can choose differently on its Access & pricing tab.'),
                    TextInput::make('vat_rate')->label('VAT rate')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()->default(15),
                    TextInput::make('vat_number')->label('ACPM VAT number'),
                    TextInput::make('vat_note')->label('Note under prices')->placeholder('Nothing is shown')
                        ->helperText('Optional, for example "Prices include 15% VAT." When VAT is added at checkout, "+ 15% VAT" is shown next to prices anyway.'),
                    TextInput::make('invoice_prefix'),
                    Textarea::make('eft_instructions')->label('EFT banking details & instructions')->rows(4)->columnSpanFull(),
                ]),
                Tab::make('Content protection')->icon(Heroicon::OutlinedShieldCheck)->columns(2)->schema([
                    Section::make()->columnSpanFull()->schema([
                        Text::make('Browsers cannot fully stop screenshots or screen recording. These layers make copying hard and make leaks traceable to a named learner.'),
                    ]),
                    Toggle::make('copy_protection')->label('Enable content protection on lessons')->columnSpanFull(),
                    Toggle::make('protect_no_copy')->label('Block copy, cut, text selection & right-click'),
                    Toggle::make('protect_no_print')->label('Block printing & save-as'),
                    Toggle::make('protect_watermark')->label('Show learner name/email watermark'),
                    Toggle::make('protect_devtools')->label('Blur content when developer tools open'),
                    Toggle::make('protect_stamp_pdfs')->label('Stamp downloaded PDFs with learner details'),
                    Toggle::make('single_session')->label('One active login per account (stops account sharing)'),
                ]),
                Tab::make('Videos')->icon(Heroicon::OutlinedPlayCircle)->schema([
                    Radio::make('video_quality')->label('Highest video quality')->required()->options(['480' => '480p: cheapest', '720' => '720p: recommended', '1080' => '1080p: sharpest'])
                        ->descriptions(['480' => 'About half the cost of 720p. Small text on slides can look soft.', '720' => 'Clear slides and speakers.', '1080' => 'About twice the cost of 720p.'])
                        ->helperText('For videos uploaded to Bunny from this website, from now on. Higher versions are not made, so a 1080p file is never served above your choice. Learners on a slow connection get a lower version. YouTube, Vimeo and other links choose their own quality.'),
                    Actions::make([
                        Action::make('videos')->label('Open Videos to lower existing ones')->icon(Heroicon::OutlinedFilm)->color('gray')->url(fn () => url('/admin/videos')),
                    ]),
                ]),
                Tab::make('Emails')->icon(Heroicon::OutlinedEnvelope)->schema([
                    CheckboxList::make('disabled_notifications')->label('Turn OFF these automatic emails to learners')->helperText('Messages to ACPM staff are under System, Notifications.')->columns(2)
                        ->options(LmsNotification::TYPES),
                    Actions::make([
                        Action::make('testEmail')->label('Send me a test email')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                            ->action(function () {
                                auth()->user()->notifyNow(new LmsNotification('test', ['subject' => 'Test email from the ACPM Training Hub', 'heading' => 'Email is working', 'lines' => ['This is a test message.']]));
                                Notification::make()->title('Test email sent to '.auth()->user()->email)->success()->send();
                            }),
                    ]),
                ]),
                Tab::make('SEO & code')->icon(Heroicon::OutlinedCodeBracket)->columns(2)->schema([
                    TextInput::make('google_analytics_id')->label('Google Analytics 4 ID')->placeholder('G-XXXXXXXXXX')->helperText('Only loads after cookie consent (POPIA).'),
                    Toggle::make('cookie_consent')->label('Show cookie consent banner')->inline(false),
                    Toggle::make('a11y_toolbar')->label('Show accessibility toolbar')->inline(false),
                    Toggle::make('discourage_search')->label('Discourage search engines (staging)')->inline(false),
                    Textarea::make('robots_txt')->label('Extra robots.txt rules')->rows(3)->columnSpanFull(),
                    CodeEditor::make('global_css')->label('Global custom CSS')->language(CodeEditor\Enums\Language::Css)->columnSpanFull(),
                ]),
                Tab::make('Maintenance')->icon(Heroicon::OutlinedWrenchScrewdriver)->schema([
                    Toggle::make('maintenance_mode')->label('Maintenance mode')->helperText('Visitors see a holding page. Admins can still use the site.'),
                    Textarea::make('maintenance_message')->rows(2),
                    Actions::make([
                        Action::make('clearCache')->label('Clear caches')->icon(Heroicon::OutlinedArrowPath)->color('gray')->requiresConfirmation()
                            ->action(function () {
                                Cache::flush();
                                Artisan::call('view:clear');
                                Notification::make()->title('Caches cleared')->success()->send();
                            }),
                        Action::make('backup')->label('Run backup now')->icon(Heroicon::OutlinedCircleStack)->color('gray')->requiresConfirmation()
                            ->action(function () {
                                $code = rescue(fn () => Artisan::call('backup:run', ['--only-db' => true]), 1, false);
                                Notification::make()->title($code === 0 ? 'Database backup created' : 'Backup failed, check the logs')->{$code === 0 ? 'success' : 'danger'}()->send();
                            }),
                    ]),
                ]),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save settings')->submit('save')->keyBindings(['mod+s'])])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        AlertHooks::settings('Settings', collect(self::DEFAULTS)->map(fn ($d, $k) => Setting::get($k, $d))->all(), $state, url('/admin/settings'));
        foreach ($state as $key => $value) {
            Setting::put($key, $value);
        }
        Cache::forget('menus');
        Notification::make()->title('Settings saved')->success()->send();
    }
}
