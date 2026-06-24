<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasRoles, HasUuids, Notifiable;

    /**
     * Indicates if the model's ID is auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The data type of the primary key ID.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function institutions(): BelongsToMany
    {
        return $this->belongsToMany(Institution::class, 'user_institutions')
            ->withPivot([
                'role_at_institution',
                'department',
                'designation',
                'joined_at',
            ]);
    }

    public function primaryCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'primary_faculty_user_id');
    }

    public function createdCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'created_by_admin_user_id');
    }

    public function courseFacultyAssignments(): HasMany
    {
        return $this->hasMany(CourseFaculty::class);
    }

    public function facultyCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_faculty')
            ->withPivot(['id', 'role', 'added_by_admin_id'])
            ->withTimestamps();
    }

    public function addedCourseFacultyAssignments(): HasMany
    {
        return $this->hasMany(CourseFaculty::class, 'added_by_admin_id');
    }
    public function firmTeamMemberships(): HasMany
    {
        return $this->hasMany(FirmTeamMember::class);
    }

    public function firms(): BelongsToMany
    {
        return $this->belongsToMany(Firm::class, 'firm_team_members')
            ->withPivot(['id', 'role_in_firm', 'assigned_at', 'assigned_by_faculty_id', 'active'])
            ->withTimestamps();
    }

    public function assignedFirmTeamMembers(): HasMany
    {
        return $this->hasMany(FirmTeamMember::class, 'assigned_by_faculty_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function invitedEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'invited_by_faculty_id');
    }

    public function sentInvitations(): HasMany
    {
        return $this->hasMany(Invitation::class, 'sent_by_faculty_id');
    }

    public function submittedFirmQuarterDecisions(): HasMany
    {
        return $this->hasMany(FirmQuarterDecision::class, 'submitted_by_user_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function issuedCertificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'issued_by_user_id');
    }

    public function revokedCertificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'revoked_by_user_id');
    }
}



