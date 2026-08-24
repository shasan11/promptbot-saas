<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns `bot_profiles` from four behaviour switches into the full description
 * of how a workspace's bot speaks.
 *
 * Everything here was previously either hardcoded in a service, buried inside
 * a tenant-authored `system_instructions` blob on the Agent, or simply not
 * expressible at all. The point of moving it into columns is that a workspace
 * admin can change how the bot sounds without writing a prompt — and that the
 * *same* settings apply whichever engine answers, which was not true while
 * tone lived on the profile and the Agent path never read it.
 *
 * Every column carries a default matching the behaviour that was in force
 * before this migration, so existing rows keep behaving identically. The one
 * deliberate exception is `knowledge_policy`, which defaults to `optional`:
 * `required` would reproduce the old "every reply must be grounded" bug that
 * this work exists to fix.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_profiles', function (Blueprint $table): void {
            // --- Voice ---
            // `tone` already exists; the enum it accepts widens in the form
            // request rather than here, because it is a plain string column.
            $table->text('custom_voice_instructions')->nullable()->after('default_language');
            $table->json('preferred_terms')->nullable()->after('custom_voice_instructions');
            $table->json('avoided_terms')->nullable()->after('preferred_terms');

            // --- Response style ---
            // 'rich' means the reply may use Markdown, which every customer
            // surface now renders. Before this, models emitted Markdown
            // regardless and the widget printed the asterisks literally.
            $table->string('formatting_mode', 16)->default('rich')->after('response_length');
            $table->boolean('auto_lists')->default(true)->after('formatting_mode');
            $table->string('emoji_policy', 16)->default('never')->after('auto_lists');

            // --- Language ---
            $table->json('supported_languages')->nullable()->after('default_language');

            // --- Greeting ---
            $table->string('greeting_style', 16)->default('default')->after('name');
            $table->text('greeting_message')->nullable()->after('greeting_style');

            // --- Knowledge & accuracy ---
            $table->string('knowledge_policy', 16)->default('optional')->after('emoji_policy');
            $table->string('citation_display', 16)->default('hidden')->after('knowledge_policy');
            $table->string('clarification_policy', 24)->default('best_effort')->after('citation_display');

            // --- Escalation ---
            // `escalate_*` columns already exist. `handoff_style` describes how
            // the handoff is offered; the existing booleans decide when.
            $table->string('handoff_style', 16)->default('immediate')->after('escalate_on_risk_flags');
            $table->text('fallback_message')->nullable()->after('handoff_style');

            // --- Examples ---
            // Stored as JSON arrays of short strings rather than a free-text
            // blob so they can be counted, length-capped and rendered as
            // individual rows in the UI — a blob would just become a second
            // uncontrolled prompt.
            $table->json('good_response_examples')->nullable()->after('fallback_message');
            $table->json('bad_response_examples')->nullable()->after('good_response_examples');

            // --- Commercial posture ---
            $table->string('sales_behavior', 24)->default('support_only')->after('bad_response_examples');
        });

        // Existing rows written before `language_policy` had a third option
        // used 'always_default' for what is now called 'fixed'. Both are
        // accepted at read time for safety, but normalising here means the
        // edit form shows a selected option rather than an empty select.
        DB::table('bot_profiles')->where('language_policy', 'always_default')->update(['language_policy' => 'fixed']);
    }

    public function down(): void
    {
        DB::table('bot_profiles')->where('language_policy', 'fixed')->update(['language_policy' => 'always_default']);

        Schema::table('bot_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'custom_voice_instructions', 'preferred_terms', 'avoided_terms',
                'formatting_mode', 'auto_lists', 'emoji_policy', 'supported_languages',
                'greeting_style', 'greeting_message',
                'knowledge_policy', 'citation_display', 'clarification_policy',
                'handoff_style', 'fallback_message',
                'good_response_examples', 'bad_response_examples', 'sales_behavior',
            ]);
        });
    }
};
