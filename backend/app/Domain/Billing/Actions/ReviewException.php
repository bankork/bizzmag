<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Models\ExceptionReview;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Exceptions\InvalidTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Marks an exception as reviewed, with an optional note (DR-011). A flag
 * only: it never changes business data.
 */
final class ReviewException
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function __invoke(User $actor, string $subjectType, int $subjectId, ?string $note): ExceptionReview
    {
        return DB::transaction(function () use ($actor, $subjectType, $subjectId, $note): ExceptionReview {
            if (ExceptionReview::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->exists()) {
                throw new InvalidTransition('This has already been reviewed.');
            }

            $review = ExceptionReview::query()->create([
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'reviewed_by' => $actor->id,
                'note' => $note,
            ]);

            $this->audit->record(new AuditEntry('exception.reviewed', $subjectType, $subjectId,
                after: ['note' => $note], actorId: $actor->id));

            return $review;
        });
    }
}
