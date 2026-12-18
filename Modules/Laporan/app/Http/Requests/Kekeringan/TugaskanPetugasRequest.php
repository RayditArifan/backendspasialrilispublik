<?php

namespace Modules\Laporan\Http\Requests\Kekeringan;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesTugaskanInputs;

class TugaskanPetugasRequest extends FormRequest
{
    use NormalizesTugaskanInputs;
}
