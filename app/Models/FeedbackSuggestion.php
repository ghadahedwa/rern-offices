<?php

namespace App\Models;

use App\Models\Concerns\HasFeedbackIdentity;
use App\Models\Concerns\NotifiesOnOpinion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeedbackSuggestion extends Model
{
    use HasFactory, HasFeedbackIdentity, NotifiesOnOpinion, SoftDeletes;

    protected $fillable = [
        'governorate_id', 'office_id',
        'name', 'national_id', 'phone', 'device_token',
        'other_suggestion',
        'ip_address', 'user_agent',
    ];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(SuggestionTopic::class, 'feedback_suggestion_topic');
    }
}
