<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'display_name',
        'email',
        'password',
        'is_active',
        'is_placeholder',
    ];

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function groups()
    {
        return $this->belongsToMany(Group::class, 'memberships');
    }

    /**
     * ユーザーが所属する代表グループを取得する。
     */
    public function primaryGroup(): ?Group
    {
        return $this->groups()
            ->wherePivot('is_active', true)
            ->orderBy('groups.id')
            ->first();
    }

    public function currentGroup(): ?Group
    {
        $key = 'current_group.' . $this->id;
        $selected = session()->get($key);
        $groups = $this->groups()->wherePivot('is_active', true);

        if ($selected !== null) {
            return $groups->where('groups.id', $selected)->first();
        }

        $activeGroups = $groups->orderBy('groups.id')->limit(2)->get();
        if ($activeGroups->count() !== 1 || $this->memberships()->count() !== 1) {
            return null;
        }

        session()->put($key, $activeGroups->first()->id);

        return $activeGroups->first();
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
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
}
