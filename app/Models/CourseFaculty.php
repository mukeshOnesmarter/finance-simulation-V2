<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseFaculty extends Model
{
    use HasFactory;

    protected $table = 'course_faculty';

    protected $fillable = [
        'course_id',
        'user_id',
        'role',
        'added_by_admin_id',
        'added_at',
    ];

    protected function casts(): array
    {
        return [
            'added_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function addedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_admin_id');
    }
}
