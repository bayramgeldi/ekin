<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AI-estimated care details for a plant that is not in the built-in catalogue. See the create_plant_profiles migration. */
class PlantProfile extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id'];
}
