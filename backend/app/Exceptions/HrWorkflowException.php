<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Raised when an HR entity transition is not permitted by the state machine
 * or a domain invariant fails. Rendered as HTTP 422.
 */
class HrWorkflowException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
        ], 422);
    }
}
