<?php

namespace Database\Seeders;

use App\Filament\Pages\Settings;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $values = array_merge(Settings::DEFAULTS, [
            'announcement_enabled' => true,
            'announcement_text' => 'Pay your 2026 membership renewal',
            'announcement_url' => 'https://acpm.glueup.com/',
            'announcement_link_label' => 'Renew now',
            'contact_address' => 'Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181',
            'footer_tagline' => 'CPD should build your career, not merely fill your compliance record.',
            'header_cta_url' => '/contact-us',
            'councils' => ['SACPCMP', 'SACAP', 'ECSA', 'SACQSP', 'SACPVP', 'SACLAP'],
            'membership_grades' => ['[Membership grade]'],
            'eft_instructions' => "Bank details: [ACPM to supply].\nUse your order number as the payment reference.",
            'payment_gateways' => ['payfast', 'eft', 'test'],
            'disabled_notifications' => [],
            'socials' => [],
        ]);

        foreach ($values as $k => $v) {
            if (! Setting::where('key', $k)->exists()) {
                Setting::put($k, $v);
            }
        }
    }
}
