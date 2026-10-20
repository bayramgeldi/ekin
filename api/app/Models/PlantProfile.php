<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AI-estimated care details for a plant that is not in the built-in catalogue. See the create_plant_profiles migration. */
class PlantProfile extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id'];

    protected $appends = ['icon_key'];

    /** The shared icon for this plant: looked up by its name, so every person who grows it sees the same drawing. */
    public function getIconKeyAttribute(): string
    {
        return \App\Services\PlantIcons::keyFor($this->template ?? 'plant', $this->label);
    }
}
