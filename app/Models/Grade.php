<?php

namespace App\Models;

use App\Traits\LogsUserActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    use HasFactory, LogsUserActivity;

    // Mass assignment error বন্ধ করার জন্য
    protected $guarded = [];
}