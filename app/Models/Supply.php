<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supply extends Model
{
    use \Illuminate\Database\Eloquent\SoftDeletes;

    public const FORMS = ['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Drops', 'Solution', 'Liquid', 'Powder', 'Granules', 'Cream', 'Ointment', 'Gel', 'Lotion', 'Injection', 'Inhaler', 'Spray', 'Suppository', 'Other'];

    protected $fillable = [
        'name',
        'item_number',
        'serial_number',
        'category',
        'dosage_form',
        'strength',
        'quantity',
        'unit',
        'min_stock',
        'expiration_date',
        'supplier',
        'description',
        'status',
    ];

    protected $casts = [
        'expiration_date' => 'date',
    ];

    public function getCatalogKeyAttribute(): string
    {
        $normalize = fn ($value) => trim(preg_replace('/[\s\p{P}]+/u', ' ', \Illuminate\Support\Str::lower($value ?? '')));

        return json_encode([
            $normalize($this->name), $normalize($this->category),
            strtolower(trim($this->dosage_form ?? '')),
            preg_replace('/\s+/u', '', strtolower($this->strength ?? '')),
        ]);
    }

    public function getDisplayNameAttribute(): string
    {
        return implode(' — ', array_filter([$this->name, $this->attributes['strength'] ?? null, $this->attributes['dosage_form'] ?? null], fn ($value) => filled($value)));
    }

    public function variantColumns(): array
    {
        return array_values(array_intersect(
            ['dosage_form', 'strength'],
            $this->getConnection()->getSchemaBuilder()->getColumnListing($this->getTable())
        ));
    }

    public function scopeMedicineOptions(\Illuminate\Database\Eloquent\Builder $query): void
    {
        // Citizen pages must also work while the inventory migration is pending.
        $columns = array_merge(['name'], $this->variantColumns());

        $query->where('quantity', '>', 0)->select($columns)->groupBy($columns)->orderBy('name');
    }

    public function scopeSameCatalog(\Illuminate\Database\Eloquent\Builder $query, self $item): void
    {
        $query->where('name', $item->name)->where('category', $item->category);
        foreach ($this->variantColumns() as $field) {
            if (filled($item->$field)) {
                $query->where($field, $item->$field);
            } else {
                $query->where(fn ($q) => $q->whereNull($field)->orWhere($field, ''));
            }
        }
    }
}
