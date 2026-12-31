<?php

namespace App\Platform\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** A refusal has its own answer (422, 403, 404…): a service that turns failures into a 500 lets it through. */
class Refusals
{
    /** Throws a refusal again, such as a product's rule in a model event; returns for any other failure. */
    public static function rethrow(\Throwable $e): void
    {
        if ($e instanceof ValidationException || $e instanceof AuthorizationException || $e instanceof HttpResponseException || $e instanceof HttpExceptionInterface) {
            throw $e;
        }
    }
}
