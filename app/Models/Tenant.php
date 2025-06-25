<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $connection = 'master';
    protected $fillable = ['name', 'subdomain', 'nit', 'direccion', 'state', 'created_at'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}