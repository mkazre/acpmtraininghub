<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CertificateTemplate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['fields' => 'array', 'is_default' => 'boolean'];

    public const FIELD_KEYS = [
        'recipient_name' => 'Learner name',
        'course_title' => 'Programme title',
        'issued_date' => 'Completion date',
        'completed_date' => 'Completion date (date only)',
        'cpd_credits' => 'CPD credits',
        'number' => 'Certificate number',
        'qr' => 'QR verify code',
        'verify_url' => 'Verify link',
        'facilitator' => 'Facilitator name',
        'member_no' => 'Member number',
        'council' => 'Professional council',
        'council_reg_no' => 'Council registration number',
        'topics' => 'Topics of a bundle (one per line)',
        'cpd_details' => 'CPD validation details (rows marked for the certificate)',
        'id_number' => 'ID number (full)',
        'id_number_masked' => 'ID number (last 4 digits)',
        'static_text' => 'Static text',
    ];

    public static function defaultFields(): array
    {
        return [
            ['key' => 'static_text', 'text' => 'CERTIFICATE OF COMPLETION', 'x' => 50, 'y' => 18, 'font_size' => 16, 'font_weight' => '700', 'color' => '#A29061', 'align' => 'center', 'width' => 80],
            ['key' => 'static_text', 'text' => 'This certifies that', 'x' => 50, 'y' => 30, 'font_size' => 14, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 80],
            ['key' => 'recipient_name', 'x' => 50, 'y' => 38, 'font_size' => 34, 'font_weight' => '700', 'color' => '#012D6B', 'align' => 'center', 'width' => 80],
            ['key' => 'static_text', 'text' => 'has successfully completed', 'x' => 50, 'y' => 50, 'font_size' => 14, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 80],
            ['key' => 'course_title', 'x' => 50, 'y' => 57, 'font_size' => 22, 'font_weight' => '600', 'color' => '#12263F', 'align' => 'center', 'width' => 76],
            ['key' => 'cpd_credits', 'x' => 22, 'y' => 76, 'font_size' => 12, 'font_weight' => '600', 'color' => '#12263F', 'align' => 'center', 'width' => 26],
            ['key' => 'issued_date', 'x' => 50, 'y' => 76, 'font_size' => 12, 'font_weight' => '600', 'color' => '#12263F', 'align' => 'center', 'width' => 26],
            ['key' => 'number', 'x' => 78, 'y' => 76, 'font_size' => 12, 'font_weight' => '600', 'color' => '#12263F', 'align' => 'center', 'width' => 26],
            ['key' => 'qr', 'x' => 90, 'y' => 84, 'size' => 22, 'align' => 'center', 'width' => 12],
            ['key' => 'verify_url', 'x' => 50, 'y' => 90, 'font_size' => 9, 'font_weight' => '400', 'color' => '#4A5A6E', 'align' => 'center', 'width' => 70],
        ];
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
