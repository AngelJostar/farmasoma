<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['warehouses' => 'array', 'channels' => 'array', 'ai_settings' => 'array', 'is_favorite' => 'boolean'];
    }

    public const STATUSES = ['active' => 'Activa', 'inactive' => 'Inactiva'];

    public function aiAttentionMode(): string
    {
        $mode = $this->ai_settings['attention_mode'] ?? 'per_conversation';

        return in_array($mode, ['per_conversation', 'automatic', 'supervised', 'off'], true) ? $mode : 'per_conversation';
    }

    public function campaigns()
    {
        return $this->hasMany(Campaign::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }
    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function securityCompanies(): HasMany
    {
        return $this->hasMany(SecurityCompany::class, 'finance_company_id');
    }

    public function supplyOrders()
    {
        return $this->hasMany(SupplyOrder::class);
    }

    public function reimbursementOrders()
    {
        return $this->hasMany(ReimbursementOrder::class);
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->map(fn (string $word) => mb_substr($word, 0, 1))
            ->take(2)
            ->implode('');
    }

    public function warehouseList(): array
    {
        return collect($this->warehouses ?: [])
            ->map(fn ($warehouse) => trim(is_array($warehouse) ? ($warehouse['name'] ?? '') : (string) $warehouse))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function warehouseObjects(): array
    {
        return collect($this->warehouses ?: [])
            ->map(fn ($warehouse) => is_array($warehouse)
                ? [
                    'name' => trim($warehouse['name'] ?? ''),
                    'short_name' => trim($warehouse['short_name'] ?? ''),
                    'address' => trim($warehouse['address'] ?? '') ?: trim((string) $this->address),
                    ...(! empty($warehouse['branch_id']) ? ['branch_id' => (int) $warehouse['branch_id']] : []),
                ]
                : [
                    'name' => trim((string) $warehouse),
                    'short_name' => '',
                    'address' => trim((string) $this->address),
                ]
            )
            ->filter(fn ($warehouse) => filled($warehouse['name']))
            ->values()
            ->all();
    }

    public function warehouseShortNameFor(string $name): string
    {
        $match = collect($this->warehouseObjects())->first(fn (array $w) => $w['name'] === $name);

        return $match['short_name'] ?? '';
    }
}
