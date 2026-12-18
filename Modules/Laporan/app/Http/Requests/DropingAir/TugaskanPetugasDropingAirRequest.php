<?php

namespace Modules\Laporan\Http\Requests\DropingAir;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesTugaskanInputs;

class TugaskanPetugasDropingAirRequest extends FormRequest
{
    use NormalizesTugaskanInputs;
}
