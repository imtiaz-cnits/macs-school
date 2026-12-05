<?php

namespace App\Models;

use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FeeCategory extends Model
{
    use HasFactory, LogsUserActivity;

    protected $fillable = [
        'name', 
        'description', 
        'user_id', 
        'status'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}