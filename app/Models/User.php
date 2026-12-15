<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable {
  protected $guarded = []; protected $hidden = ['password','remember_token'];
  protected function casts(): array { return ['roles' => 'array', 'password' => 'hashed']; }
  public function hasAny(array $r): bool { return (bool) array_intersect($this->roles ?? [], $r); }
}
