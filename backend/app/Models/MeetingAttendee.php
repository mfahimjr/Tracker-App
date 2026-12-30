<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user or a contact attending a meeting. */
class MeetingAttendee extends Model
{
    public $timestamps = false;

    protected $fillable = ['meeting_id', 'user_id', 'contact_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
