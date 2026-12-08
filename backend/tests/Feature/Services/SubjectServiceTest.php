<?php

namespace Tests\Feature\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\Subject\SubjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectServiceTest extends TestCase
{
    use RefreshDatabase;

    private SubjectService $service;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(SubjectService::class);
        $this->actor = User::factory()->create();
    }

    public function test_it_creates_subject_with_automatic_slug(): void
    {
        $subject = $this->service->create([
            'name' => 'Matematika Dasar',
        ], $this->actor);

        $this->assertSame('matematika-dasar', $subject->slug);
        $this->assertSame($this->actor->id, $subject->created_by);
    }

    public function test_it_generates_unique_slug_automatically(): void
    {
        $first = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        $second = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        $this->assertSame('matematika', $first->slug);
        $this->assertSame('matematika-2', $second->slug);
    }

    public function test_it_accepts_manual_slug(): void
    {
        $subject = $this->service->create([
            'name' => 'Matematika',
            'slug' => 'ilmu-hitung',
        ], $this->actor);

        $this->assertSame('ilmu-hitung', $subject->slug);
    }

    public function test_it_rejects_duplicate_manual_slug(): void
    {
        $this->service->create([
            'name' => 'Matematika',
            'slug' => 'ilmu-hitung',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'name' => 'Matematika Lanjutan',
            'slug' => 'ilmu-hitung',
        ], $this->actor);
    }

    public function test_it_updates_subject_without_changing_slug_automatically(): void
    {
        $subject = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        $updated = $this->service->update($subject, [
            'name' => 'Matematika Lanjutan',
        ]);

        $this->assertSame('Matematika Lanjutan', $updated->name);
        $this->assertSame('matematika', $updated->slug);
    }

    public function test_it_rejects_deleting_subject_with_active_topics(): void
    {
        $subject = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        Topic::create([
            'subject_id' => $subject->id,
            'parent_id' => null,
            'name' => 'Aljabar',
            'slug' => 'aljabar',
            'created_by' => $this->actor->id,
        ]);

        $this->expectException(BusinessRuleException::class);

        $this->service->delete($subject);
    }

    public function test_it_can_soft_delete_and_restore_subject(): void
    {
        $subject = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        $this->service->delete($subject);

        $this->assertSoftDeleted('subjects', [
            'id' => $subject->id,
        ]);

        $restored = $this->service->restore($subject->id);

        $this->assertFalse($restored->trashed());
        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'slug' => 'matematika',
            'deleted_at' => null,
        ]);
    }

    public function test_it_rejects_restore_when_slug_is_already_used(): void
    {
        $deletedSubject = $this->service->create([
            'name' => 'Matematika',
        ], $this->actor);

        $this->service->delete($deletedSubject);

        $this->service->create([
            'name' => 'Matematika Baru',
            'slug' => 'matematika',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->restore($deletedSubject->id);
    }
}
