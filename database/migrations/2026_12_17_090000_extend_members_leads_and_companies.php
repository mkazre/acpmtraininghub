<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Room for everything the Glue Up exports hold, membership expiry, and leads that become members. Safe to run again. */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, array $columns) {
            foreach ($columns as $name => $make) {
                if (! Schema::hasColumn($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $make($t));
                }
            }
        };
        $short = fn (string $name, int $length = 120) => fn (Blueprint $t) => $t->string($name, $length)->nullable();
        $date = fn (string $name) => fn (Blueprint $t) => $t->date($name)->nullable();
        $time = fn (string $name) => fn (Blueprint $t) => $t->dateTime($name)->nullable();
        $json = fn (string $name) => fn (Blueprint $t) => $t->json($name)->nullable();

        $person = [
            'glueup_contact_id' => fn (Blueprint $t) => $t->unsignedBigInteger('glueup_contact_id')->nullable()->unique(),
            'company_id' => fn (Blueprint $t) => $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete(),
            'title' => $short('title', 20), 'position' => $short('position'), 'gender' => $short('gender', 20), 'date_of_birth' => $date('date_of_birth'),
            'address' => $short('address', 255), 'city' => $short('city'), 'province' => $short('province', 60), 'country' => $short('country', 60), 'postal_code' => $short('postal_code', 30),
            'lists' => $json('lists'), 'events_registered' => fn (Blueprint $t) => $t->unsignedInteger('events_registered')->default(0),
            'is_speaker' => fn (Blueprint $t) => $t->boolean('is_speaker')->default(false),
            'owner' => $short('owner'), 'details' => $json('details'), 'glueup_created_at' => $time('glueup_created_at'),
        ];

        Schema::table('glueup_members', fn (Blueprint $t) => $t->unsignedBigInteger('member_id')->nullable()->change()); // empty for members added here
        $add('glueup_members', $person + [
            'status' => fn (Blueprint $t) => $t->string('status', 20)->default('active')->index(), // active|due|lapsed, see GlueUpMember::currentStatus()
            'member_no' => fn (Blueprint $t) => $t->string('member_no', 60)->nullable()->index(),
            'membership_class' => $short('membership_class'), // Glue Up's own name, such as "Full Member"
            'expires_at' => fn (Blueprint $t) => $t->date('expires_at')->nullable()->index(),
            'left_at' => $date('left_at'), // no longer in the Glue Up directory since
            'ended' => fn (Blueprint $t) => $t->boolean('ended')->default(false), // known to be over, whatever the dates say
            'nationality' => $short('nationality', 60),
            'id_number' => fn (Blueprint $t) => $t->text('id_number')->nullable(), // encrypted
            'seal_url' => $short('seal_url', 300), 'certificate_url' => $short('certificate_url', 300), 'certificate_image_url' => $short('certificate_image_url', 300),
            'source' => fn (Blueprint $t) => $t->string('source', 60)->default('Glue Up'),
            'payment_reference' => $short('payment_reference'), 'renewal_notice' => $short('renewal_notice', 40),
            'notes' => fn (Blueprint $t) => $t->text('notes')->nullable(),
            'consent' => fn (Blueprint $t) => $t->string('consent', 10)->default('unknown')->index(),
            'consent_at' => $time('consent_at'), 'consent_source' => $short('consent_source', 255), 'consent_requested_at' => $time('consent_requested_at'),
            'ask_queued' => fn (Blueprint $t) => $t->boolean('ask_queued')->default(false)->index(),
        ]);

        DB::table('glueup_members')->where('is_active', false)->update(['status' => 'lapsed', 'ended' => true]);

        $add('leads', $person + [
            'stage' => fn (Blueprint $t) => $t->string('stage', 20)->default('new')->index(),
            'interest' => $short('interest'), // the membership they mentioned
            'converted_at' => fn (Blueprint $t) => $t->dateTime('converted_at')->nullable()->index(),
            'converted_by' => $short('converted_by'),
            'member_id' => fn (Blueprint $t) => $t->foreignId('member_id')->nullable()->constrained('glueup_members')->nullOnDelete(),
        ]);

        $add('companies', [
            'glueup_company_id' => fn (Blueprint $t) => $t->unsignedBigInteger('glueup_company_id')->nullable()->unique(),
            'glueup_aliases' => $json('glueup_aliases'), // Glue Up numbers of duplicates that were joined into this company
            'email' => $short('email', 190), 'website' => $short('website', 190), 'contact_phone' => $short('contact_phone', 60),
            'city' => $short('city'), 'province' => $short('province', 60), 'country' => $short('country', 60), 'postal_code' => $short('postal_code', 30),
            'member_no' => $short('member_no', 60), 'membership_expires_at' => $date('membership_expires_at'), 'membership_left_at' => $date('membership_left_at'),
            'seal_url' => $short('seal_url', 300), 'certificate_url' => $short('certificate_url', 300), 'certificate_image_url' => $short('certificate_image_url', 300),
            'is_sponsor' => fn (Blueprint $t) => $t->boolean('is_sponsor')->default(false),
            'glueup_created_at' => $time('glueup_created_at'),
        ]);

        $add('users', ['id_number' => fn (Blueprint $t) => $t->text('id_number')->nullable()]); // encrypted
    }

    public function down(): void
    {
        // The extra columns do no harm, and dropping them would lose ACPM's records
    }
};
