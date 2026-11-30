<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * `role` is deliberately absent. Mass assignment is how a public payload
     * would try to hand itself a role, so the column is simply not assignable:
     * RegisterUser sets UserRole::Customer directly, and Phase 3 ships no
     * public role-management endpoint. See docs/architecture/security.md.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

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
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Does this user hold at least one of the given roles?
     *
     * The one place a role decides anything. Call it from a Policy or from
     * App\Http\Middleware\EnsureUserHasRole — never from an ad-hoc `if` in a
     * controller, and never from a React guard, which is UX only.
     */
    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<Cart, $this> */
    public function cart(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<Wishlist, $this> */
    public function wishlist(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Wishlist::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Orders\Order, $this> */
    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Orders\Order::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<Address, $this> */
    public function addresses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Permission, $this> */
    public function permissions(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user');
    }

    /**
     * Whether the user holds a named capability.
     *
     * `hasPermission()` is the granular answer; `hasRole()` is the coarse
     * role. An admin passes every check; a staff member passes only the
     * permissions they were seeded with.
     */
    public function hasPermission(string $name): bool
    {
        if ($this->hasRole(\App\Enums\UserRole::Admin)) {
            return true;
        }
        return $this->permissions()->where('name', $name)->exists();
    }

    /**
     * Grant permissions to the user.
     *
     * @param  list<string>  $permissions
     */
    public function givePermissionTo(array $permissions): void
    {
        $permissionModels = Permission::whereIn('name', $permissions)->get();
        $this->permissions()->syncWithoutDetaching($permissionModels->pluck('id'));
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<Review, $this> */
    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<Question, $this> */
    public function questions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function hasVerifiedPhone(): bool
    {
        return isset($this->verified_phone) && ! empty($this->verified_phone) && isset($this->phone_verified_at) && $this->phone_verified_at !== null;
    }
}
