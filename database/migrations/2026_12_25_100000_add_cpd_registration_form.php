<?php

use App\Models\FormDefinition;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds ACPM's CPD registration form for individuals, made from their document.
 * It is ordinary form data: every step, question and rule can be changed under Website, Forms. Never overwrites an existing form.
 */
return new class extends Migration
{
    public function up(): void
    {
        $form = json_decode((string) file_get_contents(database_path('data/cpd-registration-form.json')), true);
        if (is_array($form) && ! FormDefinition::where('slug', $form['slug'])->exists()) {
            FormDefinition::create($form);
        }
    }

    public function down(): void
    {
        // left in place: it may hold learners' answers
    }
};
