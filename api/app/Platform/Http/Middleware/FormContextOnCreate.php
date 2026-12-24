<?php

namespace App\Platform\Http\Middleware;

use App\Platform\Forms\FormContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a module's create route: a save sent with `context` (the form was opened with settings) is checked again. A field
 * the form fixed (locked or hidden) sent with another value is a 422 on that field; a fixed field left out is filled
 * with its fixed value; a context the form may not use is refused as the check before opening refuses it. The service
 * never sees `context`. A save without it is untouched.
 */
final class FormContextOnCreate
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $context = $request->input('context');
        if (! is_array($context)) {
            return $next($request);
        }
        $request->request->remove('context');
        $request->json()->remove('context');

        $resolved = FormContext::for($module)->resolve($context);
        $errors = $resolved['refused'] !== null
            ? [$resolved['refused']['field'] => $resolved['refused']['message']]
            : FormContext::changed($request->all(), $resolved['fixed']);
        if ($errors !== []) {
            return response()->json(['status' => false, 'code' => 422, 'message' => reset($errors), 'errors' => array_map(fn ($m) => [$m], $errors)], 422);
        }
        $fill = [];
        foreach ($resolved['fixed'] as $field => $f) {
            if (! $request->has($field)) {
                $fill[$field] = $f['value'];
            }
        }
        $request->merge($fill);

        return $next($request);
    }
}
