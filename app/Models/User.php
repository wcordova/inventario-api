<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Config\Sucursale;
use App\Traits\HasTenantSchema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject; 
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;
    use HasRoles;
    use SoftDeletes;
    use HasTenantSchema;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'users';

    /**
     * Create a new model instance.
     *
     * @return void
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->schema = request()->tenant ?? 'public';
    }

    /**
     * Get the table associated with the model.
     *
     * @return string
     */
    public function getTable()
    {
        $table = parent::getTable();
        if (!str_contains($table, $this->schema . '.')) {
            $table = $this->schema . '.' . $table;
        }
        return $table;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'remember_token',
        'created_at',
        'updated_at',
        'role_id',
        'surname',
        'avatar',
        'sucursale_id',
        'phone',
        'type_document',
        'n_document',
        'deleted_at',
        'state',
        'gender'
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
    protected $casts = [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }
 
    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id')
                    ->from($this->schema . '.roles');
    }

    public function sucursale(){
        return $this->belongsTo(Sucursale::class, "sucursale_id");
    }

    /**
     * Get the roles that belong to the user.
     */
    public function roles(): MorphToMany
    {
        return $this->morphedByMany(
            \App\Models\Role::class, 
            'model',
            $this->getPivotTable('model_has_roles'),
            'model_id',
            'role_id'
        );
    }

    /**
     * Get the permissions that belong to the user.
     */
    public function permissions(): MorphToMany
    {
        return $this->morphedByMany(
            \App\Models\Permission::class,  
            'model',
            $this->getPivotTable('model_has_permissions'),  
            'model_id',
            'permission_id'
        )
        //->from((new \App\Models\Permission)->getTable())  
        ->withPivot(['model_type']);
    }

    /**
     * Get the schema associated with the model.
     *
     * @return string
     */
    public function getSchema()
    {
        return $this->schema;
    }

    public function scopePermission($query, $permission = null)
    {
        if ($permission) {
            return $query->whereHas('permissions', function ($q) use ($permission) {
                $q->where('name', $permission);
            });
        }
        return $query;
    }
}
