<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sanitised, AI-drawn SVG icon shared by everyone who grows that plant. See App\Services\PlantIcons. */
class PlantIcon extends Model
{
    protected $guarded = ['id'];
}
