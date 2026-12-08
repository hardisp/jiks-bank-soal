<?php

namespace Tests\Feature\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\Topic\TopicService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopicServiceTest extends TestCase
{
    use RefreshDatabase;

    private TopicService $service;

    private User $actor;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TopicService::class);
        $this->actor = User::factory()->create();

        $this->subject = Subject::create([
            'name' => 'Matematika',
            'slug' => 'matematika',
            'created_by' => $this->actor->id,
        ]);
    }

    public function test_it_creates_topic_with_automatic_slug(): void
    {
        $topic = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar Dasar',
        ], $this->actor);

        $this->assertSame('aljabar-dasar', $topic->slug);
        $this->assertSame($this->subject->id, $topic->subject_id);
        $this->assertSame($this->actor->id, $topic->created_by);
    }

    public function test_it_generates_unique_slug_within_same_parent(): void
    {
        $first = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $second = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $this->assertSame('aljabar', $first->slug);
        $this->assertSame('aljabar-2', $second->slug);
    }

    public function test_it_allows_same_slug_under_different_parents(): void
    {
        $firstParent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Matematika Dasar',
        ], $this->actor);

        $secondParent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Matematika Lanjutan',
        ], $this->actor);

        $firstChild = $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $firstParent->id,
            'name' => 'Operasi',
        ], $this->actor);

        $secondChild = $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $secondParent->id,
            'name' => 'Operasi',
        ], $this->actor);

        $this->assertSame($firstChild->slug, $secondChild->slug);
    }

    public function test_it_rejects_duplicate_manual_slug_within_same_parent(): void
    {
        $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
            'slug' => 'aljabar',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar Lanjutan',
            'slug' => 'aljabar',
        ], $this->actor);
    }

    public function test_it_rejects_parent_from_another_subject(): void
    {
        $otherSubject = Subject::create([
            'name' => 'Fisika',
            'slug' => 'fisika',
            'created_by' => $this->actor->id,
        ]);

        $parent = $this->service->create([
            'subject_id' => $otherSubject->id,
            'name' => 'Mekanika',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Gerak',
        ], $this->actor);
    }

    public function test_it_rejects_deleted_parent(): void
    {
        $parent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $parent->delete();

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Persamaan',
        ], $this->actor);
    }

    public function test_it_rejects_circular_hierarchy(): void
    {
        $parent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $child = $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Persamaan',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->update($parent, [
            'parent_id' => $child->id,
        ]);
    }

    public function test_it_rejects_deleting_topic_with_active_children(): void
    {
        $parent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Persamaan',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->delete($parent);
    }

    public function test_it_can_soft_delete_and_restore_topic(): void
    {
        $topic = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $this->service->delete($topic);

        $this->assertSoftDeleted('topics', [
            'id' => $topic->id,
        ]);

        $restored = $this->service->restore($topic->id);

        $this->assertFalse($restored->trashed());
        $this->assertDatabaseHas('topics', [
            'id' => $topic->id,
            'slug' => 'aljabar',
            'deleted_at' => null,
        ]);
    }

    public function test_it_rejects_restore_when_slug_is_already_used(): void
    {
        $deletedTopic = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $this->service->delete($deletedTopic);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar Baru',
            'slug' => 'aljabar',
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->restore($deletedTopic->id);
    }

    public function test_it_rejects_restore_when_parent_is_deleted(): void
    {
        $parent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $child = $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Persamaan',
        ], $this->actor);

        $this->service->delete($child);
        $this->service->delete($parent);

        $this->expectException(BusinessRuleException::class);

        $this->service->restore($child->id);
    }

    public function test_it_rejects_moving_topic_with_children_to_another_subject(): void
    {
        $parent = $this->service->create([
            'subject_id' => $this->subject->id,
            'name' => 'Aljabar',
        ], $this->actor);

        $this->service->create([
            'subject_id' => $this->subject->id,
            'parent_id' => $parent->id,
            'name' => 'Persamaan',
        ], $this->actor);

        $otherSubject = Subject::create([
            'name' => 'Fisika',
            'slug' => 'fisika',
            'created_by' => $this->actor->id,
        ]);

        $this->expectException(BusinessRuleException::class);

        $this->service->update($parent, [
            'subject_id' => $otherSubject->id,
        ]);
    }
}
