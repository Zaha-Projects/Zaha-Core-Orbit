<?php

namespace App\Modules\Movement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One source trip merged into a target (plan §7.11, §12.3–12.4). Rows are never deleted: a revert fills the
 * reverted_* columns. Datetimes are UTC.
 */
class TripMerge extends Model
{
    protected $table = 'movement_trip_merges';

    protected $fillable = [
        'target_trip_id', 'source_trip_id', 'booking_map', 'added_target_stop_ids', 'target_timing_before', 'reason',
        'merged_by', 'merged_at', 'reverted_by', 'reverted_at', 'revert_reason',
    ];

    protected $casts = [
        'booking_map' => 'array',
        'added_target_stop_ids' => 'array',
        'target_timing_before' => 'array',
        'merged_at' => 'datetime',
        'reverted_at' => 'datetime',
    ];

    public function target() { return $this->belongsTo(Trip::class, 'target_trip_id'); }
    public function source() { return $this->belongsTo(Trip::class, 'source_trip_id'); }
    public function merger() { return $this->belongsTo(User::class, 'merged_by'); }

    public function isReverted(): bool
    {
        return $this->reverted_at !== null;
    }
}
