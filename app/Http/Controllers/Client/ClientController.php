<?php

namespace App\Http\Controllers\Client;

use Illuminate\Http\Request;
use App\Models\Client\Client;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use App\Http\Resources\Cliente\ClienteResource;
use App\Http\Resources\Cliente\ClienteCollection;

class ClientController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        Gate::authorize("viewAny",Client::class);
        $search = $request->get("search");
        $user = auth('api')->user();
        $clients = Client::where(DB::raw(
                        "COALESCE(clients.full_name,'') || ' ' || COALESCE(clients.n_document,'') || ' ' || COALESCE(clients.phone,'') || ' ' || COALESCE(clients.email,'')"
                    ),"ilike","%".$search."%")
                    ->where(function($query) use($user){
                        if($user->role_id != 1){
                            if($user->role_id == 2){
                                $query->where("sucursale_id",$user->surcursale_id);
                            }else{
                                $query->where("user_id",$user->id);
                            }
                        }
                    })
                    ->orderBy("id","desc")
                    ->paginate(15);

        return response()->json([
            "total_page" => $clients->lastPage(),
            "clients" => ClienteCollection::make($clients),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Gate::authorize("create",Client::class);

        $fullName = trim((string) $request->input('full_name', ''));
        $nDocument = trim((string) $request->input('n_document', ''));
        $typeDocument = trim((string) $request->input('type_document', 'NIT'));

        if ($fullName === '' || $nDocument === '') {
            return response()->json([
                "message" => 403,
                "message_text" => "NOMBRE Y N° DE DOCUMENTO SON OBLIGATORIOS"
            ]);
        }

        $exits_client_full_name = Client::where("full_name", $fullName)->first();
        if($exits_client_full_name){
            return response()->json([
                "message" => 403,
                "message_text" => "EL CLIENTE YA EXISTE. CAMBIAR EL NOMBRE"
            ]);
        }
        $exits_client_n_document = Client::where("n_document", $nDocument)->first();
        if($exits_client_n_document){
            return response()->json([
                "message" => 403,
                "message_text" => "EL CLIENTE YA EXISTE. CAMBIAR EL N° DE DOCUMENTO"
            ]);
        }

        $user = auth('api')->user();
        $payload = [
            'name' => $request->input('name'),
            'surname' => $request->input('surname'),
            'full_name' => $fullName,
            'email' => $request->input('email') ?: null,
            'phone' => $request->input('phone') ?: null,
            'type_document' => $typeDocument !== '' ? $typeDocument : 'NIT',
            'n_document' => $nDocument,
            'address' => $request->input('address') ?: 'Ciudad',
            'birth_date' => $request->input('birth_date') ?: null,
            'gender' => $request->input('gender') ?: null,
            'type_client' => (int) ($request->input('type_client') ?: 1),
            'state' => (int) ($request->input('state') ?: 1),
            'user_id' => $user->id,
            'sucursale_id' => $user->sucursale_id,
        ];

        $client = Client::create($payload);

        return response()->json([
            "message" => 200,
            "client" => ClienteResource::make($client),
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
        Gate::authorize("update",Client::class);
        $exits_client_full_name = Client::where("full_name",$request->full_name)->where("id","<>",$id)->first();
        if($exits_client_full_name){
            return response()->json([
                "message" => 403,
                "message_text" => "EL CLIENTE YA EXISTE. CAMBIAR EL NOMBRE"
            ]);
        }
        $exits_client_n_document = Client::where("n_document",$request->n_document)->where("id","<>",$id)->first();
        if($exits_client_n_document){
            return response()->json([
                "message" => 403,
                "message_text" => "EL CLIENTE YA EXISTE. CAMBIAR EL N° DE DOCUMENTO"
            ]);
        }

        $client = Client::findOrFail($id);
        $payload = [
            'name' => $request->input('name', $client->name),
            'surname' => $request->input('surname', $client->surname),
            'full_name' => trim((string) $request->input('full_name', $client->full_name)),
            'email' => $request->has('email') ? ($request->input('email') ?: null) : $client->email,
            'phone' => $request->has('phone') ? ($request->input('phone') ?: null) : $client->phone,
            'type_document' => $request->input('type_document', $client->type_document) ?: 'NIT',
            'n_document' => trim((string) $request->input('n_document', $client->n_document)),
            'address' => $request->has('address') ? ($request->input('address') ?: null) : $client->address,
            'birth_date' => $request->has('birth_date') ? ($request->input('birth_date') ?: null) : $client->birth_date,
            'gender' => $request->has('gender') ? ($request->input('gender') ?: null) : $client->gender,
            'type_client' => (int) $request->input('type_client', $client->type_client),
            'state' => (int) $request->input('state', $client->state),
        ];
        $client->update($payload);

        return response()->json([
            "message" => 200,
            "client" => ClienteResource::make($client),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        Gate::authorize("delete",Client::class);
        $client = Client::findOrFail($id);
        $client->delete();
        return response()->json([
            "message" => 200,
        ]);
    }
}
