<?php

namespace Modules\Laporan\Http\Requests\Geolistrik;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesTugaskanInputs;

class TugaskanPetugasGeolistrikRequest extends FormRequest
{
    use NormalizesTugaskanInputs;
}
