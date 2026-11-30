<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Name / ID as it appears on a remittance -> the client it belongs to. */
class PaymentAlias extends Model
{
    protected $fillable = ['organization_id', 'source', 'alias', 'client_id', 'created_by'];

    public static function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(preg_replace('/[^a-z0-9 ]/i', ' ', $value))));
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
