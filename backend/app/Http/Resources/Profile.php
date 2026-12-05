<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class Profile extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'name' => $this->name, 'email' => $this->email, 'verified' => isset($this->email_verified_at),
            'joined' => $this->created_at?->toISOString(), 'version' => $this->version, 'theme' => $this->theme,
            'has_avatar' => (bool) $this->avatar, 'admin' => $this->resource->hasRole('admin'),
        ];
    }
}
