<?php

namespace App\Models;

use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory, LogsUserActivity;
    
    protected $fillable = [
        'branch_name',
        'student_id_start',
        'student_id_end',
        'user_id',
    ];

    protected $casts = [
        'student_id_start' => 'integer',
        'student_id_end'   => 'integer',
    ];
}