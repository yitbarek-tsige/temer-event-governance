<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'password' => 'hashed'];
    }

    public function hasAny(array $r): bool
    {
        return (bool) array_intersect($this->roles ?? [], $r);
    }

    public function isRegularEmployee(): bool
    {
        return $this->hasAny(['employee'])
            && ! $this->hasAny(['dept_head', 'ld_manager', 'pc_director', 'csco', 'coo', 'event', 'system_admin']);
    }
}
