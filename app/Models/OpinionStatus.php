<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** حالة رأي (قيد الإجراء | منتهٍ). الرأي بلا صفٍّ هنا «جديد». يُكتب عبر OpinionActions وحده. */
class OpinionStatus extends Model
{
    protected $fillable = ['kind', 'source_id', 'status', 'updated_by'];
}
