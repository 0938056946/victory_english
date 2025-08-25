<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    use HasFactory;

    protected $table = 'teachers';

    protected $fillable = [
        
        'name',
        'email',
        'phone',
        'bio',
        'avatar',
    ];

    public $timestamps = true;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
