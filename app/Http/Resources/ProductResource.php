<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'price'       => number_format($this->price, 2),
            'stock'       => $this->stock,
            'category'    => $this->category,
            'image'       => $this->image
                                ? asset('storage/' . $this->image)
                                : null,
            'is_active'   => $this->is_active,
            'owner'       => [
                'id'   => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at'  => $this->created_at->toDateTimeString(),
            'updated_at'  => $this->updated_at->toDateTimeString(),
        ];
    }
}