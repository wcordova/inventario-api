<?php

namespace App\Http\Controllers\Roles;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use App\Policies\RolePolicy;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    protected $schema;

    public function __construct()
    {
        $this->schema = request()->tenant ?? 'public';
        Gate::policy(Role::class, RolePolicy::class);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Role::class);
        $search = $request->get("search");
        $roles = Role::from($this->schema . '.roles')
            ->where("name", "ilike", "%" . $search . "%")
            ->orderBy("id", "desc")
            ->get();
        $rolesWithPermissions = $roles->map(function ($role) {
            $permissions = \DB::table($this->schema . '.role_has_permissions')
                ->join($this->schema . '.permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
                ->where('role_has_permissions.role_id', $role->id)
                ->select('permissions.id', 'permissions.name')
                ->get();
            return [
                "id" => $role->id,
                "name" => $role->name,
                "created_at" => $role->created_at->format("Y/m/d h:i:s"),
                "permissions" => $permissions->map(function ($permission) {
                    return [
                        "id" => $permission->id,
                        "name" => $permission->name,
                    ];
                }),
                "permissions_pluck" => $permissions->pluck("name"),
            ];
        });

        return response()->json([
            "roles" => $rolesWithPermissions
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Role::class);
        
        // Verificar si el rol ya existe en el esquema correcto
        $exist_role = Role::from($this->schema . '.roles')
            ->where("name", $request->name)
            ->first();
        if ($exist_role) {
            return response()->json([
                "message" => 403,
                "message_text" => "EL NOMBRE DEL ROL YA EXISTE, INTENTE UNO NUEVO"
            ]);
        }

        // Crear el rol en el esquema correcto usando DB::table
        $roleId = \DB::table($this->schema . '.roles')->insertGetId([
            "name" => $request->name,
            "guard_name" => "api",
            "created_at" => now(),            
        ]);

        $role = Role::from($this->schema . '.roles')->find($roleId);

        $permissions = $request->permissions;
        foreach ($permissions as $permission) {
            // Asegurar de que $permission sea el ID del permiso (entero)
            if (is_numeric($permission)) {
                $permissionId = (int) $permission;
            } else {
                // Si $permission es un string (nombre del permiso), busca su ID
                $permissionId = \DB::table($this->schema . '.permissions')
                    ->where('name', $permission)
                    ->value('id');
            }

            if ($permissionId) {
                // Verificar si la combinación (role_id, permission_id) ya existe
                $exists = \DB::table($this->schema . '.role_has_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (!$exists) {
                    \DB::table($this->schema . '.role_has_permissions')->insert([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId
                    ]);
                }
            }
        }

        // Olvidar la caché de permisos de Spatie para reflejar cambios inmediatamente
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            "message" => 200,
            "role" => [
                "id" => $role->id,
                "name" => $role->name,
                "created_at" => $role->created_at->format("Y/m/d h:i:s"),
                "permissions" => \DB::table($this->schema . '.role_has_permissions')
                    ->join($this->schema . '.permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
                    ->where('role_has_permissions.role_id', $role->id)
                    ->select('permissions.id', 'permissions.name')
                    ->get()
                    ->map(function ($permission) {
                        return [
                            "id" => $permission->id,
                            "name" => $permission->name,
                        ];
                    }),
                "permissions_pluck" => \DB::table($this->schema . '.role_has_permissions')
                    ->join($this->schema . '.permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
                    ->where('role_has_permissions.role_id', $role->id)
                    ->pluck('permissions.name'),
            ],
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        Gate::authorize('update', Role::class);

        // Verificar si el rol ya existe en el esquema correcto
        $exist_role = Role::from($this->schema . '.roles')
            ->where("name", $request->name)
            ->where("id", "<>", $id)
            ->first();

        if ($exist_role) {
            return response()->json([
                "message" => 403,
                "message_text" => "EL NOMBRE DEL ROL YA EXISTE, INTENTE UNO NUEVO"
            ]);
        }
 
        $role = Role::from($this->schema . '.roles')->findOrFail($id);

        // Actualizar el rol
        \DB::table($this->schema . '.roles')
            ->where('id', $role->id)
            ->update([
                "name" => $request->name,
                "updated_at" => now(),
            ]);

        // Sincronizar permisos usando el esquema correcto
        \DB::table($this->schema . '.role_has_permissions')
            ->where('role_id', $role->id)
            ->delete();

        foreach ($request->permissions as $permission) {
            // Asegurar de que $permission sea el ID del permiso (entero)
            if (is_numeric($permission)) {
                $permissionId = (int) $permission;
            } else {
                // Si $permission es un string (nombre del permiso), busca su ID
                $permissionId = \DB::table($this->schema . '.permissions')
                    ->where('name', $permission)
                    ->value('id');
            }

            if ($permissionId) {
                // Verificar si la combinación (role_id, permission_id) ya existe
                $exists = \DB::table($this->schema . '.role_has_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (!$exists) {
                    \DB::table($this->schema . '.role_has_permissions')->insert([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId
                    ]);
                }
            }
        }

        // Olvidar la caché de permisos de Spatie para reflejar cambios inmediatamente
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            "message" => 200,
            "role" => [
                "id" => $role->id,
                "name" => $role->name,
                "created_at" => $role->created_at->format("Y/m/d h:i:s"),
                "permissions" => \DB::table($this->schema . '.role_has_permissions')
                    ->join($this->schema . '.permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
                    ->where('role_has_permissions.role_id', $role->id)
                    ->select('permissions.id', 'permissions.name')
                    ->get()
                    ->map(function ($permission) {
                        return [
                            "id" => $permission->id,
                            "name" => $permission->name,
                        ];
                    }),
                "permissions_pluck" => \DB::table($this->schema . '.role_has_permissions')
                    ->join($this->schema . '.permissions', 'role_has_permissions.permission_id', '=', 'permissions.id')
                    ->where('role_has_permissions.role_id', $role->id)
                    ->pluck('permissions.name'),
            ],
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        Gate::authorize('delete', Role::class);

        // 1. Eliminar las relaciones de permisos
        \DB::table($this->schema . '.role_has_permissions')
            ->where('role_id', $id)
            ->delete();

        // 2. Eliminar el rol
        \DB::table($this->schema . '.roles')
            ->where('id', $id)
            ->delete();

        // Olvidar la caché de permisos de Spatie para reflejar cambios inmediatamente
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            "message" => 200,
        ]);
    }
}
