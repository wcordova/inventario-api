<?php

namespace App\Http\Resources\Cliente;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClienteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            "id" => $this->resource->id,
            "name"  => $this->resource->name,
            "surname"  => $this->resource->surname,
            "full_name"  => $this->resource->full_name,
            "phone"  => $this->resource->phone,
            "email"  => $this->resource->email,
            "type_client"  => $this->resource->type_client,
            "type_document"  => $this->resource->type_document,
            "n_document"  => $this->resource->n_document,
            "birth_date"  => $this->resource->birth_date
                ? Carbon::parse($this->resource->birth_date)->format("Y-m-d")
                : null,
            "user_id"  => $this->resource->user_id,
            "user" => [
                "full_name" => trim(($this->resource->user->name ?? '').' '.($this->resource->user->surname ?? '')),
            ],
            "sucursale_id"  => $this->resource->sucursale_id,
            "sucursale" => [
                "name" => $this->resource->sucursale->name ?? null,
            ],
            "state"  => $this->resource->state,
            "gender"  => $this->resource->gender,
            "address" => $this->resource->address,
            "created_at" => $this->resource->created_at
                ? $this->resource->created_at->format("Y-m-d h:i A")
                : null,
        ];
    }
}
