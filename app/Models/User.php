<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ADMIN = 'admin';

    public const COMMERCIAL = 'commercial';

    public const OUVRIER = 'ouvrier';

    public const LIVREUR = 'livreur';

    public const ROLES = [self::ADMIN, self::COMMERCIAL, self::OUVRIER, self::LIVREUR];

    protected $fillable = ['name', 'username', 'email', 'telephone', 'role', 'locale', 'actif', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'tableau_bord' => 'array',
        ];
    }

    public function commercialSetting() { return $this->hasOne(CommercialSetting::class); }

    public function estAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    public function aRole(string ...$roles): bool
    {
        return $this->estAdmin() || in_array($this->role, $roles, true);
    }

    /** Paramètres du commercial ; l'administrateur a tous les droits. */
    public function droitCommercial(string $cle): mixed
    {
        if ($this->estAdmin()) {
            return $cle === 'remise_max_pct' ? 100 : true;
        }
        $s = $this->commercialSetting;
        if (! $s) {
            return $cle === 'remise_max_pct' ? 0 : false;
        }

        return $s->{$cle};
    }
}
