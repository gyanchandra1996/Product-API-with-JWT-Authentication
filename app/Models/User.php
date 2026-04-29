<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;
use App\Models\Product;
class User extends Authenticatable implements JWTSubject
{
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // ── JWT required methods ──────────────────────────

    // Return the unique identifier for the JWT
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    // Return custom claims array to merge into JWT payload
    public function getJWTCustomClaims(): array
    {
        return [];
    }



    // Inside app/Models/User.php
public function products()
{
    return $this->hasMany(Product::class);
}
}