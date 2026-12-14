<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteService extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'status'];
}
