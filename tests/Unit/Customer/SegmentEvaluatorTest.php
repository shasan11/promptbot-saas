<?php

namespace Tests\Unit\Customer;

use App\Models\Customer\Contact;
use App\Services\Customer\SegmentEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SegmentEvaluatorTest extends TestCase
{
    public function test_legacy_and_grouped_segment_queries_keep_contact_scopes_and_escape_contains(): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid');
            $table->string('display_name');
            $table->string('status');
            $table->string('preferred_language')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $contact = Contact::create(['display_name' => 'Matching', 'status' => 'active', 'preferred_language' => 'en_US']);
        $similar = Contact::create(['display_name' => 'Similar', 'status' => 'inactive', 'preferred_language' => 'en-US']);
        $archived = Contact::create(['display_name' => 'Archived', 'status' => 'vip']);
        $archived->delete();

        $evaluator = app(SegmentEvaluator::class);
        $legacy = ['field' => 'preferred_language', 'operator' => 'contains', 'value' => 'EN_'];
        $conditions = $evaluator->validate(['operator' => 'or', 'rules' => [
            $legacy, ['field' => 'status', 'operator' => 'equals', 'value' => 'vip'],
        ]]);
        $this->assertSame([$contact->id], $evaluator->query($legacy)->pluck('id')->all());
        $this->assertSame([$contact->id], $evaluator->query($conditions)->pluck('id')->all());
        $this->assertFalse($evaluator->query($conditions)->whereKey($similar->id)->exists());
        $this->assertFalse($evaluator->query([])->exists());

        $this->expectException(ValidationException::class);
        $evaluator->validate(['field' => 'unknown', 'operator' => 'equals', 'value' => 'active']);
    }
}
