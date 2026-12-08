<?php

namespace App\Services\Subject;

use App\Exceptions\BusinessRuleException;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubjectService
{
    public function create(array $data, User $actor): Subject
    {
        return DB::transaction(function () use ($data, $actor) {
            $name = $data['name'];
            $requestedSlug = $data['slug'] ?? null;

            $slug = filled($requestedSlug)
                ? Str::slug($requestedSlug)
                : $this->generateUniqueSlug($name);

            $this->ensureSlugAvailable($slug);

            return Subject::create([
                'name' => $name,
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'position' => $data['position'] ?? 0,
                'created_by' => $actor->id,
            ]);
        });
    }

    public function update(Subject $subject, array $data): Subject
    {
        return DB::transaction(function () use ($subject, $data) {
            $subject = Subject::query()
                ->lockForUpdate()
                ->findOrFail($subject->id);

            $attributes = [];

            foreach (['name', 'description', 'is_active', 'position'] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = $data[$field];
                }
            }

            if (array_key_exists('slug', $data)) {
                $slug = Str::slug($data['slug']);

                $this->ensureSlugAvailable($slug, $subject->id);

                $attributes['slug'] = $slug;
            }

            $subject->update($attributes);

            return $subject->refresh();
        });
    }

    public function delete(Subject $subject): bool
    {
        return DB::transaction(function () use ($subject) {
            $subject = Subject::query()
                ->lockForUpdate()
                ->findOrFail($subject->id);

            if ($subject->topics()->exists()) {
                throw new BusinessRuleException(
                    'Subject cannot be deleted while active topics still exist.'
                );
            }

            return (bool) $subject->delete();
        });
    }

    public function restore(int $subjectId): Subject
    {
        return DB::transaction(function () use ($subjectId) {
            $subject = Subject::withTrashed()
                ->lockForUpdate()
                ->findOrFail($subjectId);

            if (! $subject->trashed()) {
                throw new BusinessRuleException(
                    'Subject is not deleted.'
                );
            }

            $this->ensureSlugAvailable($subject->slug);

            $subject->restore();

            return $subject->refresh();
        });
    }

    private function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            throw new BusinessRuleException(
                'Subject name cannot generate a valid slug.'
            );
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (
            Subject::query()
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function ensureSlugAvailable(
        string $slug,
        ?int $ignoreSubjectId = null
    ): void {
        if ($slug === '') {
            throw new BusinessRuleException(
                'Subject slug cannot be empty.'
            );
        }

        $query = Subject::query()->where('slug', $slug);

        if ($ignoreSubjectId !== null) {
            $query->whereKeyNot($ignoreSubjectId);
        }

        if ($query->exists()) {
            throw new BusinessRuleException(
                "Subject slug '{$slug}' is already in use."
            );
        }
    }
}
