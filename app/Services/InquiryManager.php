<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Validation\InquiryRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class InquiryManager
{
    public static function revision(Inquiry $inquiry): string
    {
        return hash('sha256', serialize([
            $inquiry->getAttributes(),
            $inquiry->inquiryProducts()->orderBy('id')->get()->map->getAttributes()->all(),
            $inquiry->notes()->orderBy('id')->get()->map->getAttributes()->all(),
        ]));
    }

    public function updateStatus(Inquiry $inquiry, InquiryStatus|string $status): Inquiry
    {
        Gate::authorize('update', $inquiry);

        $value = $status instanceof InquiryStatus ? $status->value : $status;
        $validated = Validator::make(['status' => $value], InquiryRules::status())->validate();

        return DB::transaction(function () use ($inquiry, $validated): Inquiry {
            $locked = Inquiry::lockForUpdate()->findOrFail($inquiry->id);
            $locked->status = InquiryStatus::from($validated['status']);
            $locked->save();

            return $locked->refresh();
        });
    }

    public function markResponded(Inquiry $inquiry, ?string $note = null): Inquiry
    {
        Gate::authorize('update', $inquiry);

        $trimmed = is_string($note) ? trim($note) : null;
        $hasNote = filled($trimmed);

        if ($hasNote) {
            Gate::authorize('create', InquiryNote::class);
            Validator::make(['note' => $trimmed], InquiryRules::note())->validate();
        }

        return DB::transaction(function () use ($inquiry, $trimmed, $hasNote): Inquiry {
            $locked = Inquiry::lockForUpdate()->findOrFail($inquiry->id);
            $locked->status = InquiryStatus::Responded;
            $locked->save();

            if ($hasNote) {
                $locked->notes()->create(['note' => $trimmed]);
            }

            return $locked->refresh();
        });
    }

    public function addNote(Inquiry $inquiry, array $data): InquiryNote
    {
        Gate::authorize('create', InquiryNote::class);

        if (isset($data['note']) && is_string($data['note'])) {
            $data['note'] = trim($data['note']);
        }

        $validated = Validator::make($data, InquiryRules::note())->validate();

        return DB::transaction(function () use ($inquiry, $validated): InquiryNote {
            $locked = Inquiry::lockForUpdate()->findOrFail($inquiry->id);
            $note = $locked->notes()->create(['note' => $validated['note']]);

            return $note->load('user');
        });
    }

    public function updateNote(InquiryNote $note, array $data): InquiryNote
    {
        Gate::authorize('update', $note);

        if (isset($data['note']) && is_string($data['note'])) {
            $data['note'] = trim($data['note']);
        }

        $validated = Validator::make($data, InquiryRules::note())->validate();

        return DB::transaction(function () use ($note, $validated): InquiryNote {
            $locked = InquiryNote::lockForUpdate()->findOrFail($note->id);
            Gate::authorize('update', $locked);
            $locked->update(['note' => $validated['note']]);

            return $locked->refresh()->load('user');
        });
    }

    public function deleteNote(InquiryNote $note): bool
    {
        Gate::authorize('delete', $note);

        return DB::transaction(function () use ($note): bool {
            $locked = InquiryNote::lockForUpdate()->findOrFail($note->id);
            Gate::authorize('delete', $locked);

            return (bool) $locked->delete();
        });
    }

    public function delete(Inquiry $inquiry, ?string $revision = null): bool
    {
        Gate::authorize('delete', $inquiry);

        return DB::transaction(function () use ($inquiry, $revision): bool {
            $locked = Inquiry::lockForUpdate()->find($inquiry->id);

            if (! $locked) {
                return false;
            }

            if ($revision !== null && self::revision($locked) !== $revision) {
                return false;
            }

            foreach ($locked->notes()->get() as $note) {
                $note->delete();
            }

            $locked->inquiryProducts()->delete();

            return (bool) $locked->delete();
        });
    }
}
