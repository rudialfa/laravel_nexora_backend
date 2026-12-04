<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Mencatat tindakan penting ke activity_logs: siapa, apa, terhadap siapa, dan dari mana. */
class AuditService
{
    /** @param  array<string, mixed>  $properties */
    public function record(?User $actor, string $action, Model $subject, array $properties = []): ActivityLog
    {
        $req = request();

        return ActivityLog::query()->create([
            'user_id'      => $actor?->id,
            'action'       => Str::limit($action, 100, ''),
            'subject_type' => $subject->getMorphClass(),
            'subject_id'   => $subject->getKey(),
            'properties'   => $properties,
            'ip_address'   => $req?->ip(),
            'user_agent'   => $req === null ? null : Str::limit((string) $req->userAgent(), 255, ''),
        ]);
    }
}
