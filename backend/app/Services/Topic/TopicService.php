<?php

namespace App\Services\Topic;

use App\Exceptions\BusinessRuleException;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TopicService
{
    public function create(array $data, User $actor): Topic
    {
        return DB::transaction(function () use ($data, $actor) {
            $subject = Subject::query()
                ->lockForUpdate()
                ->findOrFail($data['subject_id']);

            $parentId = $data['parent_id'] ?? null;

            $this->ensureValidParent($parentId, $subject->id);

            $requestedSlug = $data['slug'] ?? null;

            $slug = filled($requestedSlug)
                ? Str::slug($requestedSlug)
                : $this->generateUniqueSlug(
                    $data['name'],
                    $subject->id,
                    $parentId
                );

            $this->ensureSlugAvailable(
                $slug,
                $subject->id,
                $parentId
            );

            return Topic::create([
                'subject_id' => $subject->id,
                'parent_id' => $parentId,
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'position' => $data['position'] ?? 0,
                'created_by' => $actor->id,
            ]);
        }, 3);
    }

    public function update(Topic $topic, array $data): Topic
    {
        return DB::transaction(function () use ($topic, $data) {
            $topic = Topic::query()
                ->lockForUpdate()
                ->findOrFail($topic->id);

            $subjectId = $data['subject_id'] ?? $topic->subject_id;
            $parentId = array_key_exists('parent_id', $data)
                ? $data['parent_id']
                : $topic->parent_id;

            $subject = Subject::query()
                ->lockForUpdate()
                ->findOrFail($subjectId);
            
            if (
                $subject->id !== $topic->subject_id &&
                Topic::withTrashed()
                    ->where('parent_id', $topic->id)
                    ->exists()
            ) {
                throw new BusinessRuleException(
                    'A topic with child topics cannot be moved to another subject.'
                );
            }

            $this->ensureValidParent($parentId, $subject->id);

            if (
                $parentId !== null &&
                $this->isDescendantOf($parentId, $topic)
            ) {
                throw new BusinessRuleException(
                    'A topic cannot be moved under itself or one of its descendants.'
                );
            }

            $attributes = [];

            foreach ([
                'subject_id',
                'name',
                'description',
                'is_active',
                'position',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = $field === 'subject_id'
                        ? $subject->id
                        : $data[$field];
                }
            }

            if (array_key_exists('parent_id', $data)) {
                $attributes['parent_id'] = $parentId;
            }

            $targetSubjectId = $subject->id;

            if (array_key_exists('slug', $data)) {
                $slug = Str::slug($data['slug']);
            } else {
                $slug = $topic->slug;
            }

            $this->ensureSlugAvailable(
                $slug,
                $targetSubjectId,
                $parentId,
                $topic->id
            );

            if (array_key_exists('slug', $data)) {
                $attributes['slug'] = $slug;
            }

            $topic->update($attributes);

            return $topic->refresh();
        }, 3);
    }

    public function delete(Topic $topic): bool
    {
        return DB::transaction(function () use ($topic) {
            $topic = Topic::query()
                ->lockForUpdate()
                ->findOrFail($topic->id);

            if ($topic->children()->exists()) {
                throw new BusinessRuleException(
                    'Topic cannot be deleted while active child topics exist.'
                );
            }

            if ($topic->questions()->exists()) {
                throw new BusinessRuleException(
                    'Topic cannot be deleted while active questions exist.'
                );
            }

            return (bool) $topic->delete();
        }, 3);
    }

    public function restore(int $topicId): Topic
    {
        return DB::transaction(function () use ($topicId) {
            $topic = Topic::withTrashed()
                ->lockForUpdate()
                ->findOrFail($topicId);

            if (! $topic->trashed()) {
                throw new BusinessRuleException(
                    'Topic is not deleted.'
                );
            }

            $subject = Subject::query()
                ->lockForUpdate()
                ->findOrFail($topic->subject_id);

            $this->ensureValidParent(
                $topic->parent_id,
                $subject->id
            );

            $this->ensureSlugAvailable(
                $topic->slug,
                $subject->id,
                $topic->parent_id,
                $topic->id
            );

            $topic->restore();

            return $topic->refresh();
        }, 3);
    }

    private function ensureValidParent(
        ?int $parentId,
        int $subjectId
    ): void {
        if ($parentId === null) {
            return;
        }

        $parent = Topic::query()->find($parentId);

        if (! $parent) {
            throw new BusinessRuleException(
                'Parent topic must exist and be active.'
            );
        }

        if ($parent->subject_id !== $subjectId) {
            throw new BusinessRuleException(
                'Parent topic must belong to the same subject.'
            );
        }
    }

    private function isDescendantOf(
        int $candidateParentId,
        Topic $topic
    ): bool {
        $visited = [];
        $pending = [$topic->id];

        while ($pending !== []) {
            $currentId = array_pop($pending);

            if (isset($visited[$currentId])) {
                continue;
            }

            $visited[$currentId] = true;

            $children = Topic::withTrashed()
                ->where('parent_id', $currentId)
                ->pluck('id')
                ->all();

            foreach ($children as $childId) {
                $childId = (int) $childId;

                if ($childId === $candidateParentId) {
                    return true;
                }

                if (! isset($visited[$childId])) {
                    $pending[] = $childId;
                }
            }
        }

        return false;
    }

    private function generateUniqueSlug(
        string $name,
        int $subjectId,
        ?int $parentId
    ): string {
        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            throw new BusinessRuleException(
                'Topic name cannot generate a valid slug.'
            );
        }

        $slug = $baseSlug;
        $suffix = 2;

        while ($this->slugExists($slug, $subjectId, $parentId)) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function ensureSlugAvailable(
        string $slug,
        int $subjectId,
        ?int $parentId,
        ?int $ignoreTopicId = null
    ): void {
        if ($slug === '') {
            throw new BusinessRuleException(
                'Topic slug cannot be empty.'
            );
        }

        $query = Topic::query()
            ->where('subject_id', $subjectId)
            ->where('slug', $slug);

        if ($parentId === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parentId);
        }

        if ($ignoreTopicId !== null) {
            $query->whereKeyNot($ignoreTopicId);
        }

        if ($query->exists()) {
            throw new BusinessRuleException(
                "Topic slug '{$slug}' is already in use within this parent."
            );
        }
    }

    private function slugExists(
        string $slug,
        int $subjectId,
        ?int $parentId
    ): bool {
        $query = Topic::query()
            ->where('subject_id', $subjectId)
            ->where('slug', $slug);

        if ($parentId === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parentId);
        }

        return $query->exists();
    }
}
