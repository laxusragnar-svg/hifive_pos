<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = ['name'];

    /**
     * Find a customer by name without creating duplicates for different casing.
     */
    public static function forName(string $name): self
    {
        $name = trim($name);
        $existing = static::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        return $existing ?? static::create(['name' => $name]);
    }
}
