<?php

namespace App\Core\Http\Requests;

use App\Core\Responses\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class BaseApiRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            ApiResponse::error(
                code: 'VALIDATION_ERROR',
                message: 'The submitted data failed validation.',
                status: 422,
                details: ['fields' => $validator->errors()->toArray()],
                request: $this,
            )
        );
    }
}
